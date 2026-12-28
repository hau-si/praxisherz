<?php
declare(strict_types=1);
/**
 * Kleinster Nachbau der WordPress-Funktionen, die das Plugin „Praxisherz-Hinweise“ benutzt (nur für Tests).
 * Optionen liegen in der JSON-Datei aus WP_OPTIONEN (oder im Speicher). Kein echtes WordPress.
 * Mit WP_DB_SOCKET, WP_DB_NAME (und WP_DB_BENUTZER) liegt alles in einer echten MariaDB: $wpdb wie in WordPress über mysqli (Tests der Akuttermine).
 */
define('ABSPATH', __DIR__ . '/');
// Teile der Bewerbungen sind bis 1,4 MB lang: die Anweisungen werden mit regulären Ausdrücken zerlegt, dafür die Grenzen anheben.
ini_set('pcre.backtrack_limit', '100000000');
ini_set('pcre.jit', '0');
$GLOBALS['wp_haken'] = [];
$GLOBALS['wp_routen'] = [];
$GLOBALS['wp_kurzcodes'] = [];
$GLOBALS['wp_optionen_speicher'] = null;
$GLOBALS['wp_ist_startseite'] = true;
$GLOBALS['wp_ist_seite'] = true;

function wp_optionen(): array {
    $f = getenv('WP_OPTIONEN');
    if ($f) return is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    return $GLOBALS['wp_optionen_speicher'] ?? [];
}
function wp_optionen_schreiben(array $o): void {
    $f = getenv('WP_OPTIONEN');
    if ($f) {
        // Erst daneben schreiben, dann umbenennen: Leser (auch andere Prozesse) sehen nie eine halbe Datei.
        $tmp = $f . '.' . getmypid() . '.tmp';
        file_put_contents($tmp, json_encode($o, JSON_UNESCAPED_UNICODE));
        rename($tmp, $f);
    } else $GLOBALS['wp_optionen_speicher'] = $o;
}
/**
 * Lesen–Ändern–Schreiben als ein Schritt (Sperre über eine Nachbardatei), damit mehrere Prozesse (php -S mit PHP_CLI_SERVER_WORKERS) wie
 * mit einer echten Datenbank arbeiten: Jede einzelne Anweisung ist unteilbar, mehrere hintereinander sind es nicht.
 */
function wp_optionen_aendern(callable $f) {
    $datei = getenv('WP_OPTIONEN');
    $h = $datei ? fopen($datei . '.sperre', 'c') : null;
    if ($h) flock($h, LOCK_EX);
    try {
        $o = wp_optionen();
        $vorher = $o;
        $r = $f($o);
        if ($o !== $vorher) wp_optionen_schreiben($o);
        return $r;
    } finally {
        if ($h) { flock($h, LOCK_UN); fclose($h); }
    }
}
function get_option($n, $v = false) {
    if ($GLOBALS['wpdb'] instanceof Wpdb_Echt) {
        $w = $GLOBALS['wpdb']->get_var($GLOBALS['wpdb']->prepare('SELECT option_value FROM wp_options WHERE option_name = %s', $n));
        if ($w === null) return $v;
        $d = @unserialize($w);
        return $d !== false || $w === 'b:0;' ? $d : $w;
    }
    $o = wp_optionen(); return array_key_exists($n, $o) ? $o[$n] : $v; }
function update_option($n, $w, $autoload = null) {
    if ($GLOBALS['wpdb'] instanceof Wpdb_Echt) {
        return $GLOBALS['wpdb']->query($GLOBALS['wpdb']->prepare("INSERT INTO wp_options (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $n, is_string($w) ? $w : serialize($w))) !== false;
    }
    return wp_optionen_aendern(function (array &$o) use ($n, $w) { $o[$n] = $w; return true; }); }
function delete_option($n) {
    if ($GLOBALS['wpdb'] instanceof Wpdb_Echt) return $GLOBALS['wpdb']->query($GLOBALS['wpdb']->prepare('DELETE FROM wp_options WHERE option_name = %s', $n)) !== false;
    return wp_optionen_aendern(function (array &$o) use ($n) { unset($o[$n]); return true; }); }
function wp_json_encode($w, $flags = 0, $tiefe = 512) { return json_encode($w, $flags, $tiefe); }
const ARRAY_A = 'ARRAY_A';

/**
 * Nachbau von $wpdb für genau die Anweisungen, mit denen das Plugin eigene Zeilen der Optionstabelle anlegt, zählt, liest und löscht
 * (INSERT IGNORE, SELECT … LIKE, SELECT COUNT(*), DELETE … = / LIKE … AND option_value <). Die Zeilen liegen bei den übrigen Optionen
 * (Name => Text), in der Reihenfolge des Anlegens. Jede andere Anweisung lässt den Test scheitern.
 */
class Wpdb_Nachbau {
    public string $options = 'wp_options';
    public string $prefix = 'wp_';
    public string $last_error = '';
    public function suppress_errors($an = true) { return false; }
    /** Mitschrift der Anweisungen (für Tests). */
    public array $anweisungen = [];
    public function esc_like($s) { return addcslashes((string)$s, '_%\\'); }
    public function prepare($sql, ...$werte) {
        $i = 0;
        return preg_replace_callback('/%[sd]/', function ($m) use (&$i, $werte) {
            $w = $werte[$i++];
            return $m[0] === '%d' ? (string)(int)$w : "'" . addslashes((string)$w) . "'";
        }, (string)$sql);
    }
    /** Anweisung zerlegen: [Gerüst mit ? statt Texten, Texte]. Zeichenweise (lange Texte sprengen sonst die Grenzen regulärer Ausdrücke). */
    private function zerlegen(string $sql): array {
        $kern = '';
        $teile = [];
        $n = strlen($sql);
        for ($i = 0; $i < $n; $i++) {
            if ($sql[$i] !== "'") { $kern .= $sql[$i]; continue; }
            $t = '';
            for ($i++; $i < $n && $sql[$i] !== "'"; $i++) {
                if ($sql[$i] === '\\' && $i + 1 < $n) { $i++; $t .= $sql[$i] === '0' ? "\0" : $sql[$i]; continue; }   // wie stripslashes
                $t .= $sql[$i];
            }
            $teile[] = $t;
            $kern .= '?';
        }
        return [$kern, $teile];
    }
    private function teile(string $sql): array { return $this->zerlegen($sql)[1]; }
    private function muster(string $like): string {
        $re = '';
        for ($i = 0, $n = strlen($like); $i < $n; $i++) {
            $c = $like[$i];
            if ($c === '\\' && $i + 1 < $n) $re .= preg_quote($like[++$i], '/');
            elseif ($c === '%') $re .= '.*';
            elseif ($c === '_') $re .= '.';
            else $re .= preg_quote($c, '/');
        }
        return '/^' . $re . '$/s';
    }
    public function query($sql) {
        $sql = (string)$sql;
        $this->anweisungen[] = strtok($sql, ' ') . ' ' . (strpos($sql, 'IGNORE') !== false ? 'IGNORE' : '');
        $t = $this->teile($sql);
        $kern = $this->zerlegen($sql)[0];
        if ($kern === "INSERT IGNORE INTO wp_options (option_name, option_value, autoload) VALUES (?, ?, ?)") {
            return wp_optionen_aendern(function (array &$o) use ($t) {
                if (array_key_exists($t[0], $o)) return 0;
                $o[$t[0]] = $t[1];
                return 1;
            });
        }
        if ($kern === 'DELETE FROM wp_options WHERE option_name = ?') {
            return wp_optionen_aendern(function (array &$o) use ($t) { $da = array_key_exists($t[0], $o); unset($o[$t[0]]); return $da ? 1 : 0; });
        }
        if ($kern === 'DELETE FROM wp_options WHERE option_name LIKE ? AND option_value < ?') {
            $re = $this->muster($t[0]);
            return wp_optionen_aendern(function (array &$o) use ($re, $t) {
                $n = 0;
                foreach ($o as $name => $wert) if (preg_match($re, (string)$name) && is_string($wert) && strcmp($wert, $t[1]) < 0) { unset($o[$name]); $n++; }
                return $n;
            });
        }
        // Tabellen der Akuttermine gibt es hier nicht (wie ein Webspace, auf dem sie sich nicht anlegen lassen); echte Datenbank: Wpdb_Echt.
        if (preg_match('/^(CREATE TABLE IF NOT EXISTS|DROP TABLE IF EXISTS|DELETE FROM) wp_praxisherz_termin/', $kern)) { $this->last_error = 'keine Tabelle'; return false; }
        throw new RuntimeException('Nachbau kennt diese Anweisung nicht: ' . $kern);
    }
    public function get_row($sql, $art = null) {
        if (strpos((string)$sql, 'SHOW TABLE STATUS LIKE ') === 0 || strpos((string)$sql, ' FROM wp_praxisherz_termin ') !== false) return null;
        throw new RuntimeException('Nachbau kennt diese Anweisung nicht: ' . $sql);
    }
    public function get_results($sql, $art = null) {
        $sql = (string)$sql;
        $t = $this->teile($sql);
        $kern = $this->zerlegen($sql)[0];
        if (!preg_match('/^SELECT option_name, option_value FROM wp_options WHERE option_name LIKE \? ORDER BY option_id ASC LIMIT (\d+)$/', $kern, $m)) throw new RuntimeException('Nachbau kennt diese Anweisung nicht: ' . $kern);
        $re = $this->muster($t[0]);
        $out = [];
        foreach (wp_optionen() as $name => $wert) {
            if (count($out) >= (int)$m[1]) break;
            if (preg_match($re, (string)$name) && is_string($wert)) $out[] = ['option_name' => (string)$name, 'option_value' => $wert];
        }
        return $out;
    }
    public function get_var($sql) {
        $sql = (string)$sql;
        $t = $this->teile($sql);
        $kern = $this->zerlegen($sql)[0];
        if (strpos($kern, ' FROM wp_praxisherz_termin') !== false) return null;   // Tabelle gibt es nicht
        if ($kern !== 'SELECT COUNT(*) FROM wp_options WHERE option_name LIKE ?') throw new RuntimeException('Nachbau kennt diese Anweisung nicht: ' . $kern);
        $re = $this->muster($t[0]);
        return (string)count(array_filter(array_keys(wp_optionen()), function ($name) use ($re) { return preg_match($re, (string)$name) === 1; }));
    }
}

/**
 * $wpdb über mysqli gegen eine echte Datenbank, so weit das Plugin es benutzt: Fehler liefern false und stehen in last_error (nichts wird geworfen),
 * reißt die Verbindung ab, verbindet es sich wie WordPress still neu und wiederholt die Anweisung. sql_mode leer wie bei WordPress (nichts Strenges).
 */
class Wpdb_Echt {
    public string $options = 'wp_options';
    public string $prefix = 'wp_';
    public string $last_error = '';
    /** Tests: wird vor jeder Anweisung gerufen (Verbindung trennen, Prozess beenden, mitschreiben). */
    public $vorher = null;
    private mysqli $db;
    public function __construct() { mysqli_report(MYSQLI_REPORT_OFF); $this->verbinden(); }
    private function verbinden(): void {
        $this->db = mysqli_init();
        if (!@$this->db->real_connect('localhost', getenv('WP_DB_BENUTZER') ?: 'root', '', getenv('WP_DB_NAME'), 0, getenv('WP_DB_SOCKET'))) throw new RuntimeException('Test-Datenbank: ' . $this->db->connect_error);
        $this->db->set_charset('utf8mb4');
        $this->db->query("SET SESSION sql_mode = ''");
    }
    public function suppress_errors($an = true) { return false; }
    public function esc_like($s) { return addcslashes((string)$s, '_%\\'); }
    public function prepare($sql, ...$werte) {
        if (count($werte) === 1 && is_array($werte[0])) $werte = $werte[0];
        $i = 0;
        return preg_replace_callback('/%[sd]/', function ($m) use (&$i, $werte) { $w = $werte[$i++]; return $m[0] === '%d' ? (string)(int)$w : "'" . $this->db->real_escape_string((string)$w) . "'"; }, (string)$sql);
    }
    private function tun(string $sql) {
        if ($this->vorher) ($this->vorher)($sql, $this);
        $this->last_error = '';
        $r = @$this->db->query($sql);
        if ($r === false && in_array($this->db->errno, [2006, 2013], true)) { $this->verbinden(); $r = $this->db->query($sql); }
        if ($r === false) $this->last_error = $this->db->error;
        return $r;
    }
    public function query($sql) { $r = $this->tun((string)$sql); return $r === false ? false : ($r === true ? $this->db->affected_rows : $r->num_rows); }
    public function get_results($sql, $art = null) { $r = $this->tun((string)$sql); return $r instanceof mysqli_result ? $r->fetch_all(MYSQLI_ASSOC) : []; }
    public function get_row($sql, $art = null) { return $this->get_results($sql)[0] ?? null; }
    public function get_col($sql) { return array_map(static fn($z) => reset($z), $this->get_results($sql)); }
    public function get_var($sql, $x = 0) { $z = $this->get_row($sql); return $z === null ? null : (array_values($z)[$x] ?? null); }
}
$GLOBALS['wpdb'] = getenv('WP_DB_SOCKET') ? new Wpdb_Echt() : new Wpdb_Nachbau();
function add_action($haken, $f, $prio = 10, $n = 1) { $GLOBALS['wp_haken'][$haken][] = $f; return true; }
function add_filter($haken, $f, $prio = 10, $n = 1) { $GLOBALS['wp_haken'][$haken][] = $f; return true; }
function do_action($haken, ...$a) { foreach ($GLOBALS['wp_haken'][$haken] ?? [] as $f) $f(...$a); }
function apply_filters($haken, $wert, ...$a) { foreach ($GLOBALS['wp_haken'][$haken] ?? [] as $f) $wert = $f($wert, ...$a); return $wert; }
function add_shortcode($name, $f) { $GLOBALS['wp_kurzcodes'][$name] = $f; }
function shortcode_atts($vorgabe, $atts) { return array_merge($vorgabe, array_intersect_key((array)$atts, $vorgabe)); }
function register_activation_hook($datei, $f) {}
function register_uninstall_hook($datei, $f) {}
function register_rest_route($ns, $route, $def) { $GLOBALS['wp_routen']['/' . $ns . $route] = $def; }
function wp_check_invalid_utf8($s) { return mb_check_encoding((string)$s, 'UTF-8') ? (string)$s : ''; }
function esc_html($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8', false); }   // wie WordPress: vorhandene Zeichencodes bleiben
function esc_attr($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8', false); }   // wie WordPress: vorhandene Zeichencodes bleiben
function esc_url($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function wp_date($f, $t = null) { return date($f, $t ?? time()); }
function current_time($f) { return date($f); }
function plugins_url($p, $f) { return home_url() . '/wp-content/plugins/praxisherz-hinweise/' . $p; }
function plugin_basename($f) { return 'praxisherz-hinweise/praxisherz-hinweise.php'; }
function is_front_page() { return $GLOBALS['wp_ist_startseite']; }
function is_page() { return $GLOBALS['wp_ist_seite']; }
function in_the_loop() { return true; }
function selected($a, $b, $echo = true) { return $a === $b ? ' selected="selected"' : ''; }
function wp_unslash($w) { return $w; }
function is_main_query() { return true; }
function wp_enqueue_style(...$a) {}
function wp_enqueue_script(...$a) {}
const HOUR_IN_SECONDS = 3600;
const DAY_IN_SECONDS = 86400;
function home_url($pfad = '') { return (getenv('WP_HOME') ?: 'https://www.example.org') . $pfad; }   // WP_HOME: Adresse des Testservers (Browser-Test)
function status_header($code) { http_response_code($code); }
function get_bloginfo($was = '') { return 'Praxis Beispiel'; }
/** Adresse der aktuellen Seite mit bzw. ohne einen Abfrageteil (Name, Wert und wahlweise die Adresse). */
function add_query_arg($n, $w, $u = null) { $u = remove_query_arg($n, $u); return $u . (strpos($u, '?') === false ? '?' : '&') . rawurlencode((string)$n) . '=' . rawurlencode((string)$w); }
function remove_query_arg($n, $u = null) {
    $u = (string)($u ?? ($GLOBALS['wp_seite'] ?? '/stellen/'));
    $teile = explode('?', $u, 2);
    if (!isset($teile[1])) return $u;
    parse_str($teile[1], $q);
    unset($q[$n]);
    return $teile[0] . ($q ? '?' . http_build_query($q) : '');
}
// Kurzlebige Werte wie WordPress (hier in den Optionen, mit Ablaufzeit).
function get_transient($n) { $t = get_option('_transient_' . $n, null); return is_array($t) && $t[1] > time() ? $t[0] : false; }
function set_transient($n, $w, $dauer = 0) { return update_option('_transient_' . $n, [$w, time() + ($dauer ?: 31536000)]); }

class WP_REST_Response {
    public array $kopf = [];
    public function __construct(public $data = null, public int $status = 200) {}
    public function header($k, $v) { $this->kopf[$k] = $v; }
}
/** Salz aus der wp-config.php (steht nicht in der Datenbank); Tests ändern es über $GLOBALS['wp_salz']. */
function wp_salt($scheme = 'auth') { return ($GLOBALS['wp_salz'] ?? 'nur-fuer-tests') . '-' . $scheme; }
/** Wie WP_REST_Request: Kopfzeilen klein und mit „_“ statt „-“. */
class WP_REST_Request {
    private array $kopf = [];
    public function __construct(private string $koerper, array $kopf) { foreach ($kopf as $k => $v) $this->kopf[str_replace('-', '_', strtolower($k))] = $v; }
    public function get_body() { return $this->koerper; }
    public function get_header($k) { return $this->kopf[str_replace('-', '_', strtolower($k))] ?? null; }
}

/** Felder und Senden-Knöpfe, die ohne laufendes Skript bedienbar wären (weder selbst noch über ein fieldset gesperrt); dazu Formulare ohne method="post". */
function formular_offen(string $html): array {
    $d = new DOMDocument();
    @$d->loadHTML('<?xml encoding="utf-8">' . $html);
    $x = new DOMXPath($d);
    $offen = [];
    foreach ($x->query('//form[not(@method="post")]') as $f) $offen[] = 'form ohne post';
    foreach ($x->query('//*[self::input or self::textarea or self::select or (self::button and @type="submit")][not(@disabled) and not(ancestor::fieldset[@disabled])]') as $f) $offen[] = $f->nodeName . ' ' . $f->getAttribute('name');
    return $offen;
}
