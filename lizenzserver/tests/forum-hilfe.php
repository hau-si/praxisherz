<?php
declare(strict_types=1);
// Gemeinsames für die Tests des Forums (forum.php, forum-verwaltung.php): Nachbau von httpdocs mit WordPress daneben, echter Eingang über die Startdatei, kleine Browser.
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\Einrichtung;

foreach (['Lizenzen', 'Einrichtung'] as $k) require_once __DIR__ . '/../src/' . $k . '.php';
foreach (['Daten', 'Praxen', 'Text', 'Dateien', 'Texte', 'Boten', 'Konten', 'Themen', 'Zugang', 'Ansicht', 'Eingang'] as $k) require_once __DIR__ . '/../forum/src/' . $k . '.php';
require_once __DIR__ . '/ports.php';
date_default_timezone_set('Europe/Berlin');

const PASSWORT = 'Testpasswort-für-die-Verwaltung';
$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); }
}
function schluss(string $name): never {
    global $fehler;
    echo $fehler ? "$name: $fehler Fehler\n" : "$name: alle Tests grün\n";
    exit($fehler ? 1 : 0);
}

/** Webspace im Kleinen: daten/, httpdocs/ mit WordPress-.htaccess und forum/. $unter '' = eigene Adresse ohne Unterordner */
final class Webspace {
    public string $ordner;
    public int $port;
    public string $basis;
    public Daten $d;

    public function __construct(string $unter = '/forum', array $mehr = [], bool $an = true) {
        $this->ordner = sys_get_temp_dir() . '/forum-test-' . bin2hex(random_bytes(6));
        $o = $this->ordner;
        mkdir($o . '/daten', 0700, true);
        mkdir($o . '/httpdocs' . $unter, 0700, true);
        register_shutdown_function(static function () use ($o) { exec('rm -r ' . escapeshellarg($o)); });
        file_put_contents($o . '/httpdocs/.htaccess', "# BEGIN WordPress\nRewriteRule . /index.php [L]\n# END WordPress\n");
        if ($unter !== '') file_put_contents($o . '/httpdocs/index.php', '<?php echo "WordPress";');
        // Die Startdatei, wie der Nutzer sie anpasst: nur der Pfad ändert sich
        $start = (string)file_get_contents(dirname(__DIR__) . '/forum-start/index.php');
        $neu = str_replace("__DIR__ . '/../../praxisherz/lizenzserver/forum/start.php'", var_export(dirname(__DIR__) . '/forum/start.php', true), $start);
        pruefe($neu !== $start, 'Pfad in der Startdatei');
        file_put_contents($o . '/httpdocs' . $unter . '/index.php', $neu);
        copy(dirname(__DIR__) . '/forum-start/.htaccess', $o . '/httpdocs' . $unter . '/.htaccess');
        $this->port = freierPort(2);   // der zweite ist für die Verwaltung (forum-vorschau.php, forum-verwaltung.php)
        $this->basis = $unter;
        $c = (new Einrichtung($o . '/daten'))->speichern([], PASSWORT, '', '', 'https://lizenz.example.org');
        putenv('LIZENZSERVER_TEST=1');
        $this->config($c + $mehr + ['forum' => ['an' => $an, 'adresse' => $this->adresse(), 'impressum' => 'https://praxis.example.org/impressum']]);
        $this->praxen([['nr' => 1, 'praxis' => 'Praxis Probe', 'email' => 'Leitung@probe.example.org', 'seit' => 1], ['nr' => 2, 'praxis' => 'Praxis Vorlage', 'email' => 'paul@vorlage.example.org', 'seit' => 1]]);
        $this->d = new Daten($o . '/daten/forum.sqlite', $c['salz']);
        $this->server($o . '/httpdocs', $this->port);
    }

    public function adresse(): string { return 'http://127.0.0.1:' . $this->port . $this->basis; }

    public function config(?array $neu = null): array {
        if ($neu) file_put_contents($this->ordner . '/daten/config.php', "<?php\nreturn " . var_export($neu, true) . ";\n");
        return require $this->ordner . '/daten/config.php';
    }

    public function praxen(array $p): void { file_put_contents($this->ordner . '/praxen.json', json_encode($p)); }

    public function server(string $wurzel, int $port, string $skript = ''): void {
        $p = proc_open(array_merge([PHP_BINARY, '-d', 'opcache.enable=0', '-S', '127.0.0.1:' . $port, '-t', $wurzel], $skript !== '' ? [$skript] : []), [1 => ['file', '/dev/null', 'w'], 2 => ['file', $this->ordner . '/log.txt', 'a']], $_, null,
            ['LIZENZSERVER_TEST' => '1', 'LIZENZSERVER_DATEN' => $this->ordner . '/daten', 'FORUM_PRAXEN' => $this->ordner . '/praxen.json', 'FORUM_POST' => $this->ordner . '/post.txt', 'FORUM_WARTEN' => '0'] + getenv());
        register_shutdown_function(static function () use ($p) { proc_terminate($p); });
        for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', $port); $i++) usleep(50000);
    }

    /** Rohinhalt der Datenbank. Als eigener Prozess: Öffnen und Schließen hier gäbe die Sperren von SQLite frei. */
    public function roh(): string { return (string)shell_exec('cat ' . escapeshellarg($this->ordner . '/daten/forum.sqlite') . ' ' . escapeshellarg($this->ordner . '/daten/forum.sqlite-wal') . ' 2>/dev/null'); }

    /** Verschickte E-Mails, danach geleert. @return list<array{an:string,betreff:string,text:string}> */
    public function post(): array {
        $z = @file($this->ordner . '/post.txt', FILE_IGNORE_NEW_LINES) ?: [];
        @unlink($this->ordner . '/post.txt');
        return array_map(static fn(string $x): array => json_decode($x, true), $z);
    }

    /** Ganze Anmeldung mit Code und Bestätigung */
    public function anmelden(string $email, string $name, bool $bestaetigen = true): Browser {
        $b = new Browser($this);
        $b->senden('?s=anmelden', ['aktion' => 'code', 'email' => $email]);
        $m = array_values(array_filter($this->post(), static fn(array $m): bool => str_ends_with($m['betreff'], 'Ihr Code')));
        preg_match('/^(\d{4}) (\d{4})$/m', $m[0]['text'] ?? '', $c);
        $b->senden('?s=code', ['aktion' => 'anmelden', 'code' => ($c[1] ?? '') . ' ' . ($c[2] ?? '')]);
        if ($bestaetigen) $b->senden('', ['aktion' => 'bestaetigen', 'name' => $name, 'regeln' => '1', 'datenschutz' => '1']);
        return $b;
    }
}

final class Browser {
    public int $code = 0;
    public string $html = '';
    public string $kopf = '';
    /** Dateien fürs nächste Absenden: [Name, Inhalt] @var list<array{0:string,1:string}> */
    public array $dateien = [];
    private string $keks;

    public function __construct(private Webspace $w) { $this->keks = $w->ordner . '/keks-' . bin2hex(random_bytes(4)); }

    /** Seite holen; Weiterleitungen werden verfolgt */
    public function holen(string $abfrage = '', ?array $post = null, array $kopf = [], bool $folgen = true): string {
        $c = curl_init($this->w->adresse() . '/' . $abfrage);
        $this->kopf = '';
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->keks, CURLOPT_COOKIEFILE => $this->keks, CURLOPT_HTTPHEADER => $kopf, CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => $folgen,
            CURLOPT_HEADERFUNCTION => function ($c, string $z): int { $this->kopf .= $z; return strlen($z); }]);
        if ($post !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $this->dateien ? self::teile($post, $this->dateien) : http_build_query($post));
        $this->dateien = [];
        $this->html = (string)curl_exec($c);
        $this->code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        curl_close($c);
        return $this->html;
    }

    private static function teile(array $felder, array $dateien): array {
        $aus = [];
        foreach ($felder as $k => $v) foreach (is_array($v) ? $v : ['' => $v] as $i => $x) $aus[is_array($v) ? $k . '[' . $i . ']' : $k] = $x;
        foreach ($dateien as $i => [$name, $inhalt]) $aus['dateien[' . $i . ']'] = new \CURLStringFile($inhalt, $name);
        return $aus;
    }

    public function marke(): string { return preg_match('/name="csrf" value="([0-9a-f]{32})"/', $this->html, $m) ? $m[1] : ''; }

    /** Formular der Seite $abfrage absenden, mit ihrer Marke */
    public function senden(string $abfrage, array $felder): string {
        $this->holen($abfrage);
        if ($this->marke() === '' && $this->hat('id="liste"')) {        // Seite ohne Formular: Marke der Sitzung von einer anderen holen
            $this->holen('?s=konto');
        }
        return $this->holen($abfrage, ['csrf' => $this->marke()] + $felder);
    }

    public function hat(string ...$t): bool {
        foreach ($t as $x) if (!str_contains($this->html, $x)) return false;
        return true;
    }

    public function draussen(): bool { return $this->hat('<h2>Anmelden</h2>') && !$this->hat('id="liste"'); }
}
