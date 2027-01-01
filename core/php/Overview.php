<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Einrichtungs-Überblick (Startseite → Einrichtung): zuerst die Punkte der Basis, darunter die der Module.
 * Die Überblicke der Module sammelt der root-Dienst praxisherz-ueberblick (Haken laufen als Modul-Benutzer);
 * hier werden nur deren geprüfte Ergebnisse gelesen. Punkte, die sich nicht prüfen lassen, bestätigt ein Admin von Hand.
 */
final class Overview {
    public static string $state = '/var/lib/praxisherz/ueberblick';
    /** Nur Tests: feste Werte ['frei' => …, 'gesamt' => …] statt der echten Festplatte. */
    public static ?array $platte = null;
    public const MANUAL = ['ca' => 'Zertifizierungsstelle auf allen Arbeitsplätzen eingerichtet', 'codes' => 'Wiederherstellungscodes der Admins ausgedruckt und verwahrt',
        'name' => 'Servername auf den Arbeitsplätzen bekannt (Router/DNS oder hosts-Datei)',
        'anmeldung' => 'Praxisherz unter dem neuen Namen geöffnet und neu angemeldet', 'passkeys' => 'Passkeys unter dem neuen Namen neu angelegt (oder keine vorhanden)',
        // Ein Punkt für das Paket je PC: Der Praxisherz-Agent richtet Starter, Zertifikat und virtuelle Drucker ein (früher drei Handpunkte).
        'starter' => 'Praxisherz-Agent auf allen Arbeitsplätzen installiert (Starter, Zertifikat, Drucker)',
        'dienste' => 'Dienste mit Anmeldung über Praxisherz (OIDC) auf den neuen Namen umgestellt'];
    /** Gruppen der Basis-Liste in der Reihenfolge der Anzeige. */
    public const GROUPS = ['zugang' => 'Zugang und Konten', 'name' => 'Servername und Arbeitsplätze', 'sicherung' => 'Datensicherung', 'betrieb' => 'Schutz und Updates'];
    private const AGAIN = 'ueberblick_erneut';
    /** Wo ein Punkt erledigt wird. */
    public const PLACES = ['web' => ['In diesem Webfenster', 'Einstellungen dieses Servers'], 'pc' => ['Auf den Arbeitsplätzen', 'jeder PC der Praxis'],
        'nas' => ['Am NAS und im Router', 'Geräte im Praxisnetz']];
    public const UNGEPRUEFT = 'Noch nicht geprüft';
    private const KEY = 'ueberblick_manuell';
    /** @var array<string,int> Während core() gesetzt: erneut nötige Punkte. */
    private static array $again = [];
    private const IGNORE = 'ueberblick_ignoriert';

    public static function key(string $title): string { return substr(sha1($title), 0, 12); }

    /** Schlüssel der Punkte, die ein Admin ignoriert (zählen nicht als offen). */
    private function ignored(): array {
        $m = json_decode((string)$this->db->setting(self::IGNORE), true);
        return is_array($m) ? array_values(array_filter($m, 'is_string')) : [];
    }

    public function ignore(string $key, bool $on): void {
        $this->seite = null;
        if (!preg_match('/^[0-9a-f]{12}$/', $key)) throw new Problem('Unbekannter Punkt.', 422);
        $l = array_diff($this->ignored(), [$key]);
        if ($on) $l[] = $key;
        $this->db->store(self::IGNORE, json_encode(array_values($l), JSON_THROW_ON_ERROR));
    }

    private function flag(array $items): array {
        $ig = $this->ignored();
        foreach ($items as $k => $i) { $items[$k]['key'] = self::key($i['title']); $items[$k]['ignoriert'] = in_array($items[$k]['key'], $ig, true); }
        return $items;
    }

    /** Zählt als noch zu erledigen: nicht fertig, nicht optional, nicht ignoriert. */
    public static function needed(array $i): bool { return $i['state'] !== 'done' && !$i['optional'] && empty($i['ignoriert']); }

    public function __construct(private Database $db, private Users $users, private Modules $modules, private ?Firewall $firewall = null,
        private ?Updates $updates = null, private ?Connections $connections = null, private ?Backup $backup = null, private ?Config $config = null, private ?ModuleAdmin $module = null) {}

    /** Punkte, die nach einer Änderung des Servernamens erneut erledigt werden müssen: Schlüssel => Zeitpunkt der Änderung. */
    private function again(): array {
        $m = json_decode((string)$this->db->setting(self::AGAIN), true);
        return is_array($m) ? array_intersect_key(array_map('intval', $m), self::MANUAL) : [];
    }

    /**
     * Servername (oder Adresse) wurde geändert: Alles, was an den Namen gebunden ist, gilt wieder als offen und wird rot angezeigt,
     * bis es erneut bestätigt ist. Bei einer neuen Zertifizierungsstelle muss sie auch auf den Arbeitsplätzen neu eingespielt werden
     * (ohne Module von Hand; mit Paket über den Punkt „Praxisherz-Agent“, der ohnehin wieder offen ist).
     */
    public function nameChanged(bool $newCa): void {
        $this->seite = null;
        $keys = ['name', 'anmeldung', 'passkeys', 'starter', 'dienste'] + ($newCa ? [9 => 'ca'] : []);
        $m = $this->manual();
        $a = $this->again();
        foreach ($keys as $k) { unset($m[$k]); $a[$k] = time(); }
        $this->db->store(self::KEY, json_encode($m, JSON_THROW_ON_ERROR));
        $this->db->store(self::AGAIN, json_encode($a, JSON_THROW_ON_ERROR));
    }

    private function manual(): array {
        $m = json_decode((string)$this->db->setting(self::KEY), true);
        return is_array($m) ? array_intersect_key($m, self::MANUAL) : [];
    }

    public function confirm(string $item, bool $done): void {
        $this->seite = null;
        if (!isset(self::MANUAL[$item])) throw new Problem('Unbekannter Punkt.', 422);
        $m = $this->manual();
        if ($done) $m[$item] = time(); else unset($m[$item]);
        $this->db->store(self::KEY, json_encode($m, JSON_THROW_ON_ERROR));
        if ($done) $this->db->store(self::AGAIN, json_encode(array_diff_key($this->again(), [$item => 1]), JSON_THROW_ON_ERROR));
    }

    /** $zahlen = die Module sollen auch sagen, wie viel Platz ihre Daten brauchen (Löschfristen). */
    public function refresh(bool $zahlen = false): void {
        $f = $this->db->directory . '/anfragen/ueberblick.json';
        if (!is_dir(dirname($f))) @mkdir(dirname($f), 0700);
        if (@file_put_contents($f, $zahlen ? '{"zahlen":true}' : '{}') === false) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
    }

    private static function item(string $title, string $state, string $hint, string $link, ?string $manual = null): array {
        if ($manual !== null && $state !== 'done' && isset(self::$again[$manual])) {
            $state = 'error';
            $hint = 'Erneut nötig, weil der Servername am ' . date('d.m.Y H:i', self::$again[$manual]) . ' geändert wurde. ' . $hint;
        }
        return ['title' => $title, 'state' => $state, 'hint' => $hint, 'link' => $link, 'manuell' => $manual, 'ort' => 'web', 'optional' => false];
    }

    /** Notwendige Reihenfolge der Basis-Schritte: Anfang des Titels => [Ort, optional, Gruppe]. Nicht aufgeführte Punkte kommen ans Ende. */
    private const ORDER = [
        'Admin mit Authenticator-App' => ['web', false, 'zugang'],
        'Neue PCs freigeben' => ['web', false, 'zugang'],
        'Mindestens zwei Admins' => ['web', true, 'zugang'],
        'Wiederherstellungscodes für jeden Admin' => ['web', false, 'zugang'],
        'Wiederherstellungscodes der Admins ausgedruckt' => ['web', false, 'zugang'],
        'Servername festgelegt' => ['web', false, 'name'],
        'Servername auf den Arbeitsplätzen' => ['pc', false, 'name'],
        'Praxisherz unter dem neuen Namen' => ['pc', false, 'name'],
        'Passkeys unter dem neuen Namen' => ['pc', true, 'name'],
        'Zertifizierungsstelle auf allen Arbeitsplätzen' => ['pc', false, 'name'],
        'Praxisherz-Agent auf allen Arbeitsplätzen' => ['pc', false, 'name'],
        'Dienste mit Anmeldung' => ['web', false, 'name'],
        'Versand von E-Mail und SMS' => ['web', false, 'betrieb'],
        'Verträge zur Auftragsverarbeitung' => ['web', false, 'betrieb'],
        'Verzeichnis der Verarbeitungstätigkeiten' => ['web', true, 'betrieb'],
        'Festplatte des Servers fast voll' => ['web', false, 'betrieb'],
        'Dateien liegen noch auf dem Server' => ['web', false, 'sicherung'],
        'Unterbrochenes Wiederherstellen' => ['web', false, 'sicherung'],
        'Netzwerkspeicher eingetragen' => ['web', true, 'sicherung'],
        'Datensicherung eingerichtet' => ['web', false, 'sicherung'],
        'Schlüsselblatt gedruckt' => ['web', false, 'sicherung'],
        'Letzte Sicherung erfolgreich' => ['web', false, 'sicherung'],
        'Probe-Wiederherstellung erfolgreich' => ['web', true, 'sicherung'],
        'Schreibgeschützte Schnappschüsse am NAS' => ['nas', true, 'sicherung'],
        'Firewall eingeschaltet' => ['web', false, 'betrieb'],
        'Sicherheitsupdate einspielen' => ['web', false, 'betrieb'],
        'Neustart des Servers' => ['web', false, 'betrieb'],
        'Updates: kürzlich' => ['web', false, 'betrieb'],
        'Updates: Signaturprüfung' => ['web', true, 'betrieb'],
    ];

    /** @var array<string,array>|null Ergebnis von core() und modules() für die laufende Seite (siehe fuerSeite) */
    private ?array $seite = null;

    /** Eine Seite, die nur anzeigt (GET), braucht den Überblick mehrmals (Seitenleiste, Zähler, Kasten): dann einmal rechnen. Bei Aktionen immer frisch. */
    public function fuerSeite(bool $an): void { $this->seite = $an ? [] : null; }

    /** Punkte der Basis, in der Reihenfolge, in der sie erledigt werden sollten, mit Ort und Kennzeichnung „optional“. */
    public function core(): array {
        if ($this->seite === null) return $this->coreFrisch();
        return $this->seite['core'] ??= $this->coreFrisch();
    }

    private function coreFrisch(): array {
        self::$again = $this->again();
        $items = $this->coreItems();
        $rank = static function (array $i): int {
            $n = 0;
            foreach (self::ORDER as $start => $_) { if (str_starts_with($i['title'], $start)) return $n; $n++; }
            return 100;
        };
        foreach ($items as $k => $i) {
            $items[$k]['gruppe'] = 'betrieb';
            foreach (self::ORDER as $start => [$ort, $optional, $gruppe]) if (str_starts_with($i['title'], $start)) { $items[$k]['ort'] = $ort; $items[$k]['optional'] = $optional; $items[$k]['gruppe'] = $gruppe; break; }
            $items[$k]['rang'] = $rank($i) * 100 + $k;
        }
        usort($items, fn($a, $b) => $a['rang'] <=> $b['rang']);
        return $this->flag($items);
    }

    private function coreItems(): array {
        $admins = $this->users->admins();
        $withOtp = array_filter($admins, fn($u) => $u['otp']);
        $codes = array_filter($admins, fn($u) => $this->users->recoveryLeft((int)$u['id']) > 0);
        $manual = $this->manual();
        $out = [];
        $named = false;
        foreach ($this->config?->hostnames ?? [] as $h) if (!filter_var($h, FILTER_VALIDATE_IP) && str_contains($h, '.')) $named = true;
        // Der Name zählt erst als erledigt, wenn die Schritte danach (Router/hosts, neu anmelden, Passkeys) von Hand bestätigt sind.
        $after = isset($manual['name'], $manual['anmeldung'], $manual['passkeys']);
        if ($this->config) $out[] = self::item('Servername festgelegt', $named && $after ? 'done' : ($named && self::$again ? 'error' : 'open'),
            !$named ? 'Für Passkeys auf allen Arbeitsplätzen nötig' : implode(', ', $this->config->hostnames) . ($after ? '' : ' – noch offen: Namen im Router/hosts eintragen, unter dem Namen neu anmelden, Passkeys neu anlegen (jeweils unten bestätigen)'), '/verwaltung/server');
        // Admins ohne App: rot (dringend empfohlen, Wunsch des Nutzers 17.12.2026; Pflicht nur mit Einstellung unter Sicherheit → Zugang).
        $out[] = self::item('Admin mit Authenticator-App', $admins && count($withOtp) === count($admins) ? 'done' : ($admins ? 'error' : 'open'),
            $admins ? count($withOtp) . ' von ' . count($admins) . ' Admins mit Zwei-Faktor-Anmeldung' . (count($withOtp) < count($admins) ? ' – dringend empfohlen: unter Mein Konto → Authenticator-App einrichten' : '') : 'Noch kein Admin', '/verwaltung/benutzer');
        $out[] = self::item('Mindestens zwei Admins (Vertretung)', count($admins) >= 2 ? 'done' : 'open', 'Fällt ein Admin aus, kommt sonst nur noch die Konsole weiter.', '/verwaltung/benutzer');
        $out[] = self::item('Wiederherstellungscodes für jeden Admin', $admins && count($codes) === count($admins) ? 'done' : 'open', 'Jeder Admin unter Mein Konto → Authenticator-App neu erzeugen', '/konto#k-otp');
        $out[] = self::item(self::MANUAL['codes'], isset($manual['codes']) ? 'done' : 'open', 'Auf Papier ausdrucken und sicher verwahren; danach hier bestätigen', '/verwaltung/einrichtung', 'codes');
        $out[] = self::item(self::MANUAL['anmeldung'], isset($manual['anmeldung']) ? 'done' : 'open', 'Praxisherz unter dem Namen aus „Server“ öffnen, dort neu anmelden', '/verwaltung/server', 'anmeldung');
        $out[] = self::item(self::MANUAL['passkeys'], isset($manual['passkeys']) ? 'done' : 'open', 'Unter „Mein Konto“ neu anlegen; sie gelten nur für den Namen, unter dem sie angelegt wurden', '/konto#k-passkeys', 'passkeys');
        $out[] = ['ort' => 'pc'] + self::item(self::MANUAL['name'], isset($manual['name']) ? 'done' : 'open', 'Einmal im Router bzw. DNS eintragen – oder auf jedem PC in der Datei hosts', '/hilfe/arbeitsplatz#name', 'name');
        // Das Paket je PC (Praxisherz-Agent) bringt Zertifikat, Starter und Drucker mit. Ohne Module, die aus T2med starten, genügt auch das Zertifikat.
        // Die Zahl der angemeldeten Agenten hilft beim Bestätigen.
        if (!$this->modules->starters()) {
            $out[] = ['ort' => 'pc'] + self::item(self::MANUAL['ca'], isset($manual['ca']) ? 'done' : 'open', 'Am einfachsten mit dem Paket unter Einrichtung → Arbeitsplätze, einmal je PC. Von Hand: Datei ca.crt eintragen, Anleitung für Windows, Mac, iPhone und Android auf derselben Seite', '/hilfe/arbeitsplatz?einrichten=1#paket', 'ca');
        } else {
            try { $agenten = (int)($this->db->one('SELECT COUNT(*) AS n FROM arbeitsplaetze')['n'] ?? 0); } catch (\Throwable) { $agenten = 0; }
            $out[] = ['ort' => 'pc'] + self::item(self::MANUAL['starter'], isset($manual['starter']) ? 'done' : 'open',
                'Unter Einrichtung → Arbeitsplätze das Paket laden und auf jedem PC einmal ausführen' . ($agenten ? ' – angemeldet: ' . $agenten . ($agenten === 1 ? ' Arbeitsplatz' : ' Arbeitsplätze') : '')
                . '. Ohne Agent (Mac, Linux, Tablet) stehen Zertifikat und Drucker dort unter „Von Hand einrichten“', '/hilfe/arbeitsplatz#paket', 'starter');
        }
        if ((int)($this->db->one('SELECT COUNT(*) AS n FROM oidc_clients')['n'] ?? 0) > 0) {
            $out[] = self::item(self::MANUAL['dienste'], isset($manual['dienste']) ? 'done' : 'open', 'Die Anmelde-Adresse (Issuer) heißt jetzt https://' . ($this->config?->hostnames[0] ?? '') . '; in den angebundenen Diensten (Modulen) ändern', '/verwaltung/module', 'dienste');
        }
        if ($this->firewall) {
            $fw = $this->firewall->status()['state'];
            $out[] = (in_array($fw, ['off', 'reverted', 'failed'], true) ? ['knopf' => ['/verwaltung/firewall/einschalten', 'Einschalten']] : []) + self::item('Firewall eingeschaltet und bestätigt', $fw === 'active' ? 'done' : (in_array($fw, ['pending', 'requested'], true) ? 'open' : 'error'),
                ['active' => 'aktiv', 'off' => 'aus: Der Server nimmt Verbindungen aus jedem Netz an, das ihn erreicht. „Einschalten“ und innerhalb von 2 Minuten bestätigen', 'pending' => 'wartet auf Bestätigung',
                    'reverted' => 'nicht bestätigt und deshalb zurückgenommen, die Firewall ist aus', 'failed' => 'Fehler', 'requested' => 'wird übernommen'][$fw] ?? $fw, '/verwaltung/sicherheit?bereich=firewall');
        }
        try { $neue = (new Arbeitsplaetze($this->db))->wartend(); } catch (\Throwable) { $neue = []; }
        if ($neue) $out[] = self::item('Neue PCs freigeben', 'error', implode(', ', array_column($neue, 'rechner')) . (count($neue) === 1 ? ' wartet' : ' warten') . ' auf Ihre Freigabe', '/hilfe/arbeitsplatz#wartend');
        if (($t = (new Freischaltung($this->db, new Lizenz($this->db)))->offen()) !== '') $out[] = self::item('Freischaltung bestätigen', 'error', $t, Freischaltung::HIER);
        if ($this->updates) {
            $u = $this->updates->status();
            $out[] = self::item('Updates: Signaturprüfung (freiwillig)', $u['signatur'] === 'pflicht' ? 'done' : 'info',
                $u['signatur'] === 'pflicht' ? 'Nur signierte Versionen' : 'Derzeit ohne Signaturprüfung – einschalten, sobald Releases signiert werden', '/verwaltung/updates#signatur');
            $out[] = self::item('Updates: kürzlich nach neuen Versionen gesehen', $u['checked_at'] > time() - 3 * 86400 && !$u['error'] ? 'done' : ($u['error'] ? 'error' : 'open'),
                $u['error'] ? (string)$u['error'] : ($u['checked_at'] ? 'Zuletzt ' . View::date($u['checked_at']) : 'Noch nie'), '/verwaltung/updates');
        }
        // Nur, was auf den Admin wartet: Praxisherz spielt gekennzeichnete, signierte Updates sonst selbst ein und startet den Server selbst neu.
        foreach ((new Sicherheitsupdate($this->updates, $this->module))->offen() as $o) if ($o['wartet']) $out[] = self::item('Sicherheitsupdate einspielen: ' . $o['name'], 'error', 'Version ' . $o['version'] . '. ' . $o['grund'], $o['link']);
        if ($n = ServerNeustart::offen()) $out[] = self::item('Neustart des Servers: ' . $n[0], 'error', $n[1], '/verwaltung/server?bereich=neustart#sicherheitsupdates');
        if (VerzeichnisAbgleich::wartet($this->db)) $out[] = self::item('Patientenverzeichnis aus T2med: bitte entscheiden', 'error', 'Der Abgleich mit der Datensicherung wartet auf Ihre Bestätigung', VerzeichnisAbgleichSeite::HIER);
        if ((new Fristen($this->db, $this->config?->dataDir))->ruht()) $out[] = self::item('Löschfristen ruhen', 'error', 'Nach dem Zurückspielen einer Datensicherung wird nichts von selbst gelöscht, bis ein Admin die Fristen bestätigt', '/verwaltung/uebersichten');
        // Nur wenn es eng wird: Bei voller Platte speichert kein Modul mehr, Sicherung und Updates scheitern.
        $platte = self::$platte ?? (new SystemStatus(dir: $this->db->directory))->read()['disk'];
        if ($platte && SystemStatus::knapp($platte['frei'], $platte['gesamt'])) {
            $out[] = self::item('Festplatte des Servers fast voll', 'error', 'Nur noch ' . SystemStatus::bytes($platte['frei']) . ' von ' . SystemStatus::bytes($platte['gesamt'])
                . ' frei. Platz schaffen oder die Festplatte vergrößern (bei einer VM im VM-Programm); sonst können die Module bald nichts mehr speichern', '/verwaltung/server?bereich=zustand');
        }
        if ($this->connections) {
            $c = $this->connections->status();
            // Nur bei einem Fehlschlag (z. B. abgelaufene Google-Anmeldung): sonst bliebe unbemerkt, dass Module nichts mehr verschicken.
            foreach ($this->connections->versandFehler() as $art => $f) {
                $out[] = self::item('Versand von E-Mail und SMS: ' . ($art === 'geraet' ? 'eigenes SMS-Gerät gestört' : ($art === 'mail' ? 'E-Mail' : 'SMS') . ' scheitert'), 'error',
                    $f['meldung'] . ($f['seit'] ? ' (seit ' . View::date($f['seit']) . ')' : ''), '/verwaltung/verbindungen?v=' . ($art === 'geraet' ? 'sms' : $art));
            }
            if (($geheim = Connections::t2medGeheimText($c)) !== '') $out[] = self::item('Zugangsdaten für T2med', 'error', $geheim, '/verwaltung/t2med');
            // Bleibt, bis es unter Verbindungen als erledigt markiert ist: Ohne das Postfach kämen dessen E-Mails und Faxe nicht mehr an.
            foreach ($c['postfach_offen'] as $o) $out[] = self::item('Postfach aus Dokumente neu eintragen', 'error', $o['text'], '/verwaltung/verbindungen');
            // Seit über einem Tag nicht angekommen oder aufgegeben: Die Dateien fehlen auf dem Netzwerkspeicher und belegen Platz auf dem Server.
            $liegt = $this->connections->ablageLiegt();
            $alt = array_filter($liegt['wartend'], fn($x) => $x['seit'] > 0 && $x['seit'] < time() - 86400);
            $zahl = array_sum(array_column($alt, 'zahl')) + array_sum(array_column($liegt['aufgegeben'], 'zahl'));
            if ($zahl) {
                $bytes = array_sum(array_column($alt, 'bytes')) + array_sum(array_column($liegt['aufgegeben'], 'bytes'));
                $out[] = self::item('Dateien liegen noch auf dem Server statt auf dem Netzwerkspeicher', 'error', $zahl . ($zahl === 1 ? ' Datei' : ' Dateien') . ' (' . SystemStatus::bytes($bytes)
                    . ') konnten nicht abgelegt werden – Verbindung zum Netzwerkspeicher prüfen', '/verwaltung/verbindungen?v=ablage');
            }
            $out[] = self::item('Netzwerkspeicher eingetragen', $c['ablage'] ? 'done' : 'open', count($c['ablage']) . ' Ziel(e)', '/verwaltung/verbindungen?v=ablage');
            // AVV: nur, wenn eine eingerichtete Verbindung einen braucht; „ignoriert“ zählt als erledigt (Wunsch des Nutzers).
            if (array_filter(Avv::bedarf($c), fn($b) => $b['noetig'])) {
                $offen = (new Avv($this->db, ($this->config?->dataDir ?? '/var/lib/praxisherz/core') . '/avv'))->offen($c);
                $namen = ['mail' => 'E-Mail', 'sms' => 'SMS', 'letterxpress' => 'Letterxpress', 'uebersetzung' => 'DeepL', 'ki' => 'KI', 'ablage' => 'Netzwerkspeicher'];
                $out[] = self::item('Verträge zur Auftragsverarbeitung (AVV)', $offen ? 'open' : 'done',
                    $offen ? 'Noch offen: ' . implode(', ', array_map(fn($k) => $namen[$k] ?? $k, $offen)) . ' – an der Kachel hochladen, als erledigt markieren oder ignorieren' : 'Für alle Verbindungen vermerkt',
                    '/verwaltung/verbindungen' . ($offen ? '?v=' . rawurlencode((string)reset($offen)) : ''));
            }
        }
        [$gut, $alle] = $this->verarbeitungen()->zahl();
        $out[] = self::item('Verzeichnis der Verarbeitungstätigkeiten', $gut === $alle ? 'done' : 'open', $gut . ' von ' . $alle . ' geprüft (Art. 30 DSGVO)', VerarbeitungenSeite::PFAD);
        if ($this->backup) {
            $b = $this->backup->status();
            $last = $b['letzte_sicherung'];
            $out[] = self::item('Datensicherung eingerichtet', $b['eingerichtet'] ? 'done' : 'open', '', $b['eingerichtet'] ? '/verwaltung/sicherung' : '/verwaltung/sicherung#ziel');
            $out[] = self::item('Schlüsselblatt gedruckt', $b['eingerichtet'] && !$b['blatt'] ? 'done' : 'open', 'Blatt drucken und in den Tresor legen, dann „vom Server löschen“', '/verwaltung/sicherung#blatt');
            $out[] = self::item('Letzte Sicherung erfolgreich (höchstens 36 Stunden alt)', $last && ($last['ok'] ?? false) && (int)($last['zeit'] ?? 0) > time() - 36 * 3600 ? 'done' : ($last && !($last['ok'] ?? false) ? 'error' : 'open'),
                $last ? View::date((int)($last['zeit'] ?? 0)) : 'Noch keine', '/verwaltung/sicherung');
            if ($b['reste']) {
                $out[] = self::item('Unterbrochenes Wiederherstellen', 'error', 'Die Daten von davor belegen noch ' . SystemStatus::bytes(array_sum(array_column($b['reste'], 'bytes'))) . ' – prüfen, danach löschen', '/verwaltung/sicherung#reste');
            }
            $snap = !in_array('Schreibgeschützte Schnappschüsse am NAS sind nicht als eingerichtet bestätigt (Schutz vor Erpressungstrojanern).', $b['warnungen'], true) && $b['eingerichtet'];
            $out[] = ['ort' => 'nas'] + self::item('Schreibgeschützte Schnappschüsse am NAS', $snap ? 'done' : 'open', 'Am NAS einrichten, dann auf der Seite Sicherung bestätigen', '/verwaltung/sicherung#schutz');
            $probe = $b['letzte_probe'];
            $out[] = self::item('Probe-Wiederherstellung erfolgreich', $probe && ($probe['ok'] ?? false) ? 'done' : ($probe ? 'error' : 'open'),
                $probe ? View::date((int)($probe['zeit'] ?? 0)) : 'Noch keine – auf der Seite Sicherung starten', '/verwaltung/sicherung');
        }
        return $out;
    }

    /** Überblicke der Module (nur installierte mit [setup] overview). */
    public function modules(): array {
        if ($this->seite === null) return $this->modulesFrisch();
        return $this->seite['modules'] ??= $this->modulesFrisch();
    }

    private function modulesFrisch(): array {
        $out = [];
        foreach ($this->modules->all() as $id => $m) {
            if (empty($m['setup']['overview'])) continue;
            $d = json_decode((string)@file_get_contents(self::$state . '/' . $id . '.json'), true);
            $items = [];
            $path = (string)($m['web']['path'] ?? '');
            foreach ((array)($d['items'] ?? []) as $i) {
                if (!is_array($i) || !in_array($i['state'] ?? '', ['done', 'open', 'error'], true)) continue;
                $link = (string)($i['link'] ?? '');
                if ($link !== '' && ($path === '' || !str_starts_with($link, rtrim($path, '/')) || str_contains($link, '..'))) $link = '';
                $items[] = ['optional' => !empty($i['optional'])] + self::item(mb_substr((string)($i['title'] ?? ''), 0, 120), $i['state'], mb_substr((string)($i['hint'] ?? ''), 0, 300), $link);
            }
            $out[] = ['id' => $id, 'name' => $this->modules->name($id), 'items' => $this->flag(array_slice($items, 0, 30)),
                'fehler' => is_array($d) ? mb_substr((string)($d['fehler'] ?? ''), 0, 200) : self::UNGEPRUEFT, 'zeit' => is_array($d) ? (int)($d['zeit'] ?? 0) : 0];
        }
        return $out;
    }

    /** Auskunft der Module für „Einrichtung → Übersichten“ (null = Modul gibt keine). @return list<array{id:string,name:string,zeit:int,auskunft:?array}> */
    public function auskunft(): array {
        $text = static fn(mixed $w, int $n): string => is_string($w) ? mb_substr($w, 0, $n) : '';
        $felder = ['fristen' => ['was', 'nach'], 'ki' => ['aufgabe', 'anbieter', 'modell', 'grund'], 'mails' => ['was', 'hinweis']];
        $out = [];
        foreach ($this->modules->all() as $id => $m) {
            if (empty($m['setup']['overview'])) continue;
            $d = json_decode((string)@file_get_contents(self::$state . '/' . $id . '.json'), true);
            $a = is_array($d) && is_array($d['auskunft'] ?? null) ? $d['auskunft'] : null;
            $path = rtrim((string)($m['web']['path'] ?? ''), '/');
            if ($a !== null) $a['internet'] = array_filter((array)($a['internet'] ?? []), static fn($w, $k) => isset(PraxisInternet::FELDER[$k]) && is_string($w) && PraxisInternet::gueltig($w), ARRAY_FILTER_USE_BOTH);
            if ($a !== null && isset($a['texte']) && !is_array($a['texte'])) unset($a['texte']);
            if ($a !== null) foreach ($felder as $art => $namen) {
                $zeilen = [];
                foreach (array_slice((array)($a[$art] ?? []), 0, $art === 'fristen' ? 60 : 30) as $z) {
                    if (!is_array($z) || $text($z[$namen[0]] ?? null, 120) === '') continue;
                    $n = [];
                    foreach ($namen as $f) $n[$f] = $text($z[$f] ?? null, 250);
                    $link = $text($z['link'] ?? null, 300);
                    $n['link'] = $path !== '' && str_starts_with($link, $path . '/') && !str_contains($link, '..') ? $link : '';
                    if ($art === 'fristen') $n += Fristen::zeile($z, (string)$id);
                    if ($art === 'ki') $n += ['extern' => is_bool($z['extern'] ?? null) ? $z['extern'] : null, 'an' => ($z['an'] ?? false) === true];
                    if ($art === 'mails') $n += ['an' => array_values(array_filter((array)($z['an'] ?? []), static fn($x) => is_string($x) && filter_var($x, FILTER_VALIDATE_EMAIL))), 'noetig' => ($z['noetig'] ?? false) === true];
                    $zeilen[] = $n;
                }
                $a[$art] = $zeilen;
            }
            $out[] = ['id' => (string)$id, 'name' => $this->modules->name($id), 'zeit' => is_array($d) ? (int)($d['zeit'] ?? 0) : 0, 'auskunft' => $a];
        }
        return $out;
    }

    /** Seite „Übersichten“ mit den Löschfristen der Basis; Hausbesuche und Kontaktliste nur, wenn sie benutzt werden. */
    public function uebersicht(string $csrf = '', bool $mailBereit = false, bool $zahlen = false): UebersichtSeite {
        $f = new Fristen($this->db, $this->config?->dataDir);
        return new UebersichtSeite($this->auskunft(), $this->connections, $this->backup?->status(), $csrf, $mailBereit, $f, $f->zeilen($zahlen),
            $zahlen ? self::$platte ?? (new SystemStatus(dir: $this->db->directory))->read()['disk'] : null);
    }

    /** Verzeichnis der Verarbeitungstätigkeiten mit den Fristen, Verbindungen und Teilen, die diese Praxis nutzt. */
    public function verarbeitungen(): Verarbeitungen {
        $ordner = $this->config?->dataDir ?? $this->db->directory;
        $module = array_column($this->auskunft(), null, 'id');
        foreach ($this->modules->all() as $id => $m) $module[$id] ??= ['id' => (string)$id, 'name' => $this->modules->name($id), 'auskunft' => null];
        return new Verarbeitungen($this->db, array_values($module), $this->uebersicht()->basisFristen(), $this->connections?->status() ?? [],
            ['recall' => is_file($ordner . '/recall.sqlite'), 'hausbesuche' => is_file($ordner . '/hausbesuche.sqlite'), 'sicherung' => (bool)($this->backup?->status()['eingerichtet'] ?? false)]);
    }

    /** Wird gerade neu geprüft? */
    public function pruefung(): bool { return is_file($this->db->directory . '/anfragen/ueberblick.json'); }

    public function open(): int {
        $n = count(array_filter($this->core(), fn($i) => self::needed($i)));
        foreach ($this->modules() as $m) $n += count(array_filter($m['items'], fn($i) => self::needed($i)));
        return $n;

    }

    /** Seiten (Pfad ohne Anhang), auf denen noch ein nötiger Schritt offen ist – für die blaue Markierung im Menü. */
    public function openPaths(): array {
        $items = $this->core();
        foreach ($this->modules() as $m) foreach ($m['items'] as $i) $items[] = $i;
        $out = [];
        foreach ($items as $i) {
            if (!self::needed($i) || $i['link'] === '') continue;
            $out[] = strtok($i['link'], '?#') ?: $i['link'];
        }
        return array_values(array_unique($out));
    }

    /** Wie openPaths(), aber ein Eintrag je offenem Punkt (für die Zahl in der Seitenleiste). */
    public function openList(): array {
        $items = $this->core();
        foreach ($this->modules() as $m) foreach ($m['items'] as $i) $items[] = $i;
        $out = [];
        foreach ($items as $i) if (self::needed($i) && $i['link'] !== '') $out[] = strtok($i['link'], '?#') ?: $i['link'];
        return $out;
    }

    /** Offene, nötige Punkte der Basis, die auf der Seite $pfad erledigt werden (für den Kasten „Auf dieser Seite noch offen“). */
    public function openOn(string $pfad): array {
        return array_values(array_filter($this->core(), fn($i) => self::needed($i) && $i['link'] !== '' && (strtok($i['link'], '?#') ?: $i['link']) === $pfad));
    }

    /** Kurzstand für die Startseite: erledigte und alle nötigen Schritte (ohne optionale) und der nächste offene. */
    public function summary(): array {
        $all = $this->core();
        foreach ($this->modules() as $m) foreach ($m['items'] as $i) $all[] = $i;
        $required = array_values(array_filter($all, fn($i) => !$i['optional'] && empty($i['ignoriert'])));
        $open = array_values(array_filter($required, fn($i) => $i['state'] !== 'done'));
        return ['done' => count($required) - count($open), 'total' => count($required), 'next' => $open[0]['title'] ?? '', 'link' => $open[0]['link'] ?? '', 'errors' => count(array_filter($open, fn($i) => $i['state'] === 'error'))];
    }
}
