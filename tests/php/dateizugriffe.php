<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Rechenzeit der häufigsten Abfragen: Der Agent fragt alle zwei Sekunden, die Anmeldeprüfung läuft vor jeder Modulabfrage. Auf dem Server kostet jeder
// Dateizugriff eine Prüfung aller erlaubten Ordner. Gezählt werden Zugriffe und Abfragen, keine Zeiten. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Bereiche, Connections, Druckplatz, Fluechtig, Modules, Printers, Request, Starter, Web};

/** Reicht „zaehl:///pfad“ an die Datei weiter und zählt Öffnen und Nachsehen. */
final class Zaehlwrapper {
    /** @var array<string,int> */
    public static array $auf = [];
    public static int $nachsehen = 0;
    /** @var resource */
    public $context;
    /** @var resource */
    private $h;
    private static function pfad(string $p): string { return substr($p, strlen('zaehl://')); }
    public function stream_open(string $p, string $m, int $o, ?string &$x): bool {
        $f = self::pfad($p);
        self::$auf[$f] = (self::$auf[$f] ?? 0) + 1;
        $h = @fopen($f, $m);
        if ($h === false) return false;
        $this->h = $h;
        return true;
    }
    public function stream_read(int $n): string|false { return fread($this->h, $n); }
    public function stream_eof(): bool { return feof($this->h); }
    public function stream_stat(): array|false { return fstat($this->h); }
    public function stream_close(): void { fclose($this->h); }
    public function url_stat(string $p, int $f): array|false { self::$nachsehen++; return @stat(self::pfad($p)); }
    public static function neu(): void { self::$auf = []; self::$nachsehen = 0; }
}
stream_wrapper_register('zaehl', Zaehlwrapper::class);

/** Zählt die Abfragen der Datenbank, in denen ein Text vorkommt. */
final class Merkend extends PDOStatement {
    /** @var list<string> */
    public static array $sql = [];
    protected function __construct() {}
    public function execute(?array $params = null): bool { self::$sql[] = $this->queryString; return parent::execute($params); }
}
function sql_mit(Env $env, string $teil, callable $f): int {
    $pdo = (new ReflectionProperty($env->db, 'pdo'))->getValue($env->db);
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Merkend::class]);
    Merkend::$sql = [];
    $f();
    return count(array_filter(Merkend::$sql, static fn(string $s): bool => str_contains($s, $teil)));
}

/** Praxis mit Modulen, die T2med aufrufen, Druckern und einem PC mit Agent. */
function praxis(): array {
    [$env, $con] = con_env(['t2med_zugang' => ['kasse' => ['gdt' => true, 'aufruf' => true, 'ohne' => false, 'freigabe' => '']]]);
    $mods = [];
    foreach ($env->modules->all() as $id => $m) {
        if ($id !== 'kasse') { $mods[] = $m; continue; }
        foreach (['kasse', 'sono', 'signatur', 'fragebogen'] as $n) {
            $x = $m;
            $x['module']['id'] = $n; $x['module']['name'] = ucfirst($n); $x['web']['path'] = '/' . $n;
            $x['starters'] = [['aktion' => $n, 'label' => $n], ['aktion' => $n . '-zwei', 'label' => 'zwei']];
            $mods[] = $x;
        }
    }
    $env->modules = Modules::fromArray($mods);
    $echt = Connections::$state;
    Connections::$state = 'zaehl://' . $echt;
    Bereiche::$wurzel = $env->dir . '/spool';
    mkdir($env->dir . '/spool/kasse', 0777, true);
    mkdir($env->dir . '/drucker');
    file_put_contents($env->dir . '/drucker/status.json', json_encode(['warteschlangen' => array_map(static fn(string $n, string $a): array => ['name' => $n, 'address' => '192.0.2.80', 'state' => 'bereit',
        'description' => 'Praxisherz ' . $a, 'managed' => true, 'modul' => ''], ['Bon-1', 'Bon-2', 'A4-1'], ['Bondrucker', 'Bondrucker', 'Praxisdrucker'])]));
    Printers::$state = 'zaehl://' . $env->dir . '/drucker';
    Printers::$unit = $env->dir . '/praxisherz-drucker.path'; touch(Printers::$unit);
    $env->db->store('drucker.rollen', (string)json_encode(['buero' => 'A4-1', 'bon' => 'Bon-1', 'etikett' => '']));
    $crt = $env->dir . '/server.crt';
    exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($env->dir . '/k.key') . ' -out ' . escapeshellarg($crt) . ' -subj /CN=praxisherz.example.org -days 2 2>/dev/null', $o, $code);
    check($code === 0, 'Testzertifikat');
    $ap = new Arbeitsplaetze($env->db);
    $ap->annahme(true);
    $a = $ap->anmelden('ANMELDUNG1', 'windows', '192.0.2.10');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=?', [time()]);
    [$b] = admin_browser($env);
    $starter = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $crt);
    $b->web = fn() => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, $con, null, null, new Printers($env->db), null, null, null, $starter);
    return [$env, $b, $a, $echt];
}

function abholen(Web $w, array $a): array {
    return (array)json_decode($w->handle(new Request('POST', '/agent/abholen', [], [], [], ['host' => 'praxisherz.example.org', 'authorization' => 'Bearer ' . $a['token']], '192.0.2.10', '{"version":"2.36.0"}'))->body, true);
}

function test_agent_liest_den_zugang_einmal(): void {
    [, $b, $a, $echt] = praxis();
    $web = ($b->web)();
    Zaehlwrapper::neu();
    $r = abholen($web, $a);
    check(count($r['soll']['aktionen'] ?? []) === 8 && ($r['soll']['gdt']['geraete'] ?? []) !== [], 'Sollzustand mit allen Einstiegen: ' . json_encode($r['soll']['aktionen'] ?? null));
    $n = Zaehlwrapper::$auf["$echt/status.json"] ?? 0;
    check($n === 1, "Stand der Verbindungen je Abfrage einmal gelesen, war $n");
    // Gemerkt wird nur innerhalb einer Anfrage: Eine Änderung gilt mit der nächsten, auch im selben Objekt
    $s = json_decode((string)file_get_contents("$echt/status.json"), true);
    $s['t2med_zugang'] = ['kasse' => ['gdt' => false, 'aufruf' => false, 'ohne' => false, 'freigabe' => '']];
    file_put_contents("$echt/status.json", json_encode($s));
    $r2 = abholen($web, $a);
    check(!isset($r2['soll']['aktionen']['kasse']) && isset($r2['soll']['aktionen']['sono']) && $r2['stand'] !== $r['stand'], 'abgeschalteter Aufruf gilt sofort: ' . json_encode($r2['soll']['aktionen']));
}

function test_anmeldepruefung_liest_nichts_doppelt(): void {
    [$env, $b, $a] = praxis();
    $drucker = $env->dir . '/drucker/status.json';
    $b->get('/_auth/kasse');                             // der erste Aufruf richtet ein
    Zaehlwrapper::neu();
    $holen = sql_mit($env, 'FROM arbeitsplaetze WHERE ip=?', function () use ($b): void { check($b->get('/_auth/kasse')->status === 204, 'Anmeldeprüfung'); });
    check($holen === 1, "PC des Browsers einmal gesucht, war $holen");
    check((Zaehlwrapper::$auf[$drucker] ?? 0) === 1, 'Druckerstand einmal gelesen, war ' . (Zaehlwrapper::$auf[$drucker] ?? 0));
    $liste = static fn(): int => sql_mit($env, 'LEFT JOIN arbeitsplatz_zertifikate', fn() => $b->get('/_auth/kasse'));
    check($liste() === 0, 'ohne Abweichung eines PCs wird die Liste aller PCs nicht gelesen');
    $datei = $env->dir . '/spool/kasse/drucker.json';
    $pcs = static fn(): array => json_decode((string)file_get_contents($datei), true)['pcs'];
    check(is_file($datei) && $pcs() === [], 'die Datei für Drucke ohne Anfrage gibt es trotzdem');
    // Weicht ein PC ab, stehen Kopf und Datei sofort richtig
    (new Druckplatz($env->db, new Printers($env->db)))->setzen([$a['id']], ['bon' => [$a['id'] => 'Bon-2']]);
    check($liste() === 1 && ($pcs()[$a['id']]['bon'] ?? '') === 'Bon-2' && $pcs()[$a['id']]['ip'] === '192.0.2.10', 'Datei mit dem abweichenden PC: ' . json_encode($pcs()));
    $r = $b->get('/_auth/kasse');
    check(json_decode(rawurldecode((string)$r->header('X-Praxisherz-Drucker')), true)['bon'] === 'Bon-2'
        && json_decode(rawurldecode((string)$r->header('X-Praxisherz-Arbeitsplatz')), true)['id'] === $a['id'], 'Drucker und PC des Browsers');
}

function test_pc_nie_vom_vorigen_browser(): void {
    [$env, $b, $a] = praxis();
    $web = ($b->web)();
    $kopf = static function (string $ip) use ($web, $b): ?string {
        $r = $web->handle(new Request('GET', '/_auth/kasse', [], [], [Auth::COOKIE => (string)$b->cookie], ['host' => 'praxisherz.example.org'], $ip));
        check($r->status === 204, 'Anmeldeprüfung von ' . $ip . ': ' . $r->status);
        return json_decode(rawurldecode((string)$r->header('X-Praxisherz-Arbeitsplatz')), true)['id'] ?? null;
    };
    check($kopf('192.0.2.10') === $a['id'] && $kopf('192.0.2.77') === null, 'jede Anfrage sucht ihren eigenen PC, auch im selben Objekt');
    (new Arbeitsplaetze($env->db))->entfernen($a['id']);
    check($kopf('192.0.2.10') === null, 'ein entfernter PC ist mit der nächsten Anfrage weg');
}

function test_kurzlebiges_mit_einem_zugriff(): void {
    $dir = tmpdir();
    $f = new Fluechtig($dir);
    check($f->lesen('stand') === null && $f->schreiben('stand', 'x') && $f->lesen('stand') === 'x', 'lesen und schreiben');
    (new ReflectionProperty($f, 'ordner'))->setValue($f, 'zaehl://' . $dir . '/fluechtig');
    Zaehlwrapper::neu();
    check($f->lesen('stand') === 'x' && $f->lesen('fehlt') === null, 'gleiches Ergebnis, auch ohne Datei');
    check(Zaehlwrapper::$nachsehen === 0 && array_sum(Zaehlwrapper::$auf) === 2, 'ein Zugriff je Wert statt zwei');
}

run_tests();
