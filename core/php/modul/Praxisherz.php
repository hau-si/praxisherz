<?php
declare(strict_types=1);
/**
 * Hilfen für PHP-Module Praxisherz (docs/MODUL-SCHNITTSTELLE.md). Ein Modul bindet diese Datei ein:
 *   require '/opt/praxisherz/core/current/php/modul/Praxisherz.php';
 *   $k = new PraxisherzModul('kasse');
 *   $k->recht('paid') or $k->verweigern();
 * Keine Abhängigkeit von den übrigen Klassen der Basis.
 */
final class PraxisherzModul {
    /** @var callable|null */
    private $lp;

    /** $server: Vorgabe $_SERVER; die Ordner und $lp nur für Tests ändern. */
    public function __construct(public readonly string $id, private array $server = [],
        private string $verbindungen = '/etc/praxisherz/verbindungen/module', private string $schluessel = '/etc/praxisherz/schluessel',
        private string $drucker = '/var/lib/praxisherz/drucker/status.json', ?callable $lp = null) {
        $this->lp = $lp;
        if (!preg_match('/^[a-z][a-z0-9-]{1,28}$/D', $id)) throw new InvalidArgumentException('Modul-ID ungültig.');
        $this->server = $server ?: $_SERVER;
    }

    /**
     * Gemeinsames Symbol der Basis als SVG (core_api 3, Basis ab 0.22.0-beta.114), z. B. PraxisherzModul::symbol('loeschen').
     * Namen und Übersicht: core/php/Symbole.php und docs/MODUL-GESTALTUNG.md. Module führen keine eigenen Symboltabellen.
     */
    public static function symbol(string $name, string $klasse = 'ico'): string {
        if (!class_exists('Praxisherz\\Core\\Symbole', false)) require_once dirname(__DIR__) . '/Symbole.php';
        return \Praxisherz\Core\Symbole::svg($name, $klasse);
    }

    /** Einheitliche Marke „T2med“ mit rotem Herz für Patienten, die per FHIR aus T2med übergeben wurden (in allen Modulen gleich). */
    public static function t2medMarke(string $titel = 'Patient aus T2med übergeben'): string {
        if (!class_exists('Praxisherz\\Core\\Symbole', false)) require_once dirname(__DIR__) . '/Symbole.php';
        return \Praxisherz\Core\Symbole::t2medMarke($titel);
    }

    /**
     * Patientenkarte der Basis (core_api 5, Basis ab 0.22.0-beta.255): oben über der Arbeitsfläche, bei Patienten aus T2med rot mit großem Herz.
     * $p: name, info, t2med, etikett, nummer, modul, csrf, id, klasse (Beschreibung in Symbole::patientKarte und docs/MODUL-GESTALTUNG.md).
     */
    public static function patientKarte(array $p, string $knoepfe = ''): string {
        require_once dirname(__DIR__) . '/Symbole.php';
        return \Praxisherz\Core\Symbole::patientKarte($p, $knoepfe);
    }

    /** Knopf „Patient entfernen“ (Mülltonne) für die Patientenkarte (core_api 5). */
    public static function patientWeg(string $titel = 'Patient entfernen', string $attr = '', string $typ = 'button'): string {
        require_once dirname(__DIR__) . '/Symbole.php';
        return \Praxisherz\Core\Symbole::patientWeg($titel, $attr, $typ);
    }

    /** Knopf „Vertretungspatient“ mit Rückfrage bzw. Hinweis mit „Zurücknehmen“; $form(string $wert '1'|'0'|'hzv', string $knopf) baut das Formular. $hzv = „HZV bei anderem Arzt“ (Symbole::vertretung). */
    public static function vertretung(bool $an, \Closure $form, ?array $hzv = null): string {
        require_once dirname(__DIR__) . '/Symbole.php';
        return \Praxisherz\Core\Symbole::vertretung($an, $form, $hzv);
    }

    /** Einheitlicher Leerzustand einer Liste: Symbol, ein Satz, auf Wunsch ein Knopf (fertiges HTML; core_api 3). */
    public static function leer(string $symbol, string $text, string $knopf = ''): string {
        require_once dirname(__DIR__) . '/Symbole.php';
        return \Praxisherz\Core\Symbole::leer($symbol, $text, $knopf);
    }

    /**
     * Zeitpunkt in Listen, in allen Modulen gleich (Basis ab 0.22.0-beta.266): „heute 14:30“, „gestern 14:30“, „03.12. 14:30“, in einem
     * anderen Jahr „03.12.2025 14:30“; mit $uhr = false ohne Uhrzeit („heute“, „gestern“, „03.12.“, „03.12.2025“).
     */
    public static function wann(int $zeit, bool $uhr = true, ?int $jetzt = null): string {
        $jetzt ??= time();
        $tag = date('Y-m-d', $zeit);
        $t = $tag === date('Y-m-d', $jetzt) ? 'heute' : ($tag === date('Y-m-d', $jetzt - 86400) ? 'gestern' : date(date('Y', $zeit) === date('Y', $jetzt) ? 'd.m.' : 'd.m.Y', $zeit));
        return $uhr ? $t . ' ' . date('H:i', $zeit) : $t;
    }

    /**
     * Ordner im Arbeitsspeicher für Lebenszeichen und Zwischenspeicher dieses Moduls (docs/SPARSAM-SCHREIBEN.md; $daten = Datenordner des Moduls).
     * Nach einem Neustart ist er leer. Gibt es ihn nicht oder darf der Dienst dort nicht schreiben, der Datenordner. PRAXISHERZ_FLUECHTIG nur für Tests.
     */
    public static function fluechtig(string $daten): string {
        $o = (getenv('PRAXISHERZ_FLUECHTIG') ?: (str_starts_with($daten, '/var/lib/praxisherz/') ? '/run/praxisherz' : '/nicht')) . '/' . basename($daten);
        return @is_writable($o) ? $o : $daten;
    }

    /** Hilfe an Ort und Stelle: runder „?“-Knopf, der Text erscheint beim Klick direkt darunter (core_api 3). */
    public static function hilfe(string $text): string {
        require_once dirname(__DIR__) . '/Symbole.php';
        return \Praxisherz\Core\Symbole::hilfe($text);
    }

    /** Marke zur Quelle ohne Hilfe: sicherung | fhir | gdt | datei | hand (core_api 22). */
    public static function quelle(string $art): string {
        require_once dirname(__DIR__) . '/Symbole.php';
        return \Praxisherz\Core\Symbole::quelle($art);
    }
    /** Zeile „Quelle: …“ mit „?“ unter eine Überschrift der Einstellungen; $wort = „Weg in die Akte“, wenn etwas nach T2med geht (core_api 22). @param string|list<string> $arten */
    public static function quellen(string|array $arten, string $wort = 'Quelle', string $dazu = ''): string {
        require_once dirname(__DIR__) . '/Symbole.php';
        return \Praxisherz\Core\Symbole::quellen($arten, $wort, $dazu);
    }
    /** Wege dieses Moduls nach T2med, wie sie unter Einrichtung → T2med → Zugang je Modul eingeschaltet sind. @return list<string> fhir (mit Aufruf oder Device Flow), gdt */
    public function akteWege(): array {
        $h = PraxisherzGdt::haken($this);
        return array_keys(array_filter(['fhir' => $this->verbindung('t2med') !== null && $h['fhir'] || $this->ohneAufruf(), 'gdt' => $h['gdt']]));
    }
    /** Zeile „Weg in die Akte: …“ mit dem, was wirklich eingeschaltet ist (core_api 22). */
    public function akteQuellen(): string {
        return ($w = $this->akteWege()) ? self::quellen($w, 'Weg in die Akte') : '<p class="quelle-zeile"><span class="quelle-wort">Weg in die Akte:</span> <span class="tag warn">keiner eingeschaltet</span> ' . $this->ziel('t2med-zugang', $this->id) . '</p>';
    }

    /** Angemeldeter Benutzer (von der Basis über nginx weitergereicht; nie aus Kopfzeilen des Browsers). */
    public function benutzer(): string { return (string)($this->server['PRAXISHERZ_BENUTZER'] ?? ''); }
    public function name(): string { return rawurldecode((string)($this->server['PRAXISHERZ_NAME'] ?? '')); }
    public function istAdmin(): bool { return ($this->server['PRAXISHERZ_ROLLE'] ?? '') === 'admin'; }
    /** @return list<string> */
    public function rechte(): array { return array_values(array_filter(explode(',', (string)($this->server['PRAXISHERZ_RECHTE'] ?? '')))); }
    public function recht(string $recht): bool { return $this->istAdmin() || in_array($recht, $this->rechte(), true); }
    /** Menü von Praxisherz für die Seitenleiste: apps (Pfad => Name), ids (Pfad => Modul-ID), hinweise (Pfade der Module, die der Seitenleiste Zähler melden), admin (Basis-Admin), login. Leer, wenn die Basis nichts mitgeliefert hat. */
    public function menue(): array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_MENUE'] ?? '')), true);
        $apps = [];
        foreach (is_array($d['apps'] ?? null) ? $d['apps'] : [] as $href => $name) {
            if (is_string($href) && is_string($name) && preg_match('#^/[a-z0-9-]{1,31}/$#D', $href)) $apps[$href] = mb_substr($name, 0, 60);
        }
        $ids = [];
        foreach (is_array($d['ids'] ?? null) ? $d['ids'] : [] as $href => $id) if (isset($apps[$href]) && is_string($id)) $ids[$href] = $id;
        $z = [];
        foreach (['updates', 'module', 'sicherung', 'einrichtung'] as $n) $z[$n] = is_array($d) && is_array($d['zaehler'] ?? null) && is_int($d['zaehler'][$n] ?? null) ? max(0, min(99, $d['zaehler'][$n])) : 0;
        $offen = [];
        foreach (is_array($d['offen'] ?? null) ? $d['offen'] : [] as $p) if (is_string($p) && preg_match('#^/[A-Za-z0-9/_?=&.-]{1,120}$#D', $p)) $offen[] = $p;
        $todo = [];
        foreach (is_array($d['todo'] ?? null) ? $d['todo'] : [] as $p) if (is_string($p) && isset($apps[$p])) $todo[] = $p;
        $hin = [];
        foreach (is_array($d['hinweise'] ?? null) ? $d['hinweise'] : [] as $p) if (is_string($p) && isset($apps[$p])) $hin[] = $p;
        $rechte = [];
        foreach (is_array($d['rechte'] ?? null) ? $d['rechte'] : [] as $p => $r) if (isset($apps[$p]) && is_array($r)) $rechte[$p] = array_values(array_filter($r, 'is_string'));
        $sitzung = is_array($d) && is_int($d['sitzung'] ?? null) ? max(0, min(31536000, $d['sitzung'])) : 0;
        $basis = array_values(array_filter(is_array($d['basis'] ?? null) ? $d['basis'] : [], static fn($r) => is_string($r) && preg_match('/^[a-z]{1,20}$/D', $r)));
        $zahl = static fn(string $k): int => is_array($d) && is_int($d[$k] ?? null) ? max(0, min(9999, $d[$k])) : 0;
        // Notfallruf der Basis (Knöpfe in der Seitenleiste jeder Seite); null = ausgeschaltet oder ältere Basis
        $nr = is_array($d) && is_array($d['notruf'] ?? null) ? $d['notruf'] : [];
        $notruf = preg_match('/^[0-9a-f]{32}$/D', (string)(is_string($nr['datei'] ?? null) ? $nr['datei'] : '')) && preg_match('/^[0-9a-f]{64}$/D', (string)(is_string($nr['csrf'] ?? null) ? $nr['csrf'] : ''))
            ? ['an' => ($nr['an'] ?? false) === true, 'datei' => $nr['datei'], 'csrf' => $nr['csrf'], 'raum' => is_string($nr['raum'] ?? null) ? mb_substr($nr['raum'], 0, 40) : ''] : null;
        return ['notruf' => $notruf, 'druckwahl' => is_array($d) && ($d['druckwahl'] ?? false) === true, 'kimsuche' => is_array($d) && ($d['kimsuche'] ?? false) === true, 'recall' => $zahl('recall'), 'hausbesuche' => $zahl('hausbesuche'), 'basis' => $basis, 'apps' => $apps, 'ids' => $ids, 'rechte' => $rechte, 'todo' => $todo, 'hinweise' => $hin, 'sitzung' => $sitzung, 'karte' => is_array($d) && ($d['karte'] ?? false) === true, 'ton' => is_array($d) && ($d['ton'] ?? false) === true, 'zaehler' => $z, 'offen' => $offen, 'admin' => is_array($d) && ($d['admin'] ?? false) === true, 'name' => is_array($d) && is_string($d['name'] ?? null) ? mb_substr($d['name'], 0, 100) : '', 'farbe' => is_array($d) && is_int($d['farbe'] ?? null) && $d['farbe'] >= 1 && $d['farbe'] <= 20 ? $d['farbe'] : 0,
            'login' => is_array($d) && is_string($d['login'] ?? null) ? $d['login'] : $this->benutzer()];
    }

    /**
     * Personen mit Zugang zu diesem Modul (nur mit `[web] personen = true` in module.toml, core_api 2), z. B. zum Vorlegen an eine Gruppe.
     * @return list<array{login:string, name:string, gruppen:list<string>, admin:bool, rechte:list<string>, farbe:int, fehlt:bool, vertretung:string}> leer, wenn die Basis nichts mitgeliefert hat
     */
    public function personen(): array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_PERSONEN'] ?? '')), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $p) {
            if (!is_array($p) || !is_string($p['l'] ?? null) || !preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D', $p['l'])) continue;
            $txt = static fn($v): array => array_values(array_filter(is_array($v) ? $v : [], fn($x) => is_string($x) && $x !== '' && mb_strlen($x) <= 60));
            $z = ['login' => $p['l'], 'name' => mb_substr(is_string($p['n'] ?? null) && $p['n'] !== '' ? $p['n'] : $p['l'], 0, 100),
                'gruppen' => $txt($p['g'] ?? []), 'admin' => ($p['a'] ?? false) === true, 'rechte' => $txt($p['r'] ?? []),
                'farbe' => is_int($p['f'] ?? null) && $p['f'] >= 1 && $p['f'] <= 20 ? $p['f'] : 0,
                // heute den ganzen Tag nicht da (aus dem Modul Personal; nie der Grund): Aufgaben dieser Person kann jemand übernehmen
                'fehlt' => ($p['x'] ?? false) === true,
                // ärztliche Vertretung (Einrichtung → Benutzer und Gruppen → Vertretung), Anmeldename oder ''; nur für Dokumente und Telefon. Das Recht prüft das Modul.
                'vertretung' => is_string($p['v'] ?? null) && $p['v'] !== $p['l'] && preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D', $p['v']) ? $p['v'] : ''];
            // Nur mit `personen = "kontakt"`: bestätigte E-Mail-Adresse und Handynummer des Kontos ('' = nicht hinterlegt).
            if (array_key_exists('e', $p) || array_key_exists('m', $p)) {
                $z['email'] = is_string($p['e'] ?? null) && strlen($p['e']) <= 254 && filter_var($p['e'], FILTER_VALIDATE_EMAIL) ? $p['e'] : '';
                $z['handy'] = is_string($p['m'] ?? null) && preg_match('/^\+?[0-9][0-9 \/()-]{4,28}$/D', $p['m']) ? $p['m'] : '';
            }
            $out[] = $z;
        }
        return $out;
    }

    /**
     * Seite im Rahmen von Praxisherz (Seitenleiste, Kopf, Praxisname) mit dem Inhalt des Moduls. $extra: 'kopf' (Stylesheets/Skripte des Moduls),
     * 'roh' (Inhalt unverändert statt Überschrift und Karten). Ohne die Basis-Klasse gibt es nur den Inhalt zurück.
     */
    public function rahmen(string $titel, string $inhalt, array $extra = []): string {
        $file = dirname(__DIR__) . '/View.php';
        if (!is_file($file)) return $inhalt;
        require_once dirname(__DIR__) . '/Symbole.php';   // die Symbole des Rahmens (View::icon) stehen in der gemeinsamen Tabelle
        require_once dirname(__DIR__) . '/Ziele.php';
        require_once dirname(__DIR__) . '/Hilfe.php';     // Suche der Seitenleiste nennt die Hilfeseiten
        require_once $file;
        $m = $this->menue();
        $nav = ['apps' => $m['apps'], 'appmeta' => array_map(fn($id) => ['id' => $id, 'todo' => false], $m['ids']), 'settings' => [], 'login' => $m['login'], 'name' => $m['name'] !== '' ? $m['name'] : $this->name(), 'farbe' => $m['farbe'], 'admin' => $m['admin'],
            'csrf' => '', 'sitzung' => $m['sitzung'], 'karte' => $m['karte'], 'ton' => $m['ton'], 'updates' => $m['zaehler']['updates'], 'module' => $m['zaehler']['module'], 'sicherung' => $m['zaehler']['sicherung'], 'einrichtung' => $m['zaehler']['einrichtung'],
            'offenLogo' => $m['admin'] && $m['zaehler']['einrichtung'] > 0, 'offen' => $m['offen'], 'basis' => $m['basis'], 'recall' => $m['recall'], 'hausbesuche' => $m['hausbesuche'],
            'notruf' => $m['notruf'], 'druckwahl' => $m['druckwahl'], 'kimsuche' => $m['kimsuche'], 'pfad' => (string)parse_url((string)($this->server['REQUEST_URI'] ?? '/'), PHP_URL_PATH)];
        foreach ($nav['appmeta'] as $href => $meta) $nav['appmeta'][$href] = ['todo' => count(array_keys($m['todo'], $href, true)), 'hinweise' => in_array($href, $m['hinweise'], true), 'rechte' => $m['rechte'][$href] ?? null] + $meta;
        return \Praxisherz\Core\View::page($titel, $inhalt, $nav, $this->praxis()['name'], null, $extra);
    }

    /** Praxisdaten der Basis (Einrichtung → Praxisdaten): name, street, city, contact; leer, wenn keine mitgeliefert wurden. */
    public function praxis(): array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_PRAXIS'] ?? '')), true);
        $out = [];
        foreach (['name', 'street', 'city', 'contact'] as $k) $out[$k] = is_array($d) && is_string($d[$k] ?? null) ? $d[$k] : '';
        return $out;
    }

    /**
     * Arbeitsplatz (PC mit Praxisherz-Agent), an dem der Browser gerade sitzt: ['id', 'name', 'online'] oder null, wenn die Basis ihn nicht
     * kennt. „Akte öffnen“ in T2med: die Seite schickt per fetch POST /arbeitsplatz/akte {modul, csrf, patientennummer} an die Basis
     * (csrf = die CSRF-Marke dieses Moduls); die Basis baut den GDT-Aufruf und gibt ihn an den Agent dieses PCs.
     */
    public function arbeitsplatz(): ?array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_ARBEITSPLATZ'] ?? '')), true);
        if (!is_array($d) || !is_string($d['id'] ?? null) || !is_string($d['name'] ?? null)) return null;
        // core_api 14: Bereich (Kennung aus bereiche()) und Telefon (Nebenstelle), die unter Einrichtung → Arbeitsplätze diesem PC zugeordnet sind
        return ['id' => $d['id'], 'name' => $d['name'], 'online' => ($d['online'] ?? false) === true,
            // Browser und Agent dieses PCs haben dieselbe Adresse; sonst ist der PC nur gewählt („Mein Arbeitsplatz“). Für alles, was nur am PC selbst gehen darf
            'erkannt' => ($d['erkannt'] ?? false) === true,
            'bereich' => is_int($d['bereich'] ?? null) && $d['bereich'] > 0 ? $d['bereich'] : 0,
            'telefon' => is_string($d['telefon'] ?? null) && preg_match('/^[0-9]{2,8}$/D', $d['telefon']) ? $d['telefon'] : '',
            // Gerät dieses PCs für „Daten prüfen“: tablet:<Kennung> | pad:<Kennung> | '' = keines festgelegt
            'pruefgeraet' => is_string($d['pruefgeraet'] ?? null) && preg_match('/^(tablet|pad):[A-Za-z0-9_-]{1,40}$/D', $d['pruefgeraet']) ? $d['pruefgeraet'] : ''];
    }

    /**
     * Bereiche der Praxis (Empfang, Labor …; Einrichtung → Arbeitsplätze, Reiter „Bereiche“; core_api 14): ['liste' => [['id', 'name', 'farbe' 0–20]],
     * 'uebernommen' => true, sobald die Basis die bisherigen Arbeitsplätze des Moduls Aufgaben übernommen hat]. null = die Praxis hat noch keine
     * Liste oder die Basis ist älter – dann gilt, was das Modul selbst führt.
     */
    public function bereiche(): ?array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_ARBEITSPLATZ'] ?? '')), true);
        if (!is_array($d) || !is_array($d['bereiche'] ?? null)) return null;
        $liste = [];
        foreach (array_slice($d['bereiche'], 0, 50) as $b) {
            if (!is_array($b) || !is_int($b['id'] ?? null) || $b['id'] < 1 || !is_string($b['name'] ?? null) || trim($b['name']) === '') continue;
            $f = is_int($b['farbe'] ?? null) ? $b['farbe'] : 0;
            $liste[] = ['id' => $b['id'], 'name' => mb_substr(trim($b['name']), 0, 40), 'farbe' => $f >= 0 && $f <= 20 ? $f : 0];
        }
        return ['liste' => $liste, 'uebernommen' => ($d['bereiche_uebernommen'] ?? false) === true];
    }

    /** Kopfzeile Arbeitsplatz als Liste, [] wenn nicht lesbar. */
    private function platzKopf(): array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_ARBEITSPLATZ'] ?? '')), true);
        return is_array($d) ? $d : [];
    }

    /**
     * Zuständigkeiten der Praxis (Einrichtung → Benutzer und Gruppen → Zuständigkeiten; seit Basis beta.502): ['liste' => [['id', 'name', 'gruppe' ('' = keine),
     * 'personen' (Anmeldenamen), 'vertretung' (Anmeldename oder '')]], 'uebernommen' (gelten schon statt der Funktionen des Moduls Aufgaben)];
     * null = noch keine angelegt. Ein älteres Praxisherz kennt die Methode nicht: vorher method_exists prüfen.
     */
    public function zustaendigkeiten(): ?array {
        $d = $this->platzKopf();
        if (!is_array($d['zustaendigkeiten'] ?? null)) return null;
        $liste = [];
        foreach (array_slice($d['zustaendigkeiten'], 0, 50) as $z) {
            if (!is_array($z) || !is_int($z['id'] ?? null) || $z['id'] < 1 || !is_string($z['name'] ?? null) || trim($z['name']) === '') continue;
            $liste[] = ['id' => $z['id'], 'name' => mb_substr(trim($z['name']), 0, 40), 'gruppe' => is_string($z['gruppe'] ?? null) ? $z['gruppe'] : '',
                'personen' => array_values(array_filter((array)($z['personen'] ?? []), 'is_string')), 'vertretung' => is_string($z['vertretung'] ?? null) ? $z['vertretung'] : ''];
        }
        return ['liste' => $liste, 'uebernommen' => ($d['zustaendig_uebernommen'] ?? false) === true];
    }

    /** Wofür eine Person zuständig ist (einzeln oder über eine ihrer Gruppen), als Namen. @param list<string> $gruppen @return list<string> */
    public function zustaendigFuer(string $login, array $gruppen = []): array {
        $out = [];
        foreach ($this->zustaendigkeiten()['liste'] ?? [] as $z) if ($login !== '' && (in_array($login, $z['personen'], true) || ($z['gruppe'] !== '' && in_array($z['gruppe'], $gruppen, true)))) $out[] = $z['name'];
        return $out;
    }

    /** Kennungen der Listen, deren Zahl die angemeldete Person schon über ihre Zuständigkeit sieht (Karte auf der Startseite): dafür keinen eigenen Hinweis melden. @return list<string> */
    public function zustaendigZeigt(): array { return array_values(array_filter((array)($this->platzKopf()['zustaendig_zeigt'] ?? []), 'is_string')); }

    /**
     * Mitarbeiterkarte, die gerade geprüft auf dem Kartenleser am PC dieses Browsers liegt: ['login', 'seit' (Unix-Zeit des Auflegens), 'platz'];
     * null ohne Karte, ohne Kartenanmeldung oder bei einer älteren Basis. Die Basis hat die Karte geprüft; das Modul entscheidet, was es damit tut.
     */
    public function karte(): ?array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_KARTE'] ?? '')), true);
        return is_array($d) && is_string($d['login'] ?? null) && $d['login'] !== '' && is_int($d['seit'] ?? null) && is_string($d['platz'] ?? null)
            ? ['login' => $d['login'], 'seit' => $d['seit'], 'platz' => $d['platz']] : null;
    }

    /**
     * Am Sichtschutz eines PCs vorgemerkte Stempel („Ausstempeln“, „Pause beginnen“; nur für das Modul Personal): Liste aus
     * ['id', 'login', 'art' (geht|pause), 'zeit' (Unix-Zeit des Klicks)], älteste zuerst. Die Basis liefert sie einige Tage lang
     * bei jeder Anfrage mit; das Modul merkt sich die Kennungen, die es verarbeitet hat.
     */
    public function kartenStempel(): array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_KARTE'] ?? '')), true);
        $out = [];
        foreach (is_array($d) && is_array($d['wuensche'] ?? null) ? $d['wuensche'] : [] as $w) {
            if (is_array($w) && is_string($w['id'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $w['id']) && is_string($w['login'] ?? null) && $w['login'] !== ''
                && in_array($w['art'] ?? '', ['geht', 'pause'], true) && is_int($w['zeit'] ?? null)) $out[] = ['id' => $w['id'], 'login' => $w['login'], 'art' => $w['art'], 'zeit' => $w['zeit']];
        }
        return $out;
    }

    /**
     * Internetadressen der Praxis (Einrichtung → Praxisdaten → Internet): homepage, impressum, datenschutz, termin; '' = nicht eingetragen.
     * Nur bei Anfragen im Browser vorhanden: Hintergrunddienste merken sich den Stand aus dem letzten Seitenaufruf.
     */
    public function internet(): array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_PRAXIS'] ?? '')), true);
        $out = [];
        foreach (['homepage', 'impressum', 'datenschutz', 'termin'] as $k) $out[$k] = is_array($d) && is_string($d['internet'][$k] ?? null) ? $d['internet'][$k] : '';
        return $out;
    }

    /** Kontodaten und Steuerangaben der Basis (Einrichtung → Praxisdaten): holder, iban, bic, bank_name, tax_id, small_business. */
    public function stammdaten(): array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_PRAXIS'] ?? '')), true);
        $out = [];
        foreach (['holder', 'iban', 'bic', 'bank_name', 'tax_id'] as $k) $out[$k] = is_array($d) && is_string($d[$k] ?? null) ? $d[$k] : '';
        $out['small_business'] = is_array($d) && ($d['small_business'] ?? false) === true;
        return $out;
    }

    /** Angaben der Basis zu den Druckern dieser Anfrage (Kopf X-Praxisherz-Drucker); leer ohne Anfrage. */
    private function druckerKopf(): array {
        $d = json_decode(rawurldecode((string)($this->server['PRAXISHERZ_DRUCKER'] ?? '')), true);
        return is_array($d) ? $d : [];
    }

    private static function druckerGueltig(mixed $n): string { return is_string($n) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,39}$/D', $n) ? $n : ''; }

    /**
     * Drucker für diese Anfrage: buero = Praxisdrucker (A4), bon = Bondrucker, etikett = Etikettendrucker; leer = nicht zugeordnet.
     * Seit core_api 20 schon der Drucker des PCs, an dem der Browser sitzt (Einrichtung → Arbeitsplätze), sonst der für alle (Einrichtung → Drucker).
     */
    public function druckerRollen(): array {
        $d = $this->druckerKopf();
        $out = [];
        foreach (['buero', 'bon', 'etikett'] as $k) $out[$k] = self::druckerGueltig($d[$k] ?? null);
        return $out;
    }

    /** Drucker für alle PCs, ohne die Abweichung dieses PCs (core_api 20). Zum Merken für später, wenn das Modul keinen PC kennt. */
    public function druckerFuerAlle(): array {
        $d = $this->druckerKopf() ?: ($this->druckerStand() ?? []);
        $d = is_array($d['alle'] ?? null) ? $d['alle'] : $d;
        $out = [];
        foreach (['buero', 'bon', 'etikett'] as $k) $out[$k] = self::druckerGueltig($d[$k] ?? null);
        return $out;
    }

    /**
     * Drucker je PC für alles, was ohne Anfrage dieses PCs druckt (core_api 20): `drucker.json` der Basis im Ordner der Verbindung „arbeitsplatz“.
     * null = keine Datei (kleine Praxis, nichts zu unterscheiden, oder ohne die Verbindung). Format in docs/MODUL-SCHNITTSTELLE.md.
     */
    public function druckerStand(): ?array {
        $o = $this->verbindung('arbeitsplatz')['ordner'] ?? null;
        if (!is_string($o) || $o === '') return null;
        $datei = $o . '/drucker.json';
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 262144) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 ? $d : null;
    }

    /**
     * Drucker einer Rolle für einen bestimmten PC (core_api 20), z. B. für einen Vorgang, der dort begonnen hat und jetzt im Hintergrund druckt.
     * '' oder ein unbekannter PC (entfernt, Handy, Tablet) = Drucker für alle. Ergebnis '' = nichts bekannt (ohne Anfrage und ohne `drucker.json`)
     * oder nicht zugeordnet. Ein Drucker, den es nicht mehr gibt, kommt mit Namen zurück: drucken() meldet ihn dann, statt still woanders zu drucken.
     */
    public function druckerFuer(string $rolle, string $pc = ''): string {
        if ($pc !== '' && $this->druckerKopf() && ($this->arbeitsplatz()['id'] ?? '') === $pc) return $this->druckerRollen()[$rolle] ?? '';
        $w = $pc !== '' ? ($this->druckerStand()['pcs'][$pc] ?? null) : null;
        if (is_array($w)) {
            $heute = is_array($w['heute'] ?? null) && ($w['heute']['tag'] ?? '') === (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d') ? $w['heute'] : [];
            $d = self::druckerGueltig($heute[$rolle] ?? null) ?: self::druckerGueltig($w[$rolle] ?? null);
            if ($d !== '') return $d;
        }
        return $this->druckerFuerAlle()[$rolle] ?? '';
    }

    /** Zusatz für Knöpfe und Titel, z. B. ' auf „Bon-2“' (core_api 20); '' solange es für diese Rolle nur einen Drucker gibt. */
    public function amDrucker(string $rolle): string {
        $d = $this->druckerKopf();
        $q = $this->druckerRollen()[$rolle] ?? '';
        return $q !== '' && in_array($rolle, is_array($d['mehrere'] ?? null) ? $d['mehrere'] : [], true) ? ' auf „' . $q . '“' : '';
    }

    /** Formate eines Druckers aus Kopf oder Datei. */
    private function druckerFormat(string $drucker, string $rolle): array {
        $d = $this->druckerKopf();
        if ($drucker === '' || $drucker === ($this->druckerRollen()[$rolle] ?? '')) return $d ?: ($this->druckerStand()['alle'] ?? []);
        return $this->druckerStand()['drucker'][$drucker] ?? (is_array($d['alle'] ?? null) ? $d['alle'] : $d);
    }

    /** Papierbreite in Millimetern (58 oder 80; Einrichtung → Drucker → Zuordnung): des Bondruckers dieser Anfrage oder (core_api 20) eines bestimmten Druckers. */
    public function bonBreite(string $drucker = ''): int { return ($this->druckerFormat($drucker, 'bon')['bonbreite'] ?? null) === 80 ? 80 : 58; }

    /** Etikettengrößen, die die Basis kennt (Einrichtung → Drucker → „Wofür welcher Drucker?“), Breite × Höhe in mm. */
    public const ETIKETTEN = ['50x25' => [50, 25], '38x25' => [38, 25], '57x32' => [57, 32], '62x29' => [62, 29], '76x51' => [76, 51], '100x50' => [100, 50], '102x76' => [102, 76], '102x152' => [102, 152]];

    /** Etikettengröße und Auflösung des Etikettendruckers dieser Anfrage (oder, core_api 20, eines bestimmten): ['breite' => mm, 'hoehe' => mm, 'dpi' => 203|300, 'name' => '50x25']. */
    public function etikett(string $drucker = ''): array {
        $e = $this->druckerFormat($drucker, 'etikett')['etikettformat'] ?? null;
        $e = is_array($e) ? $e : [];
        $name = is_string($e['groesse'] ?? null) && isset(self::ETIKETTEN[$e['groesse']]) ? $e['groesse'] : '50x25';
        return ['breite' => self::ETIKETTEN[$name][0], 'hoehe' => self::ETIKETTEN[$name][1], 'dpi' => ($e['dpi'] ?? null) === 300 ? 300 : 203, 'name' => $name];
    }

    /**
     * Etiketten auf den zugeordneten Etikettendrucker (Zebra, ZPL) drucken, passend zur eingestellten Größe. Je Etikett:
     * ['titel' => fett, 'zeilen' => [klein, …], 'qr' => Adresse für den QR-Code (links) oder '']. Liefert die Auftragsnummer.
     */
    public function etikettenDrucken(array $etiketten, string $auftrag = 'Etiketten'): string {
        $queue = $this->druckerRollen()['etikett'];
        if ($queue === '') throw new RuntimeException('Kein Etikettendrucker zugeordnet (Einrichtung → Drucker → Etikettendrucker).');
        if (!$etiketten) throw new InvalidArgumentException('Keine Etiketten ausgewählt.');
        if (count($etiketten) > 500) throw new InvalidArgumentException('Höchstens 500 Etiketten auf einmal.');
        return $this->drucken($queue, PraxisherzEtikett::zpl($etiketten, $this->etikett()), $auftrag, ['raw']);
    }

    public function csrf(): string { return (string)($this->server['PRAXISHERZ_CSRF'] ?? ''); }

    /** CSRF-Marke einer schreibenden Anfrage prüfen (Formularfeld „csrf“ oder Kopfzeile X-Praxisherz-Csrf des Browsers). */
    public function csrfGueltig(?string $gesendet): bool { return $this->csrf() !== '' && is_string($gesendet) && hash_equals($this->csrf(), $gesendet); }

    /** Heikle Aktion: Bestätigung (Passwort+OTP oder Passkey) höchstens 24 Stunden alt? Sonst auf /bestaetigen schicken. */
    public function frischBestaetigt(int $sekunden = 86400): bool { return (int)($this->server['PRAXISHERZ_BESTAETIGT'] ?? 0) > time() - $sekunden; }
    public function bestaetigenAdresse(string $zurueck): string { return '/bestaetigen?weiter=' . rawurlencode($zurueck); }

    public function verweigern(): never {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit("Dafür fehlt das Recht. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.\n");
    }

    /** Zentrale Verbindungen, die das Modul in [[connections]] angemeldet hat (t2med, mail, ablage), sonst null. */
    public function verbindung(string $art): ?array {
        $data = json_decode((string)@file_get_contents($this->verbindungen . '/' . $this->id . '.json'), true);
        return is_array($data[$art] ?? null) ? $data[$art] : null;
    }

    /** Für Tests: Stand des Firewall-Dienstes der Basis. */
    public static string $firewallStand = '/var/lib/praxisherz/firewall/status.json';

    /**
     * Lässt die Firewall des Servers diesen Port durch (core_api 29)? Nur für Module mit [[firewall]] in module.toml.
     * 'offen', 'zu', 'netz' = offen, aber $ip liegt in keinem freigegebenen Netz, 'aus' = Firewall nicht eingeschaltet, '' = unbekannt. Unbekannt nie als offen zeigen.
     */
    public static function firewallPort(int $port, string $ip = '', string $proto = 'tcp'): string {
        $s = @json_decode((string)@file_get_contents(self::$firewallStand), true);
        if (!is_array($s) || !is_string($s['state'] ?? null)) return '';
        if (in_array($s['state'], ['off', 'reverted', 'failed'], true)) return 'aus';
        if (!in_array($s['state'], ['active', 'pending'], true) || !is_array($s['modul_ports'] ?? null)) return '';
        $art = null;
        foreach ($s['modul_ports'] as $p) if (is_string($p) && preg_match('/^(tcp|udp):(\d+)-(\d+):(nets|any)$/D', $p, $m) && $m[1] === $proto && $port >= (int)$m[2] && $port <= (int)$m[3]) $art = $art === 'any' ? 'any' : $m[4];
        foreach (is_array($s['custom'] ?? null) ? $s['custom'] : [] as $p) if (is_string($p) && preg_match('/^(tcp|udp) (\d+)(?:-(\d+))?$/D', $p, $m) && $m[1] === $proto && $port >= (int)$m[2] && $port <= (int)($m[3] ?? $m[2])) $art ??= 'nets';
        if ($art === null) return ($s['strict'] ?? true) === false ? 'offen' : 'zu';
        if ($art === 'any' || $ip === '' || ($b = @inet_pton($ip)) === false) return 'offen';
        foreach (is_array($s['networks'] ?? null) ? $s['networks'] : [] as $netz) {
            [$n, $lang] = is_string($netz) ? explode('/', $netz, 2) + [1 => ''] : ['', ''];
            $n = @inet_pton($n);
            if ($n === false || strlen($n) !== strlen($b) || !ctype_digit($lang) || (int)$lang > 8 * strlen($b)) continue;
            $ganz = intdiv((int)$lang, 8); $rest = (int)$lang % 8;
            if (substr($n, 0, $ganz) === substr($b, 0, $ganz) && ($rest === 0 || (ord($n[$ganz]) ^ ord($b[$ganz])) >> (8 - $rest) === 0)) return 'offen';
        }
        return 'netz';
    }

    /**
     * Löschfristen dieses Moduls (core_api 28): $k->fristen()->grenze('termine') liefert den Zeitpunkt, vor dem gelöscht wird, oder null = nichts löschen.
     * Jeder Aufruf liest neu (Dauerdienste bekommen Änderungen so von selbst mit); in Schleifen das Ergebnis merken. $beschreibung: Pfad der fristen.json, nur für Tests.
     */
    public function fristen(?string $beschreibung = null): PraxisherzFristen {
        return PraxisherzFristen::fuerModul($this->id, $this->verbindungen . '/' . $this->id . '.json', $beschreibung);
    }

    /**
     * Zugang zu T2med ohne Aufruf aus der Akte (OAuth Device Flow, vorbereitet; Basis ab 0.22.0-beta.204). Nur für Module, die in
     * [[connections]] „t2med_geraet“ anmelden und die Praxis unter Einrichtung → T2med angemeldet hat. Liefert
     * ['token' => Bearer-Token, 'bis' => Ablauf, 'base_url' => FHIR-Adresse, 'lanr' => LANR, 'bsnr' => BSNR] oder null (nicht angemeldet, abgelaufen).
     * Den Kontext für einen Patienten legt PraxisherzFhir::kontextOhneAkte() an.
     * Mit dem Token legt das Modul per PraxisherzT2med::kontextRessource() selbst einen Kontext an (POST /Encounter, ab T2med 26.10).
     */
    public function t2medZugang(int $puffer = 30): ?array {
        $v = $this->verbindung('t2med_geraet');
        $datei = is_string($v['datei'] ?? null) ? $v['datei'] : '';
        if ($datei === '' || !str_ends_with($datei, '/' . $this->id . '.json')) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d) || !is_string($d['token'] ?? null) || $d['token'] === '' || (int)($d['bis'] ?? 0) <= time() + $puffer) return null;
        $nr = static fn($x) => is_string($x) && preg_match('/^\d{9}$/D', $x) ? $x : '';
        return ['token' => $d['token'], 'bis' => (int)$d['bis'], 'base_url' => (string)($d['base_url'] ?? ''), 'lanr' => $nr($v['lanr'] ?? ''), 'bsnr' => $nr($v['bsnr'] ?? '')];
    }

    /**
     * Darf dieses Modul ohne Aufruf aus der Akte schreiben (Device Flow)? Geschaltet wird das nur in der Basis (Einrichtung → T2med → Zugang je
     * Modul, mit Datum der Freigabe durch T2med); ist es an, bekommt das Modul die Verbindung „t2med_geraet“. Eigene Schalter in den Modulen gibt
     * es nicht (Entscheidung des Nutzers 21.12.2026). Den Zugang selbst liefert t2medZugang() – null, solange die Anmeldung bei T2med fehlt.
     */
    public function ohneAufruf(): bool { return $this->verbindung('t2med_geraet') !== null && ($this->verbindung('t2med_zugang')['ohne'] ?? true) === true; }

    /** Eingeschaltet und bei T2med angemeldet: Nur dann „Ablage möglich“ ankündigen (sonst fehlt die Anmeldung oder sie ist abgelaufen). */
    public function ohneAufrufBereit(): bool { return $this->ohneAufruf() && $this->t2medZugang() !== null; }

    /** Marke mit dem Stand des Device Flows: aus | an | an, Anmeldung fehlt. */
    public function ohneAufrufMarke(): string {
        if (!$this->ohneAufruf()) return '<span class="tag">aus</span>';
        return $this->ohneAufrufBereit() ? '<span class="tag ok">an</span>' : '<span class="tag warn">an, Anmeldung bei T2med fehlt</span>';
    }

    /** Zeile für die Einstellungen eines Moduls: Stand des Device Flows und direkter Link zu seiner Zeile in der Basis. $wozu = ein Satz, was dann geht. */
    public function ohneAufrufZeile(string $wozu): string {
        $fehlt = $this->ohneAufruf() && !$this->ohneAufrufBereit();
        return $this->akteQuellen() . '<p class="hilfe-zeile" id="ohne-aufruf"><span>Ohne Aufruf aus der Akte (per FHIR): ' . $this->ohneAufrufMarke() . ' ' . ($fehlt ? $this->ziel('t2med-geraet') . ' · ' : '') . $this->ziel('t2med-zugang', $this->id) . '</span>' . self::hilfe($wozu . ' Geschaltet wird das für alle Module an einer Stelle der Basis, nur mit dem Datum der Freigabe durch T2med. Der Patient muss mit Geburtsdatum und Patientennummer bzw. T2med-ID genau passen.') . '</p>';
    }

    // ---- Texte und Signatur der Praxis (Praxis → Texte und Signatur; Verbindung „texte“, core_api 18) -------------------

    /** Texte::… der Basis (Vorgaben und Einsetzen, ohne Datenbank). */
    private static function texteLaden(): void { require_once dirname(__DIR__) . '/Texte.php'; }

    /**
     * Texte zum Anklicken für einen Weg (sms|mail|fax) an einem Ort (Modul-ID oder „karte“), in der Reihenfolge der Praxis; ohne Verbindung die mitgelieferten.
     * Der Text enthält noch Platzhalter: textEinsetzen(). @return list<array{id:string,titel:string,text:string,art:string,wege:list<string>,orte:list<string>}>
     */
    public function texte(string $weg, ?string $ort = null): array {
        self::texteLaden();
        $v = $this->verbindung('texte');
        $liste = is_array($v['liste'] ?? null) ? \Praxisherz\Core\Texte::bereinigt($v['liste']) : \Praxisherz\Core\Texte::vorgabe();
        return array_values(array_filter($liste, fn(array $t): bool => in_array($weg, $t['wege'], true) && in_array($ort ?? $this->id, $t['orte'], true)));
    }

    /** Hat die Basis die Texte dieses Moduls übernommen? Bis dahin gilt die alte Ablage des Moduls weiter (Schlüssel „texte“ der Auskunft). */
    public function texteUebernommen(): bool { return in_array($this->id, (array)($this->verbindung('texte')['uebernommen'] ?? []), true); }

    /**
     * Was Nachrichten an Patienten nennen dürfen (Praxis → Texte und Signatur, Vorgabe nichts): name | termin (Terminart oder Grund des Termins) | erinnerung (Organ).
     * Gilt nur für hinterlegte Nummern und Adressen (PraxisherzPatienten::seine); an alle anderen geht neutralerText(),
     * bei einem eben vereinbarten Termin höchstens Praxis, Tag und Uhrzeit (Kalender).
     */
    public function darfNennen(string $was): bool { return in_array($was, (array)($this->verbindung('texte')['nennen'] ?? []), true); }

    /** Der eine Text für Nummern und Adressen, die nicht beim Patienten hinterlegt sind: gleich für alle, ohne Anrede, Namen und Anliegen. */
    public function neutralerText(): string { self::texteLaden(); return $this->textEinsetzen(\Praxisherz\Core\Texte::NEUTRAL, $this->praxisKurz()[0] === '' ? ['praxis' => 'Praxis'] : []); }

    /**
     * Platzhalter einsetzen; Name und Telefon der Praxis und das Datum kommen dazu. Angaben zum Patienten gibt das Modul in $werte mit. $weg = sms|mail|fax:
     * bei SMS und E-Mail bleiben Anrede und Namen neutral, solange die Praxis sie nicht erlaubt hat (Texte::werte).
     */
    public function textEinsetzen(string $text, array $werte = [], string $weg = ''): string {
        self::texteLaden();
        $werte = \Praxisherz\Core\Texte::werte($weg, $werte, (array)($this->verbindung('texte')['nennen'] ?? []));
        [$name, $telefon] = $this->praxisKurz();
        return \Praxisherz\Core\Texte::einsetzen($text, $werte + ['praxis' => $name, 'praxis_telefon' => $telefon, 'praxis_telefon_satz' => $telefon !== '' ? ' (' . $telefon . ')' : '', 'datum' => date('d.m.Y')]);
    }

    /**
     * Anrede für Nachrichten an Patienten (Platzhalter {{anrede}}): „Guten Tag Frau Nachname“ bzw. „Guten Tag Herr Nachname“, sonst neutral „Guten Tag Vorname Nachname“
     * (ohne Namen „Guten Tag“). $p = vorname, nachname, geburtsdatum (oder geburt), geschlecht, nummer – aus dem Aufruf von T2med oder dem sicher zugeordneten Eintrag im
     * Verzeichnis; mit Patientennummer ergänzt das Verzeichnis Fehlendes. Neutral bleibt es bei Minderjährigen (oft lesen die Eltern), ohne Geburtsdatum und mit
     * $sicher = false (Patient oder Empfänger nicht sicher). Nie an KI-Dienste geben.
     */
    public static function anrede(array $p, bool $sicher = true): string {
        $t = static fn(string $f): string => is_scalar($p[$f] ?? null) ? trim((string)$p[$f]) : '';
        $nach = $t('nachname');
        $neutral = trim('Guten Tag ' . trim($t('vorname') . ' ' . $nach));
        if (!$sicher || $nach === '') return $neutral;
        $geschlecht = $t('geschlecht'); $geburt = $t('geburtsdatum') ?: $t('geburt');
        if ($t('nummer') !== '' && ($geburt === '' || !in_array($geschlecht, ['male', 'female', 'other'], true)) && ($k = PraxisherzPatienten::verzeichnis())) {
            try { $e = $k::sicher(['nummer' => $t('nummer'), 'vorname' => $t('vorname'), 'nachname' => $nach, 'geburtsdatum' => $geburt]); } catch (PDOException) { $e = null; }
            if ($geburt === '') $geburt = (string)($e['geburt'] ?? '');
            if (!in_array($geschlecht, ['male', 'female', 'other'], true)) $geschlecht = (string)($e['geschlecht'] ?? '');
        }
        $wort = ['female' => 'Frau', 'male' => 'Herr'][$geschlecht] ?? '';
        $erwachsen = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geburt) && $geburt > '1900-01-01' && $geburt <= date('Y-m-d', strtotime('-18 years'));
        return $wort !== '' && $erwachsen ? "Guten Tag $wort $nach" : $neutral;
    }

    /** Hat der Patient selbst geschrieben? Nur wenn der Name des Absenders in allen Teilen (ohne Titel, Reihenfolge egal) passt – sonst schreibt vielleicht ein Angehöriger. */
    public static function selbst(string $absender, array $p): bool {
        PraxisherzPatienten::verzeichnis();
        $k = 'Praxisherz\\Core\\Verzeichnis';
        if (!class_exists($k, false)) return false;
        $teile = $k::namensTeile('', $absender);
        return count($teile) > 1 && $teile === $k::namensTeile((string)($p['vorname'] ?? ''), (string)($p['nachname'] ?? ''));
    }

    /**
     * Fester Begleittext (Texte::FEST: rechnung_mail, dokument_mail, fragebogen_sms, befund_termin …) mit eingesetzten Werten. Wird er dabei länger, als der Weg
     * erlaubt (SMS 320 Zeichen), gilt die mitgelieferte Fassung – verschicken geht vor. @return array{betreff:string,text:string}
     */
    public function festerText(string $id, array $werte = []): array {
        self::texteLaden();
        $vorgabe = \Praxisherz\Core\Texte::FEST[$id];
        $t = $this->verbindung('texte')['fest'][$id] ?? null;
        if (!is_array($t) || !is_string($t['text'] ?? null) || $t['text'] === '') $t = $vorgabe;
        elseif ($vorgabe['weg'] === 'sms' && mb_strlen($this->textEinsetzen($t['text'], $werte)) > \Praxisherz\Core\Texte::ZEICHEN['sms']) $t = $vorgabe;
        return ['betreff' => $this->textEinsetzen((string)($t['betreff'] ?? ''), $werte), 'text' => $this->textEinsetzen($t['text'], $werte)];
    }

    /** Signatur unter E-Mails an Patienten; ohne eigene „Mit freundlichen Grüßen“ und der Name der Praxis. */
    public function signatur(): string {
        self::texteLaden();
        $s = $this->verbindung('texte')['signatur'] ?? '';
        return is_string($s) && trim($s) !== '' ? trim($s) : \Praxisherz\Core\Texte::signaturVorgabe($this->praxisKurz()[0]);
    }

    /** Name und Telefon der Praxis, auch im Hintergrund (dort aus der Verbindung „texte“). @return array{0:string,1:string} */
    private function praxisKurz(): array {
        self::texteLaden();
        $p = $this->praxis();
        $v = (array)($this->verbindung('texte')['praxis'] ?? []);
        $name = trim((string)($p['name'] ?? ''));
        $telefon = \Praxisherz\Core\Texte::telefonAus((string)($p['contact'] ?? ''));
        return [$name !== '' ? $name : trim((string)($v['name'] ?? '')), $telefon !== '' ? $telefon : (string)($v['telefon'] ?? '')];
    }

    /** Seite der Basis, über die der Aufruf „Patientenübersicht“ aus T2med geht (Web::patientOeffnen): erklärt, wenn der Zugang zum Telefon fehlt. */
    public const PATIENT_OEFFNEN = '/patient-oeffnen';

    /** Darf diese Person das Verzeichnis sehen (Recht der Basis „patienten“)? */
    public function darfPatienten(): bool { $m = $this->menue(); return (bool)$m['admin'] || in_array('patienten', (array)$m['basis'], true); }

    /** Darf diese Person Texte und Signatur ändern (Recht der Basis „texte“)? */
    public function darfTexte(): bool { $m = $this->menue(); return (bool)$m['admin'] || in_array('texte', (array)$m['basis'], true); }

    /** Adresse zum Ändern: ein Text (Kennung), „signatur“, „neu“ oder die Liste eines Wegs. */
    public static function texteAdresse(string $id = '', string $weg = ''): string {
        if ($id === 'signatur') return '/verwaltung/texte#signatur';
        $q = http_build_query(array_filter(['weg' => $weg, $id === 'neu' ? 'neu' : 'id' => $id === 'neu' ? '1' : $id]));
        return '/verwaltung/texte' . ($q !== '' ? '?' . $q : '');
    }

    /** Direkter Link zu einer Einstellung der Basis (Ziele::ALLE); wer dort kein Recht hat, liest „Bitte den Admin fragen“. */
    public function ziel(string $ziel, string $zusatz = '', ?string $text = null): string {
        $file = dirname(__DIR__) . '/Ziele.php';
        if (!is_file($file)) return '';
        require_once $file;
        $m = $this->menue();
        return \Praxisherz\Core\Ziele::link($ziel, (bool)$m['admin'], (array)$m['basis'], $zusatz, $text);
    }

    /** Eigenes Geheimnis verschlüsseln (z. B. Letterxpress- oder SumUp-Schlüssel). Schlüssel nur für dieses Modul lesbar. */
    public function verschluesseln(string $klartext, string $zweck): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . sodium_bin2base64($nonce . sodium_crypto_secretbox($klartext, $nonce, $this->key($zweck)), SODIUM_BASE64_VARIANT_ORIGINAL);
    }

    public function entschluesseln(string $wert, string $zweck): string {
        if (!str_starts_with($wert, 'v1:')) throw new RuntimeException('Unbekanntes Format.');
        $raw = sodium_base642bin(substr($wert, 3), SODIUM_BASE64_VARIANT_ORIGINAL);
        $plain = strlen($raw) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ? sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key($zweck)) : false;
        if ($plain === false) throw new RuntimeException('Geheimnis beschädigt oder gehört zu einem anderen Schlüssel.');
        return $plain;
    }

    /**
     * Nachrichten-Ausgang (Verbindung „nachrichten“): SMS bzw. E-Mail über die Zugänge der Basis verschicken lassen, ohne dass
     * das Modul sie kennt. Der Dienst ph-nachrichten arbeitet den Ausgang alle 20 Sekunden ab. Liefert die Auftragskennung für
     * nachricht(). Keine Patientendaten in den Text, die nicht unbedingt nötig sind (z. B. „Ihr Rezept liegt bereit“).
     * @return array{sms: bool, mail: bool} welche Arten die Basis eingerichtet hat (leer, wenn die Verbindung fehlt)
     */
    public function nachrichtenBereit(): array {
        $n = $this->verbindung('nachrichten');
        return ['sms' => (bool)($n['sms'] ?? false), 'mail' => (bool)($n['mail'] ?? false)];
    }

    /** Handynummer in der Form +491701234567 ('' = der Form nach keine Handynummer: deutsche Nummern nur mit Mobilvorwahl 015x/016x/017x). */
    public static function handy(string $roh): string {
        $n = preg_replace('/[\s\/().-]/', '', trim($roh)) ?? '';
        if (str_starts_with($n, '00')) $n = '+' . substr($n, 2);
        elseif (str_starts_with($n, '0')) $n = '+49' . substr($n, 1);
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/D', $n)) return '';
        return str_starts_with($n, '+49') && !preg_match('/^\+491[567][0-9]{7,10}$/D', $n) ? '' : $n;
    }

    /** Sekunden, die „Rückgängig“ nach dem Verschicken an Patienten dasteht (Praxis → Texte und Signatur, 0 = aus). Automatische Nachrichten warten nie. */
    public function rueckSekunden(): int {
        $s = $this->verbindung('texte')['rueck'] ?? 10;
        return is_int($s) ? max(0, min(30, $s)) : 10;
    }

    /** $warten für smsSenden()/mailSenden(): länger, als der Knopf dasteht, damit ein Klick im letzten Augenblick sicher ankommt. */
    public function rueckWarten(): int { return ($s = $this->rueckSekunden()) > 0 ? $s + 7 : 0; }

    /** Wie viele Sekunden der Knopf für eine zur Zeit $zeit abgelegte Nachricht noch dasteht (0 = nicht mehr zeigen). */
    public function rueckRest(int $zeit, ?int $jetzt = null): int {
        $s = $this->rueckSekunden();
        return $s > 0 && $zeit > 0 ? max(0, min($s, $zeit + $s + 1 - ($jetzt ?? time()))) : 0;
    }

    /** Leiste „wird gleich verschickt [Rückgängig (10)]“ oben auf der nächsten Seite; $felder enthält Aktion und CSRF-Marke des Moduls. '' bei $rest = 0. */
    public static function rueckLeiste(int $rest, string $ziel, array $felder, string $text = 'Wird gleich verschickt.'): string {
        if ($rest <= 0) return '';
        $h = static fn(mixed $s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $o = '<form method="post" action="' . $h($ziel) . '" class="rueck" data-nicht-merken data-rueck="' . $rest . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . $h($k) . '" value="' . $h($w) . '">';
        return $o . '<span role="status">' . $h($text) . '</span><button class="secondary mit-icon">' . self::symbol('zurueck') . 'Rückgängig</button></form>';
    }

    /**
     * $warten: erst nach so vielen Sekunden verschicken (0 = gleich); bis kurz davor nimmt nachrichtZurueck() die Nachricht zurück.
     * $frist: Ist die SMS nach so vielen Sekunden noch nicht hinaus (Höchstzahl erreicht, Versand gestört), geht sie nicht mehr hinaus und gilt als Fehler. 0 = ohne Frist
     */
    public function smsSenden(string $an, string $text, int $warten = 0, int $frist = 0): string {
        if (self::handy($an) !== $an) throw new InvalidArgumentException('Handynummer bitte im Format +491701234567.');
        if (trim($text) === '' || mb_strlen($text) > 320) throw new InvalidArgumentException('SMS-Text fehlt oder ist länger als 320 Zeichen.');
        return $this->nachrichtAblegen(['art' => 'sms', 'an' => $an, 'text' => $text] + self::ab($warten) + ($frist > 0 ? ['bis' => time() + $frist] : []));
    }

    /** Höchstgröße eines Anhangs (gleich MAX_ANHANG in core/lib/praxisherz/nachrichten.py). */
    public const ANHANG_MAX = 8 * 1024 * 1024;

    /**
     * E-Mail über den Nachrichten-Ausgang der Basis. $anhang (seit core_api 10): ['name' => 'Befund.zip', 'typ' => 'application/zip'|'application/pdf',
     * 'daten' => Inhalt] – eine Datei, höchstens ANHANG_MAX. Dokumente für Patienten nur verschlüsselt anhängen (ZIP oder PDF mit Passwort).
     * @param string|list<string> $an
     */
    /**
     * Absenderadressen der Basis für E-Mails dieses Moduls (ohne Zugangsdaten): [{id, absender, standard}]. id '' = die erste
     * E-Mail-Verbindung; „standard“ = die in der Basis für dieses Modul eingestellte Adresse (Einrichtung → Verbindungen → E-Mail).
     */
    public function mailKonten(): array {
        $n = $this->verbindung('nachrichten');
        $standard = is_string($n['standard'] ?? null) ? $n['standard'] : '';
        $aus = [];
        foreach ((array)($n['konten'] ?? []) as $k) {
            if (!is_array($k) || !is_string($k['id'] ?? null) || !is_string($k['absender'] ?? null)) continue;
            $aus[] = ['id' => $k['id'], 'absender' => $k['absender'], 'standard' => $k['id'] === $standard];
        }
        return $aus;
    }

    /** $von: Kennung einer Absenderadresse aus mailKonten() ('' = die für das Modul eingestellte Adresse). */
    public function mailSenden(string|array $an, string $betreff, string $text, ?array $anhang = null, string $von = '', array $kopf = [], int $warten = 0): string {
        $an = array_values(array_filter((array)$an, fn($a) => is_string($a) && filter_var($a, FILTER_VALIDATE_EMAIL)));
        if (!$an || count($an) > 5) throw new InvalidArgumentException('Ein bis fünf gültige E-Mail-Adressen.');
        if (trim($betreff) === '' || mb_strlen($betreff) > 150 || trim($text) === '' || mb_strlen($text) > 20000) throw new InvalidArgumentException('Betreff oder Text fehlt oder ist zu lang.');
        $auftrag = ['art' => 'mail', 'an' => $an, 'betreff' => $betreff, 'text' => $text] + self::ab($warten);
        if ($von !== '') {
            if (!in_array($von, array_column($this->mailKonten(), 'id'), true)) throw new InvalidArgumentException('Diese Absenderadresse gibt es nicht mehr. Bitte eine andere wählen oder sie wieder eintragen (Einrichtung → Verbindungen → E-Mail).');
            $auftrag['von'] = $von;
        }
        // $kopf: antwort_auf = Message-ID der Nachricht, auf die geantwortet wird (selber Gesprächsfaden); marke = 16 Hex-Zeichen des Moduls,
        // die in der Message-ID stehen – kommt die E-Mail als unzustellbar zurück, lässt sie sich damit zuordnen. Ungültiges wird weggelassen.
        if (is_string($kopf['antwort_auf'] ?? null) && preg_match('/^<[^<>\s]{3,190}>$/D', $kopf['antwort_auf'])) $auftrag['antwort_auf'] = $kopf['antwort_auf'];
        if (is_string($kopf['marke'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $kopf['marke'])) $auftrag['marke'] = $kopf['marke'];
        if ($anhang === null) return $this->nachrichtAblegen($auftrag);
        $typ = (string)($anhang['typ'] ?? '');
        $name = (string)($anhang['name'] ?? '');
        $daten = (string)($anhang['daten'] ?? '');
        $endung = ['application/pdf' => '.pdf', 'application/zip' => '.zip'][$typ] ?? throw new InvalidArgumentException('Anhang nur als PDF oder ZIP.');
        if (!preg_match('/^[A-Za-z0-9ÄÖÜäöüß][A-Za-z0-9ÄÖÜäöüß ._-]{0,79}$/uD', $name) || str_contains($name, '..') || !str_ends_with(strtolower($name), $endung)) throw new InvalidArgumentException('Dateiname des Anhangs ungültig.');
        if (!str_starts_with($daten, $typ === 'application/pdf' ? '%PDF-' : "PK\x03\x04")) throw new InvalidArgumentException('Anhang passt nicht zur angegebenen Art.');
        if (strlen($daten) > self::ANHANG_MAX) throw new InvalidArgumentException('Anhang zu groß (höchstens ' . intdiv(self::ANHANG_MAX, 1048576) . ' MB).');
        return $this->nachrichtAblegen($auftrag + ['anhang' => ['name' => $name, 'typ' => $typ]], $daten);
    }

    private static function ab(int $warten): array { return $warten > 0 ? ['ab' => time() + min($warten, 60)] : []; }

    /** Mit $warten abgelegte Nachricht zurücknehmen. false = zu spät, sie geht hinaus. */
    public function nachrichtZurueck(string $job, bool $gleich = false): bool {
        $n = $this->verbindung('nachrichten');
        if (!$n || !preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $job)) return false;
        $datei = $n['ausgang'] . "/$job.json";
        clearstatcache();
        $a = json_decode((string)@file_get_contents($datei), true);
        // Zwei Sekunden Abstand zum Dienst der Basis, der ab „ab“ verschickt: Was hier gelöscht wird, hat er sicher noch nicht begonnen.
        // $gleich = auch ohne Wartezeit: Dann kann sie in diesem Augenblick doch noch hinausgehen; das sagt kurz darauf nachricht().
        if (!is_array($a) || (!$gleich && (!is_int($a['ab'] ?? null) || time() > $a['ab'] - 2)) || !@unlink($datei)) return false;
        @unlink($n['ausgang'] . "/$job.anhang");
        return true;
    }

    private function nachrichtAblegen(array $auftrag, ?string $anhang = null): string {
        $n = $this->verbindung('nachrichten');
        if (!$n || !is_dir((string)($n['ausgang'] ?? ''))) throw new RuntimeException('Der Versand von SMS und E-Mail ist für dieses Modul noch nicht eingerichtet. Bitte zuerst SMS oder E-Mail einrichten (Einrichtung → Verbindungen); ist das geschehen, das Modul aktualisieren (Einrichtung → Module).');
        if (!($n[$auftrag['art']] ?? false)) throw new RuntimeException($auftrag['art'] === 'sms' ? 'SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).'
            : 'E-Mail ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).');
        $job = date('Ymd-His') . '-' . bin2hex(random_bytes(6));
        $dir = (string)$n['ausgang'];
        $json = (string)json_encode($auftrag, JSON_UNESCAPED_UNICODE);
        if ($anhang !== null) {
            // Anhang zuerst und vollständig, damit der Dienst ihn beim Auftrag findet
            if (file_put_contents("$dir/.$job.anhang.neu", $anhang) !== strlen($anhang)) { @unlink("$dir/.$job.anhang.neu"); throw new RuntimeException('Anhang konnte nicht abgelegt werden (Speicherplatz?).'); }
            chmod("$dir/.$job.anhang.neu", 0640);
            rename("$dir/.$job.anhang.neu", "$dir/$job.anhang");
        }
        if (file_put_contents("$dir/.$job.neu", $json) !== strlen($json)) { @unlink("$dir/$job.anhang"); throw new RuntimeException('Nachricht konnte nicht abgelegt werden.'); }
        chmod("$dir/.$job.neu", 0640);
        rename("$dir/.$job.neu", "$dir/$job.json");   // erst vollständig sichtbar machen
        return $job;
    }

    /** Stand eines Auftrags: ['stand' => 'wartet'|'gesendet'|'fehler'|'unbekannt', 'meldung' => …]. */
    public function nachricht(string $job): array {
        $n = $this->verbindung('nachrichten');
        if (!$n || !preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $job)) return ['stand' => 'unbekannt', 'meldung' => ''];
        $dir = (string)$n['ausgang'];
        clearstatcache();
        // Der Dienst arbeitet alle 20 Sekunden; liegt ein Auftrag länger, ist der Versand gescheitert und wird bis zu 30 Minuten wiederholt.
        if (is_file("$dir/$job.json")) return ['stand' => 'wartet', 'meldung' => (int)@filemtime("$dir/$job.json") < time() - 120
            ? 'Noch nicht verschickt – der Versand klappt gerade nicht und wird bis zu 30 Minuten wiederholt (Grund unter Einrichtung → Verbindungen).' : 'Wird verschickt …'];
        $e = json_decode((string)@file_get_contents("$dir/$job.ergebnis"), true);
        return is_array($e) && in_array($e['stand'] ?? '', ['gesendet', 'fehler'], true) ? ['stand' => $e['stand'], 'meldung' => (string)($e['meldung'] ?? '')]
            : ['stand' => 'unbekannt', 'meldung' => ''];
    }

    /**
     * Letzte Benachrichtigung eines Zwecks merken (z. B. „E-Mail bei Faxeingang“), damit das Modul anzeigen kann, ob sie
     * rausging: $datei liegt im Datenordner des Moduls; $job aus smsSenden/mailSenden oder $fehler, wenn schon das Ablegen
     * scheiterte (z. B. E-Mail nicht eingerichtet). Keine Empfänger, keine Inhalte.
     */
    public function nachrichtMerken(string $datei, string $job = '', string $fehler = ''): void {
        $d = ['job' => preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $job) ? $job : '', 'fehler' => mb_substr($fehler, 0, 300), 'zeit' => time()];
        $tmp = $datei . '.neu';
        if (@file_put_contents($tmp, (string)json_encode($d, JSON_UNESCAPED_UNICODE)) !== false) { @chmod($tmp, 0600); @rename($tmp, $datei); }
    }

    /** Stand der gemerkten Benachrichtigung: ['stand' => gesendet|wartet|fehler|unbekannt, 'meldung', 'zeit'] oder null (noch keine). */
    public function nachrichtGemerkt(string $datei): ?array {
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d)) return null;
        $zeit = (int)($d['zeit'] ?? 0);
        if ((string)($d['fehler'] ?? '') !== '') return ['stand' => 'fehler', 'meldung' => (string)$d['fehler'], 'zeit' => $zeit];
        return $this->nachricht((string)($d['job'] ?? '')) + ['zeit' => $zeit];
    }

    /** Nur Tests: fn(array $auftrag, ?string $tonDatei): string – antwortet sofort anstelle des KI-Dienstes der Basis (wirft bei Fehlern). */
    public static $kiNachbau = null;
    private static array $kiNachbauErgebnisse = [];

    /**
     * KI-Anbieter der Basis (Verbindung „ki“, core_api 7; Einrichtung → Verbindungen → KI). Das Modul erfährt nie Adresse oder Schlüssel:
     * Es legt Aufträge in seinen Ausgang, der Dienst ph-ki fragt den Anbieter und legt das Ergebnis daneben. Je Anbieter laufen höchstens so viele
     * Anfragen gleichzeitig, wie in der Basis eingestellt (plaetze); welches Modul zuerst bedient wird, stellt die Basis ein. Welche Inhalte hinausgehen, verantwortet das Modul – bei
     * Anbietern mit extern = true nur nach eigener Zustimmung in den Einstellungen des Moduls.
     * @return list<array{id: string, name: string, art: string, extern: bool, modell: string, modell_ton: string, bereit: bool, plaetze: int, ersatz: ?array{id: string, name: string, extern: bool}}>
     */
    public function kiAnbieter(): array {
        $n = $this->verbindung('ki');
        $out = [];
        foreach ((array)($n['anbieter'] ?? []) as $a) {
            if (!is_array($a) || !preg_match('/^[a-f0-9]{8}$/D', (string)($a['id'] ?? ''))) continue;
            $out[] = ['id' => (string)$a['id'], 'name' => (string)($a['name'] ?? ''), 'art' => (string)($a['art'] ?? ''), 'extern' => (bool)($a['extern'] ?? true),
                'modell' => (string)($a['modell'] ?? ''), 'modell_ton' => (string)($a['modell_ton'] ?? ''), 'bereit' => (bool)($a['bereit'] ?? false), 'plaetze' => max(1, min(8, (int)($a['plaetze'] ?? 1))),
                'ersatz' => is_array($e = $a['ersatz'] ?? null) && preg_match('/^[a-f0-9]{8}$/D', (string)($e['id'] ?? '')) ? ['id' => (string)$e['id'], 'name' => (string)($e['name'] ?? ''), 'extern' => (bool)($e['extern'] ?? true)] : null];
        }
        return $out;
    }

    /** Ein Anbieter aus kiAnbieter() oder null (z. B. in der Basis entfernt). */
    public function kiAnbieterMit(string $id): ?array {
        foreach ($this->kiAnbieter() as $a) if ($a['id'] === $id) return $a;
        return null;
    }

    /**
     * Empfohlene Modelle je Aufgabe, wenn der gewählte Anbieter IONOS (Basis ab 0.22.0-beta.332) oder STACKIT (ab beta.343) ist (Wünsche des Nutzers 16.12.2026):
     * kurz = kurze Texte (Anliegen am Telefon), lang = lange Dokumente (Arztbriefe), gespraech = Antworten am Telefon (schnell), ton = Sprache in Text.
     * Gleich halten mit KiSeite::IONOS_TEXT|IONOS_TON|STACKIT_TEXT und EMPFEHLUNG in modules/telefon/lib/kzf_live.py (Test). STACKIT hat kein Modell für „ton“.
     */
    public const KI_EMPFEHLUNG = ['ionos' => ['kurz' => 'mistralai/Mistral-Small-24B-Instruct', 'lang' => 'meta-llama/Llama-3.3-70B-Instruct',
        'gespraech' => 'mistralai/Mistral-Small-24B-Instruct', 'ton' => 'openai/whisper-large-v3'],
        'stackit' => ['kurz' => 'cortecs/Llama-3.3-70B-Instruct-FP8-Dynamic', 'lang' => 'openai/gpt-oss-120b', 'gespraech' => 'cortecs/Llama-3.3-70B-Instruct-FP8-Dynamic']];

    /** Modelle, die Praxisherz bei IONOS und STACKIT zur Auswahl vorschlägt (gleich KiSeite::IONOS_TEXT + STACKIT_TEXT bzw. IONOS_TON, Test). */
    public const KI_VORSCHLAEGE = ['text' => ['mistralai/Mistral-Small-24B-Instruct', 'meta-llama/Llama-3.3-70B-Instruct', 'Qwen/Qwen3.5-397B-A17B', 'Qwen/Qwen3.5-9B',
        'cortecs/Llama-3.3-70B-Instruct-FP8-Dynamic', 'openai/gpt-oss-120b', 'openai/gpt-oss-20b', 'Qwen/Qwen3-VL-235B-A22B-Instruct-FP8'],
        'ton' => ['openai/whisper-large-v3']];

    /** Vorschlagsliste (datalist) für ein Modellfeld: $art text|ton; das Feld bekommt list="$id". */
    public static function kiVorschlagsliste(string $id, string $art): string {
        $o = '';
        foreach (self::KI_VORSCHLAEGE[$art] ?? [] as $m) $o .= '<option value="' . htmlspecialchars($m, ENT_QUOTES) . '">';
        return '<datalist id="' . htmlspecialchars($id, ENT_QUOTES) . '">' . $o . '</datalist>';
    }

    /** Hinweis unter einem Modellfeld: was gilt, wenn es leer bleibt. */
    public static function kiLeerText(string $aufgabe): string {
        $st = self::KI_EMPFEHLUNG['stackit'][$aufgabe] ?? '';
        return 'Leer = bei IONOS die Empfehlung ' . self::KI_EMPFEHLUNG['ionos'][$aufgabe] . ($st !== '' ? ', bei STACKIT ' . $st : '')
            . ', sonst das Modell, das beim Anbieter in der Basis eingetragen ist.';
    }

    /** Empfohlenes Modell für eine Aufgabe beim Anbieter $a (Eintrag aus kiAnbieter); '' = keine Empfehlung, dann gilt das Modell des Anbieters. */
    public static function kiEmpfehlung(?array $a, string $aufgabe): string {
        return (string)(self::KI_EMPFEHLUNG[(string)($a['art'] ?? '')][$aufgabe] ?? '');
    }

    /** Modell für einen Auftrag: das im Modul eingetragene, sonst die Empfehlung für die Aufgabe, sonst '' (= Modell des Anbieters). */
    public static function kiModell(string $eigenes, ?array $a, string $aufgabe): string {
        return trim($eigenes) !== '' ? trim($eigenes) : self::kiEmpfehlung($a, $aufgabe);
    }

    /**
     * Ersatz bei Ausfall (stellt die Basis je Anbieter ein): Angabe für einen Auftrag ('ersatz' in kiSchlange, kiText und kiTon). null = es gibt keinen;
     * false = nicht erlaubt; sonst mit dem Modell, das für diese Aufgabe beim Ersatz empfohlen ist (ein im Modul gewähltes gilt nur beim Hauptanbieter).
     * $zugestimmt: Hat die Praxis in den Einstellungen des Moduls zugestimmt, dass die Inhalte an diesen externen Anbieter gehen? Ohne Angabe im
     * Auftrag nimmt der Dienst nur einen Ersatz im Praxisnetz.
     */
    public function kiErsatz(string $anbieter, string $aufgabe, bool $zugestimmt): array|false|null {
        $e = ($this->kiAnbieterMit($anbieter) ?? [])['ersatz'] ?? null;
        if ($e === null) return null;
        if ($e['extern'] && !$zugestimmt) return false;
        return ['anbieter' => $e['id'], 'extern' => $e['extern'], 'modell' => self::kiEmpfehlung($this->kiAnbieterMit($e['id']), $aufgabe)];
    }

    /** Hinweis für die Einstellungen des Moduls, wenn für einen externen Ersatz die Zustimmung fehlt, sonst ''. */
    public function kiErsatzFehlt(string $anbieter, bool $zugestimmt): string {
        $a = $this->kiAnbieterMit($anbieter);
        return $a && ($a['ersatz']['extern'] ?? false) && !$zugestimmt
            ? '„' . $a['ersatz']['name'] . '“ ist als Ersatz für „' . $a['name'] . '“ eingetragen und ein externer Dienst. Ohne Ihre Zustimmung hier springt er nicht ein; bei einem Ausfall warten die Aufträge.' : '';
    }

    /**
     * Zustimmung zu externen Ersatzanbietern beim Speichern der Einstellungen: ein Haken je Anbieter, ohne Haken entfällt sie. $ersatz = [Kennung => Name]
     * der jetzt eingetragenen externen, $alt = bisher gespeichert, $ja = angekreuzte Kennungen aus dem Formular (ersatz_ja[]).
     * @return array{0: array<string, array{anbieter: string, von: string, name: string, zeit: int}>, 1: string, 2: bool} neuer Stand, Meldung ('' = nichts zu sagen), etwas entzogen
     */
    public function kiErsatzZustimmung(array $ersatz, array $alt, mixed $ja): array {
        $ja = is_array($ja) ? $ja : [];
        $neu = $fehlt = [];
        $frisch = false;
        foreach ($ersatz as $id => $name) {
            if (!in_array((string)$id, $ja, true)) { $fehlt[] = $name; continue; }
            $frisch = $frisch || !isset($alt[$id]);
            $neu[$id] = $alt[$id] ?? ['anbieter' => $name, 'von' => $this->benutzer(), 'name' => $this->name() ?: $this->benutzer(), 'zeit' => time()];
        }
        $weg = array_diff_key($alt, $neu) !== [];
        $m = trim(($frisch ? 'Ihre Zustimmung zum Ersatz ist mit Name und Zeit vermerkt.' : '')
            . ($fehlt ? ' Der Ersatz „' . implode('“, „', $fehlt) . '“ springt hier nicht ein, solange Ihre Zustimmung fehlt.' : ''));
        return [$neu, $m, $weg];
    }

    /** Haken dazu für die Einstellungen (name="ersatz_ja[]", value = id). @return list<array{id: string, an: bool, text: string}> */
    public static function kiErsatzHaken(array $ersatz, array $stand): array {
        $aus = [];
        foreach ($ersatz as $id => $name) {
            $z = $stand[$id] ?? null;
            $aus[] = ['id' => (string)$id, 'an' => $z !== null, 'text' => 'Bei einem Ausfall darf „' . $name . '“ (extern) einspringen. Ich habe die Hinweise gelesen und stimme für die Praxis zu.'
                . ($z ? ' Zugestimmt von ' . ($z['name'] ?? '') . ' am ' . date('d.m.Y', (int)($z['zeit'] ?? 0)) . '; ohne Haken endet die Zustimmung.' : '')];
        }
        return $aus;
    }

    /** Nach dem Entzug der Zustimmung: wartende Aufträge dieses Bereichs zurückziehen, die noch an einen externen Ersatz dürften. Der nächste Lauf legt sie ohne ihn neu an. */
    public function kiSchlangeOhneErsatz(string $bereich): void {
        foreach ($this->kiSchlangeDateien(self::kiSchlangeName($bereich), 'json') as $f) {
            $a = json_decode((string)@file_get_contents($f), true);
            if (($a['ersatz']['extern'] ?? false) !== true) continue;
            foreach (['json', 'ton', 'vor'] as $endung) @unlink(substr($f, 0, -4) . $endung);
        }
    }

    /** Springt der Ersatz für Aufträge mit dieser Angabe (kiErsatz) gerade ein, wenn der Anbieter ausfällt? $ton = Aufnahmen. */
    public function kiErsatzHilft(string $anbieter, array|false|null $ersatz = null, bool $ton = false): bool {
        $e = ($this->kiAnbieterMit($anbieter) ?? [])['ersatz'] ?? null;
        if ($e === null || $ersatz === false || ($e['extern'] && (!is_array($ersatz) || ($ersatz['anbieter'] ?? '') !== $e['id']))) return false;
        if ($ton && (string)($ersatz['modell'] ?? '') === '' && (string)(($this->kiAnbieterMit($e['id']) ?? [])['modell_ton'] ?? '') === '') return false;
        return $this->kiWartegrund($anbieter)['ersatz'] === $e['id'];
    }

    /** Seit wann die KI für solche Aufträge ausgefallen ist und kein Ersatz einspringt (Unix-Zeit), 0 = sie ist da oder planmäßig aus. */
    public function kiAusfallSeit(string $anbieter, array|false|null $ersatz = null, bool $ton = false): int {
        $w = $this->kiWartegrund($anbieter);
        if (($this->kiStandGelesen['steht'] ?? 0) > 0) return $this->kiStandGelesen['steht'];      // der KI-Dienst der Basis selbst läuft nicht
        return $w['seit'] > 0 && ($w['ersatz_ab'] > time() || !$this->kiErsatzHilft($anbieter, $ersatz, $ton)) ? $w['seit'] : 0;
    }

    /** Text an die KI: $anweisung = Auftrag an das Modell, $text = Inhalt. Optionen: modell (sonst das des Anbieters), json (Antwort als JSON erbitten), ersatz (kiErsatz). Liefert die Auftragskennung. */
    public function kiText(string $anbieter, string $anweisung, string $text, array $opt = []): string {
        if (trim($anweisung) === '' || mb_strlen($anweisung) > 8000) throw new InvalidArgumentException('Anweisung an die KI fehlt oder ist zu lang.');
        if (trim($text) === '' || mb_strlen($text) > 400000) throw new InvalidArgumentException('Text für die KI fehlt oder ist zu lang.');
        return $this->kiAblegen(['art' => 'text', 'anbieter' => $anbieter, 'anweisung' => $anweisung, 'text' => $text, 'modell' => (string)($opt['modell'] ?? ''), 'json' => !empty($opt['json'])]
            + (isset($opt['ersatz']) ? ['ersatz' => $opt['ersatz']] : []), null);
    }

    /** Aufnahme (WAV, WebM, Ogg oder MP4, höchstens 25 MB) in Text umwandeln lassen. Optionen: modell (sonst das des Anbieters), sprache (Vorgabe de),
     *  sprecher (true: Zeilen „[Sprecher 1] …“, wenn der Anbieter Sprecher trennt; core_api 24), ersatz (kiErsatz). */
    public function kiTon(string $anbieter, string $datei, array $opt = []): string {
        if (!is_file($datei) || filesize($datei) < 1 || filesize($datei) > 25 * 1024 * 1024) throw new InvalidArgumentException('Aufnahme fehlt oder ist zu groß.');
        return $this->kiAblegen(['art' => 'ton', 'anbieter' => $anbieter, 'modell' => (string)($opt['modell'] ?? ''), 'sprache' => (string)($opt['sprache'] ?? 'de')]
            + (!empty($opt['sprecher']) ? ['sprecher' => true] : []) + (isset($opt['ersatz']) ? ['ersatz' => $opt['ersatz']] : []), $datei);
    }

    private function kiAblegen(array $auftrag, ?string $ton, ?string $name = null): string {
        $job = $name ?? date('Ymd-His') . '-' . bin2hex(random_bytes(6));
        if (self::$kiNachbau !== null) {
            try { self::$kiNachbauErgebnisse[$job] = ['stand' => 'fertig', 'text' => (string)(self::$kiNachbau)($auftrag, $ton), 'meldung' => '']; }
            catch (Throwable $e) { self::$kiNachbauErgebnisse[$job] = ['stand' => 'fehler', 'text' => '', 'meldung' => $e->getMessage()]; }
            return $job;
        }
        $n = $this->verbindung('ki');
        $dir = (string)($n['ausgang'] ?? '');
        if (!$n || $dir === '' || !is_dir($dir)) throw new RuntimeException('Die KI ist für dieses Modul noch nicht eingerichtet. Bitte einen Anbieter eintragen (Einrichtung → Verbindungen → KI); gibt es schon einen, das Modul aktualisieren (Einrichtung → Module).');
        $a = $this->kiAnbieterMit((string)$auftrag['anbieter']);
        if (!$a) throw new RuntimeException('Den gewählten KI-Anbieter gibt es nicht mehr. Bitte einen anderen wählen oder ihn wieder eintragen (Einrichtung → Verbindungen → KI).');
        if (!$a['bereit']) throw new RuntimeException('Für diesen KI-Anbieter sind die Datenschutz-Hinweise in der Basis noch nicht bestätigt (Einrichtung → Verbindungen → KI).');
        if ($ton !== null) {
            if (!@copy($ton, "$dir/.$job.ton.neu")) throw new RuntimeException('Aufnahme konnte nicht abgelegt werden.');
            chmod("$dir/.$job.ton.neu", 0640);
            rename("$dir/.$job.ton.neu", "$dir/$job.ton");
        }
        $json = (string)json_encode($auftrag, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (file_put_contents("$dir/.$job.neu", $json) !== strlen($json)) { @unlink("$dir/$job.ton"); throw new RuntimeException('KI-Auftrag konnte nicht abgelegt werden.'); }
        chmod("$dir/.$job.neu", 0640);
        rename("$dir/.$job.neu", "$dir/$job.json");   // erst vollständig sichtbar machen
        return $job;
    }

    /**
     * Stand eines KI-Auftrags: ['stand' => 'wartet'|'fertig'|'fehler'|'unbekannt', 'text', 'meldung']. Ein fertiges oder gescheitertes
     * Ergebnis wird beim Lesen gelöscht (es enthält Inhalte) – also nur einmal abholen und selbst aufbewahren.
     */
    public function kiErgebnis(string $job): array {
        $leer = ['stand' => 'unbekannt', 'text' => '', 'meldung' => ''];
        if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $job)) return $leer;
        if (isset(self::$kiNachbauErgebnisse[$job])) { $e = self::$kiNachbauErgebnisse[$job]; unset(self::$kiNachbauErgebnisse[$job]); return $e; }
        $n = $this->verbindung('ki');
        $dir = (string)($n['ausgang'] ?? '');
        if ($dir === '') return $leer;
        clearstatcache();
        $roh = @file_get_contents("$dir/$job.ergebnis");
        if ($roh === false) return is_file("$dir/$job.json") ? ['stand' => 'wartet', 'text' => '', 'meldung' => ''] : $leer;
        @unlink("$dir/$job.ergebnis");
        $e = json_decode($roh, true);
        if (!is_array($e) || !in_array($e['stand'] ?? '', ['fertig', 'fehler'], true)) return $leer;
        return ['stand' => (string)$e['stand'], 'text' => (string)($e['text'] ?? ''), 'meldung' => (string)($e['meldung'] ?? '')];
    }

    /** Auftrag zurückziehen, solange er wartet (z. B. wenn die Seite nicht länger warten will). */
    public function kiAbbrechen(string $job): void {
        $n = $this->verbindung('ki');
        $dir = (string)($n['ausgang'] ?? '');
        if ($dir === '' || !preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $job)) return;
        foreach (['json', 'ton', 'ergebnis'] as $e) @unlink("$dir/$job.$e");
    }

    /**
     * Auf das Ergebnis warten (höchstens $sekunden) und den Text liefern. Wirft RuntimeException mit einer Meldung für die Anwender,
     * wenn die KI nicht antwortet oder ablehnt; nach Ablauf der Zeit wird der Auftrag zurückgezogen.
     */
    public function kiWarten(string $job, int $sekunden = 90): string {
        $ende = microtime(true) + max(1, $sekunden);
        do {
            $e = $this->kiErgebnis($job);
            if ($e['stand'] === 'fertig') return $e['text'];
            if ($e['stand'] === 'fehler') throw new RuntimeException($e['meldung'] !== '' ? $e['meldung'] : 'Die KI hat nicht geantwortet.');
            if ($e['stand'] === 'unbekannt') {   // zwischen Löschen des Auftrags und Schreiben des Ergebnisses liegt ein Augenblick
                usleep(300000);
                $e = $this->kiErgebnis($job);
                if ($e['stand'] === 'fertig') return $e['text'];
                if ($e['stand'] === 'fehler') throw new RuntimeException($e['meldung'] !== '' ? $e['meldung'] : 'Die KI hat nicht geantwortet.');
                if ($e['stand'] === 'unbekannt') throw new RuntimeException('Der KI-Auftrag ist verloren gegangen; bitte erneut versuchen.');
            }
            usleep(250000);
        } while (microtime(true) < $ende);
        $this->kiAbbrechen($job);
        throw new RuntimeException('Die KI ist gerade beschäftigt oder antwortet nicht; bitte später erneut versuchen.');
    }

    // ---- KI-Warteschlange (core_api 16): für alles, worauf niemand warten muss ----------------------------------------
    /** Höchstens so viele wartende Aufträge bzw. Bytes legt ein Modul ab; was darüber hinausgeht, reicht es bei einem späteren Lauf nach. */
    public const KI_SCHLANGE_MAX = 300;
    public const KI_SCHLANGE_BYTES = 300 * 1024 * 1024;
    private const KI_SCHLANGE_FREI = 1024 * 1024 * 1024;     // so viel Platz bleibt auf der Platte immer frei
    private ?array $kiStandGelesen = null;

    /** Dateiname ohne Endung: Bereich, Vorgang, Teil und Eingabe als Prüfwerte – der Name verrät nichts, und gleiche Eingabe ergibt denselben Auftrag. */
    private static function kiSchlangeName(string $bereich, ?string $vorgang = null, ?string $teil = null, ?string $eingabe = null): string {
        $h = static fn(string $t, int $n): string => substr(hash('sha256', $t), 0, $n);
        return 'w-' . $h("b:$bereich", 6) . ($vorgang === null ? '' : $h("v:$bereich:$vorgang", 12)) . ($teil === null ? '' : $h("t:$teil", 6)) . ($eingabe === null ? '' : $h("e:$eingabe", 16));
    }

    private function kiAusgang(): string {
        $dir = (string)($this->verbindung('ki')['ausgang'] ?? '');
        return $dir !== '' && is_dir($dir) ? $dir : '';
    }

    /** @return list<string> Dateien der Schlange, deren Name so beginnt (nur eigene Prüfwerte, daher ohne Sonderzeichen für glob). */
    private function kiSchlangeDateien(string $anfang, string $endung = '*'): array {
        $dir = $this->kiAusgang();
        return $dir === '' ? [] : (glob("$dir/$anfang*.$endung") ?: []);
    }

    /**
     * Auftrag in die Warteschlange der KI – ohne zu warten. Ist die KI nicht da (Rechner aus, nur zu den Praxiszeiten an, ausgelastet, Grenze
     * erreicht), bleibt er liegen und läuft von selbst, sobald es wieder geht. Bei jedem Lauf des Moduls mit denselben Angaben erneut aufrufen:
     * null = wartet noch, Text = fertig, RuntimeException = gescheitert (dann erst ist es ein Fehlversuch).
     * Nichts wird doppelt abgelegt; hat sich die Eingabe geändert, ersetzt der neue Auftrag den alten. Das Ergebnis bleibt liegen, bis
     * kiSchlangeWeg() es abholt (also erst speichern, dann kiSchlangeWeg); wird nicht mehr gewartet (gelöscht, erledigt), ebenfalls kiSchlangeWeg().
     * $bereich = Aufgabe des Moduls (z. B. „dok“), $vorgang = Kennung darin, $teil = Teilauftrag desselben Vorgangs.
     * $auftrag: ['art' => 'text', 'anbieter', 'anweisung', 'text', 'modell' => '', 'json' => false] oder
     *           ['art' => 'ton', 'anbieter', 'datei' => Pfad, 'modell' => '', 'sprache' => 'de', 'sprecher' => false]; dazu freiwillig 'ersatz' => kiErsatz(…).
     * sprecher => true (core_api 24): Zeilen „[Sprecher 1] …“, wenn der Anbieter Sprecher trennt, sonst der Text wie gewohnt.
     * $vor = jemand wartet am Bildschirm darauf: vor den übrigen wartenden Aufträgen des Moduls bedienen.
     */
    public function kiSchlange(string $bereich, string $vorgang, array $auftrag, string $teil = '', bool $vor = false): ?string {
        $ton = null;
        $a = ['art' => 'text', 'anbieter' => (string)($auftrag['anbieter'] ?? ''), 'modell' => (string)($auftrag['modell'] ?? '')];
        if (($auftrag['art'] ?? 'text') === 'ton') {
            $ton = (string)($auftrag['datei'] ?? '');
            if (!is_file($ton) || filesize($ton) < 1 || filesize($ton) > 25 * 1024 * 1024) throw new InvalidArgumentException('Aufnahme fehlt oder ist zu groß.');
            $a = ['art' => 'ton', 'sprache' => (string)($auftrag['sprache'] ?? 'de')] + $a + (!empty($auftrag['sprecher']) ? ['sprecher' => true] : []);      // nur gesetzt: sonst hießen wartende Aufträge anders
        } else {
            $a += ['anweisung' => (string)($auftrag['anweisung'] ?? ''), 'text' => (string)($auftrag['text'] ?? ''), 'json' => !empty($auftrag['json'])];
            if (trim($a['anweisung']) === '' || mb_strlen($a['anweisung']) > 8000) throw new InvalidArgumentException('Anweisung an die KI fehlt oder ist zu lang.');
            if (trim($a['text']) === '' || mb_strlen($a['text']) > 400000) throw new InvalidArgumentException('Text für die KI fehlt oder ist zu lang.');
        }
        if (isset($auftrag['ersatz'])) $a['ersatz'] = $auftrag['ersatz'];
        if (self::$kiNachbau !== null) {
            try { return (string)(self::$kiNachbau)($a, $ton); }
            catch (RuntimeException $x) { if (str_contains($x->getMessage(), 'beschäftigt')) return null; throw $x; }
        }
        $dir = $this->kiAusgang();
        if ($dir === '') throw new RuntimeException('Die KI-Verbindung der Basis ist für dieses Modul nicht eingerichtet.');
        clearstatcache();
        $teilName = self::kiSchlangeName($bereich, $vorgang, $teil);
        $name = self::kiSchlangeName($bereich, $vorgang, $teil, json_encode($a, JSON_INVALID_UTF8_SUBSTITUTE) . ($ton === null ? '' : basename($ton) . filesize($ton) . ':' . filemtime($ton)));
        $roh = @file_get_contents("$dir/$name.ergebnis");
        if ($roh !== false) {
            $e = json_decode($roh, true);
            if (($e['stand'] ?? '') === 'fertig') return (string)($e['text'] ?? '');
            @unlink("$dir/$name.ergebnis");            // gescheitert: der nächste Aufruf ist ein neuer Versuch
            throw new RuntimeException((string)($e['meldung'] ?? '') !== '' ? (string)$e['meldung'] : 'Die KI hat nicht geantwortet.');
        }
        // Frühere Fassungen dieses Teils (andere Eingabe) zurückziehen
        foreach ($this->kiSchlangeDateien($teilName) as $f) if (!str_starts_with(basename($f), "$name.")) @unlink($f);
        if (is_file("$dir/$name.json")) {
            if ($vor && !is_file("$dir/$name.vor")) @touch("$dir/$name.vor");
            return null;
        }
        $p = $this->kiAnbieterMit($a['anbieter']);
        if (!$p) throw new RuntimeException('Der gewählte KI-Anbieter ist in der Basis nicht mehr eingerichtet (Einrichtung → Verbindungen → KI).');
        if (!$p['bereit']) throw new RuntimeException('Für diesen KI-Anbieter sind die Datenschutz-Hinweise in der Basis noch nicht bestätigt (Einrichtung → Verbindungen → KI).');
        // Schlange voll oder Platte knapp: nichts ablegen, sondern später nachreichen – die Arbeit steht ja noch im Modul.
        $da = $this->kiSchlangeDateien('w-');
        $bytes = array_sum(array_map(static fn(string $f): int => (int)@filesize($f), $da)) + ($ton === null ? strlen($a['text']) : (int)filesize($ton));
        if (count(array_filter($da, static fn(string $f): bool => str_ends_with($f, '.json'))) >= self::KI_SCHLANGE_MAX || $bytes > self::KI_SCHLANGE_BYTES) return null;
        $frei = @disk_free_space($dir);
        if ($frei !== false && $frei < self::KI_SCHLANGE_FREI) return null;
        if ($vor) @touch("$dir/$name.vor");
        $this->kiAblegen($a, $ton, $name);
        return null;
    }

    /**
     * Wie kiSchlange(), aber für einen Knopf: höchstens $sekunden auf das Ergebnis warten. null = es kommt später nach (der Auftrag bleibt
     * in der Schlange); steht schon fest, dass die KI nicht da ist, sofort.
     */
    public function kiSchlangeWarten(string $bereich, string $vorgang, array $auftrag, string $teil = '', int $sekunden = 50): ?string {
        $ende = microtime(true) + $sekunden;
        while (($t = $this->kiSchlange($bereich, $vorgang, $auftrag, $teil, true)) === null && self::$kiNachbau === null
            && microtime(true) < $ende && !$this->kiRuht((string)($auftrag['anbieter'] ?? ''), $auftrag['ersatz'] ?? null, ($auftrag['art'] ?? 'text') === 'ton')) usleep(400000);
        return $t;
    }

    /** Aufträge und Ergebnisse eines Vorgangs entfernen: Ergebnis gespeichert oder nicht mehr gebraucht. */
    public function kiSchlangeWeg(string $bereich, string $vorgang): void {
        // .json zuerst: dann schreibt der Dienst zu einem laufenden Auftrag kein Ergebnis mehr
        foreach (['json', '*'] as $endung) foreach ($this->kiSchlangeDateien(self::kiSchlangeName($bereich, $vorgang), $endung) as $f) @unlink($f);
    }

    /** Alles aus einem Bereich entfernen, was zu keinem dieser Vorgänge gehört (Datensparsamkeit: gelöscht, erledigt, KI ausgeschaltet). */
    public function kiSchlangeNur(string $bereich, array $vorgaenge): void {
        $anfang = self::kiSchlangeName($bereich);
        $dateien = [...$this->kiSchlangeDateien($anfang, 'json'), ...$this->kiSchlangeDateien($anfang)];
        if (!$dateien) return;
        $behalten = [];
        foreach ($vorgaenge as $v) $behalten[self::kiSchlangeName($bereich, (string)$v)] = true;
        foreach ($dateien as $f) if (!isset($behalten[substr(basename($f), 0, 20)])) @unlink($f);
    }

    /** Wartet zu diesem Vorgang noch ein Auftrag auf die KI? */
    public function kiSchlangeWartet(string $bereich, string $vorgang): bool {
        return $this->kiSchlangeDateien(self::kiSchlangeName($bereich, $vorgang), 'json') !== [];
    }

    /** Warum der Dienst Aufträge an diesen Anbieter liegen lässt: ['grund' => ''|aus|schlaeft|grenze|stunde|fehler|beschaeftigt, 'ab' => Unix-Zeit|0,
     *  'seit' => Beginn eines Ausfalls|0, 'ersatz' => Kennung des Ersatzes, der einspringen kann|'', 'ersatz_ab' => ab wann er auch Wartendes übernimmt|0]. */
    public function kiWartegrund(string $anbieter): array {
        $dir = $this->kiAusgang();
        if (($this->kiStandGelesen['gelesen'] ?? 0) < time() - 5) {
            $d = $dir === '' ? null : json_decode((string)@file_get_contents("$dir/schlange.stand"), true);
            $frisch = is_array($d) && (int)($d['zeit'] ?? 0) > time() - 600;
            $this->kiStandGelesen = ['gelesen' => time(), 'd' => $frisch ? (array)($d['anbieter'] ?? []) : [], 'steht' => is_array($d) && !$frisch ? (int)($d['zeit'] ?? 0) : 0];
        }
        $x = $this->kiStandGelesen['d'][$anbieter] ?? null;
        return ['grund' => is_array($x) ? (string)($x['grund'] ?? '') : '', 'ab' => is_array($x) ? (int)($x['ab'] ?? 0) : 0,
            'seit' => is_array($x) ? (int)($x['seit'] ?? 0) : 0, 'ersatz' => is_array($x) ? (string)($x['ersatz'] ?? '') : '', 'ersatz_ab' => is_array($x) ? (int)($x['ersatz_ab'] ?? 0) : 0];
    }

    /** Ist die KI gerade gar nicht da (aus, außerhalb der Praxiszeiten, Grenze erreicht) und springt auch kein Ersatz ein? Dann lohnt es nicht, auf ein Ergebnis zu warten. */
    public function kiRuht(string $anbieter, array|false|null $ersatz = null, bool $ton = false): bool {
        $g = $this->kiWartegrund($anbieter)['grund'];
        return in_array($g, ['schlaeft', 'grenze', 'stunde'], true) || ($g === 'aus' && !$this->kiErsatzHilft($anbieter, $ersatz, $ton));
    }

    /** Ruhiger Vermerk für die Seite, z. B. „KI folgt, sobald der KI-Rechner an ist.“ */
    public function kiFolgt(string $anbieter, array|false|null $ersatz = null, bool $ton = false): string {
        if (in_array($this->kiWartegrund($anbieter)['grund'], ['aus', 'fehler'], true) && $this->kiErsatzHilft($anbieter, $ersatz, $ton)) return 'KI folgt über den Ersatz.';
        ['grund' => $g, 'ab' => $ab] = $this->kiWartegrund($anbieter);
        $extern = (bool)($this->kiAnbieterMit($anbieter)['extern'] ?? false);
        return 'KI folgt' . match (true) {
            $g === 'schlaeft' && $ab > time() => ', sobald der KI-Rechner an ist (' . (date('Y-m-d', $ab) === date('Y-m-d') ? 'heute' : date('d.m.', $ab)) . ' ab ' . date('H:i', $ab) . ' Uhr).',
            in_array($g, ['aus', 'schlaeft'], true) => $extern ? ', sobald der KI-Dienst wieder erreichbar ist.' : ', sobald der KI-Rechner an ist.',
            $g === 'grenze' => ', sobald die Monatsgrenze es wieder zulässt.',
            $g === 'fehler' => ', sobald der KI-Dienst wieder antwortet.',
            default => ', sobald sie frei ist.',
        };
    }

    /**
     * Datei auf dem Netzwerkspeicher ablegen lassen (Verbindung „ablage“). Die Basis überträgt sie, ohne dass das Modul
     * die Zugangsdaten kennt. $unterordner z. B. „Rechnungen/{jahr}/{monat}“. Liefert die Auftragskennung.
     */
    public function ablegen(string $ziel, string $daten, string $name, string $unterordner = '', ?DateTimeInterface $datum = null): string {
        $a = $this->verbindung('ablage');
        if (!$a) throw new RuntimeException('Für dieses Modul ist kein Netzwerkspeicher eingerichtet (Einrichtung → Verbindungen → Netzwerkspeicher).');
        if (!in_array($ziel, array_column($a['ziele'], 'id'), true)) throw new RuntimeException('Unbekanntes Ziel.');
        $datum ??= new DateTimeImmutable();
        $job = date('Ymd-His') . '-' . bin2hex(random_bytes(6));
        $dir = (string)$a['ausgang'];
        if (file_put_contents("$dir/$job.daten", $daten) !== strlen($daten)) throw new RuntimeException('Ablage konnte nicht vorbereitet werden.');
        chmod("$dir/$job.daten", 0640);
        $meta = json_encode(['ziel' => $ziel, 'ordner' => $unterordner, 'name' => $name, 'jahr' => $datum->format('Y'), 'monat' => $datum->format('m')], JSON_UNESCAPED_UNICODE);
        file_put_contents("$dir/.$job.json", $meta);
        chmod("$dir/.$job.json", 0640);
        rename("$dir/.$job.json", "$dir/$job.json");   // erst vollständig sichtbar machen
        return $job;
    }

    /**
     * Lauschordner auf dem Netzwerkspeicher (Verbindung „ablage“) ein- oder ausschalten: ph-ablage holt neue Dateien mit den
     * Endungen aus dem Ordner (relativ zum Ziel) nach lauschenEingang() und löscht sie erst danach auf dem NAS.
     * Ziel null oder leer schaltet aus.
     */
    public function lauschen(?string $ziel, string $ordner = '', array $endungen = ['pdf']): void {
        $a = $this->verbindung('ablage');
        if (!$a) throw new RuntimeException('Für dieses Modul ist kein Netzwerkspeicher eingerichtet (Einrichtung → Verbindungen → Netzwerkspeicher).');
        $datei = (string)$a['ausgang'] . '/lauschen.anfrage';
        if ($ziel === null || $ziel === '' || trim($ordner, '/') === '') { @unlink($datei); return; }
        if (!in_array($ziel, array_column($a['ziele'], 'id'), true)) throw new RuntimeException('Unbekanntes Ziel.');
        $json = json_encode(['ziel' => $ziel, 'ordner' => trim($ordner, '/'), 'endungen' => array_values($endungen)], JSON_UNESCAPED_UNICODE);
        $tmp = $datei . '.neu';
        if (file_put_contents($tmp, $json) !== strlen($json)) throw new RuntimeException('Lauschordner konnte nicht eingerichtet werden.');
        chmod($tmp, 0660);
        rename($tmp, $datei);
    }

    /** Ordner, in den ph-ablage Dateien aus dem Lauschordner legt (leer, wenn keine Verbindung „ablage“). */
    public function lauschenEingang(): string {
        $a = $this->verbindung('ablage');
        return $a && isset($a['eingang']) ? (string)$a['eingang'] : '';
    }

    /** Kann die Basis Dateien vom Netzwerkspeicher zurückholen (Lesezugriff)? Ältere Basis oder keine Verbindung „ablage“: nein. */
    public function holenMoeglich(): bool {
        $a = $this->verbindung('ablage');
        return $a && is_string($a['holen'] ?? null) && is_string($a['geholt'] ?? null) && is_dir($a['holen']) && is_dir($a['geholt']);
    }

    /**
     * Eine Datei vom Netzwerkspeicher zurückholen lassen (Lesezugriff, die Datei bleibt dort). $ordner relativ zum Ziel, wie beim Ablegen
     * (ohne {jahr}/{monat}). Liefert die Kennung der Anfrage; das Ergebnis liefert geholt() meist nach wenigen Sekunden.
     */
    public function holen(string $ziel, string $ordner, string $name): string {
        $a = $this->verbindung('ablage');
        if (!$this->holenMoeglich()) throw new RuntimeException('Vom Netzwerkspeicher lässt sich nichts holen: Es ist keiner eingerichtet (Einrichtung → Verbindungen → Netzwerkspeicher).');
        if (!in_array($ziel, array_column($a['ziele'], 'id'), true)) throw new RuntimeException('Unbekanntes Ziel.');
        if (!preg_match('/^[A-Za-z0-9_][A-Za-z0-9_., -]{0,150}\.[A-Za-z0-9]{1,8}$/D', $name) || !preg_match('~^[A-Za-z0-9_./ -]{1,200}$~D', $ordner) || str_contains($ordner, '..')) throw new RuntimeException('Ordner oder Dateiname ungültig.');
        $job = date('Ymd-His') . '-' . bin2hex(random_bytes(6));
        $dir = (string)$a['holen'];
        $json = json_encode(['ziel' => $ziel, 'ordner' => trim($ordner, '/'), 'name' => $name], JSON_UNESCAPED_UNICODE);
        if (file_put_contents("$dir/.$job.neu", $json) !== strlen($json)) throw new RuntimeException('Anfrage konnte nicht vorbereitet werden.');
        chmod("$dir/.$job.neu", 0660);
        rename("$dir/.$job.neu", "$dir/$job.json");
        return $job;
    }

    /**
     * Stand einer Anfrage von holen(): null = noch unterwegs; sonst ['ok' => true, 'pfad' => Datei zum Lesen] oder
     * ['ok' => false, 'meldung' => …]. Danach geholtLoeschen() aufrufen.
     */
    public function geholt(string $job): ?array {
        $a = $this->verbindung('ablage');
        if (!$a || !is_string($a['geholt'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $job)) return ['ok' => false, 'meldung' => 'Vom Netzwerkspeicher lässt sich nichts holen: Es ist keiner eingerichtet (Einrichtung → Verbindungen → Netzwerkspeicher).'];
        $d = json_decode((string)@file_get_contents($a['geholt'] . "/$job.json"), true);
        if (!is_array($d)) return null;
        $pfad = $a['geholt'] . "/$job.daten";
        if (!empty($d['ok']) && is_file($pfad) && !is_link($pfad)) return ['ok' => true, 'pfad' => $pfad];
        return ['ok' => false, 'meldung' => mb_substr((string)($d['meldung'] ?? 'Die Datei konnte nicht geholt werden.'), 0, 200)];
    }

    /**
     * Dateinamen eines Ordners auf dem Netzwerkspeicher anfragen (nur Namen, nichts wird geholt oder gelöscht). $ordner relativ zum Ziel,
     * ohne {jahr}/{monat}. Liefert die Kennung; das Ergebnis liefert aufgelistet(), danach geholtLoeschen(). Ältere Basis: Ergebnis ok = false.
     */
    public function auflisten(string $ziel, string $ordner): string {
        $a = $this->verbindung('ablage');
        if (!$this->holenMoeglich()) throw new RuntimeException('Vom Netzwerkspeicher lässt sich nichts holen: Es ist keiner eingerichtet (Einrichtung → Verbindungen → Netzwerkspeicher).');
        if (!in_array($ziel, array_column($a['ziele'], 'id'), true)) throw new RuntimeException('Unbekanntes Ziel.');
        if (!preg_match('~^[A-Za-z0-9_./ -]{1,200}$~D', $ordner) || str_contains($ordner, '..')) throw new RuntimeException('Ordner ungültig.');
        $job = date('Ymd-His') . '-' . bin2hex(random_bytes(6));
        $dir = (string)$a['holen'];
        $json = json_encode(['art' => 'liste', 'ziel' => $ziel, 'ordner' => trim($ordner, '/')], JSON_UNESCAPED_UNICODE);
        if (file_put_contents("$dir/.$job.neu", $json) !== strlen($json)) throw new RuntimeException('Anfrage konnte nicht vorbereitet werden.');
        chmod("$dir/.$job.neu", 0660);
        rename("$dir/.$job.neu", "$dir/$job.json");
        return $job;
    }

    /**
     * Ergebnis von auflisten(): null = noch nicht bearbeitet; sonst ['ok' => true, 'namen' => [...], 'vollstaendig' => bool]
     * oder ['ok' => false, 'meldung' => …] (Verbindung gescheitert, Ordner fehlt). Eine leere Liste gibt es nur bei einem wirklich leeren Ordner.
     */
    public function aufgelistet(string $job): ?array {
        $a = $this->verbindung('ablage');
        if (!$a || !is_string($a['geholt'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $job)) return ['ok' => false, 'meldung' => 'Vom Netzwerkspeicher lässt sich nichts holen: Es ist keiner eingerichtet (Einrichtung → Verbindungen → Netzwerkspeicher).'];
        $d = json_decode((string)@file_get_contents($a['geholt'] . "/$job.json"), true);
        if (!is_array($d)) return null;
        if (empty($d['ok']) || !is_array($d['namen'] ?? null)) return ['ok' => false, 'meldung' => mb_substr((string)($d['meldung'] ?? 'Der Ordner konnte nicht gelesen werden.'), 0, 200)];
        return ['ok' => true, 'namen' => array_values(array_filter($d['namen'], 'is_string')), 'vollstaendig' => (bool)($d['vollstaendig'] ?? true)];
    }

    /** Zurückgeholte Datei und Ergebnis entfernen (auch eine noch nicht bearbeitete Anfrage). */
    public function geholtLoeschen(string $job): void {
        $a = $this->verbindung('ablage');
        if (!$a || !preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $job)) return;
        foreach ([($a['geholt'] ?? '') . "/$job.daten", ($a['geholt'] ?? '') . "/$job.json", ($a['holen'] ?? '') . "/$job.json"] as $f) if (str_starts_with($f, '/')) @unlink($f);
    }

    private function key(string $zweck): string {
        $hex = trim((string)@file_get_contents($this->schluessel . '/' . $this->id . '.key'));
        if (strlen($hex) !== 64) throw new RuntimeException('Der Schlüssel des Moduls fehlt. Bitte das Modul neu installieren (Einrichtung → Module); die Daten bleiben erhalten.');
        return sodium_crypto_generichash('modul:' . $this->id . ':' . $zweck, sodium_hex2bin($hex), SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    // ---- Drucken (Druckerverwaltung der Basis, Einrichtung → Drucker) ------------------------------------------------

    /** Warteschlangen von Praxisherz zur Auswahl im Modul: Liste aus name, description, state. */
    public function drucker(): array {
        $s = json_decode((string)@file_get_contents($this->drucker), true);
        $out = [];
        foreach ((array)($s['warteschlangen'] ?? []) as $q) {
            if (!is_array($q) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,39}$/D', (string)($q['name'] ?? ''))) continue;
            $out[] = ['name' => (string)$q['name'], 'description' => mb_substr((string)($q['description'] ?? ''), 0, 130), 'state' => (string)($q['state'] ?? '')];
        }
        return $out;
    }

    /**
     * Auftrag mit lp als Modul-Benutzer abgeben; liefert die Auftragsnummer. Der Titel darf keine Patientendaten enthalten.
     * $optionen: CUPS-Optionen „name=wert“ (z. B. media=A4, sides=two-sided-long-edge, raw).
     */
    public function drucken(string $drucker, string $daten, string $titel, array $optionen = []): string {
        if (!in_array($drucker, array_column($this->drucker(), 'name'), true)) throw new RuntimeException('Drucker „' . $drucker . '“ ist in Praxisherz nicht eingerichtet. Bitte einen anderen wählen (für alle: Einrichtung → Drucker → Zuordnung; für einen PC: Einrichtung → Arbeitsplätze) oder ihn neu eintragen (Einrichtung → Drucker → „+“).');
        $args = ['/usr/bin/lp', '-d', $drucker, '-t', mb_substr((string)preg_replace('/[^A-Za-z0-9 ._\/-]/', '', $titel), 0, 60) ?: 'Praxisherz'];
        foreach ($optionen as $o) {
            if (!is_string($o) || !preg_match('/^[a-z][a-z0-9-]{0,40}(=[A-Za-z0-9_.,-]{1,60})?$/D', $o)) throw new RuntimeException('Druckoption ungültig.');
            array_push($args, '-o', $o);
        }
        $r = $this->lp ? ($this->lp)($args, $daten) : self::run($args, $daten);
        if (($r['code'] ?? 1) !== 0 || !preg_match('/request id is (\S+)/', (string)($r['output'] ?? ''), $m)) {
            $reason = trim((string)preg_replace('/\s+/', ' ', mb_substr((string)(($r['stderr'] ?? '') ?: ($r['output'] ?? '')), 0, 200)));
            throw new RuntimeException('Drucker „' . $drucker . '“: ' . ($reason !== '' ? $reason : 'Fehler ' . (int)($r['code'] ?? 1)) . '.');
        }
        return $m[1];
    }

    private static function run(array $args, string $input): array {
        $p = proc_open($args, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) return ['code' => 127, 'output' => '', 'stderr' => 'lp nicht startbar'];
        fwrite($pipes[0], $input); fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]); $err = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return ['code' => proc_close($p), 'output' => $out, 'stderr' => $err];
    }
}


/**
 * Etiketten in ZPL (Zebra) in der eingestellten Größe: QR-Code links (sofern angegeben und Platz ist), rechts Titel fett und kleine Zeilen.
 * Schriftgrößen richten sich nach der Etikettenhöhe; Text wird umbrochen (^FB) und abgeschnitten, nie über den Rand gedruckt.
 */
/**
 * Bausteine für den Einstieg per Device Flow (Integrationsleitfaden T2med, Abschnitt 5.1a): Suchen nach Patient, Arztrolle und
 * Behandlungsort und die Encounter-Ressource für createKontext. Nur dokumentierte Suchen (fhir.t2med.de/funktionsumfang).
 * Pfade sind relativ zur FHIR-Adresse; das Modul schickt sie mit X-API-Key und Authorization: Bearer <token>.
 */
final class PraxisherzT2med {
    public const KONTEXT = 'https://fhir.t2med.de/identifier/kontext';
    public const ENCOUNTER = 'https://fhir.t2med.de/StructureDefinition/FhirApiEncounter|1.0.0';
    public const ENCOUNTER_PROFIL = self::ENCOUNTER;
    private const ID = '/^[A-Za-z0-9._-]{1,128}$/D';

    /** Patient nach Name und Geburtsdatum (JJJJ-MM-TT), z. B. /Patient?family=Mustermann&given=Max&birthdate=1970-04-01. */
    public static function patientSuche(string $nachname, string $vorname, string $geburtsdatum): string {
        $nachname = trim($nachname);
        $vorname = trim($vorname);
        if ($nachname === '' || mb_strlen($nachname) > 100 || mb_strlen($vorname) > 100 || preg_match('/[\x00-\x1f\x7f]/', $nachname . $vorname))
            throw new InvalidArgumentException('Name für die Suche ungültig.');
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $geburtsdatum);
        if (!$d || $d->format('Y-m-d') !== $geburtsdatum) throw new InvalidArgumentException('Geburtsdatum für die Suche ungültig.');
        return '/Patient?' . http_build_query(array_filter(['family' => $nachname, 'given' => $vorname, 'birthdate' => $geburtsdatum], fn($x) => $x !== ''), '', '&', PHP_QUERY_RFC3986);
    }

    /** Arztrolle nach Name und/oder LANR. */
    public static function arztSuche(string $name = '', string $lanr = ''): string {
        if ($lanr !== '' && !preg_match('/^\d{9}$/D', $lanr)) throw new InvalidArgumentException('LANR: neun Ziffern.');
        if (trim($name) === '' && $lanr === '') throw new InvalidArgumentException('Name oder LANR angeben.');
        return '/Practitioner?' . http_build_query(array_filter(['name' => trim($name), 'identifier' => $lanr], fn($x) => $x !== ''), '', '&', PHP_QUERY_RFC3986);
    }

    /** Behandlungsorte zu einer Arztrolle. */
    public static function ortSuche(string $arztrolleId): string {
        if (!preg_match(self::ID, $arztrolleId)) throw new InvalidArgumentException('Arztrolle ungültig.');
        return '/Organization?practitioner=' . rawurlencode($arztrolleId);
    }

    /** Encounter für POST /Encounter (createKontext). Behandlungsfall freiwillig: ohne ihn wählt T2med den jüngsten passenden. */
    public static function kontextRessource(string $patientId, string $arztrolleId, string $ortId, string $fallId = ''): array {
        foreach ([$patientId, $arztrolleId, $ortId] as $id) if (!preg_match(self::ID, $id)) throw new InvalidArgumentException('Kennung für den Kontext ungültig.');
        if ($fallId !== '' && !preg_match(self::ID, $fallId)) throw new InvalidArgumentException('Behandlungsfall ungültig.');
        $r = ['resourceType' => 'Encounter', 'meta' => ['profile' => [self::ENCOUNTER]], 'subject' => ['reference' => 'Patient/' . $patientId],
            'participant' => [['individual' => ['reference' => 'Practitioner/' . $arztrolleId]]], 'serviceProvider' => ['reference' => 'Organization/' . $ortId]];
        if ($fallId !== '') $r['episodeOfCare'] = [['reference' => 'EpisodeOfCare/' . $fallId]];
        return $r;
    }

    /** Kontext-ID aus dem Location-Kopf der Antwort auf POST /Encounter (…/Encounter/<ID>/_history/0), sonst null. */
    public static function kontextAusLocation(string $location): ?string {
        return preg_match('~(?:^|/)Encounter/([A-Za-z0-9._-]{1,128})(?:/_history/[^/]*)?/?$~', trim($location), $m) ? $m[1] : null;
    }
}

/**
 * Gemeinsamer FHIR-Zugriff auf T2med für Module (Basis ab 0.22.0-beta.211, core_api 4). Module erben davon (z. B.
 * class Fhir extends \PraxisherzFhir) und ergänzen nur ihre eigenen Ressourcen. Verbindungsdaten liefert die Basis (Verbindung
 * „t2med“: base_url, launch_urls, api_key, pin). Nur HTTPS, keine Weiterleitungen, Antwort höchstens static::GRENZE Bytes,
 * Zertifikat der Basis oder Bindung an dessen Schlüssel. Fehlermeldungen enthalten keine Zugangsdaten und keine Patientendaten.
 * Nur dokumentierte Funktionen (fhir.t2med.de/funktionsumfang): Patient über den Kontext lesen, Patient ändern (PUT mit If-Match),
 * DocumentReference anlegen, Transaktionen mit Observation/Condition/Procedure.
 */
class PraxisherzFhir {
    public const KONTEXT = 'https://fhir.t2med.de/identifier/kontext';
    public const NUMMER = 'https://fhir.t2med.de/identifier/patientennummer';
    public const PATIENT = 'https://fhir.t2med.de/StructureDefinition/FhirApiPatient|1.0.0';
    public const ANHANG = 'https://fhir.t2med.de/StructureDefinition/FhirApiDocumentReferenceAnhang|1.0.0';
    /** Ohne API-Schlüssel der Praxis gibt es keinen Ersatz (der Schlüssel steht nie im Quelltext). */
    public const OHNE_SCHLUESSEL = 'Kein T2med-API-Schlüssel eingetragen. Bitte den Schlüssel der Praxis eintragen (Einrichtung → T2med → API-Schlüssel).';
    public const NICHT_EINGERICHTET = 'T2med ist noch nicht eingerichtet (Einrichtung → T2med → FHIR-Adresse).';

    /** Kennung im Kopf User-Agent (je Modul überschreiben). */
    protected const AGENT = 'praxisherz';
    /** Höchste Antwortgröße in Bytes. */
    protected const GRENZE = 1024 * 1024;
    /** Wartezeit in Sekunden für Lesen bzw. Schreiben. */
    protected const ZEIT_LESEN = 20;
    protected const ZEIT_SCHREIBEN = 60;
    /** „Prefer: return=OperationOutcome“ auch beim Lesen schicken (sonst nur beim Schreiben). */
    protected const PREFER_LESEN = true;

    /** Zeiten der letzten Anfrage in Millisekunden ab Beginn (dns, verbindung, tls, antwort, gesamt) – ohne Inhalte, für Messungen. */
    public ?array $zeiten = null;
    /** Ein cURL-Griff je Objekt: Folgeanfragen an T2med nutzen dieselbe Verbindung (kein neuer TCP- und TLS-Aufbau). */
    private ?\CurlHandle $griff = null;

    /** @param array<string,mixed> $v Verbindung „t2med“ der Basis, $caDatei Zertifikat des T2med-Servers (aus der Verbindung) */
    public function __construct(protected array $v, protected string $caDatei = '') {}

    /** Fehlt der API-Schlüssel der Praxis in der Basis? */
    public function ohneSchluessel(): bool { return trim((string)($this->v['api_key'] ?? '')) === ''; }

    /** FHIR-Adresse der Basis ohne „/“ am Ende; wirft, wenn T2med nicht eingerichtet ist. */
    public function basisUrl(): string {
        $basis = rtrim((string)($this->v['base_url'] ?? ''), '/');
        if ($basis === '') throw new RuntimeException(self::NICHT_EINGERICHTET);
        return $basis;
    }

    /** Die von T2med beim Aufruf übergebene Adresse ist nur erlaubt, wenn sie in der Basis hinterlegt ist (kein Token an fremde Server). */
    public function erlaubt(string $url): bool {
        $basis = rtrim((string)($this->v['base_url'] ?? ''), '/');
        $liste = array_map(static fn($u) => rtrim((string)$u, '/'), (array)($this->v['launch_urls'] ?? []));
        if ($basis !== '') $liste[] = $basis;
        return $url !== '' && preg_match('#^https://#i', $url) === 1 && in_array(rtrim($url, '/'), $liste, true);
    }

    /** Kontext-Kennung aus T2med prüfen (höchstens 128 Zeichen, keine Sonderzeichen). */
    public static function kontextPruefen(string $kontext): void {
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new InvalidArgumentException('Ungültiger T2med-Kontext.');
    }

    /**
     * Patient zum Kontext lesen (GET /Patient?identifier=<kontext>).
     * telefon und email = die ersten, telefone und emails = alle, die in T2med stehen.
     * @return array{id:string,nummer:string,name:string,vorname:string,nachname:string,geschlecht:string,geburtsdatum:string,telefon:string,email:string,adresse:string,telefone:list<string>,emails:list<string>}
     */
    public function patient(string $kontext, string $token): array {
        $antwort = $this->anfrage($this->basisUrl() . '/Patient?' . http_build_query(['identifier' => self::KONTEXT . '|' . $kontext]), $token);
        if ($antwort['status'] !== 200) throw new RuntimeException('Patient konnte nicht aus T2med geladen werden (HTTP ' . $antwort['status'] . '). ' . match (true) {
            $antwort['status'] === 401, $antwort['status'] === 403 => 'T2med lehnt den Zugriff ab: den API-Schlüssel (Einrichtung → T2med → API-Schlüssel) und den Drittanbieter-Zugriff in T2med prüfen; außerdem muss der Aufruf frisch aus der Patientenakte kommen.',
            $antwort['status'] === 404 => 'Die Adresse oder der Kontext ist T2med unbekannt. Bitte frisch aus der Patientenakte öffnen und die FHIR-Adresse prüfen.',
            default => 'Bitte frisch aus der Patientenakte öffnen.',
        });
        $body = $antwort['body']; $liste = [];
        if (($body['resourceType'] ?? '') === 'Patient') $liste[] = $body;
        elseif (($body['resourceType'] ?? '') === 'Bundle') foreach ($body['entry'] ?? [] as $e) if (($e['resource']['resourceType'] ?? '') === 'Patient') $liste[] = $e['resource'];
        if (count($liste) !== 1 || empty($liste[0]['id'])) throw new RuntimeException('Der Patientenkontext ist nicht eindeutig.');
        return self::patientLesen($liste[0]);
    }

    /** Angaben aus einer Patient-Ressource (nur die Felder, die Module brauchen; Steuerzeichen entfernt, Längen begrenzt). */
    public static function patientLesen(array $p): array {
        $n = $p['name'][0] ?? [];
        $vorname = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', implode(' ', array_filter((array)($n['given'] ?? []), 'is_string'))) ?? '');
        $nachname = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_string($n['family'] ?? null) ? $n['family'] : '') ?? '');
        $name = trim(implode(' ', array_filter((array)($n['given'] ?? []), 'is_string')) . ' ' . (is_string($n['family'] ?? null) ? $n['family'] : ''));
        $name = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name) ?? '');
        $geb = is_string($p['birthDate'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $p['birthDate']) ? $p['birthDate'] : '';
        $alle = ['telefone' => [], 'emails' => []];
        $kontakte = array_filter(is_array($p['telecom'] ?? null) ? $p['telecom'] : [], static fn($c) => is_array($c) && ($c['use'] ?? '') !== 'old' && is_string($c['value'] ?? null));
        usort($kontakte, static fn($a, $b) => ($a['rank'] ?? PHP_INT_MAX) <=> ($b['rank'] ?? PHP_INT_MAX));
        foreach ($kontakte as $c) {
            $w = trim($c['value']);
            if (($c['system'] ?? '') === 'email' && strlen($w) <= 254 && filter_var($w, FILTER_VALIDATE_EMAIL)) $alle['emails'][] = $w;
            if (in_array($c['system'] ?? '', ['phone', 'sms'], true) && preg_match('/^[0-9 +()\/.-]{3,40}$/D', $w)) $alle['telefone'][] = $w;
        }
        $alle = array_map(static fn(array $l): array => array_slice(array_values(array_unique($l)), 0, 10), $alle);
        [$tel, $mail] = [$alle['telefone'][0] ?? '', $alle['emails'][0] ?? ''];
        $adresse = '';
        foreach (is_array($p['address'] ?? null) ? $p['address'] : [] as $a) {
            if (!is_array($a) || ($a['use'] ?? '') === 'old') continue;
            $ende = $a['period']['end'] ?? '';
            if (is_string($ende) && $ende !== '' && substr($ende, 0, 10) < date('Y-m-d')) continue;
            $teile = array_filter(is_array($a['line'] ?? null) ? $a['line'] : [], 'is_string');
            $teile[] = trim((string)($a['postalCode'] ?? '') . ' ' . (string)($a['city'] ?? ''));
            $adresse = mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', implode(', ', array_filter(array_slice($teile, 0, 5)))) ?? ''), 0, 200);
            if ($adresse !== '') break;
        }
        $nummern = [];
        foreach (is_array($p['identifier'] ?? null) ? $p['identifier'] : [] as $i) {
            if (is_array($i) && ($i['system'] ?? '') === self::NUMMER && is_string($i['value'] ?? null) && preg_match('/^[1-9][0-9]{0,11}$/D', $i['value'])) $nummern[$i['value']] = true;
        }
        $geschlecht = in_array($p['gender'] ?? '', ['male', 'female', 'other', 'unknown'], true) ? $p['gender'] : 'unknown';
        $id = (string)($p['id'] ?? '');
        return ['id' => $id, 'nummer' => count($nummern) === 1 ? (string)array_key_first($nummern) : '', 'name' => mb_substr($name !== '' ? $name : 'Patient ' . $id, 0, 80),
            'vorname' => mb_substr($vorname, 0, 80), 'nachname' => mb_substr($nachname, 0, 80), 'geschlecht' => $geschlecht,
            'geburtsdatum' => $geb, 'telefon' => $tel, 'email' => $mail, 'adresse' => $adresse] + $alle;
    }

    /**
     * Telefon und/oder E-Mail eines Patienten in T2med ändern. Der Patient wird frisch gelesen, nur diese beiden Angaben werden
     * ersetzt (leer = unverändert lassen, nie löschen), alles andere geht unverändert zurück; PUT mit If-Match auf die gelesene Version.
     * Eine Handynummer ersetzt nur eine Handynummer, nie das Festnetz (und umgekehrt); steht nur die andere Art da, kommt sie dazu. Steht die Nummer
     * schon irgendwo dort, auch anders geschrieben, bleibt alles, wie es ist.
     * $zusatz: Angaben ('telefon', 'email'), die zusätzlich eingetragen werden – die vorhandene bleibt stehen (nichts doppelt).
     *
     * Vor fremden Änderungen schützt die Versionsnummer (If-Match). Liefert T2med keine, schreibt die Methode nicht von selbst, sondern wirft PraxisherzKontaktFrage
     * mit dem Stand in T2med – außer die Praxis hat diese Rückfrage ausgeschaltet (Einrichtung → T2med, Verbindung „t2med“, kontakt_rueckfrage) oder jemand hat sie
     * beantwortet: $bestaetigt = je Angabe der Wert, der dabei als „In T2med steht“ angezeigt war ('' = nichts). Steht dort inzwischen etwas anderes, meldet T2med einen
     * Versionskonflikt (409, 412) oder zeigt die Kontrolle danach einen anderen Stand, wird immer noch einmal gefragt, auch bei ausgeschalteter Rückfrage.
     * $nurLeer: Angaben, die ohne Rückfrage nur eingetragen werden dürfen, solange in T2med dazu nichts steht (Einstellung „nur wenn leer“); sonst Frage.
     * @param array{telefon?:string,email?:string} $bestaetigt
     * @return array{telefon:bool,email:bool} was tatsächlich geändert wurde
     */
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = [], array $bestaetigt = [], array $nurLeer = []): array {
        if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $patientId)) throw new InvalidArgumentException('Ungültige Patienten-ID.');
        $url = $this->basisUrl() . '/Patient/' . rawurlencode($patientId);
        $p = $this->kontaktLesen($url, $token, $patientId) ?? throw new RuntimeException('Der Patient konnte vor dem Ändern nicht aus T2med gelesen werden (HTTP ' . $this->kontaktStatus . '). Bitte frisch aus der Patientenakte öffnen.');
        [$telecom, $offen] = self::kontaktPlan($p, $telefon, $email, $zusatz);
        if (!$offen) return ['telefon' => false, 'email' => false];
        $version = (string)preg_replace('~^.*/_history/~', '', (string)($p['meta']['versionId'] ?? ''));
        $mitVersion = preg_match('/^\d{1,12}$/D', $version) === 1;
        foreach ($offen as $art => $o) {
            if (!array_key_exists($art, $bestaetigt)) {
                if ((!$mitVersion && ($this->v['kontakt_rueckfrage'] ?? true) !== false) || ($o['alt'] !== '' && in_array($art, $nurLeer, true))) throw new PraxisherzKontaktFrage($offen);
            } elseif (!in_array($art, $zusatz, true) && self::kontaktForm($art, (string)$bestaetigt[$art]) !== self::kontaktForm($art, $o['alt'])) throw new PraxisherzKontaktFrage($offen, true);
        }
        $p['telecom'] = $telecom;
        $p['meta']['profile'] = [self::PATIENT];
        $kopf = ['Content-Type: application/fhir+json'];
        if ($mitVersion) $kopf[] = 'If-Match: W/"' . $version . '"';
        // Antwort offen (Zeitablauf, Serverfehler): Die Kontrolle danach sagt, ob es dort steht.
        try { $status = (int)$this->anfrage($url, $token, 'PUT', $p, $kopf)['status']; } catch (PraxisherzUnklar) { $status = 408; }
        $konflikt = in_array($status, [409, 412], true);
        if (!$konflikt && !self::statusUnklar($status)) throw new RuntimeException('T2med hat die Änderung abgelehnt (HTTP ' . $status . ').', $status);
        try { $da = $this->kontaktLesen($url, $token, $patientId); } catch (RuntimeException) { $da = null; }
        if ($da === null) throw new RuntimeException($konflikt ? 'Der Patient wurde in T2med inzwischen geändert. Bitte frisch aus der Patientenakte öffnen und erneut übernehmen.'
            : 'Ob T2med die neuen Kontaktdaten gespeichert hat, ließ sich nicht prüfen. Bitte erneut übernehmen: Was dort schon steht, wird nicht noch einmal eingetragen.');
        [, $rest] = self::kontaktPlan($da, $telefon, $email, $zusatz);
        if ($rest) {
            if ($status >= 300 && !$konflikt) throw new RuntimeException('T2med hat die neuen Kontaktdaten nicht gespeichert (HTTP ' . $status . ').', $status);
            throw new PraxisherzKontaktFrage($rest, true);
        }
        return ['telefon' => isset($offen['telefon']), 'email' => isset($offen['email'])];
    }

    /** Letzter HTTP-Status von kontaktLesen(). */
    private int $kontaktStatus = 0;

    /** Patient frisch lesen (GET /Patient/<id>); null = keine brauchbare Antwort. */
    private function kontaktLesen(string $url, string $token, string $id): ?array {
        $a = $this->anfrage($url, $token);
        $this->kontaktStatus = (int)$a['status'];
        return $a['status'] === 200 && is_array($a['body']) && ($a['body']['resourceType'] ?? '') === 'Patient' && ($a['body']['id'] ?? '') === $id ? $a['body'] : null;
    }

    /**
     * Was für neue Kontaktdaten am Patienten zu ändern ist: die neue Liste „telecom“ und je Angabe, die dort noch fehlt, der neue und der bisherige Wert ('' = nichts
     * derselben Art). Ersetzt wird die Angabe, die auch patient() zuerst nennt.
     * @return array{0:array, 1:array<string, array{neu:string, alt:string}>}
     */
    private static function kontaktPlan(array $p, string $telefon, string $email, array $zusatz): array {
        $telecom = is_array($p['telecom'] ?? null) ? array_values($p['telecom']) : [];
        $offen = [];
        foreach (['telefon' => ['phone', $telefon], 'email' => ['email', $email]] as $art => [$system, $wert]) {
            if ($wert === '') continue;
            $stelle = null; $da = false; $rang = PHP_INT_MAX;
            $gleich = self::kontaktForm($art, $wert);
            foreach ($telecom as $i => $c) {
                if (!is_array($c) || ($c['use'] ?? '') === 'old' || !in_array($c['system'] ?? '', $art === 'telefon' ? ['phone', 'sms'] : [$system], true)) continue;
                $w = trim((string)($c['value'] ?? ''));
                $r = (int)($c['rank'] ?? PHP_INT_MAX);
                if (self::kontaktForm($art, $w) === $gleich) $da = true;
                elseif (($stelle === null || $r < $rang) && ($art === 'email' || (PraxisherzModul::handy($w) !== '') === (PraxisherzModul::handy($wert) !== ''))) { $stelle = $i; $rang = $r; }
            }
            if ($da) continue;
            $offen[$art] = ['neu' => $wert, 'alt' => $stelle === null ? '' : trim((string)$telecom[$stelle]['value'])];
            if ($stelle === null || in_array($art, $zusatz, true)) $telecom[] = ['system' => $system, 'value' => $wert, 'use' => 'home'];
            else $telecom[$stelle]['value'] = $wert;
        }
        return [$telecom, $offen];
    }

    /** Welche bekannte Angabe von T2med (Patient aus patient()) würde dieser Wert ersetzen? Handy nur Handy, Festnetz nur Festnetz; '' = keine. */
    public static function kontaktAlt(string $art, string $wert, array $patient): string {
        $handy = PraxisherzModul::handy($wert) !== '';
        foreach ([(string)($patient[$art] ?? ''), ...array_filter((array)($patient[$art === 'email' ? 'emails' : 'telefone'] ?? []), 'is_string')] as $w) {
            if ($w !== '' && ($art === 'email' || (PraxisherzModul::handy($w) !== '') === $handy)) return $w;
        }
        return '';
    }

    /** Telefonnummer bzw. E-Mail-Adresse in vergleichbarer Form (0170 1234567 = +49 170 1234567, Groß- und Kleinschreibung egal). */
    public static function kontaktForm(string $art, string $wert): string {
        if ($art === 'email') return mb_strtolower(trim($wert));
        $n = (string)preg_replace('/(?!^\+)\D/', '', (string)preg_replace('/\(0\)/', '', trim($wert)));
        return (string)preg_replace(['/^00/', '/^0/'], ['+', '+49'], $n);
    }

    /** DocumentReference (Profil „Anhang“, Integrationsleitfaden 1.10) mit beliebigem Inhalt; Module setzen nur Beschreibung und Dateinamen. */
    public static function anhangRessource(string $kontext, string $inhalt, string $beschreibung, string $dateiname, int $zeit, string $typ = 'application/pdf'): array {
        $iso = date('c', $zeit);
        return ['resourceType' => 'DocumentReference', 'meta' => ['profile' => [self::ANHANG]],
            'identifier' => [['system' => self::KONTEXT, 'value' => $kontext]], 'status' => 'current', 'date' => $iso,
            'description' => mb_substr($beschreibung, 0, 200),
            'content' => [['attachment' => ['contentType' => $typ, 'title' => $dateiname, 'creation' => $iso, 'data' => base64_encode($inhalt)]]]];
    }

    /**
     * Kontext ohne Aufruf aus der Akte (Device Flow, Basis ab 0.22.0-beta.213): Patient nach Name und Geburtsdatum suchen
     * (GET /Patient?family&given&birthdate), nur bei genau einem Treffer mit derselben Patientennummer; Arztrolle über die LANR
     * (GET /Practitioner?identifier), Betriebsstätte über GET /Organization?practitioner (bei mehreren nach der BSNR); dann
     * POST /Encounter (createKontext, ab T2med 26.10) und zur Sicherheit GET /Patient?identifier=<kontext> (muss derselbe Patient sein).
     * $zugang = PraxisherzModul::t2medZugang(), $patient mit nachname, vorname, geburtsdatum (JJJJ-MM-TT), nummer. Kennt das Modul die
     * T2med-ID des Patienten ('pid', aus einem früheren Aufruf aus der Akte), wird er stattdessen direkt gelesen (GET /Patient/{id}) und
     * muss im Geburtsdatum (und, falls angegeben, in der Patientennummer) übereinstimmen. Kennt das Modul weder Nummer noch ID (z. B.
     * gedruckte Rechnung mit Name und Geburtsdatum), muss es 'pruefen' => callable(array $p): bool mitgeben (genauer Namensvergleich);
     * dann gilt nur genau ein Treffer mit demselben Geburtsdatum, für den die Prüfung zutrifft (Basis ab 0.22.0-beta.218). Liefert die Kontext-ID
     * und den Patienten (patientLesen); wirft mit verständlicher Meldung. Jeder Schritt einzeln, keine Massenabfrage.
     * In der Akte steht danach noch nichts: ein Fehler hier ist nie „ungeklärt“ (kein PraxisherzUnklar). Passt der Patient nicht (nicht gefunden,
     * nicht eindeutig, andere Nummer, anderes Geburtsdatum), ist es eine PraxisherzPatientUnpassend: dann auch auf keinem anderen Weg ablegen.
     * @return array{kontext:string,patient:array}
     */
    public function kontextOhneAkte(array $zugang, array $patient): array {
        try { return $this->kontextAnlegen($zugang, $patient); }
        catch (PraxisherzUnklar $e) { throw new RuntimeException('T2med hat keinen Kontext angelegt (' . ($e->getCode() > 99 ? 'HTTP ' . $e->getCode() : 'keine Antwort') . ').', $e->getCode()); }
    }

    private function kontextAnlegen(array $zugang, array $patient): array {
        $token = (string)($zugang['token'] ?? '');
        if ($token === '') throw new RuntimeException('Die Anmeldung ohne Aufruf aus der Akte ist nicht eingerichtet (Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte).');
        $lanr = (string)($zugang['lanr'] ?? '');
        if (!preg_match('/^\d{9}$/D', $lanr)) throw new RuntimeException('Für Einträge ohne Aufruf aus der Akte fehlt die LANR (Einrichtung → T2med → LANR und BSNR).');
        $nummer = ltrim(trim((string)($patient['nummer'] ?? '')), '0');
        $pid = (string)($patient['pid'] ?? '');
        if ($pid !== '' && !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $pid)) $pid = '';
        $pruefen = $patient['pruefen'] ?? null;
        if (!is_callable($pruefen)) $pruefen = null;
        if ($nummer !== '' && !preg_match('/^[1-9][0-9]{0,11}$/D', $nummer)) $nummer = '';
        if ($pid === '' && $nummer === '' && $pruefen === null)
            throw new RuntimeException('Ohne Patientennummer legt Praxisherz nichts ohne Aufruf aus der Akte ab. Bitte den Patienten aus T2med öffnen.');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)($patient['geburtsdatum'] ?? ''))) throw new RuntimeException('Ohne Geburtsdatum legt Praxisherz nichts ohne Aufruf aus der Akte ab.');
        $basis = $this->basisUrl();
        $liste = function (array $a, string $typ): array {
            if ($a['status'] !== 200) throw new RuntimeException('T2med hat die Suche abgelehnt (HTTP ' . $a['status'] . ').' . ($a['status'] === 401 || $a['status'] === 403 ? ' Bitte die Anmeldung (Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte) und den Schlüssel (Einrichtung → T2med → API-Schlüssel) prüfen.' : ''));
            $b = $a['body']; $r = [];
            if (($b['resourceType'] ?? '') === $typ) $r[] = $b;
            elseif (($b['resourceType'] ?? '') === 'Bundle') foreach ($b['entry'] ?? [] as $e) if (($e['resource']['resourceType'] ?? '') === $typ) $r[] = $e['resource'];
            return $r;
        };
        $treffer = [];
        if ($pid !== '') {
            $a = $this->anfrage($basis . '/Patient/' . rawurlencode($pid), $token);
            if ($a['status'] === 404) throw new PraxisherzPatientUnpassend('Den Patienten gibt es in T2med nicht (mehr). Bitte aus T2med öffnen.');
            foreach ($liste($a, 'Patient') as $r) {
                $p = self::patientLesen($r);
                if ($p['id'] === $pid && $p['geburtsdatum'] !== '' && $p['geburtsdatum'] === ($patient['geburtsdatum'] ?? '') && ($nummer === '' || $p['nummer'] === $nummer)
                    && ($pruefen === null || $pruefen($p) === true)) $treffer[$pid] = $p;
            }
            if (!$treffer) throw new PraxisherzPatientUnpassend('Geburtsdatum oder Patientennummer passen nicht zum Patienten in T2med. Nichts abgelegt; bitte aus T2med öffnen.');
        } else foreach ($liste($this->anfrage($basis . PraxisherzT2med::patientSuche((string)($patient['nachname'] ?? ''), (string)($patient['vorname'] ?? ''), (string)($patient['geburtsdatum'] ?? '')), $token), 'Patient') as $r) {
            $p = self::patientLesen($r);
            if (($nummer === '' || $p['nummer'] === $nummer) && $p['geburtsdatum'] === $patient['geburtsdatum'] && preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $p['id'])
                && ($pruefen === null || $pruefen($p) === true)) $treffer[$p['id']] = $p;
        }
        if (count($treffer) !== 1) throw new PraxisherzPatientUnpassend(count($treffer) === 0
            ? 'In T2med gibt es keinen Patienten mit diesem Namen, Geburtsdatum' . ($nummer !== '' ? ' und dieser Patientennummer' : '') . '. Bitte den Patienten aus T2med öffnen.'
            : 'Der Patient ist in T2med nicht eindeutig. Bitte aus T2med öffnen.');
        $p = reset($treffer);
        $aerzte = $liste($this->anfrage($basis . PraxisherzT2med::arztSuche('', $lanr), $token, 'GET', null, [], ''), 'Practitioner');
        if (count($aerzte) !== 1 || !is_string($aerzte[0]['id'] ?? null)) throw new RuntimeException('Zur LANR gibt es in T2med ' . (count($aerzte) ? 'mehrere Arztrollen' : 'keine Arztrolle') . '. Bitte prüfen (Einrichtung → T2med → LANR und BSNR).');
        $arzt = $aerzte[0]['id'];
        $orte = $liste($this->anfrage($basis . PraxisherzT2med::ortSuche($arzt), $token, 'GET', null, [], ''), 'Organization');
        $bsnr = (string)($zugang['bsnr'] ?? '');
        if ($bsnr !== '') $orte = array_values(array_filter($orte, static function ($o) use ($bsnr) {
            foreach ((array)($o['identifier'] ?? []) as $i) if (is_array($i) && ($i['value'] ?? '') === $bsnr) return true;
            return false;
        }));
        if (count($orte) !== 1 || !is_string($orte[0]['id'] ?? null))
            throw new RuntimeException(count($orte) ? 'Der Arzt arbeitet in mehreren Betriebsstätten: bitte die BSNR eintragen (Einrichtung → T2med → LANR und BSNR).' : 'Zur LANR' . ($bsnr !== '' ? ' und BSNR' : '') . ' gibt es in T2med keine Betriebsstätte. Bitte prüfen (Einrichtung → T2med → LANR und BSNR).');
        $a = $this->anfrage($basis . '/Encounter', $token, 'POST', PraxisherzT2med::kontextRessource($p['id'], $arzt, $orte[0]['id']), [], PraxisherzT2med::ENCOUNTER_PROFIL);
        $kontext = PraxisherzT2med::kontextAusLocation((string)($a['location'] ?? '')) ?? (($a['body']['resourceType'] ?? '') === 'Encounter' && is_string($a['body']['id'] ?? null) ? $a['body']['id'] : null);
        if ($a['status'] < 200 || $a['status'] > 299 || $kontext === null) {
            static::antwortPruefen($a['status'] >= 200 && $a['status'] < 300 ? 502 : $a['status'], $a['body']);
            throw new RuntimeException('T2med hat keinen Kontext angelegt.');
        }
        self::kontextPruefen($kontext);
        $kontrolle = $this->patient($kontext, $token);
        if ($kontrolle['id'] !== $p['id']) throw new PraxisherzPatientUnpassend('Der neue Kontext gehört zu einem anderen Patienten. Nichts abgelegt.');
        return ['kontext' => $kontext, 'patient' => $kontrolle];
    }

    /** Titel ohne Steuerzeichen bzw. als Dateiname (nur einfache Zeichen, höchstens 80). */
    public static function titel(string $titel, string $ersatz): string {
        return trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $titel) ?? '') ?: $ersatz;
    }
    public static function dateiname(string $titel, string $endung): string {
        return mb_substr(trim(preg_replace('/[^A-Za-z0-9ÄÖÜäöüß _.-]+/u', '', $titel) ?? '') ?: 'dokument', 0, 80) . $endung;
    }

    /** DocumentReference für ein PDF (Module überschreiben die Beschreibung). */
    public static function dokumentRessource(string $kontext, string $pdf, string $titel, int $zeit): array {
        $titel = self::titel($titel, 'Dokument');
        return self::anhangRessource($kontext, $pdf, $titel, self::dateiname($titel, '.pdf'), $zeit);
    }

    /** Legt ein PDF in der T2med-Akte des Kontexts ab (POST DocumentReference). Wirft mit verständlicher Meldung. */
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void {
        self::kontextPruefen($kontext);
        if (!str_starts_with($pdf, '%PDF-') || strlen($pdf) > 10 * 1024 * 1024) throw new InvalidArgumentException('Das PDF ist ungültig oder zu groß.');
        $a = $this->anfrage($this->basisUrl() . '/DocumentReference', $token, 'POST', static::dokumentRessource($kontext, $pdf, $titel, $zeit), [], '');
        static::antwortPruefen($a['status'], $a['body']);
    }

    /** Schickt eine Transaktion (Bundle) an T2med; jeder Teil muss angenommen sein, sonst Ausnahme mit Grund (nur teils angenommen = PraxisherzUnklar). */
    public function transaktionSenden(string $token, array $bundle): void {
        $a = $this->anfrage($this->basisUrl(), $token, 'POST', $bundle, [], '');
        $body = $a['body'];
        $teile = is_array($body) && ($body['resourceType'] ?? '') === 'Bundle' && is_array($body['entry'] ?? null) && $body['entry'] ? $body['entry'] : null;
        if ($a['status'] >= 200 && $a['status'] < 300 && $teile !== null) {
            $angenommen = 0; $nein = null;
            foreach ($teile as $teil) {
                $antwort = is_array($teil['response'] ?? null) ? $teil['response'] : [];
                try { static::antwortPruefen((int)($antwort['status'] ?? 0) ?: 500, $antwort['outcome'] ?? null); $angenommen++; }
                catch (RuntimeException $x) { if (!$nein instanceof PraxisherzUnklar) $nein = $x; }
            }
            if ($nein === null) return;
            // Teils angenommen, teils abgelehnt (dürfte es bei einer Transaktion nicht geben): Ein Teil kann in der Akte stehen, also nicht noch einmal senden.
            if ($angenommen && !$nein instanceof PraxisherzUnklar) throw new PraxisherzUnklar('T2med hat nur einen Teil der Einträge angenommen: bitte zuerst in der Akte nachsehen. ' . $nein->getMessage(), $nein->getCode());
            throw $nein;
        }
        static::antwortPruefen($a['status'] >= 200 && $a['status'] < 300 ? 502 : $a['status'], $body);
    }

    /** Erste Fehlermeldung eines OperationOutcome (ohne Steuerzeichen, höchstens 160 Zeichen; '' = ohne Text) oder null = kein Fehler. */
    public static function fehlerText(mixed $body): ?string {
        if (!is_array($body) || ($body['resourceType'] ?? '') !== 'OperationOutcome') return null;
        foreach ((array)($body['issue'] ?? []) as $i) {
            if (!is_array($i) || !in_array($i['severity'] ?? '', ['fatal', 'error'], true)) continue;
            $t = (string)($i['details']['text'] ?? $i['diagnostics'] ?? '');
            return mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $t) ?? ''), 0, 160);
        }
        return null;
    }

    /** 2xx ohne Fehler im OperationOutcome = angenommen; sonst Ausnahme mit Grund (ohne Patientendaten, höchstens 160 Zeichen von T2med). */
    public static function antwortPruefen(int $status, mixed $body): void {
        $detail = self::fehlerText($body);
        if ($status >= 200 && $status < 300 && $detail === null) return;
        $grund = match (true) {
            $status === 401, $status === 403 => 'T2med lehnt den Zugriff ab (Aufruf älter als 4 Stunden oder API-Schlüssel falsch). Bitte frisch aus der Patientenakte öffnen und erneut ablegen; hilft das nicht, den Schlüssel prüfen (Einrichtung → T2med → API-Schlüssel).',
            $status === 413 => 'Das PDF ist für T2med zu groß.',
            self::statusUnklar($status) => 'T2med hat den Eintrag nicht angenommen (HTTP ' . $status . '). Ob er trotzdem gespeichert ist, ist unklar: bitte zuerst in der Akte nachsehen.',
            default => 'T2med hat den Eintrag nicht angenommen (HTTP ' . $status . ').',
        };
        $text = $grund . ($detail !== null && $detail !== '' ? ' Auskunft von T2med: ' . $detail : '');
        throw self::statusUnklar($status) ? new PraxisherzUnklar($text, $status) : new RuntimeException($text, $status);
    }

    /**
     * Eine Anfrage an T2med. Bei Körper wird er als JSON geschickt (Content-Type application/fhir+json, sofern nicht in $mehr).
     * $profil = Kopf X-FHIR-Profile ('' = ohne). Tests überschreiben diese Methode.
     * @return array{status:int,body:mixed,location?:string}
     */
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = self::PATIENT): array {
        $key = (string)($this->v['api_key'] ?? '');
        if ($key === '') throw new RuntimeException(self::OHNE_SCHLUESSEL);
        $senden = $body !== null && $methode !== 'GET';
        $hatTyp = false;
        foreach ($mehr as $z) if (stripos((string)$z, 'content-type:') === 0) $hatTyp = true;
        $kopf = array_merge(['Accept: application/fhir+json', 'Authorization: Bearer ' . $token, 'X-API-Key: ' . $key],
            $profil !== '' ? ['X-FHIR-Profile: ' . $profil] : [], ['X-TreatWarningAsError: true'],
            ($senden || static::PREFER_LESEN) ? ['Prefer: return=OperationOutcome'] : [], ['User-Agent: ' . static::AGENT],
            $senden && !$hatTyp ? ['Content-Type: application/fhir+json'] : [], $mehr);
        $roh = ''; $zuGross = false; $grenze = static::GRENZE; $location = '';
        // Denselben Griff weiterverwenden: curl_reset() löscht die Einstellungen, behält aber offene Verbindungen, TLS-Sitzungen und Namensauflösung.
        if ($this->griff === null) $this->griff = curl_init();
        else curl_reset($this->griff);
        $curl = $this->griff;
        $opt = [CURLOPT_URL => $url, CURLOPT_HTTPHEADER => $kopf, CURLOPT_ENCODING => '', CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $senden ? static::ZEIT_SCHREIBEN : static::ZEIT_LESEN,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $z) use (&$location): int {
                if (stripos($z, 'location:') === 0) $location = trim(substr($z, 9));
                return strlen($z);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $c) use (&$roh, &$zuGross, $grenze): int {
                if (strlen($roh) + strlen($c) > $grenze) { $zuGross = true; return 0; }
                $roh .= $c; return strlen($c);
            }];
        if ($senden) $opt += [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_POSTFIELDS => (string)json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        if ($this->caDatei !== '') $opt[CURLOPT_CAINFO] = $this->caDatei;
        if (!empty($this->v['pin']) && $this->caDatei !== '') {
            $opt[CURLOPT_PINNEDPUBLICKEY] = self::pin($this->caDatei);
            $opt[CURLOPT_SSL_VERIFYHOST] = 0;
        }
        curl_setopt_array($curl, $opt);
        curl_exec($curl);
        $fehler = curl_errno($curl); $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $this->zeiten = self::zeitenVon($curl);
        if ($fehler || $zuGross) {
            // Schreibende Anfrage, die T2med vielleicht schon bekommen hat: Ausgang ungeklärt, nie von selbst auf anderem Weg wiederholen.
            if ($senden && ($zuGross || !self::vorDemSenden($curl, $fehler))) throw new PraxisherzUnklar(PraxisherzUnklar::MELDUNG . ' (cURL ' . $fehler . ')', self::KEINE_VERBINDUNG);
            throw new RuntimeException('T2med ist nicht erreichbar oder das Zertifikat passt nicht (cURL ' . $fehler . '). Bitte die Adresse (Einrichtung → T2med → FHIR-Adresse) und das Zertifikat (Einrichtung → T2med → Zertifikat) prüfen.', self::KEINE_VERBINDUNG);
        }
        $json = json_decode($roh, true);
        return ['status' => $status, 'body' => is_array($json) ? $json : null, 'location' => mb_substr($location, 0, 500)];
    }

    /** Ausnahme-Code: Verbindung zu T2med kam nicht zustande bzw. brach ab (sonst ist der Code der HTTP-Status der Ablehnung). */
    public const KEINE_VERBINDUNG = 1;

    /**
     * Scheiterte die Anfrage sicher, bevor etwas bei T2med ankam? Namensauflösung, Verbindungsaufbau, TLS und Zertifikat – auch die Zeitgrenze
     * dabei: cURL setzt den Zeitpunkt „Senden beginnt“ (PRETRANSFER) erst nach dem Verbindungsaufbau. Auch die Kasse (HttpClient) nimmt diese Prüfung.
     */
    public static function vorDemSenden(\CurlHandle $c, int $fehler): bool {
        return in_array($fehler, [CURLE_UNSUPPORTED_PROTOCOL, CURLE_URL_MALFORMAT, CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR,
            CURLE_SSL_CACERT, CURLE_SSL_CACERT_BADFILE, CURLE_SSL_PINNEDPUBKEYNOTMATCH], true) || (int)curl_getinfo($c, CURLINFO_PRETRANSFER_TIME_T) === 0;
    }

    /** HTTP-Status, nach dem offen ist, ob T2med gespeichert hat: Zeitablauf (408), Serverfehler (5xx) und „angenommen“ mit unklarer Antwort (2xx). */
    public static function statusUnklar(int $status): bool { return $status === 408 || $status >= 500 || ($status >= 200 && $status < 300); }

    /** Zeitpunkte einer cURL-Anfrage in Millisekunden ab Beginn (gleich in der Kasse: HttpClient::zeitenVon). */
    public static function zeitenVon(\CurlHandle $c): array {
        $ms = static fn(int $was): int => (int)round((int)curl_getinfo($c, $was) / 1000);
        return ['dns' => $ms(CURLINFO_NAMELOOKUP_TIME_T), 'verbindung' => $ms(CURLINFO_CONNECT_TIME_T), 'tls' => $ms(CURLINFO_APPCONNECT_TIME_T),
            'antwort' => $ms(CURLINFO_STARTTRANSFER_TIME_T), 'gesamt' => $ms(CURLINFO_TOTAL_TIME_T)];
    }

    /** Bindung an den öffentlichen Schlüssel des Zertifikats (sha256//…). */
    protected static function pin(string $datei): string {
        $pem = (string)@file_get_contents($datei, false, null, 0, 65537);
        $cert = @openssl_x509_read($pem);
        $key = $cert === false ? false : @openssl_pkey_get_public($cert);
        $d = $key === false ? false : openssl_pkey_get_details($key);
        $der = is_array($d) ? base64_decode(str_replace(['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\r", "\n"], '', (string)($d['key'] ?? '')), true) : false;
        if (!$der) throw new RuntimeException('Das Zertifikat von T2med fehlt oder ist nicht lesbar. Bitte neu abrufen und übernehmen (Einrichtung → T2med → Zertifikat).');
        return 'sha256//' . base64_encode(hash('sha256', $der, true));
    }
}

/**
 * GDT-Weg zu T2med (core_api 9, Basis ab 0.22.0-beta.321): ein Auftrag von T2med als GDT-Datei (Satzart 6302) und das Ergebnis als GDT-Datei
 * (Satzart 6310, Befundtext und PDF als Anhang). Eingeschaltet je Modul unter Einrichtung → T2med → Zugang je Modul, unabhängig von FHIR.
 * In die Akte schreiben die Module nicht direkt hierüber, sondern über PraxisherzRueckweg::ablegen() (FHIR, sonst Device Flow, sonst GDT).
 *
 * Hin: T2med schreibt am Arbeitsplatz <PHxx>T2MD.gdt, der Praxisherz-Agent liest sie und schickt sie mit der Aktion an /starter/<modul>
 * (Feld „gdt“ = Datei in Base64, „arbeitsplatz“ = Kennung des PCs). Das Modul legt mit anlegen() einen Kontext „gdt-<Kennung>“ an
 * (wie ein T2med-Kontext, aber ohne Token) und merkt Patient, Aktion und Arbeitsplatz 24 Stunden in seinem Datenordner.
 * Zurück: ablegen() mit diesem Kontext (oder senden() mit Patient und Aktion) legt einen Auftrag in den Ordner der Basis; die Basis
 * baut daraus die Datei T2MD<PHxx>.gdt und gibt sie samt PDF dem Agent des Arbeitsplatzes (ohne Arbeitsplatz: dem nächsten, der fragt).
 * Format des Auftrags: docs/MODUL-SCHNITTSTELLE.md („GDT-Weg“).
 */
final class PraxisherzGdt {
    public const PRAEFIX = 'gdt-';
    public const MAX = 16384;                    // Größe einer Auftragsdatei von T2med (Bytes)
    public const GUELTIG = 86400;                // so lange gilt ein Kontext aus GDT für die Rückgabe
    public const TEXT_MAX = 20000;
    /** Titel des Ergebnisses (6227, 6304): Benennungen in Dokumente sind bis 150 Zeichen lang (vorher 60, schnitt Titel ab; Basis beta.340). */
    public const TITEL_MAX = 160;
    public const PDF_MAX = 8 * 1024 * 1024;
    /** Umlaute in IBM-Zeichensatz 437 (GDT-Zeichensatz 2); andere Zeichen über 127 werden „?“. */
    private const CP437 = ["\x84" => 'ä', "\x94" => 'ö', "\x81" => 'ü', "\x8E" => 'Ä', "\x99" => 'Ö', "\x9A" => 'Ü', "\xE1" => 'ß', "\x82" => 'é', "\x8A" => 'è', "\x85" => 'à'];

    /**
     * Haken „GDT“ und „FHIR mit Aufruf“ dieses Moduls (Einrichtung → T2med → Zugang je Modul); beide können zugleich an sein. Ohne das Feld
     * „gdt“ (ältere Verteilung) gilt „weg“: gdt = nur GDT. Ohne Angabe der Basis: FHIR.
     * @return array{gdt:bool,fhir:bool}
     */
    public static function haken(PraxisherzModul $k): array {
        $z = $k->verbindung('t2med_zugang') ?? [];
        if (array_key_exists('gdt', $z)) return ['gdt' => $z['gdt'] === true, 'fhir' => ($z['aufruf'] ?? false) === true];
        $gdt = ($z['weg'] ?? '') === 'gdt';
        return ['gdt' => $gdt, 'fhir' => !$gdt && ($z['aufruf'] ?? true) === true];
    }

    /** Ist GDT für dieses Modul eingeschaltet? */
    public static function an(PraxisherzModul $k): bool { return self::haken($k)['gdt']; }

    /** Ist GDT der einzige Aufruf aus T2med? Dann 'gdt', sonst 'fhir' (früheres Feld „weg“, für Module mit älterer Fassung). */
    public static function weg(PraxisherzModul $k): string {
        $h = self::haken($k);
        return $h['gdt'] && !$h['fhir'] ? 'gdt' : 'fhir';
    }

    /**
     * Art eines Aufrufs des Starters: true = Auftrag als GDT-Datei (dann anlegen()), false = Aufruf mit FHIR-Kontext. Beide gehen nebeneinander;
     * wirft InvalidArgumentException, wenn gerade diese Art für das Modul ausgeschaltet ist.
     */
    public static function istAufruf(PraxisherzModul $k, array $eingabe): bool {
        $gdt = array_key_exists('gdt', $eingabe);
        $h = self::haken($k);
        if ($gdt && !$h['gdt']) throw new InvalidArgumentException('T2med hat eine GDT-Datei geschickt, GDT ist für dieses Modul aber ausgeschaltet (Einrichtung → T2med → Zugang je Modul).');
        if (!$gdt && !$h['fhir']) throw new InvalidArgumentException('Der Aufruf über FHIR ist für dieses Modul ausgeschaltet (Einrichtung → T2med → Zugang je Modul).' . ($h['gdt'] ? ' Bitte in T2med das GDT-Gerät von Praxisherz benutzen.' : ''));
        return $gdt;
    }

    /** GDT-Datei zerlegen: Liste [Feldkennung, Wert] mit Werten in UTF-8. Zeichensatz nach Feld 9206 (1 = 7 Bit, 2 = IBM 437, 3 = ISO 8859-1/CP-1252). */
    public static function felder(string $roh): array {
        if ($roh === '' || strlen($roh) > self::MAX) throw new InvalidArgumentException('Die GDT-Datei von T2med ist leer oder zu groß.');
        $zeilen = [];
        foreach (preg_split('/\r\n|\n|\r/', $roh) ?: [] as $z) {
            if ($z === '' || $z === "\x1a") continue;
            if (!preg_match('/^(\d{3})(\d{4})(.*)$/sD', $z, $m)) throw new InvalidArgumentException('Die GDT-Datei von T2med ist nicht lesbar.');
            $zeilen[] = [$m[2], $m[3]];
        }
        $zs = '2';
        foreach ($zeilen as [$f, $w]) if ($f === '9206') $zs = trim($w);
        foreach ($zeilen as &$z) {
            $w = $z[1];
            if (!mb_check_encoding($w, 'ASCII')) {
                $w = match ($zs) {
                    '3' => mb_convert_encoding($w, 'UTF-8', 'Windows-1252'),
                    '2' => self::cp437($w),
                    default => (string)preg_replace('/[\x80-\xff]/', '?', $w),
                };
            }
            $z[1] = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $w));
        }
        return $zeilen;
    }

    private static function cp437(string $w): string {
        $out = '';
        foreach (str_split($w) as $c) $out .= ord($c) < 128 ? $c : (self::CP437[$c] ?? '?');
        return $out;
    }

    /**
     * Auftrag von T2med lesen (Satzart 6302 „Neue Untersuchung anfordern“, auch 6301 „Stammdaten übermitteln“).
     * @return array{satz:string,telefon:string,telefone:list<string>,email:string,nummer:string,vorname:string,nachname:string,name:string,geburtsdatum:string,geschlecht:string,empfaenger:string,absender:string,verfahren:string}
     */
    public static function lesen(string $roh): array {
        $w = [];
        foreach (self::felder($roh) as [$f, $x]) if (!isset($w[$f])) $w[$f] = $x;
        $satz = $w['8000'] ?? '';
        if (!in_array($satz, ['6302', '6301'], true)) throw new InvalidArgumentException('Die GDT-Datei von T2med ist kein Untersuchungsauftrag (Satzart ' . mb_substr($satz, 0, 4) . ').');
        $nr = ltrim($w['3000'] ?? '', '0');
        if (!preg_match('/^[1-9][0-9]{0,11}$/D', $nr)) throw new InvalidArgumentException('Die GDT-Datei von T2med enthält keine gültige Patientennummer.');
        $geb = '';
        if (preg_match('/^(\d{2})(\d{2})(\d{4})$/D', $w['3103'] ?? '', $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) $geb = $m[3] . '-' . $m[2] . '-' . $m[1];
        $g = strtoupper($w['3110'] ?? '');
        $geschlecht = match ($g) { '1', 'M' => 'male', '2', 'W', 'F' => 'female', 'D' => 'other', default => 'unknown' };
        $vor = mb_substr($w['3102'] ?? '', 0, 80);
        $nach = mb_substr($w['3101'] ?? '', 0, 80);
        if ($nach === '') throw new InvalidArgumentException('Die GDT-Datei von T2med enthält keinen Namen.');
        $kennung = static fn(string $x): string => preg_match('/^[A-Za-z0-9_]{1,8}$/D', $x) ? $x : '';
        // Telefon und E-Mail schickt T2med nur, wenn beim Gerät eingeschaltet (3618 Mobiltelefon, 3626 Telefon, 3619 E-Mail; im Auftrag von T2med gesehen).
        $tel = array_values(array_filter([$w['3618'] ?? '', $w['3626'] ?? ''], static fn(string $x): bool => (bool)preg_match('/^[0-9 +()\/.-]{3,40}$/D', $x)));
        $mail = strlen($w['3619'] ?? '') <= 254 && filter_var($w['3619'] ?? '', FILTER_VALIDATE_EMAIL) ? (string)$w['3619'] : '';
        return ['satz' => $satz, 'telefon' => $tel[0] ?? '', 'telefone' => $tel, 'email' => $mail, 'nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'name' => mb_substr(trim($vor . ' ' . $nach), 0, 80),
            'geburtsdatum' => $geb, 'geschlecht' => $geschlecht, 'empfaenger' => $kennung($w['8315'] ?? ''), 'absender' => $kennung($w['8316'] ?? ''),
            'verfahren' => $kennung($w['8402'] ?? '')];
    }

    public static function istKontext(string $kontext): bool { return (bool)preg_match('/^gdt-[0-9a-f]{32}$/D', $kontext); }

    private static function datei(string $daten, string $kontext): string {
        if (!self::istKontext($kontext)) throw new InvalidArgumentException('Ungültiger GDT-Kontext.');
        return rtrim($daten, '/') . '/gdt/' . substr($kontext, 4) . '.json';
    }

    /**
     * Aufruf des Starters mit GDT-Datei annehmen: liest den Auftrag, merkt Patient, Aktion und Arbeitsplatz unter einem neuen Kontext.
     * $daten = Datenordner des Moduls. Liefert ['kontext' => 'gdt-…', 'patient' => wie PraxisherzFhir::patientLesen (ohne Kontaktdaten)].
     */
    public static function anlegen(PraxisherzModul $k, string $daten, array $eingabe, ?int $jetzt = null): array {
        $jetzt ??= time();
        $roh = is_string($eingabe['gdt'] ?? null) ? base64_decode($eingabe['gdt'], true) : false;
        if ($roh === false) throw new InvalidArgumentException('Die GDT-Datei von T2med fehlt.');
        $a = self::lesen($roh);
        $aktion = is_string($eingabe['aktion'] ?? null) && preg_match('/^[a-z][a-z0-9-]{0,30}$/D', $eingabe['aktion']) ? $eingabe['aktion'] : $k->id;
        $platz = is_string($eingabe['arbeitsplatz'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $eingabe['arbeitsplatz']) ? $eingabe['arbeitsplatz'] : '';
        $patient = ['id' => '', 'nummer' => $a['nummer'], 'name' => $a['name'], 'vorname' => $a['vorname'], 'nachname' => $a['nachname'],
            'geschlecht' => $a['geschlecht'], 'geburtsdatum' => $a['geburtsdatum'], 'telefon' => $a['telefon'], 'email' => $a['email'], 'adresse' => ''];
        $g = self::merken($daten, $aktion, $platz, $patient, $jetzt, $jetzt);
        // Neue Patientennummer: gleich ins Verzeichnis, mit Telefon und E-Mail; bei bekannten nur, was dort noch leer ist (Wünsche des Nutzers 23.12.2026)
        PraxisherzPatienten::neu(['telefone' => $a['telefone']] + $patient, 'GDT-Auftrag aus T2med', false, true);
        return $g;
    }

    /** Kontext „gdt-…“ im Datenordner des Moduls anlegen (Patient, Aktion, Arbeitsplatz); $zeit = Beginn der 24 Stunden. */
    private static function merken(string $daten, string $aktion, string $platz, array $patient, int $zeit, int $jetzt): array {
        $ordner = rtrim($daten, '/') . '/gdt';
        if (!is_dir($ordner) && !@mkdir($ordner, 0700, true) && !is_dir($ordner)) throw new RuntimeException('Ordner für GDT-Aufträge nicht anlegbar.');
        foreach (glob($ordner . '/*.json') ?: [] as $alt) if (!is_link($alt) && (int)@filemtime($alt) < $jetzt - self::GUELTIG) @unlink($alt);
        $kontext = self::PRAEFIX . bin2hex(random_bytes(16));
        $inhalt = json_encode(['aktion' => $aktion, 'platz' => $platz, 'zeit' => $zeit, 'patient' => $patient], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $ziel = self::datei($daten, $kontext);
        if (@file_put_contents($ziel, $inhalt, LOCK_EX) === false) throw new RuntimeException('GDT-Auftrag nicht gespeichert.');
        @chmod($ziel, 0600);
        return ['kontext' => $kontext, 'patient' => $patient];
    }

    /**
     * Patient für die Weitergabe an ein anderes Modul (GDT-Kontext oder Angaben des abgebenden Moduls): nur bekannte Felder, Text gekürzt,
     * Patientennummer und Nachname nötig. Nimmt auch die Schreibweisen der Module an (name statt vorname/nachname, geburt, Geschlecht w/m/d).
     */
    public static function patientPruefen(mixed $p): ?array {
        if (!is_array($p)) return null;
        if (!is_string($p['nachname'] ?? null) || trim($p['nachname']) === '') {
            $teile = preg_split('/\s+/u', trim(is_string($p['name'] ?? null) ? $p['name'] : '')) ?: [];
            $p['nachname'] = (string)array_pop($teile);
            $p['vorname'] = is_string($p['vorname'] ?? null) && $p['vorname'] !== '' ? $p['vorname'] : implode(' ', $teile);
        }
        if (!isset($p['geburtsdatum']) && is_string($p['geburt'] ?? null)) $p['geburtsdatum'] = $p['geburt'];
        if (!isset($p['telefon']) && is_array($p['telefone'] ?? null)) $p['telefon'] = (string)($p['telefone'][0] ?? '');
        $s = static fn(string $k, int $n) => mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_string($p[$k] ?? null) ? $p[$k] : '')), 0, $n);
        $nr = ltrim($s('nummer', 12), '0');
        if (!preg_match('/^[1-9][0-9]{0,11}$/D', $nr) || $s('nachname', 80) === '') return null;
        $geb = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $s('geburtsdatum', 10)) ? $s('geburtsdatum', 10) : '';
        $g = ['male' => 'male', 'female' => 'female', 'other' => 'other', 'm' => 'male', 'w' => 'female', 'd' => 'other'][(string)($p['geschlecht'] ?? '')] ?? 'unknown';
        $mail = filter_var($s('email', 254), FILTER_VALIDATE_EMAIL) ? $s('email', 254) : '';
        $tel = preg_match('/^[0-9 +()\/.-]{3,40}$/D', $s('telefon', 40)) ? $s('telefon', 40) : '';
        return ['id' => '', 'nummer' => $nr, 'name' => mb_substr(trim($s('vorname', 80) . ' ' . $s('nachname', 80)), 0, 80), 'vorname' => $s('vorname', 80), 'nachname' => $s('nachname', 80),
            'geschlecht' => $g, 'geburtsdatum' => $geb, 'telefon' => $tel, 'email' => $mail, 'adresse' => ''];
    }

    /**
     * Patient, der über GDT in ein anderes Modul kam, in diesem Modul übernehmen (PraxisherzUebergabe, Art „gdt“; Wunsch des Nutzers 17.12.2026):
     * neuer Kontext mit der Aktion dieses Moduls, gleicher Arbeitsplatz, gleiche Frist. Das Ergebnis geht dann als Ergebnis ohne Messauftrag
     * an das GDT-Gerät dieses Moduls (in T2med: „Annahme ohne Messauftrag“, so in den Gerätedateien der Basis). Nur mit eingeschaltetem GDT.
     * $u = Ergebnis von PraxisherzUebergabe::lesen(). Liefert wie anlegen() ['kontext', 'patient'].
     */
    public static function uebernehmen(PraxisherzModul $k, string $daten, array $u, ?int $jetzt = null): array {
        $jetzt ??= time();
        if (!self::an($k)) throw new InvalidArgumentException('Der Patient kam über GDT aus T2med, GDT ist für dieses Modul aber ausgeschaltet. Bitte den Patienten hier aus T2med öffnen.');
        $p = self::patientPruefen($u['patient'] ?? null);
        $bis = (int)($u['bis'] ?? 0);
        if ($p === null || $bis <= $jetzt) throw new InvalidArgumentException('Die Übergabe ist abgelaufen oder unvollständig. Bitte das Gerät in T2med erneut aufrufen.');
        $platz = is_string($u['platz'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $u['platz']) ? $u['platz'] : '';
        return self::merken($daten, $k->id, $platz, $p, min($jetzt, $bis - self::GUELTIG), $jetzt);
    }

    /**
     * Übergabe aus einem anderen Modul (PraxisherzUebergabe::lesen) hier als GDT-Aufruf annehmen (uebernehmen())? Ja, wenn der Patient über GDT
     * kam; eine FHIR-Übergabe bleibt FHIR, außer dieses Modul kann nur GDT.
     */
    public static function alsGdt(PraxisherzModul $k, array $u): bool {
        return ($u['art'] ?? '') === 'gdt' || (isset($u['patient']) && self::weg($k) === 'gdt');
    }

    /** Gemerkter Aufruf zu einem Kontext (Patient, Aktion, Arbeitsplatz) oder null (unbekannt, älter als 24 Stunden). */
    public static function holen(string $daten, string $kontext, ?int $jetzt = null): ?array {
        if (!self::istKontext($kontext)) return null;
        $f = self::datei($daten, $kontext);
        if (is_link($f) || !is_file($f)) return null;
        $d = json_decode((string)@file_get_contents($f), true);
        if (!is_array($d) || !is_array($d['patient'] ?? null) || (int)($d['zeit'] ?? 0) < ($jetzt ?? time()) - self::GUELTIG) return null;
        return $d;
    }

    /** Ergebnis zu einem Kontext aus GDT an T2med zurückgeben (Befundtext, optional PDF). Liefert die Kennung des Auftrags. */
    public static function ablegen(PraxisherzModul $k, string $daten, string $kontext, string $text, string $pdf = '', string $titel = '', ?int $jetzt = null): string {
        $d = self::holen($daten, $kontext, $jetzt);
        if ($d === null) throw new RuntimeException('Der Auftrag aus T2med ist abgelaufen (höchstens 24 Stunden). Bitte das Gerät in T2med erneut aufrufen.');
        return self::senden($k, (string)$d['aktion'], $d['patient'], $text, $pdf, $titel, (string)($d['platz'] ?? ''), $jetzt);
    }

    /**
     * Ist GDT für dieses Modul eingeschaltet und kann die Basis es (Ordner da)?
     */
    public static function aktiv(PraxisherzModul $k): bool {
        return self::an($k) && (string)($k->verbindung('t2med_zugang')['ordner'] ?? '') !== '';
    }

    /**
     * Zurück an T2med: mit Kontext aus GDT an den Auftrag (gleicher PC), sonst als Ergebnis ohne Auftrag nach Patientennummer.
     * $patient: nummer, nachname, vorname, geburtsdatum (JJJJ-MM-TT), geschlecht – nur ohne Kontext nötig.
     */
    public static function zurueck(PraxisherzModul $k, string $daten, string $kontext, array $patient, string $aktion, string $text, string $pdf = '', string $titel = '', string $platz = '', ?int $jetzt = null): string {
        if (self::istKontext($kontext)) return self::ablegen($k, $daten, $kontext, $text, $pdf, $titel, $jetzt);
        return self::senden($k, $aktion, $patient, $text, $pdf, $titel, $platz, $jetzt);
    }

    /**
     * Ergebnis ohne vorherigen Auftrag: Patient braucht mindestens Nummer, Nachname, für den Device Flow auch Vorname und Geburtsdatum. Mit
     * „ohne Aufruf“ (Device Flow) geht es zuerst darüber, sonst als GDT-Datei – die Kette PraxisherzRueckweg ohne FHIR-Kontext. Liefert die
     * Kennung der Datei („fhir-…“, wenn alles über den Device Flow ging).
     * $platz: Arbeitsplatz, dessen Agent die Datei schreibt ('' = nur, wenn die Praxis genau einen Arbeitsplatz mit Agent hat; sonst bleibt sie liegen und wird gemeldet).
     */
    public static function senden(PraxisherzModul $k, string $aktion, array $patient, string $text, string $pdf = '', string $titel = '', string $platz = '', ?int $jetzt = null): string {
        if (!self::an($k)) throw new RuntimeException('GDT ist für dieses Modul ausgeschaltet (Einrichtung → T2med → Zugang je Modul).');
        if ($text === '' && $pdf === '') throw new RuntimeException('Nichts an T2med zu übergeben.');
        $r = PraxisherzRueckweg::ablegen($k, ['patient' => $patient, 'aktion' => $aktion, 'platz' => $platz, 'platz_frei' => true, 'titel' => $titel, 'jetzt' => $jetzt,
            'teile' => PraxisherzRueckweg::teile($text, $pdf, $titel, $jetzt ?? time())]);
        return $r['kennung'] !== '' ? $r['kennung'] : 'fhir-' . bin2hex(random_bytes(8));
    }

    /**
     * PC dieses Browsers für eine GDT-Datei ohne Auftrag (eine Stelle für alle Module): Kennung des Arbeitsplatzes; wirft mit verständlicher
     * Meldung, wenn Praxisherz ihn nicht kennt oder sein Agent sich nicht meldet – sonst holte irgendein PC die Datei ab. $sonst = Nachsatz.
     */
    public static function platzHier(PraxisherzModul $k, string $sonst = ''): string {
        $p = $k->arbeitsplatz();
        if ($p === null || !preg_match('/^[0-9a-f]{16}$/D', $p['id'])) throw new InvalidArgumentException('Per GDT geht es an den PC, an dem Sie arbeiten – Praxisherz kennt diesen PC nicht. Bitte Praxisherz einmal über den Agent öffnen (Aufruf aus T2med oder „Praxisherz öffnen“ am Symbol in der Taskleiste) oder unter Mein Konto → Mein Arbeitsplatz „Diesen PC erkennen“ wählen.' . ($sonst !== '' ? ' ' . $sonst : ''));
        if (!$p['online']) throw new RuntimeException('Per GDT geht es gerade nicht: Der Praxisherz-Agent auf diesem PC („' . $p['name'] . '“) meldet sich nicht. Bitte den Agent prüfen (Symbol in der Taskleiste).' . ($sonst !== '' ? ' ' . $sonst : ''));
        return $p['id'];
    }

    /**
     * Ergebnis als GDT-Datei in den Ordner der Basis legen (letztes Glied der Kette PraxisherzRueckweg). Liefert die Kennung der Datei.
     * $quittung: Die Basis meldet zurück, was am PC daraus wurde (quittung()); erst dann steht fest, dass die Datei für T2med geschrieben ist.
     */
    public static function schreiben(PraxisherzModul $k, string $aktion, array $patient, string $text, string $pdf = '', string $titel = '', string $platz = '', ?int $jetzt = null, bool $quittung = false): string {
        if (!self::an($k)) throw new RuntimeException('GDT ist für dieses Modul ausgeschaltet (Einrichtung → T2med → Zugang je Modul).');
        $ordner = (string)($k->verbindung('t2med_zugang')['ordner'] ?? '');
        if ($ordner === '' || !is_dir($ordner)) throw new RuntimeException('Der Ordner für GDT-Ergebnisse fehlt. Bitte Praxisherz aktualisieren (Einrichtung → Updates).');
        $nr = ltrim((string)($patient['nummer'] ?? ''), '0');
        if (!preg_match('/^[1-9][0-9]{0,11}$/D', $nr)) throw new RuntimeException('Ohne Patientennummer geht nichts per GDT an T2med.');
        if (!preg_match('/^[a-z][a-z0-9-]{0,30}$/D', $aktion)) $aktion = $k->id;
        if (!preg_match('/^([0-9a-f]{16})?$/D', $platz)) $platz = '';
        // Ohne Angabe: an den PC, an dem die Person gerade arbeitet (Seitenaufruf); im Hintergrund nur, wenn es genau einen Arbeitsplatz gibt (Arbeitsplaetze::gdtErgebnisse).
        if ($platz === '' && preg_match('/^[0-9a-f]{16}$/D', (string)($k->arbeitsplatz()['id'] ?? ''))) $platz = (string)$k->arbeitsplatz()['id'];
        $text = mb_substr(trim((string)preg_replace('/\r\n?/', "\n", $text)), 0, self::TEXT_MAX);
        if (strlen($pdf) > self::PDF_MAX) throw new RuntimeException('Das PDF ist für GDT zu groß (höchstens 8 MB).');
        if ($pdf !== '' && !str_starts_with($pdf, '%PDF-')) throw new RuntimeException('Anhang ist kein PDF.');
        if ($text === '' && $pdf === '') throw new RuntimeException('Nichts an T2med zu übergeben.');
        $s = static fn($x, int $n) => mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)$x)), 0, $n);
        $g = (string)($patient['geschlecht'] ?? '');
        if (!in_array($g, ['male', 'female', 'other'], true)) $g = PraxisherzPatienten::geschlecht(['nummer' => $nr] + $patient);     // Patient aus dem Verzeichnis statt aus T2med
        $id = bin2hex(random_bytes(8));
        $inhalt = json_encode(['format' => 1, 'art' => 'gdt', 'aktion' => $aktion, 'platz' => $platz, 'zeit' => $jetzt ?? time()] + ($quittung ? ['quittung' => true] : []) + [
            'patient' => ['nummer' => $nr, 'nachname' => $s($patient['nachname'] ?? '', 80), 'vorname' => $s($patient['vorname'] ?? '', 80),
                'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)($patient['geburtsdatum'] ?? '')) ? $patient['geburtsdatum'] : '',
                'geschlecht' => $g !== '' ? $g : 'unknown'],
            'titel' => $s($titel, self::TITEL_MAX), 'text' => $text, 'pdf' => $pdf === '' ? '' : base64_encode($pdf)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $tmp = $ordner . '/.gdt-' . $id . '.tmp';
        if (@file_put_contents($tmp, $inhalt) === false) throw new RuntimeException('GDT-Ergebnis nicht abgelegt.');
        @chmod($tmp, 0660);
        if (!@rename($tmp, $ordner . '/gdt-' . $id . '.json')) { @unlink($tmp); throw new RuntimeException('GDT-Ergebnis nicht abgelegt.'); }
        return $id;
    }

    /**
     * Was wurde aus einer GDT-Datei, die mit $quittung geschrieben wurde? stand: liegt (der PC hat sie noch nicht abgeholt) | unterwegs (abgeholt, noch keine
     * Rückmeldung) | wartet (T2med hat am PC das vorige Ergebnis noch nicht übernommen) | ok (am PC geschrieben) | fehler (nicht geschrieben, text = Grund) |
     * weg (keine Spur). @return array{stand:string,text:string,zeit:int}
     */
    public static function quittung(PraxisherzModul $k, string $kennung): array {
        $ordner = (string)($k->verbindung('t2med_zugang')['ordner'] ?? '');
        $o = ['stand' => 'weg', 'text' => '', 'zeit' => 0];
        if ($ordner === '' || !preg_match('/^[0-9a-f]{16}$/D', $kennung)) return $o;
        // Zuerst die Ergebnisdatei, dann die Quittung: Wird sie dazwischen übernommen, fehlt höchstens beides und der nächste Blick sieht die Quittung
        clearstatcache();
        if (is_file($ordner . '/gdt-' . $kennung . '.json')) return ['stand' => 'liegt'] + $o;
        $f = $ordner . '/quittung-' . $kennung . '.json';
        $j = !is_link($f) && is_file($f) ? json_decode((string)@file_get_contents($f, false, null, 0, 4096), true) : null;
        if (!is_array($j) || !in_array($j['stand'] ?? '', ['unterwegs', 'wartet', 'ok', 'fehler'], true)) return $o;
        return ['stand' => $j['stand'], 'text' => is_string($j['text'] ?? null) ? mb_substr($j['text'], 0, 200) : '', 'zeit' => is_int($j['zeit'] ?? null) ? $j['zeit'] : 0];
    }

    /** Quittung gelesen und vermerkt: Datei löschen. */
    public static function quittungWeg(PraxisherzModul $k, string $kennung): void {
        $ordner = (string)($k->verbindung('t2med_zugang')['ordner'] ?? '');
        if ($ordner !== '' && preg_match('/^[0-9a-f]{16}$/D', $kennung)) @unlink($ordner . '/quittung-' . $kennung . '.json');
    }

    /** Eine GDT-Datei zurückziehen, die noch kein PC abgeholt hat. true = zurückgezogen, sie kommt sicher nicht mehr an. */
    public static function zurueckziehen(PraxisherzModul $k, string $kennung): bool {
        $ordner = (string)($k->verbindung('t2med_zugang')['ordner'] ?? '');
        return $ordner !== '' && preg_match('/^[0-9a-f]{16}$/D', $kennung) === 1 && @unlink($ordner . '/gdt-' . $kennung . '.json');
    }
}

/**
 * Ausgang einer Schreibanfrage an T2med ungeklärt (Zeitablauf nach dem Senden, Serverfehler, unverständliche Antwort): Der Eintrag kann schon in der
 * Akte stehen. Nie von selbst auf anderem Weg wiederholen, sonst steht er doppelt; ein Mensch sieht in der Akte nach.
 */
class PraxisherzUnklar extends RuntimeException {
    public const MELDUNG = 'T2med hat nicht rechtzeitig geantwortet. Ob der Eintrag gespeichert ist, ist unklar: bitte zuerst in der Akte nachsehen, dann erneut ablegen';
}

/**
 * Kontaktdaten in T2med werden nicht von selbst geändert, jemand entscheidet: „In T2med steht: …. Ersetzen durch …?“ mit den Antworten aus ANTWORTEN.
 * offen = je Angabe (telefon, email) der neue und der bisherige Wert; geaendert = T2med zeigt einen anderen Stand als den, der angezeigt war.
 */
class PraxisherzKontaktFrage extends RuntimeException {
    /** Antworten in jedem Modul gleich (Entscheidung des Nutzers 25.12.2026). */
    public const ANTWORTEN = ['ersetzen' => 'Ersetzen', 'zusatz' => 'Zusätzlich eintragen', 'nicht' => 'Nicht ändern'];
    public const GEAENDERT = 'In T2med hat sich die Angabe inzwischen geändert. Bitte noch einmal entscheiden.';

    /** @param array<string, array{neu:string, alt:string}> $offen */
    public function __construct(public readonly array $offen, public readonly bool $geaendert = false) {
        parent::__construct(($geaendert ? 'In T2med hat sich die Angabe inzwischen geändert. ' : '') . implode(' ', array_map(static fn(array $o): string => self::satz($o['alt'], $o['neu']), $offen)));
    }

    public static function satz(string $alt, string $neu): string {
        return $alt === '' ? 'In T2med steht dazu noch nichts. ' . $neu . ' eintragen?' : 'In T2med steht: ' . $alt . '. Ersetzen durch ' . $neu . '?';
    }

    /** Bisherige Werte je Angabe, wie sie angezeigt werden – für $bestaetigt von kontaktSchreiben(). @return array<string,string> */
    public function alt(): array { return array_map(static fn(array $o): string => $o['alt'], $this->offen); }
}

/**
 * „Wird geschrieben“ festhalten, bevor etwas an T2med geht (Entscheidung des Nutzers 25.12.2026): Bricht der Vorgang mittendrin ab oder bleibt die Antwort aus, weiß Praxisherz
 * je Teil (Dokument, Akteneintrag …), was sicher in der Akte steht, was sicher nicht und was offen ist. Offenes wiederholt nie jemand von selbst: Eine Person sieht in der Akte
 * nach und beantwortet FRAGE. Sicher Abgelehntes darf der Hintergrund wiederholen, höchstens VERSUCHE-mal mit wachsendem Abstand.
 *
 * Das Modul hält die Marke als Text in einer Spalte und gibt sie PraxisherzRueckweg::ablegen() als „marke“ mit. $speichern = fn(string $neu, string $alt): bool schreibt sie nur,
 * wenn noch $alt dort steht (UPDATE … WHERE marke = ?) – so schreiben zwei Läufe nie zugleich. Kein Inhalt, keine Patientendaten.
 */
final class PraxisherzMarke {
    /** Wortlaut in jedem Modul gleich. */
    public const FRAGE = 'Steht der Eintrag in T2med?';
    public const JA = 'Ja';
    public const NEIN = 'Nein, erneut schreiben';
    public const HINWEIS = 'Ob T2med gespeichert hat, ist nicht sicher. Bitte in der Akte nachsehen, sonst steht es dort doppelt.';
    public const LAEUFT = 'Wird gerade in die Akte geschrieben. Bitte einen Augenblick warten.';
    /** Höchstens so viele Versuche von selbst; zwischen zwei Versuchen PAUSE Sekunden, jedes Mal doppelt so lang, höchstens PAUSE_MAX. */
    public const VERSUCHE = 10;
    public const PAUSE = 600;
    public const PAUSE_MAX = 21600;
    public const AUFGEHOERT = 'Nach ' . self::VERSUCHE . ' Versuchen aufgehört. Bitte die Ursache beheben und von Hand erneut ablegen.';
    /** Steht „wird geschrieben“ länger da, lebt der Vorgang nicht mehr (eine Schreibanfrage dauert höchstens eine Minute). */
    public const FRIST = 300;

    /** @var array<string, array{0:string, 1:int}> Teil → [Stand, Zeit]; Stand: '' = nicht in der Akte, laeuft, unklar, ok, aus = abgelehnt, bleibt weg */
    private array $teile = [];
    private int $versuche = 0;
    private int $zuletzt = 0;

    public function __construct(private string $roh = '', private ?\Closure $speichern = null) {
        $d = $roh === '' ? [] : json_decode($roh, true);
        foreach (is_array($d['t'] ?? null) ? $d['t'] : [] as $name => $t) if (is_array($t) && in_array($t[0] ?? null, ['', 'laeuft', 'unklar', 'ok', 'aus'], true)) $this->teile[(string)$name] = [$t[0], (int)($t[1] ?? 0)];
        $this->versuche = (int)($d['v'] ?? 0);
        $this->zuletzt = (int)($d['z'] ?? 0);
    }

    /** Text für die Spalte; '' = nichts gemerkt. */
    public function text(): string { return $this->roh; }

    /** Kennung dieses Stands für die Knöpfe der Frage: Eine Antwort gilt nur für den Stand, den die Person gesehen hat. */
    public function kennung(): string { return substr(hash('sha256', $this->roh), 0, 16); }

    /** Teile, bei denen nur eine Person klären kann, ob sie in der Akte stehen. $jetzt: „wird geschrieben“ zählt erst nach FRIST (ohne: sofort). @return list<string> */
    public function unklar(?int $jetzt = null): array {
        return array_map('strval', array_keys(array_filter($this->teile, static fn(array $t): bool => $t[0] === 'unklar' || ($t[0] === 'laeuft' && ($jetzt === null || $jetzt - $t[1] >= self::FRIST)))));
    }

    /** Dieser Lauf ist gescheitert oder ein früherer abgebrochen: Was noch als „wird geschrieben“ dasteht, muss jemand klären. @return list<string> alles Ungeklärte */
    public function abgebrochen(int $jetzt): array {
        foreach ($this->teile as $n => $t) if ($t[0] === 'laeuft') $this->teile[$n] = ['unklar', $jetzt];
        $this->sichern();
        return $this->unklar();
    }

    /** Schreibt gerade ein anderer Lauf? */
    public function laeuft(int $jetzt): bool { return (bool)array_filter($this->teile, static fn(array $t): bool => $t[0] === 'laeuft' && $jetzt - $t[1] < self::FRIST); }

    public function steht(string $teil): bool { return ($this->teile[$teil][0] ?? '') === 'ok'; }

    /** Von T2med abgelehnte Zugabe oder von der Person weggelassen: geht nicht mehr von selbst hinaus. */
    public function ausgelassen(string $teil): bool { return ($this->teile[$teil][0] ?? '') === 'aus'; }

    /** Gehört dieser Teil zu dieser Ablage (schon einmal angemeldet)? */
    public function kennt(string $teil): bool { return isset($this->teile[$teil]); }

    /** Angefangen, aber sicher noch nicht in der Akte. @return list<string> */
    public function fehlt(): array { return array_map('strval', array_keys(array_filter($this->teile, static fn(array $t): bool => $t[0] === ''))); }

    /** @return list<string> */
    public function stehende(): array { return array_map('strval', array_keys(array_filter($this->teile, static fn(array $t): bool => $t[0] === 'ok'))); }

    /** Darf der Hintergrund es (noch einmal) versuchen? */
    public function faellig(int $jetzt): bool {
        return !$this->laeuft($jetzt) && !$this->unklar() && !$this->aufgehoert() && ($this->versuche === 0 || $jetzt - $this->zuletzt >= min(self::PAUSE_MAX, self::PAUSE * 2 ** ($this->versuche - 1)));
    }

    public function aufgehoert(): bool { return $this->versuche >= self::VERSUCHE; }

    /** Eine Person hat die Ablage selbst ausgelöst: Die Zählung des Hintergrunds beginnt neu. */
    public function vonVorn(): void {
        $this->versuche = $this->zuletzt = 0;
        $this->sichern();
    }

    /** Neuer Versuch von selbst: vor allem anderen festhalten, damit auch ein Abbruch ohne Meldung mitzählt. */
    public function versuch(int $jetzt): void {
        $this->versuche++;
        $this->zuletzt = $jetzt;
        $this->sichern();
    }

    /** Teile dieser Ablage anmelden, bevor der erste hinausgeht: So ist auch bekannt, was nach einem Abbruch noch fehlt. @param list<string> $namen */
    public function anmelden(array $namen): void {
        foreach ($namen as $n) $this->teile[$n] ??= ['', 0];
        $this->sichern();
    }

    /** @param list<string> $namen */
    public function setzen(array $namen, string $stand, int $jetzt): void {
        foreach ($namen as $n) $this->teile[$n] = [$stand, $jetzt];
        $this->sichern();
    }

    /** Eine Person hat nachgesehen: Es steht dort (true) oder nicht (false, dann darf neu geschrieben werden). @return list<string> beantwortete Teile */
    public function beantworten(bool $steht, string $kennung, ?int $jetzt = null): array {
        $jetzt ??= time();
        $teile = $this->unklar($jetzt);
        if (!$teile || !hash_equals($this->kennung(), $kennung)) throw new InvalidArgumentException('Hier hat sich inzwischen etwas geändert. Bitte die Seite neu laden.');
        $this->versuche = 0;
        $this->setzen($teile, $steht ? 'ok' : '', $jetzt);
        return $teile;
    }

    private function sichern(): void {
        $neu = (string)json_encode(['t' => (object)$this->teile, 'v' => $this->versuche, 'z' => $this->zuletzt], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($neu === $this->roh) return;
        if ($this->speichern !== null && ($this->speichern)($neu, $this->roh) === false) throw new RuntimeException(self::LAEUFT);
        $this->roh = $neu;
    }
}

/**
 * T2med führt den Patienten nicht, nicht eindeutig oder mit anderem Geburtsdatum bzw. anderer Nummer. Kein technischer Fehler: Es wird nichts
 * abgelegt, auch nicht per GDT nach derselben Nummer – sonst stünde der Eintrag in einer fremden Akte.
 */
class PraxisherzPatientUnpassend extends RuntimeException {}

/**
 * Zurück in die Akte – die eine Stelle für alle Module (Entscheidung des Nutzers 21.12.2026). Reihenfolge: gültiger FHIR-Kontext des Aufrufs aus
 * T2med (4 Stunden), sonst Device Flow (nur mit Freigabe), sonst GDT (wenn eingeschaltet und Patientennummer bekannt).
 *  - Ein Kontext, der abgelaufen ist oder in weniger als PUFFER Sekunden abläuft, wird gar nicht erst versucht, wenn es einen anderen Weg gibt.
 *  - Weiter zum nächsten Weg nur, wenn sicher nichts geschrieben wurde (abgelaufen, abgelehnt, keine Verbindung). Ist der Ausgang ungeklärt
 *    (PraxisherzUnklar), bricht die Kette ab.
 *  - Mehrteilige Ablagen: Jeder Teil wird für sich gemerkt; was schon steht, geht auf keinem anderen Weg noch einmal hinaus. Lehnt T2med nur einen Teil
 *    inhaltlich ab (z. B. unbekanntes Kürzel, zu groß), sucht nur dieser Teil einen anderen Weg; die übrigen gehen weiter über FHIR.
 *  - Passt der Patient in T2med nicht (PraxisherzPatientUnpassend), geht nichts per GDT – außer als Antwort auf einen GDT-Auftrag von T2med selbst.
 *  - Der Patient ist immer derselbe: Nummer und T2med-ID aus dem Aufruf; der Device Flow prüft Nummer, ID und Geburtsdatum gegen T2med.
 */
final class PraxisherzRueckweg {
    /** So viele Sekunden vor Ablauf gilt ein Kontext als „läuft gleich ab“. */
    public const PUFFER = 180;
    /**
     * Eigene Eintragsarten von T2med (Profile des Leitfadens): fest, ohne Kürzel und nirgends zur Wahl. Ein Freitext mit dem Kürzel einer solchen Art wird es
     * nie: T2med verwirft das Kürzel dann. Freitext mit Kürzel nur für alles andere.
     */
    public const EINTRAGSARTEN = ['anamnese' => 'ObservationAnamnese', 'befund' => 'ObservationBefund', 'therapie' => 'ProcedureTherapie', 'procedere' => 'ProcedureProcedere'];
    public const ABGELAUFEN = 'Der Zugang aus T2med ist abgelaufen (höchstens 4 Stunden). Bitte den Patienten frisch aus T2med öffnen und erneut ablegen.';
    public const KEIN_WEG = 'Kein Weg in die Akte: Bitte den Patienten aus T2med öffnen oder GDT für dieses Modul einschalten (Einrichtung → T2med → Zugang je Modul).';
    /** Tests: Ersatz für den allgemeinen FHIR-Zugang (bekommt die Verbindung „t2med“). */
    public static ?\Closure $fhirFabrik = null;

    /**
     * Teile in die Akte schreiben. $a:
     *  kontext, token, bis   Aufruf aus T2med (FHIR-Kontext mit Token und Ablauf; bis = null: Ablauf unbekannt) oder GDT-Kontext „gdt-…“ (ohne Token)
     *  patient               pid (T2med-ID), nummer, nachname, vorname (oder name = voller Name), geburtsdatum (JJJJ-MM-TT), geschlecht – aus dem Aufruf bzw. Verzeichnis
     *  teile                 Liste: name („Dokument“), steht (schon in der Akte), fhir = fn($fhir, $kontext, $token) schreibt den Teil oder wirft,
     *                        gdt = ['text' => …, 'pdf' => …] oder null (geht nicht per GDT), nicht = was dabei per GDT wegfällt („kodierte Diagnosen“),
     *                        gesichert = fn($weg, $kontext) gleich nach dem Schreiben (Merker des Moduls); weg = steht: laut Marke schon in der Akte (nach einem Abbruch
     *                        oder der Antwort „Ja“), der Merker wird nachgeholt – mit Marke also mehrmals möglich,
     *                        key = Name in der Marke (sonst name), ohne_marke = true: Wiederholen schadet nicht (z. B. Kontaktdaten, die frisch verglichen werden),
     *                        zusatz = true: scheitert der Teil, bleibt es beim Hinweis (kein anderer Weg, kein Fehler),
     *                        haupt = true: ohne diesen Teil geht nichts anderes hinaus (Module, die bei einem Fehler alles noch einmal schicken); lehnt
     *                        T2med ihn inhaltlich ab, geht er sofort per GDT und die übrigen danach weiter über FHIR
     *  fhir                  FHIR-Zugang des Moduls oder Closure, die ihn liefert (sonst allgemein aus der Verbindung „t2med“)
     *  daten                 Datenordner des Moduls (für GDT-Kontexte), aktion (Gerät), titel (GDT-Titel)
     *  platz                 Arbeitsplatz für die GDT-Datei oder Closure, die ihn liefert bzw. mit verständlicher Meldung wirft; ohne Angabe der PC dieses
     *                        Browsers (PraxisherzGdt::platzHier). Ein unbekannter PC ist ein Fehler, nie irgendein Agent; ein GDT-Auftrag behält seinen PC
     *  marke                 PraxisherzMarke des Vorgangs: Jeder Teil steht vor dem Schreiben als „wird geschrieben“ da; was laut Marke schon in der Akte ist, geht nicht
     *                        noch einmal hinaus, und bei ungeklärtem Ausgang geht nichts, bis eine Person geantwortet hat (PraxisherzUnklar)
     *  quittung              true = die Basis meldet zurück, was aus der GDT-Datei wurde (PraxisherzGdt::quittung mit der gelieferten Kennung)
     *  zugang                Closure statt $k->t2medZugang() (Tests), abgelaufen = eigene Meldung bei abgelaufenem Aufruf, jetzt
     * Liefert ['weg' => fhir|geraet|gdt (letzter benutzter Weg), 'kontext' => zuletzt benutzter Kontext, 'patient' => Patient beim Device Flow, 'kennung' => GDT-Datei, 'grund' => warum nicht
     * der vorige Weg, 'satz' => für die Anzeige („per GDT, weil …“), 'nicht' => Liste (was fehlt), 'hinweise' => Liste, 'text' => alles in einem Satz].
     */
    public static function ablegen(PraxisherzModul $k, array $a): array {
        $jetzt = $a['jetzt'] ?? time();
        $kontext = (string)($a['kontext'] ?? '');
        $gdtKontext = PraxisherzGdt::istKontext($kontext);
        $patient = self::patient($a, $kontext, $jetzt);
        $marke = $a['marke'] ?? null;
        if ($marke !== null) {
            if ($marke->laeuft($jetzt)) throw new RuntimeException(PraxisherzMarke::LAEUFT);
            if ($marke->unklar()) throw new PraxisherzUnklar(PraxisherzMarke::HINWEIS);
            foreach ($a['teile'] as $i => $t) if (empty($t['ohne_marke']) && $marke->steht(self::schluessel($t))) {
                $a['teile'][$i]['steht'] = true;
                if (isset($t['gesichert'])) $t['gesichert']('steht', '');
            }
            foreach ($a['teile'] as $i => $t) $a['teile'][$i] = ['marke' => empty($t['ohne_marke']) ? $marke : null, 'uhr' => $jetzt - time()] + $a['teile'][$i];
            $marke->anmelden(array_map(self::schluessel(...), array_values(array_filter($a['teile'], static fn($t) => empty($t['steht']) && empty($t['ohne_marke'])))));
        }
        $offen = array_values(array_filter($a['teile'] ?? [], static fn($t) => empty($t['steht'])));
        if (!$offen && $marke !== null) return ['weg' => '', 'kontext' => '', 'patient' => [], 'kennung' => '', 'grund' => '', 'satz' => '', 'nicht' => [], 'hinweise' => [], 'text' => ''];
        if (!$offen) throw new RuntimeException('Nichts an T2med zu übergeben.');
        $e = ['weg' => '', 'kontext' => '', 'patient' => [], 'kennung' => '', 'grund' => '', 'satz' => '', 'nicht' => [], 'hinweise' => [], 'wege' => []];
        $gruende = []; $fehler = [];
        $fhir = null; $falsch = false;
        // Hauptteil, den T2med über FHIR inhaltlich ablehnt: sofort allein per GDT; false = geht nicht
        $einzeln = function (array $t) use ($k, $a, $kontext, $patient, $jetzt, &$e, &$fehler): bool {
            if (!PraxisherzGdt::an($k) || !is_array($t['gdt'] ?? null)) return false;
            $nur = [$t];
            try { self::perGdt($k, $a, $kontext, $patient, $jetzt, $nur, $e); return true; }
            catch (\RuntimeException | \InvalidArgumentException $x) { $fehler[] = $x->getMessage(); return false; }
        };
        $zugriff = static function () use (&$fhir, $a, $k): object {
            if ($fhir === null) { $f = $a['fhir'] ?? null; $fhir = $f instanceof \Closure ? $f() : ($f ?? self::fhir($k)); }
            return $fhir;
        };
        // 1. FHIR-Kontext des Aufrufs
        if ($kontext !== '' && !$gdtKontext) {
            $bis = $a['bis'] ?? null;
            $token = (string)($a['token'] ?? '');
            $rest = $bis === null ? PHP_INT_MAX : (int)$bis - $jetzt;
            if ($token === '' || $rest <= 0 || ($rest <= self::PUFFER && self::ersatz($k, $patient, $a))) {
                $gruende[] = $token !== '' && $rest > 0 ? 'der Zugang aus T2med gleich abläuft' : 'der Zugang aus T2med abgelaufen war';
                $fehler[] = (string)($a['abgelaufen'] ?? self::ABGELAUFEN);
            } else self::perFhir($zugriff, $kontext, $token, 'fhir', $offen, $e, $gruende, $fehler, $einzeln);
        }
        // 2. Device Flow
        if ($offen && (isset($a['zugang']) || $k->ohneAufruf())) {
            $zugang = isset($a['zugang']) ? $a['zugang']() : $k->t2medZugang(self::PUFFER) ?? $k->t2medZugang();
            if ($zugang === null) {
                $gruende[] = 'die Anmeldung für den Device Flow fehlt';
                $fehler[] = 'Die Anmeldung ohne Aufruf aus der Akte fehlt oder ist abgelaufen (Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte).';
            } else {
                $neu = '';
                try {
                    $x = $zugriff()->kontextOhneAkte($zugang, $patient);
                    $neu = (string)$x['kontext'];
                    $e['patient'] = (array)($x['patient'] ?? []);
                }
                catch (\RuntimeException | \InvalidArgumentException $x) {
                    $gruende[] = self::grund($x, 'geraet'); $fehler[] = $x->getMessage();
                    // Antwort auf einen GDT-Auftrag: Nummer und Patient kommen gerade von T2med selbst, die Datei geht an diesen Auftrag zurück.
                    $falsch = $x instanceof PraxisherzPatientUnpassend && !($gdtKontext && PraxisherzGdt::holen((string)($a['daten'] ?? ''), $kontext, $jetzt) !== null);
                }
                if ($neu !== '') self::perFhir($zugriff, $neu, (string)$zugang['token'], 'geraet', $offen, $e, $gruende, $fehler, $einzeln);
            }
        }
        // 3. GDT-Datei an den PC
        if ($offen && !$falsch && PraxisherzGdt::an($k)) {
            try { self::perGdt($k, $a, $kontext, $patient, $jetzt, $offen, $e); }
            catch (\RuntimeException | \InvalidArgumentException $x) { $fehler[] = $x->getMessage(); }
        }
        if (array_filter($offen, static fn($t) => empty($t['zusatz']))) {
            $fehler = array_values(array_unique($fehler));
            $m = $fehler[0] ?? (string)($a['kein_weg'] ?? self::KEIN_WEG);
            foreach (array_slice($fehler, 1) as $f) $m .= ' Auch der Ersatzweg geht nicht: ' . $f;
            // Ging ein Teil schon hinaus, genau sagen, was fehlt
            if (count($offen) < count($a['teile'])) $m .= ' Nicht in der Akte: ' . implode(', ', array_column($offen, 'name')) . '.';
            foreach ($e['hinweise'] as $h) $m .= ' ' . $h;
            throw $falsch ? new PraxisherzPatientUnpassend($m) : new RuntimeException($m);
        }
        foreach ($offen as $t) $e['nicht'][] = (string)$t['name'];
        $e['grund'] = implode(' und ', array_unique($gruende));
        $wege = array_unique($e['wege']);
        if (count($wege) > 1) $e['satz'] = implode(', ', array_map(static fn($n, $w) => $n . ' ' . self::wort($w), array_keys($e['wege']), $e['wege']));
        elseif ($wege) $e['satz'] = self::wort((string)reset($wege));
        if (array_diff($wege, ['fhir']) && $e['grund'] !== '') $e['satz'] .= ', weil ' . $e['grund'];
        $e['text'] = self::text($e);
        unset($e['wege']);
        return $e;
    }

    private static function schluessel(array $t): string { return (string)($t['key'] ?? $t['name']); }

    /** Stand dieser Teile in der Marke des Vorgangs festhalten (ohne Marke nichts). */
    private static function merken(array $teile, string $stand): void {
        $je = array_filter($teile, static fn($t) => ($t['marke'] ?? null) !== null);
        if ($je) reset($je)['marke']->setzen(array_map(self::schluessel(...), array_values($je)), $stand, time() + (int)reset($je)['uhr']);
    }

    /** Anzeige am Vorgang: „In die Akte per GDT, weil …“ mit dem, was offen bleibt; '' wenn alles einfach über den Aufruf ging. */
    private static function text(array $e): string {
        $o = $e['weg'] === 'fhir' && $e['grund'] === '' ? '' : 'In die Akte ' . $e['satz'] . '.';
        if ($e['nicht']) $o .= ' Nicht übertragen: ' . implode(', ', array_unique($e['nicht'])) . ' – bitte in T2med von Hand eintragen.';
        foreach ($e['hinweise'] as $h) $o .= ' ' . $h;
        return trim($o);
    }

    private static function wort(string $weg): string { return ['fhir' => 'über FHIR', 'geraet' => 'über den Device Flow', 'gdt' => 'per GDT'][$weg] ?? ''; }

    /**
     * Welche Wege gehen gerade für diesen Patienten? Für Knöpfe und Hinweise, ohne Anfrage an T2med. $a wie bei ablegen() (kontext, token, bis, patient, daten).
     * @return list<string> Teilmenge von fhir, geraet, gdt in der Reihenfolge der Kette
     */
    public static function moeglich(PraxisherzModul $k, array $a): array {
        $jetzt = $a['jetzt'] ?? time();
        $kontext = (string)($a['kontext'] ?? '');
        $o = [];
        if ($kontext !== '' && !PraxisherzGdt::istKontext($kontext) && (string)($a['token'] ?? '') !== '' && (!isset($a['bis']) || (int)$a['bis'] > $jetzt)) $o[] = 'fhir';
        return array_merge($o, self::ersatzwege($k, self::patient($a, $kontext, $jetzt), $a));
    }

    private static function ersatz(PraxisherzModul $k, array $patient, array $a): bool { return self::ersatzwege($k, $patient, $a) !== []; }

    private static function ersatzwege(PraxisherzModul $k, array $p, array $a): array {
        $nummer = preg_match('/^0*[1-9][0-9]{0,11}$/D', (string)($p['nummer'] ?? '')) === 1;
        $o = [];
        if ((isset($a['zugang']) || $k->ohneAufruf()) && ($nummer || (string)($p['pid'] ?? '') !== '' || is_callable($p['pruefen'] ?? null)) && (string)($p['geburtsdatum'] ?? '') !== ''
            && (isset($a['zugang']) ? $a['zugang']() : $k->t2medZugang()) !== null) $o[] = 'geraet';
        if ($nummer && PraxisherzGdt::aktiv($k)) $o[] = 'gdt';
        return $o;
    }

    /** Patient aus $a; fehlt etwas und kam der Aufruf über GDT, aus der Auftragsdatei. */
    private static function patient(array $a, string $kontext, int $jetzt): array {
        $p = is_array($a['patient'] ?? null) ? $a['patient'] : [];
        $d = PraxisherzGdt::istKontext($kontext) ? PraxisherzGdt::holen((string)($a['daten'] ?? ''), $kontext, $jetzt) : null;
        if ($d !== null) foreach (['nummer', 'nachname', 'vorname', 'geburtsdatum', 'geschlecht'] as $f) if ((string)($d['patient'][$f] ?? '') !== '') $p[$f] = $d['patient'][$f];
        if ((string)($p['nachname'] ?? '') === '' && (string)($p['name'] ?? '') !== '') {
            $n = preg_split('/\s+/u', trim((string)$p['name'])) ?: [];
            $p['nachname'] = (string)array_pop($n);
            $p['vorname'] = implode(' ', $n);
        }
        return $p + ['nummer' => '', 'nachname' => '', 'vorname' => '', 'geburtsdatum' => ''];
    }

    /**
     * Offene Teile über einen FHIR-Kontext schreiben; $offen enthält danach nur, was sicher nicht geschrieben ist. Zugang abgelehnt oder keine
     * Verbindung: der ganze Weg endet; inhaltlich abgelehnt: nur dieser Teil bleibt offen. Wirft PraxisherzUnklar (mit dem, was nicht mehr versucht wurde).
     */
    private static function perFhir(\Closure $zugriff, string $kontext, string $token, string $weg, array &$offen, array &$e, array &$gruende, array &$fehler, \Closure $einzeln): void {
        $abgelehnt = [];
        while ($offen) {
            $t = $offen[0];
            try { $f = $zugriff(); self::merken([$t], 'laeuft'); $t['fhir']($f, $kontext, $token); }
            catch (\RuntimeException | \InvalidArgumentException $x) {
                self::merken([$t], $x instanceof PraxisherzUnklar ? 'unklar' : (!empty($t['zusatz']) ? 'aus' : ''));
                if (!empty($t['zusatz'])) { $e['hinweise'][] = $t['name'] . ': ' . $x->getMessage(); array_shift($offen); continue; }
                if ($x instanceof PraxisherzKontaktFrage) throw $x;        // nichts geschrieben, erst entscheidet jemand – kein anderer Weg nimmt ihm das ab
                if ($x instanceof PraxisherzUnklar) {
                    $rest = array_merge(array_column($abgelehnt, 'name'), array_column(array_slice($offen, 1), 'name'));
                    if (!$rest) throw $x;
                    throw new PraxisherzUnklar(rtrim($x->getMessage(), '. ') . '. Nicht mehr versucht: ' . implode(', ', $rest) . '.', $x->getCode(), $x);
                }
                $gruende[] = self::grund($x, $weg);
                $fehler[] = $x->getMessage();
                if (in_array($x->getCode(), [401, 403, PraxisherzFhir::KEINE_VERBINDUNG], true)) break;
                if (!empty($t['haupt'])) {
                    if (!$einzeln($t)) break;
                    array_shift($offen);
                } else $abgelehnt[] = array_shift($offen);
                continue;
            }
            self::merken([$t], 'ok');
            array_shift($offen);
            $e['weg'] = $weg; $e['kontext'] = $kontext; $e['wege'][(string)$t['name']] = $weg;
            if (isset($t['gesichert'])) $t['gesichert']($weg, $kontext);
        }
        $offen = array_merge($abgelehnt, $offen);
    }

    /** Was offen ist, als eine GDT-Datei: an den PC des Auftrags, sonst an $a['platz']. Teile ohne GDT-Fassung stehen danach in „nicht“. */
    private static function perGdt(PraxisherzModul $k, array $a, string $kontext, array $patient, int $jetzt, array &$offen, array &$e): void {
        $texte = []; $pdf = '';
        $mit = array_values(array_filter($offen, static fn($t) => is_array($t['gdt'] ?? null)));
        if (!$mit) throw new RuntimeException('Per GDT geht das nicht: ' . implode(', ', array_column($offen, 'name')) . '.');
        foreach ($mit as $t) {
            if (trim((string)($t['gdt']['text'] ?? '')) !== '') $texte[] = trim((string)$t['gdt']['text']);
            if ((string)($t['gdt']['pdf'] ?? '') !== '') $pdf = (string)$t['gdt']['pdf'];
        }
        $d = PraxisherzGdt::istKontext($kontext) ? PraxisherzGdt::holen((string)($a['daten'] ?? ''), $kontext, $jetzt) : null;
        $aktion = $d !== null ? (string)$d['aktion'] : (string)($a['aktion'] ?? $k->id);
        $platz = $d !== null ? (string)($d['platz'] ?? '') : '';
        if ($platz === '') {        // auch ein Auftrag ohne erkannten PC geht nie an irgendeinen
            $platz = $a['platz'] ?? PraxisherzGdt::platzHier($k);
            if ($platz instanceof \Closure) $platz = $platz();
            $platz = (string)$platz;
            if ($platz === '' && empty($a['platz_frei'])) throw new RuntimeException('Per GDT geht es nicht: Der PC dieses Vorgangs ist nicht bekannt.');
        }
        // Module suchen in T2med teils nur nach dem Nachnamen (vorname leer) und geben den vollen Namen als „name“ mit.
        $name = trim((string)($patient['name'] ?? '')); $nach = (string)$patient['nachname'];
        if ((string)$patient['vorname'] === '' && $nach !== '' && str_ends_with($name, ' ' . $nach)) $patient['vorname'] = trim(mb_substr($name, 0, -mb_strlen($nach)));
        self::merken($mit, 'laeuft');
        try { $e['kennung'] = PraxisherzGdt::schreiben($k, $aktion, $patient, implode("\n", $texte), $pdf, (string)($a['titel'] ?? ''), $platz, $jetzt, !empty($a['quittung'])); }
        catch (\RuntimeException | \InvalidArgumentException $x) { self::merken($mit, ''); throw $x; }       // keine Datei geschrieben: sicher nichts angekommen
        self::merken($mit, 'ok');
        self::merken(array_values(array_filter($offen, static fn($t) => !is_array($t['gdt'] ?? null))), 'aus');      // geht per GDT nicht, steht als Hinweis am Vorgang
        $e['weg'] = 'gdt';
        $e['kontext'] = $kontext;
        foreach ($offen as $t) {
            if (!is_array($t['gdt'] ?? null)) { $e['nicht'][] = (string)$t['name']; continue; }
            if ((string)($t['nicht'] ?? '') !== '') $e['nicht'][] = (string)$t['nicht'];
            $e['wege'][(string)$t['name']] = 'gdt';
            if (isset($t['gesichert'])) $t['gesichert']('gdt', $kontext);
        }
        $offen = [];
    }

    /** Warum ein FHIR-Weg nicht ging, als Nebensatz („per GDT, weil …“). */
    private static function grund(\Throwable $x, string $weg): string {
        $ueber = $weg === 'geraet' ? 'über den Device Flow' : 'über FHIR';
        return match (true) {
            $x->getCode() === 401, $x->getCode() === 403 => 'T2med den Zugang ' . $ueber . ' abgelehnt hat',
            $x->getCode() === PraxisherzFhir::KEINE_VERBINDUNG => 'T2med ' . $ueber . ' nicht erreichbar war',
            default => 'es ' . $ueber . ' nicht ging',
        };
    }

    /** Allgemeine Teile für Text und PDF: PDF als Anhang, Text als Befund, mit $kuerzel als Freitext. */
    public static function teile(string $text, string $pdf, string $titel, int $zeit, string $kuerzel = ''): array {
        $titel = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $titel));
        $o = [];
        if ($pdf !== '') $o[] = ['name' => 'Dokument', 'gdt' => ['pdf' => $pdf],
            'fhir' => static fn($f, string $kontext, string $token) => $f->dokumentAblegen($kontext, $token, $pdf, $titel !== '' ? $titel : 'Ergebnis', $zeit)];
        $ganz = ($titel !== '' ? $titel . "\n" : '') . $text;
        if ($text !== '') $o[] = ['name' => 'Akteneintrag', 'gdt' => ['text' => $text], 'fhir' => static fn($f, string $kontext, string $token) =>
            $f->transaktionSenden($token, $kuerzel !== '' ? self::freitext($kontext, $kuerzel, $ganz, $zeit) : self::transaktion([self::eintrag($kontext, 'befund', $ganz, $zeit)]))];
        return $o;
    }

    /** Ein Eintrag einer eigenen Art von T2med ($art aus EINTRAGSARTEN) für transaktion(); höchstens 4000 Zeichen, längere vorher teilen oder ablehnen. */
    public static function eintrag(string $kontext, string $art, string $text, int $zeit): array {
        $profil = self::EINTRAGSARTEN[$art] ?? throw new InvalidArgumentException('Unbekannte Eintragsart.');
        $sd = 'https://fhir.t2med.de/StructureDefinition/';
        $was = str_starts_with($profil, 'Procedure') ? 'Procedure' : 'Observation';
        $wann = date(DATE_ATOM, $zeit);
        $r = ['resourceType' => $was, 'meta' => ['profile' => [$sd . 'FhirApi' . $profil . '|1.0.0']], 'identifier' => [['system' => PraxisherzFhir::KONTEXT, 'value' => $kontext]]]
            + ($was === 'Procedure' ? ['code' => ['text' => mb_substr($text, 0, 4000)], 'extension' => [['url' => $sd . 'FhirApiFeststellungszeitpunkt', 'valueDateTime' => $wann]]]
                : ['status' => 'final', 'effectiveDateTime' => $wann, 'valueString' => mb_substr($text, 0, 4000)]);
        return ['request' => ['method' => 'POST', 'url' => $was], 'resource' => $r];
    }

    /** Einträge als eine Transaktion: alle oder keiner. */
    public static function transaktion(array $eintraege): array { return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => array_values($eintraege)]; }

    /** Freitext-Eintrag (Transaktion mit einer Observation, Profil „Freitext“). */
    public static function freitext(string $kontext, string $kuerzel, string $text, int $zeit): array {
        return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => [['request' => ['method' => 'POST', 'url' => 'Observation'],
            'resource' => ['resourceType' => 'Observation', 'meta' => ['profile' => ['https://fhir.t2med.de/StructureDefinition/FhirApiObservationFreitext|1.0.0']],
                'identifier' => [['system' => PraxisherzFhir::KONTEXT, 'value' => $kontext]],
                'extension' => [['url' => 'https://fhir.t2med.de/StructureDefinition/FhirApiFreitextKuerzel', 'valueString' => $kuerzel]],
                'status' => 'final', 'effectiveDateTime' => date(DATE_ATOM, $zeit), 'valueString' => mb_substr($text, 0, 4000)]]]];
    }

    /** Allgemeiner FHIR-Zugang aus der Verbindung „t2med“ (Module mit eigener Klasse geben ihre mit). */
    private static function fhir(PraxisherzModul $k): object {
        $v = (array)$k->verbindung('t2med');
        if (self::$fhirFabrik) return (self::$fhirFabrik)($v);
        $ca = '';
        if (trim((string)($v['ca_pem'] ?? '')) !== '') {
            $ca = sys_get_temp_dir() . '/praxisherz-t2med-' . $k->id . '-' . substr(hash('sha256', (string)$v['ca_pem']), 0, 16) . '.pem';
            if (!is_file($ca)) { file_put_contents($ca, trim((string)$v['ca_pem']) . "\n"); @chmod($ca, 0600); }
        }
        return new PraxisherzFhir($v, $ca);
    }
}

final class PraxisherzEtikett {
    /** Datenkapazität (Byte-Modus, Fehlerkorrektur M) je QR-Version 1–10. */
    private const QR_M = [14, 26, 42, 62, 84, 106, 122, 152, 180, 213];

    public static function zpl(array $etiketten, array $groesse): string {
        $mm = $groesse['dpi'] === 300 ? 12 : 8;      // Punkte je mm
        $w = $groesse['breite'] * $mm; $h = $groesse['hoehe'] * $mm;
        $rand = 2 * $mm;
        $o = '';
        foreach ($etiketten as $e) {
            $titel = self::text((string)($e['titel'] ?? ''));
            $zeilen = array_values(array_filter(array_map(static fn($z) => self::text((string)$z), (array)($e['zeilen'] ?? [])), static fn($z) => $z !== ''));
            $qr = (string)($e['qr'] ?? '');
            $o .= '^XA^CI28^PW' . $w . '^LL' . $h . '^LH0,0';
            $x = $rand;
            if ($qr !== '' && strlen($qr) <= 213) {
                $version = 1;
                while (self::QR_M[$version - 1] < strlen($qr)) $version++;
                $module = 17 + 4 * $version;
                $platz = min($h - 2 * $rand + 2 * $mm, intdiv($w * 2, 5));   // höchstens 40 % der Breite, damit der Text Platz hat       // ^BQ hat oben etwa 10 Punkte Vorlauf; Ruhezone nur innen
                $vergr = max(1, min(10, intdiv($platz, $module)));
                $seite = $module * $vergr;
                $o .= '^FO' . $rand . ',' . max(0, intdiv($h - $seite, 2) - 10) . '^BQN,2,' . $vergr . '^FDMA,' . str_replace(['^', '~'], '', $qr) . '^FS';
                $x = $rand + $seite + 2 * $mm;
            }
            $bw = max(10 * $mm, $w - $x - $rand);
            $groesseTitel = max(3 * $mm, min(5 * $mm, intdiv($h, 7)));
            $groesseZeile = max(2 * $mm + intdiv($mm, 2), intdiv($groesseTitel * 2, 3));
            $y = $rand;
            $titelZeilen = max(1, min(count($zeilen) >= 2 ? 2 : 3, intdiv($h - 2 * $rand - count($zeilen) * ($groesseZeile + 2), $groesseTitel)));
            // Selbst umbrechen und kürzen: Der Zebra druckt Text, der nicht in den Block passt, über die letzte Zeile (unlesbar).
            foreach (self::umbrechen($titel, self::zeichen($bw, $groesseTitel), $titelZeilen) as $t) {
                $o .= '^FO' . $x . ',' . $y . '^A0N,' . $groesseTitel . ',' . $groesseTitel . '^FD' . $t . '^FS';
                $y += $groesseTitel;
            }
            if ($titel !== '') $y += intdiv($mm, 2);
            foreach ($zeilen as $z) {
                if ($y + $groesseZeile > $h - $rand + $mm) break;
                $o .= '^FO' . $x . ',' . $y . '^A0N,' . $groesseZeile . ',' . $groesseZeile . '^FD' . self::umbrechen($z, self::zeichen($bw, $groesseZeile), 1)[0] . '^FS';
                $y += $groesseZeile + 2;
            }
            $o .= '^PQ1^XZ' . "\n";
        }
        return $o;
    }

    /** Zeichen je Zeile für Schrift 0 in dieser Höhe (vorsichtig geschätzt: Zeichen im Mittel etwa 0,55 × Höhe breit). */
    private static function zeichen(int $breite, int $hoehe): int { return max(4, intdiv($breite * 20, max(1, $hoehe * 11))); }

    /** Text in höchstens $max Zeilen zu je $zeichen Zeichen umbrechen; was nicht passt, endet mit „…“. @return list<string> */
    public static function umbrechen(string $text, int $zeichen, int $max): array {
        if ($text === '') return [];
        $zeilen = [''];
        foreach (preg_split('/ +/u', $text) as $wort) {
            while (mb_strlen($wort) > $zeichen) {                 // überlange Wörter hart trennen
                $rest = $zeichen - mb_strlen($zeilen[count($zeilen) - 1]) - ($zeilen[count($zeilen) - 1] === '' ? 0 : 1);
                if ($rest < 3) { $zeilen[] = ''; continue; }
                $zeilen[count($zeilen) - 1] .= ($zeilen[count($zeilen) - 1] === '' ? '' : ' ') . mb_substr($wort, 0, $rest - 1) . '-';
                $wort = mb_substr($wort, $rest - 1);
                $zeilen[] = '';
            }
            $akt = $zeilen[count($zeilen) - 1];
            if ($akt === '') $zeilen[count($zeilen) - 1] = $wort;
            elseif (mb_strlen($akt) + 1 + mb_strlen($wort) <= $zeichen) $zeilen[count($zeilen) - 1] .= ' ' . $wort;
            else $zeilen[] = $wort;
        }
        $zeilen = array_values(array_filter($zeilen, static fn($z) => $z !== ''));
        if (count($zeilen) > $max) {
            $zeilen = array_slice($zeilen, 0, $max);
            $letzte = $zeilen[$max - 1];
            $zeilen[$max - 1] = mb_substr($letzte, 0, max(1, min(mb_strlen($letzte), $zeichen - 1))) . '…';
        }
        return $zeilen;
    }

    /** Steuerzeichen von ZPL (^ und ~) und Zeilenumbrüche entfernen, Länge begrenzen. */
    private static function text(string $t): string {
        return mb_substr(trim((string)preg_replace('/[\s\x00-\x1f\x7f^~]+/u', ' ', $t)), 0, 120);
    }
}

/**
 * Patientenübergabe zwischen Modulen samt T2med-Zugang (Kontext und Token), damit ein Patient aus T2med im selben Browser-Tab in
 * mehreren Modulen gilt (z. B. Kasse aus T2med, danach Fragebogen ohne erneuten Aufruf). Weg: gemeinsamer Austauschordner beider Module
 * ([[exchange]] in beiden module.toml) → uebergabe-<ziel>/<name>.json, Fassung 2: Inhalt mit einem Schlüssel aus dem einmaligen Code
 * verschlüsselt (secretbox), der Code steht nur im Browser. Format und Regeln: docs/MODUL-SCHNITTSTELLE.md („Patientenübergabe“).
 */
final class PraxisherzUebergabe {
    /** Sekunden, die eine Übergabe gilt. Der Browser löst sofort ein; die Frist fängt nur einen geschlossenen Tab ab. */
    public const GUELTIG = 120;
    public const FASSUNG = 2;
    /** Module, die einen Patienten aus T2med untereinander weitergeben (je Paar ein Austauschordner). */
    public const MODULE = ['kasse', 'signatur', 'sono', 'fragebogen', 'telefon', 'doku'];
    /** Wurzel der Austauschordner (Tests setzen einen eigenen Ordner). */
    public static string $basis = '/var/spool/praxisherz/austausch';

    public static function ordner(string $a, string $b): string {
        foreach ([$a, $b] as $m) if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/D', $m)) throw new InvalidArgumentException('Ungültiges Modul.');
        $paar = [$a, $b];
        sort($paar);
        return self::$basis . '/' . implode('_', $paar);
    }

    /** Ist der gemeinsame Ordner beider Module da (beide installiert und einander angemeldet)? */
    public static function bereit(string $von, string $ziel): bool {
        return $von !== $ziel && in_array($von, self::MODULE, true) && in_array($ziel, self::MODULE, true) && is_dir(self::ordner($von, $ziel));
    }

    private static function name(string $code): string {
        return bin2hex(sodium_crypto_generichash('praxisherz-uebergabe-v2|datei', (string)hex2bin($code), 16));
    }

    private static function schluessel(string $code): string {
        return sodium_crypto_generichash('praxisherz-uebergabe-v2|schluessel', (string)hex2bin($code), SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    /** Abgelaufene Übergaben in einem Ordner entfernen (auch liegengebliebene Zwischendateien und Zeiten in der Zukunft). */
    private static function aufraeumen(string $ordner, int $jetzt, int $frist): void {
        foreach (array_merge(glob($ordner . '/*.json') ?: [], glob($ordner . '/.*.tmp') ?: []) as $alt) {
            if (is_link($alt) || !is_file($alt)) continue;
            $zeit = @filemtime($alt);
            if ($zeit === false || $zeit < $jetzt - $frist || $zeit > $jetzt + $frist) @unlink($alt);
        }
    }

    /** Legt die Übergabe an und liefert den Code (32 Hex-Zeichen) für die Adresse /<ziel>/#uebergabe=<code>. */
    public static function schreiben(string $von, string $ziel, string $kontext, string $token, int $bis, string $fhirBasis = '', ?int $jetzt = null, string $daten = '', array $patient = []): string {
        $jetzt ??= time();
        // Patient aus GDT (Basis beta.360): ohne Zugang zu T2med; es gehen nur Patient, Arbeitsplatz und die Frist des Auftrags mit. $daten = Datenordner
        // des abgebenden Moduls (dort liegt der Kontext). Das Zielmodul schreibt als Ergebnis ohne Messauftrag zurück (PraxisherzGdt::uebernehmen).
        $gdt = null;
        if (PraxisherzGdt::istKontext($kontext)) {
            $g = $daten !== '' ? PraxisherzGdt::holen($daten, $kontext, $jetzt) : null;
            $p = $g !== null ? PraxisherzGdt::patientPruefen($g['patient']) : null;
            if ($p === null) throw new InvalidArgumentException('Der Auftrag aus T2med (GDT) ist abgelaufen (höchstens 24 Stunden). Bitte das Gerät in T2med erneut aufrufen.');
            $gdt = ['art' => 'gdt', 'patient' => $p, 'platz' => (string)($g['platz'] ?? '')];
            $bis = (int)$g['zeit'] + PraxisherzGdt::GUELTIG;
            $kontext = $token = '';
        } else {
            PraxisherzFhir::kontextPruefen($kontext);
            if ($token === '' || strlen($token) > 16000) throw new InvalidArgumentException('Der T2med-Zugang ist abgelaufen. Bitte die Akte frisch aus T2med öffnen.');
            if ($bis <= $jetzt) throw new InvalidArgumentException('Der T2med-Zugang ist abgelaufen (höchstens 4 Stunden nach dem Aufruf). Bitte die Akte frisch aus T2med öffnen.');
            // Angaben zum Patienten (freiwillig): Ein Zielmodul nur mit GDT hat keinen Zugang zu FHIR und übernimmt ihn damit ohne Messauftrag.
            if (($q = PraxisherzGdt::patientPruefen($patient)) !== null) $gdt = ['patient' => $q];
        }
        if (!self::bereit($von, $ziel)) throw new RuntimeException('Für diese Übergabe fehlt der gemeinsame Ordner der beiden Module. Bitte beide Module aktualisieren (Einrichtung → Module).');
        $ordner = self::ordner($von, $ziel) . '/uebergabe-' . $ziel;
        if (!is_dir($ordner) && !@mkdir($ordner, 0770)) throw new RuntimeException('Übergabeordner nicht anlegbar.');
        @chmod($ordner, 0770);
        self::aufraeumen($ordner, $jetzt, self::GUELTIG);
        $code = bin2hex(random_bytes(16));
        $name = self::name($code);
        $klar = json_encode(['kontext' => $kontext, 'token' => $token, 'bis' => $bis, 'zeit' => $jetzt, 'von' => $von, 'basis' => isset($gdt['art']) ? '' : $fhirBasis] + ($gdt ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $daten = json_encode(['v' => self::FASSUNG, 'von' => $von, 'zeit' => $jetzt,
            'daten' => base64_encode($nonce . sodium_crypto_secretbox($klar, $nonce, self::schluessel($code)))], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        sodium_memzero($klar);
        $tmp = $ordner . '/.' . $name . '.tmp';
        if (file_put_contents($tmp, $daten) !== strlen($daten)) { @unlink($tmp); throw new RuntimeException('Übergabe nicht schreibbar.'); }
        chmod($tmp, 0660);   // das Zielmodul muss lesen und löschen dürfen (ACL des Austauschordners)
        if (!rename($tmp, $ordner . '/' . $name . '.json')) { @unlink($tmp); throw new RuntimeException('Übergabe nicht schreibbar.'); }
        return $code;
    }

    /**
     * Übergabe einmalig einlösen: Datei lesen und sofort löschen. Liefert {art: fhir|gdt, kontext, token, bis, basis, von} (bei gdt zusätzlich
     * patient und platz, kontext/token leer – dann PraxisherzGdt::uebernehmen); wirft, wenn sie fehlt,
     * abgelaufen ist oder sich nicht öffnen lässt (unbekannte Fassung oder verändert: nie raten).
     */
    public static function lesen(string $von, string $ziel, string $code, ?int $jetzt = null): array {
        $jetzt ??= time();
        $abgelaufen = new InvalidArgumentException('Die Übergabe ist abgelaufen oder schon verwendet. Bitte den Patienten erneut aus T2med öffnen.');
        if (!preg_match('/^[0-9a-f]{32}$/D', $code) || !self::bereit($von, $ziel)) throw $abgelaufen;
        $ordner = self::ordner($von, $ziel) . '/uebergabe-' . $ziel;
        $datei = $ordner . '/' . self::name($code) . '.json';
        $roh = is_file($datei) && !is_link($datei) && filesize($datei) <= 20000 ? (string)file_get_contents($datei) : '';
        @unlink($datei);
        if (is_dir($ordner)) self::aufraeumen($ordner, $jetzt, 300);
        $huelle = $roh !== '' ? json_decode($roh, true) : null;
        $kiste = is_array($huelle) && ($huelle['v'] ?? null) === self::FASSUNG && is_string($huelle['daten'] ?? null) ? base64_decode($huelle['daten'], true) : false;
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $klar = is_string($kiste) && strlen($kiste) > $n + SODIUM_CRYPTO_SECRETBOX_MACBYTES
            ? sodium_crypto_secretbox_open(substr($kiste, $n), substr($kiste, 0, $n), self::schluessel($code)) : false;
        $d = $klar !== false ? json_decode($klar, true) : null;
        if (!is_array($d) || !is_string($d['kontext'] ?? null) || !is_string($d['token'] ?? null) || ($d['von'] ?? '') !== $von
            || (int)($d['zeit'] ?? 0) < $jetzt - self::GUELTIG || (int)($d['zeit'] ?? 0) > $jetzt + 60 || (int)($d['bis'] ?? 0) <= $jetzt) throw $abgelaufen;
        if (($d['art'] ?? '') === 'gdt') {
            $p = PraxisherzGdt::patientPruefen($d['patient'] ?? null);
            if ($p === null) throw $abgelaufen;
            return ['art' => 'gdt', 'kontext' => '', 'token' => '', 'bis' => (int)$d['bis'], 'basis' => '', 'von' => $von, 'patient' => $p, 'platz' => (string)($d['platz'] ?? '')];
        }
        if ($d['kontext'] === '' || $d['token'] === '') throw $abgelaufen;
        $p = PraxisherzGdt::patientPruefen($d['patient'] ?? null);
        return ['art' => 'fhir', 'kontext' => $d['kontext'], 'token' => $d['token'], 'bis' => (int)$d['bis'], 'basis' => (string)($d['basis'] ?? ''), 'von' => $von]
            + ($p !== null ? ['patient' => $p, 'platz' => ''] : []);
    }
}

/**
 * Feste Dateien eines Moduls (public/assets: CSS, Skripte, Bilder) ausliefern (core_api 6, Basis ab 0.22.0-beta.263). Jede Anfrage an ein Modul
 * läuft durch die Anmeldeprüfung der Basis und durch PHP; der Browser soll die Dateien deshalb möglichst nicht erneut holen:
 * - Adresse mit ?v=<Prüfsumme der Datei> (`pruefsumme()`, erste 8 Zeichen MD5) oder ?v=<Version des Moduls> ⇒ ein Jahr gültig und
 *   unveränderlich (ändert sich die Datei, ändert sich die Adresse),
 * - sonst eine Stunde, danach nur Nachfrage mit ETag (Antwort 304 ohne Inhalt),
 * - CSS, Skripte, JSON und SVG gepackt, wenn der Browser es kann. Nur feste Dateien ohne Daten der Praxis, daher kein BREACH-Risiko.
 * Im Router ganz an den Anfang, vor jede andere Arbeit: Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen.
 */
final class PraxisherzDatei {
    public const TYPEN = ['css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'json' => 'application/json; charset=utf-8',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'ppd' => 'application/vnd.cups-ppd'];
    public const LANG = 'private, max-age=31536000, immutable';
    public const KURZ = 'private, max-age=3600';
    private const PACKEN = ['css', 'js', 'json', 'svg'];

    /** Wert für ?v= einer Datei (ändert sich mit dem Inhalt). */
    public static function pruefsumme(string $datei): string { return substr((string)@md5_file($datei), 0, 8); }

    /**
     * @param list<string> $arten erlaubte Endungen (Teilmenge von TYPEN), z. B. ['css', 'js']
     * @param string $v Wert von ?v= (leer, wenn nicht angegeben); $version = Version des Moduls, falls die Seiten diese statt der Prüfsumme anhängen
     * @return array{0:int,1:array<string,string>,2:string} Status, Kopfzeilen, Inhalt
     */
    public static function antwort(string $ordner, string $name, array $arten, string $v = '', string $version = '', string $ifNoneMatch = '', string $acceptEncoding = ''): array {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $datei = $ordner . '/' . $name;
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,80}$/D', $name) || str_contains($name, '..') || !isset(self::TYPEN[$ext]) || !in_array($ext, $arten, true)
            || !is_file($datei)) return [404, ['Cache-Control' => 'no-store'], ''];
        $text = in_array($ext, self::PACKEN, true);
        $packen = $text && (int)filesize($datei) >= 1024 && function_exists('gzencode')
            && str_contains(strtolower($acceptEncoding), 'gzip') && !preg_match('/gzip\s*;\s*q=0(\.0+)?\s*(,|$)/i', $acceptEncoding);
        $etag = 'W/"' . dechex((int)filemtime($datei)) . '-' . dechex((int)filesize($datei)) . ($packen ? '-gz' : '') . '"';
        $lang = $v !== '' && (hash_equals(self::pruefsumme($datei), $v) || ($version !== '' && hash_equals($version, $v)));
        $kopf = ['Content-Type' => self::TYPEN[$ext], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $lang ? self::LANG : self::KURZ, 'ETag' => $etag];
        if ($text) $kopf['Vary'] = 'Accept-Encoding';
        if ($ext === 'ppd') $kopf['Content-Disposition'] = 'attachment; filename="' . $name . '"';
        if (in_array($etag, array_map('trim', explode(',', $ifNoneMatch)), true)) return [304, $kopf, ''];
        $inhalt = (string)file_get_contents($datei);
        if ($packen && is_string($gepackt = gzencode($inhalt, 6))) { $kopf['Content-Encoding'] = 'gzip'; $inhalt = $gepackt; }
        return [200, $kopf, $inhalt];
    }

    /** Liefert die Datei zu dieser Anfrage aus (Kopfzeilen der Anfrage, ?v=) und beendet sie. @param list<string> $arten */
    public static function senden(string $ordner, string $name, array $arten, string $version = ''): never {
        [$status, $kopf, $inhalt] = self::antwort($ordner, $name, $arten, is_string($_GET['v'] ?? null) ? $_GET['v'] : '', $version,
            (string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), (string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''));
        http_response_code($status);
        foreach ($kopf as $n => $w) header($n . ': ' . $w);
        echo $inhalt;
        exit;
    }
}

/**
 * Verzeichnis der Basis (Praxis → Verzeichnis) für Module mit `[[connections]] id = "patienten"` (ab core_api 11, Basis 0.22.0-beta.358):
 * Telefonbuch (Patienten und feste Nummern), Handy, E-Mail, Wünsche für Rechnungen und Dokumente, Einwilligung in den Versand per E-Mail.
 * Lesen: verzeichnis() liefert die Klasse Praxisherz\Core\Verzeichnis der Basis, nur lesend (finden, nachPatientennummer, patientWahl, suchen,
 * nachNummer, eintrag, ohneRueckfrage, handyVon, heimVon, anschriftVon, bewohner …). Ändern nur über melden(): eine Datei im Ordner der Meldungen, die Basis übernimmt sie
 * (Format in docs/MODUL-SCHNITTSTELLE.md, „Verzeichnis“). Das Modul gehört dafür zur Gruppe ph-patienten (Modulverwaltung).
 */
final class PraxisherzPatienten {
    /** Tests: anderer Ordner des Verzeichnisses bzw. der Meldungen (sonst die der Basis). */
    public static ?string $ordner = null;
    public static ?string $meldungen = null;

    /** @return class-string<\Praxisherz\Core\Verzeichnis>|null Klasse der Basis (nur lesend) oder null, wenn es kein Verzeichnis gibt. */
    public static function verzeichnis(): ?string {
        if (!class_exists('Praxisherz\\Core\\Verzeichnis', false)) {
            $datei = dirname(__DIR__) . '/Verzeichnis.php';
            if (!is_file($datei)) return null;
            require_once $datei;
        }
        $k = 'Praxisherz\\Core\\Verzeichnis';
        $ordner = self::$ordner ?? (getenv('PRAXISHERZ_PATIENTEN_ORDNER') ?: '/var/lib/praxisherz/patienten');
        if ($k::$ordner !== $ordner || !$k::$nurLesen) { $k::$ordner = $ordner; $k::$nurLesen = true; $k::zuruecksetzen(); }
        if (($meldungen = self::$meldungen ?? getenv('PRAXISHERZ_PATIENTEN_MELDUNGEN')) !== false) $k::$meldungen = $meldungen;
        return @is_file($ordner . '/patienten.sqlite') ? $k : null;
    }

    /** Eintrag zu Angaben des Moduls (Patientennummer, sonst Name + Geburtsdatum), null = keiner oder nicht eindeutig. */
    public static function finden(string $nummer, string $vorname = '', string $nachname = '', string $geburtsdatum = ''): ?array {
        $k = self::verzeichnis();
        if (!$k) return null;
        try { return $k::finden($nummer, $vorname, $nachname, $geburtsdatum); } catch (\PDOException) { return null; }
    }

    /**
     * Fester Eintrag zu einer Telefon-, Faxnummer, E-Mail- oder KIM-Adresse mit allen Wegen zurück (rid, bid, name, telefon, fax, email, kim, antwortweg);
     * null = unbekannt, mehrdeutig oder kein Verzeichnis. Ab core_api 31. Grundlage der Wahl beim „Antworten“.
     */
    public static function antwortKontakt(string $kontakt): ?array {
        $k = trim($kontakt) !== '' ? self::verzeichnis() : null;
        try { return $k ? $k::antwortKontakt($kontakt) : null; } catch (\PDOException) { return null; }
    }

    /**
     * Welcher Weg ist beim Antworten vorgewählt? $da = angebotene Wege in der Reihenfolge des Moduls (der erste ist seine eigene Wahl), $wunsch = antwortweg aus dem
     * Verzeichnis ('' = automatisch). Ein Wunsch, der gerade nicht geht, zählt nicht. '' = es gibt keinen Weg.
     */
    public static function antwortWeg(array $da, string $wunsch): string { return in_array($wunsch, $da, true) ? $wunsch : (string)($da[0] ?? ''); }

    /** Voreinstellung der Praxis für Patienten ohne eigenen antwortweg ('' = automatisch). Ab core_api 31. Auf eine E-Mail bleibt E-Mail vorgewählt. */
    public static function antwortVorgabe(): string {
        $k = self::verzeichnis();
        try { return $k ? $k::antwortVorgabe() : ''; } catch (\PDOException) { return ''; }
    }

    /**
     * Vor jeder Nachricht an einen Patienten: Welche dieser Nummern und Adressen gehören nicht (nur) ihm, sondern einem Heim oder einer Auskunftsperson
     * (Verzeichnis::fremderKontakt, die eine Regel für alle Module)? Von selbst geht nichts hinaus, wenn eine davon fest ist; von Hand steht satz auf der Seite,
     * der Knopf fragt nach und schickt die marke mit (fremdPruefen). $e = Eintrag im Verzeichnis, null = nicht dort. Leer = alles wie immer (auch ohne Verzeichnis).
     * @return list<array{wem:string, fest:bool, widerrufen:bool, satz:string, marke:string}>
     */
    public static function fremd(?array $e, string ...$kontakte): array {
        $k = self::verzeichnis();
        $o = [];
        foreach ($k ? $kontakte : [] as $kontakt) {
            try { $f = $k::fremderKontakt($e ?? ['rid' => 0], $kontakt); } catch (\PDOException) { $f = null; }
            if ($f) $o[] = $f + ['marke' => substr(hash('sha256', $f['satz'] . '|' . ($k::handy($kontakt) ?: mb_strtolower(trim($kontakt)))), 0, 16)];
        }
        return $o;
    }

    /**
     * Ist das die hinterlegte Nummer oder E-Mail-Adresse dieses Patienten (Verzeichnis::seineNummer, seineAdresse – die eine Regel für alle Module)? Verglichen wird, wohin
     * gesendet wird. false ⇒ nur PraxisherzModul::neutralerText(), ohne Anrede, Namen und Angebote, gleich ob der Patient bekannt ist. Eben bestätigt (Meldung mit
     * kontakt_bestaetigt, die der Dienst noch nicht übernommen hat) zählt schon. $e = Eintrag im Verzeichnis, null = nicht dort.
     */
    public static function seine(?array $e, string $kontakt): bool {
        $k = $e !== null && trim($kontakt) !== '' ? self::verzeichnis() : null;
        if (!$k) return false;
        $mail = str_contains($kontakt, '@');
        try {
            if ($mail ? $k::seineAdresse($e, $kontakt) : $k::seineNummer($e, $kontakt)) return true;
            if (!array_filter($k::fremderKontakt($e, $kontakt) ?? [], static fn($w): bool => $w === true)) {
                $wert = $mail ? $k::email($kontakt) : $k::handy($kontakt);
                foreach ($wert !== '' && trim((string)($e['nummer'] ?? '')) !== '' ? self::wartend(['nummer' => (string)$e['nummer']]) : [] as $m)
                    if (($m['kontakt_bestaetigt'] ?? false) === true && $wert === ($mail ? $k::email((string)($m['email'] ?? '')) : $k::handy((string)($m['handy'] ?? '')))) return true;
            }
        } catch (\PDOException) { return false; }
        return false;
    }

    /** Rückfrage am Senden-Knopf (data-frage), wenn etwas an ein Heim oder an jemanden mit widerrufener Auskunft ginge; '' = keine. */
    public static function fremdFrage(array $fremd): string { return array_filter($fremd, static fn(array $f): bool => $f['fest'] || $f['widerrufen']) ? 'Trotzdem dorthin senden?' : ''; }

    /** Marken derer, an die auch von selbst etwas gehen darf (gemeinsame Nummer mit einer Auskunftsperson): für Dienste, die niemanden fragen können. */
    public static function fremdVonSelbst(array $fremd): string { return implode(',', array_column(array_filter($fremd, static fn(array $f): bool => !$f['fest'] && !$f['widerrufen']), 'marke')); }

    /** Hinweis im Formular vor dem Senden-Knopf, mit den Marken (Feld „fremd“) und dem Weg zum Patienten im Verzeichnis; '' ohne fremde Nummer. $feld: Attribute des versteckten Felds (form="…"). */
    public static function fremdHinweis(array $fremd, ?array $e, PraxisherzModul $k, string $feld = ''): string {
        if (!$fremd) return '';
        $h = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $frage = self::fremdFrage($fremd) !== '';
        return '<div class="ph-fremd' . ($frage ? ' stark' : '') . '" role="note">' . $k->symbol($frage ? 'warnung' : 'info') . '<p>' . $h(implode(' ', array_unique(array_column($fremd, 'satz'))))
            . (($rid = (int)($e['rid'] ?? 0)) > 0 && $k->darfPatienten() ? ' <a href="/verwaltung/patienten?id=' . $rid . '#fremd">Im Verzeichnis ändern</a>' : '') . '</p><input type="hidden" name="fremd" value="' . $h(implode(',', array_column($fremd, 'marke'))) . '"' . $feld . '></div>';
    }

    /** Hat die Person am Bildschirm alles gesehen, was fremd() jetzt sagt? $gezeigt = Marken mit Komma aus dem Formular. '' = ja, sonst die Meldung (nichts senden). */
    public static function fremdPruefen(array $fremd, mixed $gezeigt): string {
        $da = is_string($gezeigt) ? explode(',', $gezeigt) : [];
        $neu = array_filter($fremd, static fn(array $f): bool => !in_array($f['marke'], $da, true));
        return $neu ? implode(' ', array_column($neu, 'satz')) . ' Es wurde nichts verschickt. Bitte prüfen und noch einmal senden.' : '';
    }

    /**
     * Seit wann gehört diese Patientennummer der Person im Verzeichnis (0 = schon immer oder nicht bekannt)? Was ein Modul nur unter der Nummer gemerkt hat, gilt
     * erst ab dann: Davor gehörte sie jemand anderem.
     */
    public static function nummerSeit(string $nummer): int {
        $k = $nummer !== '' ? self::verzeichnis() : null;
        try { return $k ? $k::nummerSeit($nummer) : 0; } catch (\PDOException) { return 0; }
    }

    /**
     * Geschlecht laut Verzeichnis: male | female | other, '' = nicht bekannt, kein Zugang oder der Patient ist nicht sicher derselbe. Nur zum Füllen
     * leerer Felder; Angaben aus dem Aufruf von T2med gehen vor. Ältere Basis: ''.
     */
    public static function geschlecht(array $patient): string {
        $k = self::verzeichnis();
        if (!$k) return '';
        try { $g = (string)($k::sicher($patient)['geschlecht'] ?? ''); } catch (\PDOException) { return ''; }
        return in_array($g, ['male', 'female', 'other'], true) ? $g : '';
    }

    /**
     * Änderung melden (Kontakt, Wünsche, Einwilligung). $m = ['patient' => [nummer, vorname, nachname, geburtsdatum, geschlecht (nur beim Anlegen mit nur_nummer)], 'email', 'handy',
     * 'rechnung' (post|postdup|mail), 'dokumente' (nein|mail), 'passwort' (sms|geb), 'einwilligung' (geschickt|ja|nein), 'einw_quelle'
     * ('muendlich' bei mündlicher Zustimmung), 'einwilligung_sms' und 'einwilligung_erinnerung' (ja|nein, gleiche Regeln), 'einwilligung_abrechnung'
     * (ja|nein, Abrechnung über die PVS: „ja“ nur aus Fragebogen und Signatur und nur, wenn dafür unterschrieben wurde; mit 'zeit' nie über einen neueren Stand), 'geprueft' (true, nur Fragebogen
     * und Signatur: der Patient hat seine Daten bestätigt), 't2med' (Handynummer und E-Mail in T2med: steht | offen | nein, siehe PraxisherzT2medKontakt), 'bestaetigt' (Liste der Einwilligungsfelder, die der Patient nur bestätigt hat: gelten nur, solange dort noch „ja“ steht), 'versicherung' (privat|gesetzlich), 'wer' (Name der Person), 'anlegen' (true = unbekannten Patienten anlegen)]. Schriftliche
     * Einwilligungen nimmt die Basis nur von Fragebogen und Signatur an. false = Ordner fehlt (Verbindung nicht angemeldet).
     * $pdf = Pfad eines PDFs, das zur Meldung gehört (nur Signatur: 'auskunft' => ['kennung' => …], unterschriebene Auskunft an Angehörige).
     */
    public static function melden(array $m, string $pdf = ''): bool {
        $dir = self::$meldungen ?? (getenv('PRAXISHERZ_PATIENTEN_MELDUNGEN') ?: '/var/spool/praxisherz/patienten');
        if (!@is_dir($dir)) return false;
        $json = (string)json_encode(['format' => 1] + $m, JSON_UNESCAPED_UNICODE);
        if (strlen($json) > 16000) throw new RuntimeException('Meldung an das Verzeichnis zu groß.');
        // Mikrosekunden im Namen: Die Basis liest der Reihe nach, zwei Meldungen eines Augenblicks bleiben in ihrer Reihenfolge
        [$u, $sek] = explode(' ', microtime());
        $name = date('Ymd-His', (int)$sek) . '-' . substr($u, 2, 6) . bin2hex(random_bytes(6));
        if ($pdf !== '' && (!@copy($pdf, "$dir/$name.pdf") || !@chmod("$dir/$name.pdf", 0640))) { @unlink("$dir/$name.pdf"); return false; }      // vor der Meldung: sie ist das Zeichen für die Basis
        if (@file_put_contents("$dir/.$name.neu", $json) !== strlen($json)) { @unlink("$dir/.$name.neu"); @unlink("$dir/$name.pdf"); return false; }
        @chmod("$dir/.$name.neu", 0640);                  // Gruppe ph-patienten: die Basis (ph-core) liest sie
        return @rename("$dir/.$name.neu", "$dir/$name.json");
    }

    /**
     * Neuen Patienten mit Patientennummer ins Verzeichnis übernehmen (Aufruf aus T2med über FHIR oder GDT, Eingabe von Hand). Steht die Nummer schon dort, geschieht nichts;
     * ein vorhandener Eintrag wird nie geändert, nur eine fehlende Nummer ergänzt, wenn sie von Hand kommt ($hand). Ohne Nummer, Nachname oder
     * Geburtsdatum und ohne Zugang zum Verzeichnis: false. $ergaenzen: Telefon und E-Mail eines vorhandenen Patienten in leere Felder eintragen (GDT). Stört das Modul nie. Telefon und Kasse nennen die Felder anders (geburt, telefone; birthdate …).
     */
    public static function neu(array $p, string $wer, bool $hand = false, bool $ergaenzen = false): bool {
        $k = self::verzeichnis();
        if (!$k) return false;
        try {
            $p += ['geburtsdatum' => $p['geburt'] ?? $p['birthdate'] ?? '', 'vorname' => $p['given'] ?? '', 'nachname' => $p['family'] ?? '', 'geschlecht' => $p['gender'] ?? ''];
            $a = $k::angaben($p);
            if ($a['nummer'] === '' || $a['nachname'] === '' || $a['geburtsdatum'] === '' ) return false;
            $da = $k::nachPatientennummer($a['nummer']);
            if ($da && !$hand) self::t2medSteht($k, $da, $a, $p, $wer);
            if ($da && (!$ergaenzen || $hand || ($da['email'] !== '' && $da['handy'] !== '' && $da['telefone']))) return false;
            $m = ['patient' => $a, 'anlegen' => true, 'nur_nummer' => true, 'nur_neu' => true, 'hand' => $hand, 'wer' => $wer];
            if (!$hand) {
                foreach (is_array($p['telefone'] ?? null) ? $p['telefone'] : [$p['telefon'] ?? $p['phone'] ?? ''] as $tel)       // je Art die erste Nummer
                    if (is_string($tel) && $tel !== '') $m += [$k::handy($tel) !== '' ? 'handy' : 'telefon' => $tel];
                if (is_string($p['email'] ?? null) && $p['email'] !== '') $m['email'] = $p['email'];
            }
            if ($da) {
                if (!array_intersect_key($m, ['email' => 1, 'handy' => 1, 'telefon' => 1])) return false;
                $m['ergaenzen'] = true;
            }
            return self::melden($m);
        } catch (Throwable) { return false; }
    }

    /** Fragt die Patientenkarte gerade „in T2med übernehmen?“, und T2med nennt beim Aufruf genau diesen Wert: melden, damit die Frage verschwindet. */
    private static function t2medSteht(string $k, array $e, array $a, array $p, string $wer): void {
        if ((string)$e['geburt'] !== $a['geburtsdatum'] || !($offen = $k::t2medOffen($e))) return;
        $steht = ['handy' => array_values(array_filter([...(is_array($p['telefone'] ?? null) ? $p['telefone'] : []), $p['telefon'] ?? $p['phone'] ?? ''], 'is_string')),
            'email' => array_values(array_filter([...(is_array($p['emails'] ?? null) ? $p['emails'] : []), $p['email'] ?? ''], 'is_string'))];
        $steht = ['handy' => array_values(array_filter(array_map([$k, 'handy'], $steht['handy']), 'strlen')), 'email' => array_values(array_filter(array_map([$k, 'email'], $steht['email']), 'strlen'))];
        foreach ($offen as $z) if (in_array($z['wert'], $steht[$z['feld']], true)) { self::melden(['patient' => $a, 'nur_nummer' => true, 't2med' => ['steht' => $steht], 'wer' => $wer]); return; }
    }

    /**
     * Meldungen zu diesem Patienten (nummer, vorname, nachname, geburtsdatum), die die Basis noch nicht übernommen hat, älteste zuerst. Wer beides braucht, liest
     * zuerst hier und dann das Verzeichnis: So geht nichts verloren, was die Basis gerade übernimmt.
     * @return list<array>
     */
    public static function wartend(array $patient): array {
        $k = self::verzeichnis();
        $o = [];
        foreach ($k ? array_slice(@glob((self::$meldungen ?? (getenv('PRAXISHERZ_PATIENTEN_MELDUNGEN') ?: '/var/spool/praxisherz/patienten')) . '/*.json') ?: [], 0, 500) : [] as $datei) {
            $m = is_link($datei) ? null : json_decode((string)@file_get_contents($datei, false, null, 0, 16384), true);
            if (!is_array($m) || !is_array($m['patient'] ?? null)) continue;
            $p = array_map(static fn($x) => is_scalar($x) ? (string)$x : '', $m['patient']);
            if ($k::dieselbePerson($p, $patient)) $o[] = $m;
        }
        return $o;
    }

    /**
     * Kennzeichen „Vertretungspatient“ (Verzeichnis::ohneAngebot), gemeldet, aber von der Basis noch nicht übernommen: So stimmt eine Seite gleich nach dem Klick.
     * @return array<string,bool> Patientennummer ohne führende Nullen → markiert | zurückgenommen, die letzte Meldung gilt
     */
    public static function vertretungWartend(): array {
        $o = [];
        foreach (@glob((self::$meldungen ?? (getenv('PRAXISHERZ_PATIENTEN_MELDUNGEN') ?: '/var/spool/praxisherz/patienten')) . '/*.json') ?: [] as $datei) {
            $t = is_link($datei) ? '' : (string)@file_get_contents($datei, false, null, 0, 16384);
            $m = str_contains($t, '"vertretung"') ? json_decode($t, true) : null;
            if (is_bool($m['vertretung'] ?? null) && is_scalar($m['patient']['nummer'] ?? null)) $o[ltrim((string)$m['patient']['nummer'], '0')] = $m['vertretung'];
        }
        return $o;
    }
    /** Dasselbe für „HZV bei anderem Arzt“ (Verzeichnis::vertretungHzv). @return array<string,array{0:string,1:string}> Patientennummer → ['' | nein | Vertrag, Quartal der Angabe]; wer die Marke gerade bekommt oder verliert, hat ['', ''] */
    public static function vertretungHzvWartend(): array {
        $o = [];
        foreach (@glob((self::$meldungen ?? (getenv('PRAXISHERZ_PATIENTEN_MELDUNGEN') ?: '/var/spool/praxisherz/patienten')) . '/*.json') ?: [] as $datei) {
            $t = is_link($datei) ? '' : (string)@file_get_contents($datei, false, null, 0, 16384);
            $m = str_contains($t, '"vertretung') ? json_decode($t, true) : null;
            if (!is_scalar($m['patient']['nummer'] ?? null)) continue;
            $n = ltrim((string)$m['patient']['nummer'], '0');
            if (is_bool($m['vertretung'] ?? null)) $o[$n] = ['', '']; elseif (is_string($m['vertretung_hzv'] ?? null)) $o[$n] = $m['vertretung_hzv'] === '' ? ['', ''] : [$m['vertretung_hzv'], (string)($m['vertretung_hzv_ab'] ?? '')];
        }
        return $o;
    }
}


/**
 * Neue Handynummer oder E-Mail-Adresse eines Patienten nach T2med (docs/MODUL-SCHNITTSTELLE.md „Kontaktdaten in T2med“): EIN Merker im Verzeichnis für alle
 * Module. Die Patientenkarte fragt „in T2med übernehmen?“, geschrieben wird nur nach dem Klick, nur mit gültigem Aufruf aus T2med und nur, wenn T2med
 * denselben Patienten nennt (Patientennummer und Geburtsdatum). Festnetznummern bleiben immer unberührt.
 */
final class PraxisherzT2medKontakt {
    /** Gibt es das Verzeichnis mit dem gemeinsamen Merker? */
    public static function bereit(): bool { return PraxisherzPatienten::verzeichnis() !== null; }

    /**
     * Welche dieser Angaben fragt die Patientenkarte selbst? Nur bei sicher gefundenem Patienten mit Nummer und Geburtsdatum und nur, was im Verzeichnis gilt oder schon
     * dorthin gemeldet ist – diese meldet die Methode als „fehlt in T2med“. Der Rest bleibt Sache des Moduls.
     * $melden = false: T2med wurde nicht gefragt (Ablage per GDT) – dann zählt nur, dass ein geänderter Wert dort ohnehin schon als offen vermerkt ist.
     * @param array{handy?:string,email?:string} $werte
     * @return list<string> übernommene Felder (handy, email)
     */
    public static function anKarte(array $patient, array $werte, string $wer, bool $melden = true): array {
        if (!self::bereit()) return [];
        $k = PraxisherzPatienten::verzeichnis();
        try {
            $wartend = PraxisherzPatienten::wartend($patient);
            $e = $k::sicher($patient);
            if (!$e || ltrim((string)$e['nummer'], '0') === '' || (string)$e['geburt'] === '') return [];
            $gilt = ['handy' => $k::handyVon($e), 'email' => (string)$e['email']];
            foreach ($wartend as $m) foreach ($gilt as $feld => $_) if (is_string($m[$feld] ?? null) && $m[$feld] !== '') $gilt[$feld] = (string)$k::$feld($m[$feld]);
            $offen = [];
            foreach ($gilt as $feld => $g) if (is_string($werte[$feld] ?? null) && ($w = (string)$k::$feld($werte[$feld])) !== '' && $w === $g) $offen[$feld] = $w;
            return $offen && (!$melden || self::melden($patient, ['offen' => $offen], $wer)) ? array_keys($offen) : [];
        } catch (Throwable) { return []; }
    }

    /** Steht an der Karte für genau diesen Wert „Nein“? Ein Modul trägt ihn dann nicht von selbst in T2med ein. */
    public static function nein(array $patient, string $feld, string $wert): bool {
        if (!self::bereit()) return false;
        $k = PraxisherzPatienten::verzeichnis();
        try {
            $e = $k::sicher($patient);
            return $e && $k::t2medNein($e, $feld, $wert);
        } catch (Throwable) { return false; }
    }

    /** Hat jemand diesen Wert an der Karte schon beantwortet (oder gilt er nicht mehr)? Für Module, die ihn später von selbst eintragen wollten. */
    public static function erledigt(array $patient, string $feld, string $wert): bool {
        if (!self::bereit()) return false;
        $k = PraxisherzPatienten::verzeichnis();
        try {
            foreach (PraxisherzPatienten::wartend($patient) as $m) if (isset($m[$feld])) return false;      // Änderung ist noch gar nicht eingetragen
            $e = $k::sicher($patient);
            if (!$e || (string)$e['geburt'] === '' || ltrim((string)$e['nummer'], '0') === '') return false;
            foreach ($k::t2medOffen($e) as $z) if ($z['feld'] === $feld && $z['wert'] === (string)$k::$feld($wert)) return false;
            return true;
        } catch (Throwable) { return false; }
    }

    /**
     * T2med und die Entscheidung der Praxis melden: ['steht' => ['handy' => [], 'email' => []]] = steht dort, ['nein' => ['handy' => '', 'email' => '']] = für diesen Wert nie
     * fragen, ['offen' => [...]] = fehlt dort. Ändert keine Angabe im Verzeichnis. Wirft nie.
     */
    public static function melden(array $patient, array $t2med, string $wer): bool {
        $t2med = array_filter(array_map(static fn($x) => is_array($x) ? array_filter($x) : [], $t2med));
        if (!$t2med || !self::bereit()) return false;
        try { return PraxisherzPatienten::melden(['patient' => $patient, 't2med' => $t2med, 'wer' => $wer]); } catch (Throwable) { return false; }
    }

    /**
     * Schritt „t2med-uebernehmen“ der Patientenkarte. $in: feld, kennung (aus der Karte, der Wert selbst kommt immer aus dem Verzeichnis) und entweder kontext
     * (Aufruf aus T2med in diesem Modul) oder uebergabe + von (Aufruf in einem anderen Modul). $wege: fhir = fn(): PraxisherzFhir,
     * zugang = fn(string $kontext): ?string – Zugriffstoken eines gültigen Aufrufs dieses Moduls, den diese Person hier geöffnet hat.
     * Muss erst jemand entscheiden (PraxisherzKontaktFrage), kommt ['frage' => ['satz' => …, 'alt' => …]] zurück und es ist nichts geschrieben; die Antwort steht dann in
     * $in als wahl (ersetzen | zusatz) mit alt (der angezeigte bisherige Wert). „Nicht ändern“ ist der Schritt t2med-nein der Basis.
     */
    public static function uebernehmen(PraxisherzModul $k, array $wege, array $patient, array $in): string|array {
        if (!$k->darfPatienten()) throw new InvalidArgumentException('Dafür fehlt das Recht auf das Verzeichnis (Einrichtung → Benutzer und Gruppen).');
        $v = self::bereit() ? PraxisherzPatienten::verzeichnis() : null;
        $e = $v ? $v::sicher($patient) : null;
        $z = null;
        if ($e) foreach ($v::t2medOffen($e) as $x) if ($x['feld'] === ($in['feld'] ?? '') && is_string($in['kennung'] ?? null) && hash_equals($x['kennung'], $in['kennung'])) $z = $x;
        if ($z === null) throw new InvalidArgumentException('Diese Angabe ist schon erledigt oder wurde geändert. Bitte die Seite neu laden.');
        $frisch = 'Der Zugang zu T2med ist abgelaufen. Bitte den Patienten erneut aus T2med öffnen.';
        if (is_string($in['uebergabe'] ?? null) && is_string($in['von'] ?? null)) {
            $d = PraxisherzUebergabe::lesen($in['von'], $k->id, $in['uebergabe']);
            if (($d['art'] ?? '') === 'gdt') throw new InvalidArgumentException('Der Patient kam per GDT aus T2med: Bitte dort von Hand eintragen.');
            [$kontext, $token] = [$d['kontext'], $d['token']];
        } else {
            $kontext = is_string($in['kontext'] ?? null) ? $in['kontext'] : '';
            PraxisherzFhir::kontextPruefen($kontext);
            if (PraxisherzGdt::istKontext($kontext)) throw new InvalidArgumentException('Der Patient kam per GDT aus T2med: Bitte dort von Hand eintragen.');
            $token = (string)(($wege['zugang'])($kontext) ?? '');
        }
        if ($token === '') throw new InvalidArgumentException($frisch);
        $fhir = ($wege['fhir'])();
        $p = $fhir->patient($kontext, $token);
        if ($p['nummer'] === '' || $p['nummer'] !== ltrim((string)$e['nummer'], '0') || $p['geburtsdatum'] === '' || $p['geburtsdatum'] !== (string)$e['geburt']) {
            throw new InvalidArgumentException('In T2med ist ein anderer Patient geöffnet. Bitte diesen Patienten in T2med öffnen; es wurde nichts geändert.');
        }
        $handy = $z['feld'] === 'handy';
        // Bisherige Angaben derselben Art in T2med: Eine einzige wird ersetzt, bei mehreren (z. B. Angehörige) ist unklar, welche – dann kommt die neue dazu
        $bisher = $handy ? array_values(array_filter($p['telefone'], static fn(string $t): bool => PraxisherzModul::handy($t) !== '')) : $p['emails'];
        $art = $handy ? 'telefon' : 'email';
        $wahl = in_array($in['wahl'] ?? '', ['ersetzen', 'zusatz'], true) && is_string($in['alt'] ?? null) ? $in['wahl'] : '';
        $dazu = $wahl === 'zusatz' || ($wahl === '' && count($bisher) > 1);
        try { $r = $fhir->kontaktSchreiben($p['id'], $token, $handy ? PraxisherzDaten::handyAnzeige($z['wert']) : '', $handy ? '' : $z['wert'], $dazu ? [$art] : [], $wahl !== '' ? [$art => mb_substr($in['alt'], 0, 254)] : []); }
        catch (PraxisherzKontaktFrage $x) { return ['frage' => ['satz' => $x->getMessage(), 'alt' => $x->alt()[$art] ?? '']]; }
        if ($wahl === 'ersetzen' && $in['alt'] !== '') $bisher = [$in['alt']];
        self::melden(['nummer' => (string)$e['nummer'], 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'geburtsdatum' => (string)$e['geburt']], ['steht' => [$z['feld'] => [$z['wert']]]], $k->name());
        $was = $handy ? 'Handynummer' : 'E-Mail-Adresse';
        if (!$r[$handy ? 'telefon' : 'email']) return $was . ' stand in T2med schon so.';
        return $was . ' in T2med eingetragen' . ($dazu ? '. Die bisherigen stehen dort weiter.' : ($bisher ? ', bisher ' . $bisher[0] . '.' : '.'));
    }
}

/**
 * Patientenkarte in jedem Modul gleich (core_api 18, docs/MODUL-SCHNITTSTELLE.md „Patientenkarte“): Mit `[web] patient = true` fragt die Karte im
 * Browser jedes Modul per POST <pfad>/patient-karte, was für diesen Patienten offen ist. Der Patient steht nur im Körper der Anfrage. Jedes Modul
 * prüft selbst die Rechte der Person und nennt nur, was sie dort ohnehin sehen darf.
 */
final class PraxisherzKarte {
    /** So viele Vorgänge nennt ein Modul höchstens einzeln; „anzahl“ sagt, wie viele es wirklich sind. */
    public const MAX = 6;
    /** Übersicht des Patienten: höchstens so viele offene Vorgänge und Zeilen „Zuletzt“ je Modul. */
    public const MAX_OFFEN = 20;
    public const MAX_VERLAUF = 60;
    /** Merkmale des Patienten über der Übersicht (z. B. Teilnahme an einem Programm): höchstens so viele je Modul. */
    public const MAX_MERKMALE = 6;
    /** beantworten() kennt $t2med (neue Handynummer oder E-Mail an T2med übernehmen). */
    public const T2MED = true;
    /** Die Karte nimmt „datenschutz“ von mehreren Modulen und zeigt die neuere gültige Unterschrift. */
    public const DATENSCHUTZ_MEHRERE = true;

    /**
     * Anfrage beantworten und beenden. $zeilen: fn(array $patient, string $vorgang): array – Liste aus zeile(), Dringendes zuerst. $mehr: fn(array $patient): array –
     * weitere Felder (Telefon: anrufen, sms; Signatur und Fragebogen: datenschutz). $aktionen: Name → fn(array $patient, array $eingabe): string|array (Meldung).
     * $mehrzahl: Wort für mehrere Vorgänge des Moduls – die Karte fasst sie zusammen („3 Anliegen“).
     * $pruefen: fn(array $patient): ?array – Feld „pruefen“ für „Daten prüfen“ (ziele, laeuft, vergleich, ende; docs/MODUL-SCHNITTSTELLE.md). Dieses Feld und die
     * Schritte pruefen* gibt es nur mit dem Recht auf das Verzeichnis; null = das Modul hat gerade kein Gerät.
     * $uebersicht: fn(array $patient): array{offen: list, verlauf: list} – je Zeile aus eintrag(), nur für die Übersicht des Patienten (Anfrage mit
     * umfang = „uebersicht“); weitere Felder gehen unverändert mit. $nur: Name → fn(array $patient): mixed – ein einzelnes Feld, das die Übersicht
     * öfter nachfragt (Telefon: anruf). „merkmale“ in $uebersicht = Liste aus merkmal(): eigene Zeilen über „Noch offen“. Beides ist freiwillig; ohne nennt die Übersicht die Zeilen der Karte.
     * $t2med = ['fhir' => fn(): PraxisherzFhir, 'zugang' => fn(string $kontext): ?string]: Das Modul trägt neue Kontaktdaten auf Klick in T2med ein
     * (Schritt „t2med-uebernehmen“, PraxisherzT2medKontakt); die Karte erfährt es am Feld „t2med“.
     */
    public static function beantworten(PraxisherzModul $k, callable $zeilen, ?callable $mehr = null, array $aktionen = [], string $mehrzahl = 'Vorgänge', ?callable $pruefen = null, ?callable $uebersicht = null, array $nur = [], ?array $t2med = null): never {
        if ($t2med !== null && $k->darfPatienten()) {
            $ohne = $mehr;
            $mehr = static fn(array $patient): array => ($ohne ? $ohne($patient) : []) + ['t2med' => true];
            $aktionen['t2med-uebernehmen'] = static fn(array $patient, array $in): string|array => PraxisherzT2medKontakt::uebernehmen($k, $t2med, $patient, $in);
        }
        if ($pruefen !== null) {
            $darf = $k->darfPatienten(); $alt = $mehr;
            $stand = static function (array $patient) use ($pruefen, $darf): array { $d = $darf ? $pruefen($patient) : null; return is_array($d) ? ['pruefen' => $d + ['ziele' => [], 'laeuft' => null, 'vergleich' => null]] : []; };
            $mehr = static fn(array $patient): array => ($alt ? $alt($patient) : []) + $stand($patient);
            if (!$darf) $aktionen = array_filter($aktionen, static fn($a) => !str_starts_with((string)$a, 'pruefen'), ARRAY_FILTER_USE_KEY);
        }
        $senden = static function (array $d, int $code = 200): never {
            http_response_code($code);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        };
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $senden(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $senden(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 16384), true);
        $in = is_array($in) ? $in : [];
        $patient = self::patient(is_array($in['patient'] ?? null) ? $in['patient'] : []);
        if ($patient === null) $senden(['error' => 'Patient nicht eindeutig.'], 422);
        $breit = static function () use ($uebersicht, $in, $patient): array {
            if ($uebersicht === null || ($in['umfang'] ?? '') !== 'uebersicht') return [];
            $u = $uebersicht($patient);
            if (isset($u['merkmale'])) $u['merkmale'] = array_slice(array_values((array)$u['merkmale']), 0, self::MAX_MERKMALE);
            return ['offen' => array_slice(array_values($u['offen'] ?? []), 0, self::MAX_OFFEN), 'verlauf' => array_slice(array_values($u['verlauf'] ?? []), 0, self::MAX_VERLAUF)] + $u;
        };
        try {
            $aktion = is_string($in['aktion'] ?? null) ? $in['aktion'] : '';
            if ($aktion !== '') {
                if (!isset($aktionen[$aktion])) $senden(['error' => 'Unbekannter Schritt.'], 422);
                // Meldung als Text oder ['meldung' => …, 'rueckgaengig' => ['aktion' => …, 'kennung' => …, 'sekunden' => …]] (Knopf „Rückgängig“ in der Karte)
                $erg = $aktionen[$aktion]($patient, $in);
                // Noch nichts getan, erst muss jemand entscheiden („In T2med steht: …. Ersetzen durch …?“)
                if (is_array($erg) && is_array($erg['frage'] ?? null)) $senden(['ok' => true, 'frage' => $erg['frage']]);
                $meldung = is_array($erg) ? (string)($erg['meldung'] ?? '') : (string)$erg;
                $rueck = is_array($erg) && is_array($erg['rueckgaengig'] ?? null) && (int)($erg['rueckgaengig']['sekunden'] ?? 0) > 0 ? ['rueckgaengig' => $erg['rueckgaengig']] : [];
                // Der Schritt ist getan (z. B. SMS im Ausgang): Ein Fehler beim Nachladen darf das nicht verdecken – sonst schickt jemand noch einmal.
                try { $dazu = ($mehr ? $mehr($patient) : []) + $breit(); } catch (Throwable $e) {
                    error_log($k->id . ' patient-karte: ' . get_class($e));
                    $dazu = [];
                }
                $senden(['ok' => true, 'meldung' => $meldung] + $rueck + $dazu);
            }
            // Nachfragen, solange etwas am Gerät läuft: nur dieses Feld, ohne die offenen Vorgänge
            if (($in['nur'] ?? '') === 'pruefen') $senden($pruefen !== null ? $stand($patient) : []);
            if (is_string($in['nur'] ?? null) && isset($nur[$in['nur']])) $senden([$in['nur'] => $nur[$in['nur']]($patient)]);
            $vorgang = is_scalar($in['vorgang'] ?? null) ? mb_substr((string)$in['vorgang'], 0, 80) : '';
            $alle = array_values($zeilen($patient, $vorgang));
            $senden(['zeilen' => array_slice($alle, 0, self::MAX), 'anzahl' => count($alle), 'mehrzahl' => $mehrzahl] + ($mehr ? $mehr($patient) : []) + $breit());
        } catch (InvalidArgumentException $e) {
            $senden(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log($k->id . ' patient-karte: ' . get_class($e));      // nie Angaben zum Patienten
            $senden(['error' => $aktion !== '' && $e instanceof RuntimeException ? $e->getMessage() : 'Gerade nicht möglich.'], 500);
        }
    }

    /**
     * Angaben der Karte prüfen: nummer, vorname, nachname, geburtsdatum (JJJJ-MM-TT), geschlecht. Fehlt etwas, ergänzt es das Verzeichnis bei einem sicheren Treffer.
     * null = weder Patientennummer noch Name mit Geburtsdatum oder zwei Patienten mit diesen Angaben (dann wird nichts gesucht – nie raten).
     * nur_nummer = es gibt noch jemanden mit diesem Namen und Geburtsdatum: Vorgänge zählen nur mit gleicher Patientennummer.
     */
    public static function patient(array $p): ?array {
        $v = PraxisherzPatienten::verzeichnis();
        $k = 'Praxisherz\\Core\\Verzeichnis';
        if (!class_exists($k, false)) return null;
        $a = $k::angaben($p);
        if ($a['nummer'] === '' && ($a['geburtsdatum'] === '' || count($k::namensTeile($a['vorname'], $a['nachname'])) < 2)) return null;
        try {
            $e = $v ? $v::sicher($a) : null;
            // Vor dem Ergänzen mit den Angaben der Karte, danach (nur Nummer angegeben) mit denen des Eintrags
            $mehrere = $v && $v::mehrdeutig($e ? ['nummer' => $a['nummer'], 'vorname' => $e['vorname'], 'nachname' => $e['nachname'], 'geburtsdatum' => $e['geburt']] : $a);
        } catch (PDOException) { $e = null; $mehrere = false; }
        if ($mehrere && $a['nummer'] === '') return null;
        if ($e && $a['vorname'] === '') $a['nachname'] = '';          // ganzer Name in einem Feld (Kasse): die beiden Teile aus dem Verzeichnis
        if ($e) foreach (['nummer' => 'nummer', 'vorname' => 'vorname', 'nachname' => 'nachname', 'geburtsdatum' => 'geburt', 'geschlecht' => 'geschlecht'] as $f => $s) if ($a[$f] === '') $a[$f] = $k::angaben([$f => $e[$s]])[$f];
        return $a + ['nur_nummer' => $mehrere];
    }

    /** Gehört ein Vorgang des Moduls sicher zu diesem Patienten? $e = nummer, vorname, nachname (oder ganzer Name in nachname), geburtsdatum. */
    public static function passt(array $patient, array $e): bool {
        PraxisherzPatienten::verzeichnis();
        $k = 'Praxisherz\\Core\\Verzeichnis';
        if (!class_exists($k, false)) return false;
        if (($patient['nur_nummer'] ?? false) && $k::angaben($e)['nummer'] === '') return false;
        return $k::dieselbePerson($patient, $e);
    }

    /**
     * Eine Zeile „Offen für diesen Patienten“, ohne Namen; $link nur innerhalb des Moduls und ohne Angaben zum Patienten. $kurz = Wortlaut in der Karte
     * (zwei, drei Wörter wie „Rezept 08:12“), $text = ganze Angabe im Titel und in der Liste. $stufe: '' = normal offen, warn = heute fällig, err = dringend.
     */
    public static function zeile(string $text, string $link, string $symbol, string $stufe = '', string $kurz = ''): array {
        return ['text' => mb_substr($text, 0, 90), 'kurz' => mb_substr($kurz !== '' ? $kurz : $text, 0, 40), 'link' => $link, 'symbol' => $symbol, 'stufe' => in_array($stufe, ['warn', 'err'], true) ? $stufe : ''];
    }

    /**
     * Eine Zeile der Übersicht des Patienten („Noch offen“ oder „Zuletzt“): $titel = was („Rezeptanfrage“), $o: text = kleine Zeile darunter (woher, bei
     * wem), stand = Bearbeitungsstand als Marke, stufe = '' (grau) | warn (gelb) | info (blau) | ok (grün) | err (rot), symbol, link = Adresse im Modul ohne
     * Angaben zum Patienten ('' = den Vorgang gibt es nicht mehr), bereich = Filterblase („Anrufe“; leer = Wort für mehrere Vorgänge des Moduls).
     * knopf (freiwillig, nur in „Noch offen“) = runder Knopf neben der Zeile wie bei merkmal(), text steht im Titel und nennt die Zeile („Termin Do 14.01., 10:20 Uhr drucken“).
     * Nur Art, Datum, Stand und wer – nie Befundtexte, Diagnosen oder Betreffzeilen.
     */
    public static function eintrag(int $zeit, string $titel, array $o = []): array {
        $t = static fn(string $f, int $max): string => mb_substr((string)($o[$f] ?? ''), 0, $max);
        return ['zeit' => $zeit, 'wann' => self::wann($zeit), 'titel' => mb_substr($titel, 0, 80), 'text' => $t('text', 140), 'stand' => $t('stand', 40),
            'stufe' => in_array($o['stufe'] ?? '', ['warn', 'info', 'ok', 'err'], true) ? $o['stufe'] : '', 'symbol' => $t('symbol', 30), 'link' => $t('link', 200), 'bereich' => $t('bereich', 30)]
            + (($k = self::knopf($o['knopf'] ?? null)) ? ['knopf' => $k] : []);
    }

    /**
     * Ein Merkmal für die Übersicht des Patienten, eine Zeile über „Noch offen“ (core_api unverändert, ältere Basis lässt es weg). $titel = Name („DMP Asthma“),
     * $o: symbol; stand + stufe ('' | warn | err | info | ok) = Marke hinter dem Titel; text = Rest der ersten Zeile („zuletzt 3. Quartal 2026 · Termin 14.01.“);
     * dazu = kleine Zeile darunter; marken = [[Text, Stufe], …]; knoepfe = [['text', 'symbol', 'link'] oder ['text', 'symbol', 'aktion', 'kennung', 'frage']],
     * freiwillig haupt = grüner Hauptknopf, neu = Link öffnet einen eigenen Tab (Druckseite). Links nur ins eigene Modul, nach /kalender/, /kasse/?labor=<Kennung> oder /verwaltung/recall und ohne Angaben zum Patienten. Eine „aktion“ geht mit „kennung“ an dieselbe Route.
     * Benannte Ausnahme von der Regel „keine Diagnosen“: Hier darf der Name des Programms stehen – nur mit dem Recht des Moduls, nur beim Anzeigen gerechnet;
     * die Basis speichert davon nichts.
     */
    public static function merkmal(string $titel, array $o = []): array {
        $t = static fn(mixed $w, int $max): string => is_scalar($w) ? mb_substr((string)$w, 0, $max) : '';
        $s = static fn(mixed $w): string => in_array($w, ['warn', 'info', 'ok', 'err'], true) ? $w : '';
        $marken = $knoepfe = [];
        foreach (array_slice(array_values((array)($o['marken'] ?? [])), 0, 4) as $m) if (is_array($m) && $t($m[0] ?? '', 40) !== '') $marken[] = ['text' => $t($m[0], 40), 'stufe' => $s($m[1] ?? '')];
        foreach (array_slice(array_values((array)($o['knoepfe'] ?? [])), 0, 4) as $k) if ($x = self::knopf($k)) $knoepfe[] = $x;
        return ['titel' => $t($titel, 80), 'symbol' => $t($o['symbol'] ?? '', 30), 'stand' => $t($o['stand'] ?? '', 40), 'stufe' => $s($o['stufe'] ?? ''), 'text' => $t($o['text'] ?? '', 160),
            'dazu' => $t($o['dazu'] ?? '', 240), 'marken' => $marken, 'knoepfe' => $knoepfe];
    }

    /** Knopf an einem Merkmal oder einer Zeile; null = unvollständig */
    private static function knopf(mixed $k): ?array {
        $t = static fn(string $f, int $max): string => is_scalar($k[$f] ?? null) ? mb_substr((string)$k[$f], 0, $max) : '';
        if (!is_array($k) || $t('text', 40) === '') return null;
        $x = ['text' => $t('text', 40), 'symbol' => $t('symbol', 30)] + (empty($k['haupt']) ? [] : ['haupt' => true]);
        if (isset($k['aktion'])) return $x + ['aktion' => $t('aktion', 40), 'kennung' => $t('kennung', 80), 'frage' => $t('frage', 40)];
        return $t('link', 200) !== '' ? $x + ['link' => $t('link', 200)] + (empty($k['neu']) ? [] : ['neu' => true]) : null;
    }

    /** Zeit für den kurzen Wortlaut: heute nur die Uhrzeit, sonst „gestern“ oder das Datum. */
    public static function wannKurz(int $zeit): string {
        $w = self::wann($zeit);
        return str_starts_with($w, 'heute ') ? substr($w, 6) : (string)strtok($w, ' ');
    }

    /** Zeit kurz wie überall: „heute 14:30“, „gestern 14:30“, „03.12.“. */
    public static function wann(int $zeit): string {
        return match (true) { $zeit <= 0 => '', date('Y-m-d', $zeit) === date('Y-m-d') => 'heute ' . date('H:i', $zeit), date('Y-m-d', $zeit) === date('Y-m-d', strtotime('-1 day')) => 'gestern ' . date('H:i', $zeit),
            date('Y', $zeit) === date('Y') => date('d.m.', $zeit), default => date('d.m.Y', $zeit) };
    }
}

/**
 * „Daten prüfen“ (docs/MODUL-SCHNITTSTELLE.md): Der Patient bestätigt am Tablet (Fragebogen) oder Unterschriftenpad (Signatur) Handynummer und E-Mail und
 * beantwortet, was noch offen ist. Hier stehen Wortlaut, Vorbelegung, Prüfung, Vergleich und Meldung einmal für beide Module.
 */
final class PraxisherzDaten {
    public const TITEL = 'Stimmen Ihre Daten?';
    /** Fragen mit Ja/Nein, nie vorgewählt; Schlüssel wie Verzeichnis::EINW_ARTEN. */
    public const FRAGEN = [
        'email' => 'Dürfen wir Ihnen Unterlagen und Rechnungen per E-Mail schicken? (verschlüsselt)',
        'sms' => 'Dürfen wir Ihnen Nachrichten per SMS schicken, z. B. wenn Ihr Rezept fertig ist?',
        'erinnerung' => 'Dürfen wir Sie per SMS oder E-Mail an Termine und Vorsorge erinnern?',
    ];
    /**
     * Abrechnung über die Verrechnungsstelle (nur Privatpatienten, eigener Punkt neben den Fragen). Der Einwilligungstext gehört der Verrechnungsstelle der
     * Praxis und steht nie im Programm: Er kommt aus ihrem Fragebogen (abrechnungText). Der Nachweis enthält ihn immer ganz.
     */
    public const ABRECHNUNG = 'Abrechnung über die PVS';
    public const ABRECHNUNG_MAX = 12000;
    public const HINWEIS = 'Freiwillig, jederzeit für die Zukunft widerrufbar. E-Mail und SMS laufen über andere Anbieter. In einer Erinnerung kann stehen, worum es geht, z. B. „Ultraschallkontrolle“.';
    public const RECHNUNG = ['mail' => 'Per E-Mail', 'post' => 'Per Post', 'postdup' => 'Per Post mit Duplikat'];
    /** Nur gefragt, solange im Verzeichnis nichts steht; bei „Privat“ folgen gleich der Weg der Rechnungen und die Verrechnungsstelle. */
    public const VERSICHERUNG_FRAGE = 'Wie sind Sie versichert?';
    public const VERSICHERUNG = ['gesetzlich' => 'Gesetzlich', 'privat' => 'Privat'];
    public const RECHNUNG_ADRESSE = 'Für Rechnungen per E-Mail brauchen wir Ihre E-Mail-Adresse.';
    public const RECHNUNG_NEIN = 'Ohne Ihr „Ja“ zu E-Mails fragen wir vor jeder Rechnung noch einmal nach.';

    /**
     * Was das Gerät für diesen Patienten zeigt; null = nicht sicher im Verzeichnis. $patient wie in PraxisherzKarte (nummer, vorname, nachname, geburtsdatum).
     * Liefert patient, name, handy (+49…), handy_anzeige, email, fragen [Schlüssel => Wortlaut, nur offene], email_stand (ja|nein|offen),
     * rechnung (null, außer bei Privatpatienten: ['wert' => mail|post|postdup|'', 'wahl' => RECHNUNG]), unterschrift (Fragen offen), alles_da
     * („Alles stimmt“ mit einem Tipp), knopf, titel, gruss, hinweis, abrechnung (null oder ['titel', 'text', 'frage'] aus $abrechnung: nur bei Privatpatienten
     * ohne „Ja“ oder „Nein“ dazu). $versicherung: das Gerät kann nach der Versicherung fragen; ist sie unbekannt, steht in „versicherung“ die Wahl
     * (sonst null), und rechnung und abrechnung gelten nur, wenn der Patient „Privat“ antwortet. „ohne“ = offene Punkte, die hier nicht gefragt werden
     * (Schlüssel versicherung | abrechnung; hinweisOhne). Offen ist eine Frage, solange es weder ein schriftliches Ja noch ein Nein gibt.
     */
    public static function auftrag(array $patient, ?array $abrechnung = null, bool $versicherung = false): ?array {
        $v = PraxisherzPatienten::verzeichnis();
        if (!$v) return null;
        $e = $v::sicher($patient);
        if (!$e) return null;
        $fragen = []; $einw = $v::einwilligungen($e);
        foreach (self::FRAGEN as $art => $text) if (!$einw[$art]['schriftlich'] && $einw[$art]['stand'] !== 'nein') $fragen[$art] = $text;
        $name = trim($e['vorname'] . ' ' . $e['nachname']);
        $handy = $v::handyVon($e);
        $wert = isset(self::RECHNUNG[$e['rechnung']]) ? (string)$e['rechnung'] : '';
        $unbekannt = (string)$e['versicherung'] === '';
        $fragt = $unbekannt && $versicherung;
        $rechnung = $e['versicherung'] === 'privat' || $fragt ? ['wert' => $wert, 'wahl' => self::RECHNUNG] : null;
        $pvs = $rechnung !== null && ($einw['abrechnung']['stand'] ?? '?') === '';
        $abrechnung = $pvs ? self::abrechnungText($abrechnung) : null;
        $ohne = array_merge($unbekannt && !$fragt ? ['versicherung'] : [], $pvs && !$fragt && $abrechnung === null ? ['abrechnung'] : []);
        $da = !$fragt && !$fragen && $abrechnung === null && ($rechnung === null || $wert !== '');
        return ['patient' => ['nummer' => (string)$e['nummer'], 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'geburtsdatum' => (string)$e['geburt']],
            'name' => $name, 'handy' => $handy, 'handy_anzeige' => self::handyAnzeige($handy), 'email' => (string)$e['email'], 'fragen' => $fragen,
            'email_stand' => isset($fragen['email']) ? 'offen' : $einw['email']['stand'], 'rechnung' => $rechnung, 'unterschrift' => $fragen !== [] || $abrechnung !== null, 'abrechnung' => $abrechnung, 'alles_da' => $da,
            'versicherung' => $fragt ? self::VERSICHERUNG : null, 'ohne' => $ohne,
            'knopf' => $da ? 'Alles stimmt' : 'Fertig', 'titel' => self::TITEL, 'gruss' => 'Guten Tag ' . $name, 'hinweis' => $fragen ? self::HINWEIS : ''];
    }

    /** Satz für die Meldung am PC: offene Punkte, die dieses Gerät nicht fragt, mit Grund ('' = alles dabei). $gruende = [versicherung|abrechnung => Grund]. */
    public static function hinweisOhne(array $auftrag, array $gruende): string {
        $o = [];
        foreach ($auftrag['ohne'] ?? [] as $w) $o[] = ['versicherung' => 'Versicherung', 'abrechnung' => self::ABRECHNUNG][$w] . (($gruende[$w] ?? '') !== '' ? ' (' . $gruende[$w] . ')' : '');
        return $o ? ' Nicht dabei: ' . implode(', ', $o) . '.' : '';
    }

    /** Gelten Rechnungsweg und Verrechnungsstelle? Ja, wenn der Patient bekannt privat ist oder es gerade geantwortet hat. */
    private static function privat(array $auftrag, array $antwort): bool {
        return !is_array($auftrag['versicherung'] ?? null) || ($antwort['versicherung'] ?? '') === 'privat';
    }

    /** Text der Verrechnungsstelle prüfen: titel, text und frage nicht leer und nicht zu lang (gekürzt wird nie); null = nicht brauchbar. */
    public static function abrechnungText(mixed $roh): ?array {
        $o = [];
        foreach (['titel' => 300, 'text' => self::ABRECHNUNG_MAX, 'frage' => 600] as $f => $max) {
            $t = is_array($roh) && is_string($roh[$f] ?? null) ? trim(str_replace("\r", '', $roh[$f])) : '';
            if ($t === '' || mb_strlen($t) > $max || !mb_check_encoding($t, 'UTF-8')) return null;
            $o[$f] = $t;
        }
        return $o;
    }

    /** +491701234567 → 0170 1234567; andere Länder unverändert. */
    public static function handyAnzeige(string $handy): string {
        return preg_match('/^\+49(\d{3})(\d+)$/D', $handy, $m) ? "0$m[1] $m[2]" : $handy;
    }

    /**
     * Antwort vom Gerät prüfen. $roh = ['handy' => …, 'email' => …, 'fragen' => ['email' => 'ja'|'nein', …], 'rechnung' => …, 'abrechnung' => 'ja'|'nein']; leer oder fehlend = unverändert
     * bzw. unbeantwortet. Liefert ['antwort' => bereinigt, 'fehler' => [Feld => Hinweis für den Patienten]]; Ungültiges steht nie in „antwort“.
     */
    public static function pruefen(array $auftrag, array $roh): array {
        PraxisherzPatienten::verzeichnis();
        $k = 'Praxisherz\\Core\\Verzeichnis';
        $text = static fn(string $f): string => is_string($roh[$f] ?? null) ? mb_substr(trim($roh[$f]), 0, 120) : '';
        $a = ['handy' => '', 'email' => '', 'fragen' => [], 'rechnung' => '', 'abrechnung' => '', 'versicherung' => '']; $fehler = [];
        if (is_array($auftrag['versicherung'] ?? null) && isset(self::VERSICHERUNG[$w = $text('versicherung')])) $a['versicherung'] = $w;
        $privat = self::privat($auftrag, $a);
        if (($t = $text('handy')) !== '' && ($a['handy'] = $k::handy($t)) === '') $fehler['handy'] = 'Das ist keine Handynummer (z. B. 0170 1234567).';
        if (($t = $text('email')) !== '' && ($a['email'] = $k::email($t)) === '') $fehler['email'] = 'Die E-Mail-Adresse stimmt so nicht.';
        foreach (array_keys($auftrag['fragen'] ?? []) as $art) {
            $w = is_array($roh['fragen'] ?? null) ? ($roh['fragen'][$art] ?? '') : '';
            if ($w === 'ja' || $w === 'nein') $a['fragen'][$art] = $w;
        }
        if ($privat && is_array($auftrag['abrechnung'] ?? null) && in_array($w = $text('abrechnung'), ['ja', 'nein'], true)) $a['abrechnung'] = $w;
        $w = $text('rechnung');
        if ($privat && is_array($auftrag['rechnung'] ?? null) && isset(self::RECHNUNG[$w])) {
            if ($w === 'mail' && $a['email'] === '' && (string)($auftrag['email'] ?? '') === '') $fehler['rechnung'] = self::RECHNUNG_ADRESSE;
            else $a['rechnung'] = $w;
        }
        return ['antwort' => $a, 'fehler' => $fehler];
    }

    /** Kurzer Hinweis unter „Rechnungen“ ('' = keiner): E-Mail gewählt, aber keine Adresse oder „Nein“ zu E-Mails. Erzwingt nichts. */
    public static function rechnungHinweis(array $auftrag, array $antwort): string {
        $wahl = (string)($antwort['rechnung'] ?? '') ?: (string)($auftrag['rechnung']['wert'] ?? '');
        if (!is_array($auftrag['rechnung'] ?? null) || $wahl !== 'mail' || !self::privat($auftrag, $antwort)) return '';
        if ((string)($antwort['email'] ?? '') === '' && (string)($auftrag['email'] ?? '') === '') return self::RECHNUNG_ADRESSE;
        return ($antwort['fragen']['email'] ?? $auftrag['email_stand'] ?? '') === 'nein' ? self::RECHNUNG_NEIN : '';
    }

    /**
     * Geänderte Angaben (Handy, E-Mail, Rechnungen) als Zeilen für die Patientenkarte: list<['was', 'bisher', 'neu']>; leer = nichts zu übernehmen.
     * $auftrag am besten frisch über auftrag(), damit „Bisher“ dem heutigen Stand entspricht; $antwort aus pruefen().
     */
    public static function vergleich(array $auftrag, array $antwort): array {
        $o = [];
        if (($antwort['handy'] ?? '') !== '' && $antwort['handy'] !== $auftrag['handy']) $o[] = ['was' => 'Handy', 'bisher' => self::handyAnzeige($auftrag['handy']), 'neu' => self::handyAnzeige($antwort['handy'])];
        if (($antwort['email'] ?? '') !== '' && $antwort['email'] !== mb_strtolower($auftrag['email'])) $o[] = ['was' => 'E-Mail', 'bisher' => $auftrag['email'], 'neu' => $antwort['email']];
        $bisher = (string)($auftrag['rechnung']['wert'] ?? '');
        if (is_array($auftrag['rechnung'] ?? null) && ($antwort['rechnung'] ?? '') !== '' && $antwort['rechnung'] !== $bisher)
            $o[] = ['was' => 'Rechnungen', 'bisher' => self::RECHNUNG[$bisher] ?? '', 'neu' => self::RECHNUNG[$antwort['rechnung']]];
        return $o;
    }

    /**
     * Meldung gleich nach der Antwort (PraxisherzPatienten::melden): „geprüft“ und die beantworteten Fragen. „Ja“ nur mit Unterschrift, „Nein“ immer.
     * Beantwortet der Patient die offene Frage nach der Versicherung, stehen sie und der dabei gewählte Rechnungsweg auch darin.
     * Geänderte Angaben stehen bewusst nicht darin – die übernimmt die MFA am PC (meldungAenderungen). $zeit = wann der Patient geantwortet hat: Kommt die
     * Meldung verspätet an, überschreibt ihr „Ja“ keinen Widerruf, der inzwischen vermerkt wurde.
     */
    public static function meldung(array $auftrag, array $antwort, bool $unterschrieben, string $wer = '', int $zeit = 0): array {
        $m = ['patient' => $auftrag['patient'], 'geprueft' => true] + ($wer !== '' ? ['wer' => $wer] : []) + ($zeit > 0 ? ['zeit' => $zeit] : []);
        foreach (['email' => 'einwilligung', 'sms' => 'einwilligung_sms', 'erinnerung' => 'einwilligung_erinnerung'] as $art => $feld) {
            $w = $antwort['fragen'][$art] ?? '';
            if ($w === 'nein' || ($w === 'ja' && $unterschrieben)) $m[$feld] = $w;
        }
        if (is_array($auftrag['versicherung'] ?? null) && ($antwort['versicherung'] ?? '') !== '') {
            $m['versicherung'] = $antwort['versicherung'];
            if (($antwort['rechnung'] ?? '') !== '') $m['rechnung'] = $antwort['rechnung'];
        }
        $w = is_array($auftrag['abrechnung'] ?? null) ? ($antwort['abrechnung'] ?? '') : '';
        if ($w === 'nein' || ($w === 'ja' && $unterschrieben)) $m['einwilligung_abrechnung'] = $w;
        return $m;
    }

    /** Braucht diese Antwort eine Unterschrift (mindestens ein „Ja“)? */
    public static function brauchtUnterschrift(array $antwort): bool {
        return in_array('ja', $antwort['fragen'] ?? [], true) || ($antwort['abrechnung'] ?? '') === 'ja';
    }

    /** Meldung für „Übernehmen“: nur die geänderten Angaben (handy, email, rechnung); null = nichts zu melden. */
    public static function meldungAenderungen(array $auftrag, array $antwort, string $wer): ?array {
        $m = [];
        foreach (self::vergleich($auftrag, $antwort) as $z) {
            $f = ['Handy' => 'handy', 'E-Mail' => 'email', 'Rechnungen' => 'rechnung'][$z['was']];
            $m[$f] = $antwort[$f];
        }
        // „Übernehmen“ klickt jemand vom Team, der bisher und neu gesehen hat: Handynummer und Adresse gelten damit als bestätigt (Verzeichnis::seineNummer)
        return $m ? ['patient' => $auftrag['patient'], 'wer' => $wer] + (isset($m['handy']) || isset($m['email']) ? ['kontakt_bestaetigt' => true] : []) + $m : null;
    }

    /**
     * Geräte für „Einrichtung → Arbeitsplätze → PCs“ melden: pruefgeraete.json im Ordner der Verbindung „arbeitsplatz“. $geraete = list<['id' =>
     * 'tablet:<Kennung>' (Fragebogen) | 'pad:<Kennung>' (Signatur), 'name' => …]>. Schreibt nur bei einer Änderung; false = Verbindung fehlt.
     */
    public static function geraeteMelden(PraxisherzModul $k, array $geraete, array $mehr = []): bool {
        $ordner = (string)($k->verbindung('arbeitsplatz')['ordner'] ?? '');
        if ($ordner === '' || !@is_dir($ordner)) return false;
        $neu = (string)json_encode(['format' => 1, 'geraete' => array_map(static fn(array $g): array => ['id' => (string)$g['id'], 'name' => (string)$g['name']], array_values($geraete))] + $mehr, JSON_UNESCAPED_UNICODE);
        $datei = $ordner . '/pruefgeraete.json';
        if ((string)@file_get_contents($datei) === $neu) return true;
        if (@file_put_contents($datei . '.neu', $neu) !== strlen($neu)) return false;
        @chmod($datei . '.neu', 0640);                // Gruppe ph-core: die Basis liest sie
        return @rename($datei . '.neu', $datei);
    }
}

/**
 * „Mit KI erstellen“ (core_api 12): gemeinsamer Ablauf für Module, die Vorlagen von der KI entwerfen lassen – beschreiben, prüfen,
 * übernehmen. Die Seite (Praxisherz.kiAssistent in core.js) schickt JSON-Anfragen an eine Route des Moduls, das Modul reicht sie hierher.
 * Hinaus geht nur die Beschreibung der Anwender (keine Patientendaten – darauf weist der Assistent hin); externe Anbieter nur mit
 * Zustimmung bei jeder Anfrage. Gespeichert wird erst bei „übernehmen“, und dann vom Modul ausgeschaltet.
 */
final class PraxisherzKiEntwurf {
    public const MAX_BESCHREIBUNG = 2000;
    public const MAX_WUNSCH = 500;
    public const MAX_ENTWURF = 60000;

    /**
     * $in: ['aktion' => anbieter|start|stand|uebernehmen, …]. $anweisung: Auftrag an das Modell (verlangt JSON). $pruefen: fn(array $json): array
     * mit ['titel' => string, 'vorschau' => list<array{0: string, 1: string}>, 'entwurf' => array] – wirft InvalidArgumentException, wenn die
     * Antwort nicht taugt. $speichern: fn(array $entwurf): string liefert die Adresse des gespeicherten (ausgeschalteten) Entwurfs.
     * Liefert die Antwort für die Seite; Fehler als InvalidArgumentException bzw. RuntimeException mit Text für die Anwender.
     */
    public static function anfrage(PraxisherzModul $k, array $in, string $anweisung, callable $pruefen, callable $speichern): array {
        $aktion = (string)($in['aktion'] ?? '');
        if ($aktion === 'anbieter') {
            $liste = [];
            foreach ($k->kiAnbieter() as $a) if ($a['bereit']) $liste[] = ['id' => $a['id'], 'name' => $a['name'], 'extern' => $a['extern']];
            return ['anbieter' => $liste];
        }
        if ($aktion === 'start') {
            $text = self::zeilen($in['beschreibung'] ?? '', self::MAX_BESCHREIBUNG);
            if (mb_strlen($text) < 5) throw new InvalidArgumentException('Bitte kurz beschreiben, was erstellt werden soll.');
            $a = $k->kiAnbieterMit(is_string($in['anbieter'] ?? null) ? $in['anbieter'] : '');
            if (!$a || !$a['bereit']) throw new InvalidArgumentException('Bitte einen KI-Anbieter wählen (Einrichtung → Verbindungen → KI).');
            if ($a['extern'] && ($in['extern_ok'] ?? false) !== true) throw new InvalidArgumentException('Bitte bestätigen, dass die Beschreibung an den externen Anbieter gehen darf.');
            $inhalt = "Beschreibung:\n" . $text;
            $wunsch = self::zeilen($in['wunsch'] ?? '', self::MAX_WUNSCH);
            if (is_array($in['vorher'] ?? null) && $wunsch !== '') {
                $alt = (string)json_encode($in['vorher'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                if (strlen($alt) > self::MAX_ENTWURF) throw new InvalidArgumentException('Der Entwurf ist zu groß.');
                $inhalt .= "\n\nBisheriger Entwurf (JSON):\n" . $alt . "\n\nÄnderungswunsch:\n" . $wunsch . "\n\nGib den ganzen geänderten Entwurf im selben JSON-Format zurück.";
            }
            return ['job' => $k->kiText($a['id'], $anweisung, $inhalt, ['json' => true, 'modell' => PraxisherzModul::kiModell('', $a, 'lang')])];
        }
        if ($aktion === 'stand') {
            $e = $k->kiErgebnis(is_string($in['job'] ?? null) ? $in['job'] : '');
            if ($e['stand'] === 'wartet') return ['wartet' => true];
            if ($e['stand'] === 'fehler') throw new RuntimeException($e['meldung'] !== '' ? $e['meldung'] : 'Die KI hat nicht geantwortet.');
            if ($e['stand'] !== 'fertig') throw new RuntimeException('Der Auftrag ist nicht mehr vorhanden. Bitte noch einmal erstellen.');
            try {
                return self::antwort($pruefen(self::json($e['text'])));
            } catch (InvalidArgumentException $x) {
                throw new RuntimeException('Die KI hat keinen brauchbaren Entwurf geliefert (' . mb_substr($x->getMessage(), 0, 160) . '). Bitte noch einmal versuchen oder genauer beschreiben.');
            }
        }
        if ($aktion === 'uebernehmen') {
            if (!is_array($in['entwurf'] ?? null)) throw new InvalidArgumentException('Der Entwurf fehlt.');
            $p = $pruefen($in['entwurf']);
            return ['url' => (string)$speichern($p['entwurf'])];
        }
        throw new InvalidArgumentException('Unbekannte Anfrage.');
    }

    private static function antwort(array $p): array {
        $vorschau = [];
        foreach (array_slice(array_values((array)($p['vorschau'] ?? [])), 0, 100) as $z) $vorschau[] = [mb_substr((string)($z[0] ?? ''), 0, 300), mb_substr((string)($z[1] ?? ''), 0, 300)];
        return ['titel' => mb_substr((string)($p['titel'] ?? ''), 0, 200), 'vorschau' => $vorschau, 'entwurf' => (array)($p['entwurf'] ?? [])];
    }

    private static function zeilen(mixed $w, int $max): string {
        $t = is_string($w) ? trim((string)preg_replace('/[^\P{C}\n]+/u', ' ', str_replace("\r", '', $w))) : '';
        if (mb_strlen($t) > $max) throw new InvalidArgumentException('Der Text ist zu lang (höchstens ' . $max . ' Zeichen).');
        return $t;
    }

    /** JSON-Objekt aus der Antwort des Modells; duldet Text oder ```-Zäune um das Objekt. */
    public static function json(string $text): array {
        if (strlen($text) > 4 * self::MAX_ENTWURF) throw new InvalidArgumentException('Antwort zu lang');
        $a = strpos($text, '{'); $b = strrpos($text, '}');
        $d = $a !== false && $b !== false && $b > $a ? json_decode(substr($text, $a, $b - $a + 1), true) : null;
        if (!is_array($d) || array_is_list($d)) throw new InvalidArgumentException('kein JSON');
        return $d;
    }

    /**
     * Die Route des Moduls in einem Stück: liest den JSON-Körper, ruft anfrage() und gibt JSON aus (endet die Anfrage). Recht und
     * CSRF prüft das Modul vorher.
     */
    public static function route(PraxisherzModul $k, string $anweisung, callable $pruefen, callable $speichern): never {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 2 * self::MAX_ENTWURF + 1);
        $in = strlen($roh) <= 2 * self::MAX_ENTWURF ? json_decode($roh, true) : null;
        try {
            if (!is_array($in)) throw new InvalidArgumentException('Ungültige Anfrage.');
            echo json_encode(['ok' => true] + self::anfrage($k, $in, $anweisung, $pruefen, $speichern), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (InvalidArgumentException | RuntimeException $e) {
            http_response_code(422);
            echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }
}

/**
 * Löschfristen (core_api 28; docs/MODUL-SCHNITTSTELLE.md, „Löschfristen“). Eingestellt werden sie nur unter Einrichtung → Übersichten, beschrieben sind sie in der
 * fristen.json des Moduls. Oberste Regel: Im Zweifel wird nichts gelöscht. Dieselben Regeln rechnet modules/<id>/lib/fristen.py (Test tests/core/test_fristen.py).
 */
final class PraxisherzFristen {
    public const EINHEITEN = ['tage' => ['Tag', 'Tage', 'Tagen'], 'monate' => ['Monat', 'Monate', 'Monaten'], 'jahre' => ['Jahr', 'Jahre', 'Jahren'], 'quartale' => ['Quartal', 'Quartale', 'Quartalen']];
    /** Stufen der Auswahl, je Einheit. */
    public const STUFEN = ['tage' => [7, 14, 30, 60, 90, 180, 365, 730, 1095, 1825, 3650], 'monate' => [1, 3, 6, 12, 24, 36, 60, 120], 'jahre' => [1, 2, 3, 5, 10], 'quartale' => [5, 9, 13, 21]];
    public const WERT_MAX = 36500;
    /** So lange darf ein Aufruf insgesamt zählen (Sekunden); danach ist der Platzbedarf „unbekannt“. */
    public const ZAEHLEN_SEKUNDEN = 5;
    private const ZONE = 'Europe/Berlin';
    private static ?float $zaehlenBis = null;
    /** @var array<string,true> */
    private static array $gewarnt = [];

    /**
     * $stand: {"format":1,"werte":{…},"ruht":bool} der Basis, null = fehlt oder unlesbar. Die Basis selbst übergibt id „basis“ und ihre eigenen Werte (Fristen::regeln).
     * @param array<string,array<string,mixed>> $beschreibung Inhalt der fristen.json
     */
    public function __construct(private string $id, private array $beschreibung, private ?array $stand, private string $merker = '') {
        if ($stand !== null && (($stand['format'] ?? null) !== 1 || !is_array($stand['werte'] ?? null) || !is_bool($stand['ruht'] ?? null))) $this->stand = null;
    }

    /** PRAXISHERZ_FRISTEN_DATEI: andere Verbindungsdatei, nur für Tests (tests/fristen_attrappe.php). */
    public static function fuerModul(string $id, string $datei, ?string $beschreibung = null): self {
        $lesen = static function (string $f): ?array { $d = json_decode((string)@file_get_contents($f), true); return is_array($d) ? $d : null; };
        if ($beschreibung === null) {
            $quelle = dirname(__DIR__, 3) . '/modules/' . $id . '/fristen.json';        // im Repository; auf dem Server die installierte Version
            $beschreibung = is_file($quelle) ? $quelle : '/opt/praxisherz/' . $id . '/current/fristen.json';
        }
        $stand = $lesen(getenv('PRAXISHERZ_FRISTEN_DATEI') ?: $datei)['fristen'] ?? null;
        return new self($id, array_filter($lesen($beschreibung) ?? [], 'is_array'), is_array($stand) ? $stand : null, '/run/praxisherz/' . $id . '/fristen-warnung');
    }

    /** @return list<string> Namen aus der fristen.json */
    public function namen(): array { return array_map('strval', array_keys($this->beschreibung)); }

    /** Beschreibung einer Frist mit allen Feldern. */
    public function regel(string $name): array {
        $r = $this->beschreibung[$name] ?? null;
        if (!is_array($r) || !isset(self::EINHEITEN[$r['einheit'] ?? '']) || !is_int($r['vorgabe'] ?? null)) throw new InvalidArgumentException('Löschfrist nicht beschrieben: ' . $this->id . '.' . $name);
        return $r + ['was' => '', 'nach' => '{frist}', 'min' => 1, 'max' => 0, 'unbegrenzt' => false, 'nicht_kuerzer_als' => [], 'nicht_laenger_als' => [], 'wie' => '', 'fest' => '', 'hinweis' => '', 'sicherung' => true];
    }

    private static function ganz(mixed $x, int $max): bool { return is_int($x) && $x >= 0 && $x <= $max; }

    /** Eintrag der Basis: null = keiner, false = da, aber nicht brauchbar. */
    private function eintrag(string $name, array $r): array|false|null {
        $werte = $this->stand['werte'] ?? [];
        $k = $r['wie'] !== '' ? $r['wie'] : $this->id . '.' . $name;
        if (!array_key_exists($k, $werte)) return null;
        $e = $werte[$k];
        return is_array($e) && self::ganz($e['wert'] ?? null, self::WERT_MAX) && self::ganz($e['ab'] ?? null, PHP_INT_MAX)
            && array_key_exists('vorher', $e) && ($e['vorher'] === null || self::ganz($e['vorher'], self::WERT_MAX)) ? $e : false;
    }

    /**
     * Was gerade gilt, in der Einheit der Frist; null = unbegrenzt. Für Anzeige und Texte, nie zum Löschen (dafür grenze()).
     * Reihenfolge: Wert der Basis, sonst $bisher (früher im Modul gespeicherter Wert, 0 = unbegrenzt, null = nie eingestellt), sonst die Vorgabe.
     */
    public function wert(string $name, ?int $bisher = null, ?int $jetzt = null): ?int {
        $r = $this->regel($name);
        if ($r['fest'] !== '') return $r['vorgabe'] > 0 ? $r['vorgabe'] : null;
        $e = $this->eintrag($name, $r);
        $w = is_array($e) ? (($jetzt ?? time()) >= $e['ab'] ? $e['wert'] : $e['vorher']) : null;      // vorher null = vor dem Kürzen galt noch kein Wert der Basis
        if ($w !== null) return $w === 0 ? null : max($w, (int)$r['min']);
        $w = $bisher ?? $r['vorgabe'];
        return $w > 0 ? $w : null;
    }

    /** Darf gerade nach dieser Frist gelöscht werden? Nein, wenn die Angaben der Basis fehlen, unlesbar sind oder nach dem Zurückspielen einer Sicherung ruhen. */
    public function sicher(string $name): bool {
        try { $r = $this->regel($name); } catch (InvalidArgumentException $e) { return $this->warnen($e->getMessage() . '. Es wird nichts gelöscht.'); }
        if ($r['fest'] !== '') return true;
        if ($this->stand === null) return $this->warnen('Die Löschfristen der Basis fehlen oder sind unlesbar. Es wird nichts gelöscht.');
        if ($this->stand['ruht']) return false;
        return $this->eintrag($name, $r) !== false || $this->warnen('Die Löschfrist ' . $this->id . '.' . $name . ' ist ungültig gespeichert. Es wird nichts gelöscht.');
    }

    /** Ruhen die Fristen, bis ein Admin sie nach dem Zurückspielen einer Sicherung bestätigt? */
    public function ruht(): bool { return ($this->stand['ruht'] ?? false) === true; }

    /** Höchstens einmal am Tag ins Protokoll, sonst schriebe es jeder Minutendienst. */
    private function warnen(string $text): bool {
        if (isset(self::$gewarnt[$text])) return false;
        self::$gewarnt[$text] = true;
        if ($this->merker !== '' && @is_dir(dirname($this->merker))) {
            clearstatcache(true, $this->merker);
            if ((int)@filemtime($this->merker) > time() - 86400) return false;
            @touch($this->merker);
        }
        error_log('Praxisherz ' . $this->id . ': ' . $text);
        return false;
    }

    /** Zeitpunkt, vor dem gelöscht wird (Unix-Zeit), oder null = nichts löschen. Wirft nie. */
    public function grenze(string $name, ?int $bisher = null, ?int $jetzt = null): ?int {
        if (!$this->sicher($name)) return null;
        $jetzt ??= time();
        $w = $this->wert($name, $bisher, $jetzt);
        return $w === null ? null : self::zurueck($w, $this->regel($name)['einheit'], $jetzt);
    }

    /** Dasselbe als Datum JJJJ-MM-TT für Spalten mit Tagen (gelöscht wird, was davor liegt), oder null = nichts löschen. */
    public function tag(string $name, ?int $bisher = null, ?int $jetzt = null): ?string {
        $jetzt ??= time();
        if (($g = $this->grenze($name, $bisher, $jetzt)) === null) return null;
        // Tage nach dem Kalender zählen: Über die Zeitumstellung verschöbe sich sonst der Tag.
        if ($this->regel($name)['einheit'] === 'tage') return self::ort($jetzt)->modify('-' . $this->wert($name, $bisher, $jetzt) . ' days')->format('Y-m-d');
        return self::ort($g)->format('Y-m-d');
    }

    /** Wann verschwindet, was seit $seit zählt („Wird am … gelöscht“)? null = nie, unbekannt oder ruht. Ein schon beschlossenes Kürzen zählt mit. */
    public function endet(string $name, int $seit, ?int $bisher = null, ?int $jetzt = null): ?int {
        if (!$this->sicher($name)) return null;
        $jetzt ??= time();
        $r = $this->regel($name);
        $aus = ($w = $this->wert($name, $bisher, $jetzt)) === null ? null : self::vor($w, $r['einheit'], $seit);
        $k = $this->kommt($name, $jetzt);
        if ($k !== null && $k['wert'] !== null) { $neu = max($k['ab'], self::vor($k['wert'], $r['einheit'], $seit)); $aus = $aus === null ? $neu : min($aus, $neu); }
        return $aus;
    }

    /** Beschlossener Wert, der noch nicht gilt (Kürzen wirkt nach 24 Stunden). @return array{wert:?int,ab:int}|null */
    public function kommt(string $name, ?int $jetzt = null): ?array {
        $r = $this->regel($name);
        $e = $r['fest'] === '' ? $this->eintrag($name, $r) : null;
        return is_array($e) && $e['ab'] > ($jetzt ?? time()) ? ['wert' => $e['wert'] === 0 ? null : max($e['wert'], (int)$r['min']), 'ab' => $e['ab']] : null;
    }

    private static function ort(int $zeit): DateTimeImmutable { return (new DateTimeImmutable('@' . $zeit))->setTimezone(new DateTimeZone(self::ZONE)); }

    /**
     * $n Einheiten zurück. Tage: je 24 Stunden. Monate und Jahre: nach dem Kalender, mindestens aber 30,5 bzw. 366 Tage je Einheit, damit keine Frist kürzer ist, als sie
     * ein Modul früher rechnete; den 31. gibt es notfalls am Monatsletzten. Quartale: Das laufende zählt mit, geliefert wird der Beginn des ersten, das bleibt.
     */
    public static function zurueck(int $n, string $einheit, int $jetzt): int {
        if ($einheit === 'tage') return $jetzt - $n * 86400;
        $d = self::ort($jetzt);
        [$jahr, $monat, $tag] = array_map('intval', explode('-', $d->format('Y-n-j')));
        if ($einheit === 'quartale') {
            $q = $jahr * 4 + intdiv($monat - 1, 3) - $n + 1;
            return $d->setDate(intdiv($q, 4), $q % 4 * 3 + 1, 1)->setTime(0, 0)->getTimestamp();
        }
        if ($einheit === 'jahre') $n *= 12;
        $m = $jahr * 12 + $monat - 1 - $n;
        $erster = $d->setDate(intdiv($m, 12), $m % 12 + 1, 1);
        return min($erster->setDate(intdiv($m, 12), $m % 12 + 1, min($tag, (int)$erster->format('t')))->getTimestamp(), $jetzt - $n * 2635200);
    }

    /** Umkehrung von zurueck(): Ab wann liegt $seit vor der Grenze? */
    private static function vor(int $n, string $einheit, int $seit): int {
        if ($einheit === 'tage') return $seit + $n * 86400;
        $d = self::ort($seit);
        $m = (int)$d->format('Y') * 12 + (int)$d->format('n') - 1;
        if ($einheit === 'quartale') { $m = intdiv($m, 3) * 3 + $n * 3; return $d->setDate(intdiv($m, 12), $m % 12 + 1, 1)->setTime(0, 0)->getTimestamp(); }
        $m += $n *= $einheit === 'jahre' ? 12 : 1;
        return max($d->setDate(intdiv($m, 12), $m % 12 + 1, (int)$d->format('j'))->getTimestamp(), $seit + $n * 2635200);
    }

    /** „14 Tage“, mit $nach „14 Tagen“ (nach …), null „unbegrenzt“. */
    public static function dauer(?int $n, string $einheit, bool $nach = false): string {
        return $n === null ? 'unbegrenzt' : $n . ' ' . self::EINHEITEN[$einheit][$n === 1 ? 0 : ($nach ? 2 : 1)];
    }

    /** Die geltende Frist in Worten: „14 Tage“ oder „unbegrenzt“; mit $nach „14 Tagen“ für „nach 14 Tagen“. */
    public function text(string $name, ?int $bisher = null, bool $nach = false): string { return self::dauer($this->wert($name, $bisher), $this->regel($name)['einheit'], $nach); }

    /** Werte für die Auswahl: Stufen in den Grenzen, dazu Vorgabe und heutiger Wert; 0 = unbegrenzt zuletzt, wenn erlaubt. @return list<int> */
    public function stufen(string $name, ?int $bisher = null): array {
        $r = $this->regel($name);
        $w = array_filter(self::STUFEN[$r['einheit']], static fn(int $s): bool => $s >= $r['min'] && ($r['max'] === 0 || $s <= $r['max']));
        $jetzt = $this->wert($name, $bisher);
        $w = array_values(array_unique(array_filter([...$w, $r['vorgabe'], $jetzt ?? 0])));
        sort($w);
        return $r['unbegrenzt'] || $r['vorgabe'] === 0 || $jetzt === null ? [...$w, 0] : $w;
    }

    /**
     * Fertige Zeile für src/Auskunft.php. $zahlen = Abfrage für den Platzbedarf wie bei zahlen(); gefragt wird nur, wenn die Basis es gerade will.
     * $was und $nach ersetzen die Texte aus der fristen.json, wenn sie von einer Einstellung abhängen.
     */
    public function auskunft(string $name, ?int $bisher = null, ?callable $zahlen = null, ?string $was = null, ?string $nach = null): array {
        $r = $this->regel($name);
        $w = $this->wert($name, $bisher);
        $nach ??= $w === null ? '' : strtr($r['nach'], ['{frist}' => self::dauer($w, $r['einheit'], true), '{dauer}' => self::dauer($w, $r['einheit'])]);
        return ['was' => $was ?? $r['was'], 'nach' => $nach, 'link' => '', 'kennung' => $this->id . '.' . $name, 'einheit' => $r['einheit'], 'wert' => $w, 'vorgabe' => $r['vorgabe'],
            'min' => $r['min'], 'max' => $r['max'], 'unbegrenzt' => $r['unbegrenzt'], 'sicherung' => $r['sicherung'], 'fest' => $r['fest'], 'hinweis' => $r['hinweis'], 'wie' => $r['wie'],
            'nicht_kuerzer_als' => $r['nicht_kuerzer_als'], 'nicht_laenger_als' => $r['nicht_laenger_als'], 'zahlen' => $zahlen !== null && self::zaehlen() ? $this->zahlen($name, $zahlen, $bisher) : null];
    }

    /** Will die Basis gerade den Platzbedarf wissen? (Haken setup-overview, höchstens einmal je Stunde) */
    public static function zaehlen(): bool { return getenv('PRAXISHERZ_ZAHLEN') === '1'; }

    /**
     * Platzbedarf einer Frist. $posten liefert, was der Frist unterliegt: je Eintrag [Zeit, Bytes] oder zusammengefasst [Zeit, Bytes, Anzahl]; Zeit = Unix-Zeit, ab der die Frist
     * läuft (bei einer Zusammenfassung je Tag die früheste). Bytes null = unbekannt. Was zu keiner Frist zählt (Offenes), gehört nicht hinein, und nichts in zwei Fristen zugleich.
     * Ergebnis: anzahl, bytes, je_tag (Zuwachs je Tag, Mittel der letzten 30 Tage; null = noch nicht schätzbar), alter (ältester Eintrag in Tagen), weg (Stufe => wie viele Einträge
     * dann sofort wegfielen). Scheitert es oder dauert es zu lange: null = unbekannt, nie 0.
     * @param callable():iterable<array{0:int,1:?int,2?:int}> $posten
     */
    public function zahlen(string $name, callable $posten, ?int $bisher = null, ?int $jetzt = null): ?array {
        $jetzt ??= time();
        self::$zaehlenBis ??= microtime(true) + self::ZAEHLEN_SEKUNDEN;
        if (microtime(true) > self::$zaehlenBis) return null;
        try {
            $r = $this->regel($name);
            $w = $this->wert($name, $bisher, $jetzt);
            $tage = $w === null ? 30 : intdiv($jetzt - self::zurueck($w, $r['einheit'], $jetzt), 86400);
            $fenster = max(1, min(30, $tage));
            $weg = $grenzen = [];
            foreach ($this->stufen($name, $bisher) as $s) if ($s > 0 && count($weg) < 20) { $weg[$s] = 0; $grenzen[$s] = self::zurueck($s, $r['einheit'], $jetzt); }
            $anzahl = $bytes = $neu = 0; $erster = null;
            foreach ($posten() as $i => $p) {
                if ($i % 500 === 0 && microtime(true) > self::$zaehlenBis) return null;
                [$zeit, $b, $n] = [(int)$p[0], $p[1] === null ? null : max(0, (int)$p[1]), max(0, (int)($p[2] ?? 1))];
                $anzahl += $n;
                $bytes = $b === null || $bytes === null ? null : $bytes + $b;
                if ($zeit > $jetzt - $fenster * 86400) $neu += $b ?? 0;
                if ($n > 0 && ($erster === null || $zeit < $erster)) $erster = $zeit;
                foreach ($grenzen as $s => $g) if ($zeit < $g) $weg[$s] += $n;
            }
            if (microtime(true) > self::$zaehlenBis) return null;
            $alter = $erster === null ? null : max(0, intdiv($jetzt - $erster, 86400));
            // Ein Wochenende ohne Einträge am Anfang des Zeitraums zählt noch als voller Bestand.
            $reicht = $alter !== null && $alter >= max(1, $fenster - 3);
            return ['anzahl' => $anzahl, 'bytes' => $bytes, 'je_tag' => $reicht && $bytes !== null ? intdiv($neu, min($fenster, $alter + 1)) : null, 'alter' => $alter, 'weg' => (object)$weg];
        } catch (Throwable) {
            return null;
        }
    }

    /** Nur für Tests: Zeitgrenze und gemerkte Warnungen vergessen. */
    public static function zuruecksetzen(?float $zaehlenBis = null): void { self::$zaehlenBis = $zaehlenBis; self::$gewarnt = []; }
}
