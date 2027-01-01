<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Dokumente, „Patient erinnern“: Vorschlag aus „Zu tun“ und Brieftext, Vormerken für den Recall NUR nach Klick einer Person (Wunsch des Nutzers), nur bei sicher
// zugeordnetem Patienten, Meldung ohne Brieftext, Zurücknehmen; KI, Regeln, Stapel und „Gesehen“ merken nie etwas vor. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Akte, Dokumente, Erinnern, Ki, Speicher, Wissen};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $text): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return; } check(false, "ohne Fehler: $text"); }
/** Ordner der Verbindung, in dem sich nur lesen lässt */
final class NurLesen {
    public static string $inhalt = '';
    /** @var resource|null */
    public $context = null;
    private int $wo = 0;
    public function stream_open(string $pfad, string $art): bool { return $art[0] === 'r'; }
    public function stream_read(int $n): string { $t = substr(self::$inhalt, $this->wo, $n); $this->wo += strlen($t); return $t; }
    public function stream_eof(): bool { return $this->wo >= strlen(self::$inhalt); }
    public function stream_stat(): array { return []; }
}
$dir = sys_get_temp_dir() . '/dokumente-erinnern-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'recall', 'patienten', 'austausch', 'ki'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/recall"], 'ki' => ['ausgang' => "$dir/ki", 'anbieter' => [['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'modell' => 'test', 'modell_ton' => '', 'bereit' => true]]]]));
Speicher::$data = "$dir/daten";
PraxisherzDokumente\Faxen::$austausch = "$dir/austausch";
putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten");
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster'], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
$V = Praxisherz\Core\Verzeichnis::class;
PraxisherzPatienten::verzeichnis();
$V::$ordner = "$dir/patienten"; $V::$nurLesen = false; $V::zuruecksetzen();
$max = $V::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970'], 'patient', 'Test');
$V::zuruecksetzen();
$heute = date('Y-m-d');

// ---- Zeitangaben erkennen -------------------------------------------------------------------------------------------------------
$a = static fn(string $t): array => array_column(Erinnern::finden($t), 'abstand');
foreach (['Kontrolle in 6 Monaten' => ['m6'], 'Kontrolle in 6 Mo.' => ['m6'], 'Kontrolle in ca. 3 Mon.' => ['m3'], 'Kontrolle in sechs Monaten' => ['m6'], 'in 3-6 Monaten' => ['m3'], 'in 3 bis 6 Monaten' => ['m3'], 'in einem halben Jahr' => ['m6'], 'halbjährliche Kontrollen' => ['m6'],
    'jährliche Kontrolle' => ['m12'], 'Echo jährlich' => ['m12'], 'einmal im Jahr' => ['m12'], 'nächstes Jahr' => ['m12'], 'vierteljährlich' => ['m3'], 'alle zwei Jahre' => ['m24'], 'in einem Jahr' => ['m12'], 'Kontrolle 2x jährlich' => ['m6'], 'zweimal jährlich' => ['m6'], '4 x im Jahr' => ['m3'], '1x/Jahr' => ['m12'], 'jährl. Kontrolle' => ['m12'], 'halbjährl. Kontrolle' => ['m6'], '6-monatlich' => ['m6'], '3-monatige Kontrollen' => ['m3'],
    '6-monatige Therapie' => [], 'in 1,5 Jahren' => ['m18'], 'in rund 6 Wochen' => ['w6'], 'innerhalb der nächsten 4 Wochen' => ['w4'], 'am 12.06.31' => ['2031-06-12'], 'Fäden ziehen in 14 Tagen' => ['t14'], 'in 2 Wo.' => ['w2'],
    'in 6 Wochen und jährlich' => ['w6', 'm12'], 'Termin am 12.06.2031' => ['2031-06-12'], 'innerhalb von 4 Wochen' => ['w4'], 'in den nächsten 2 Wochen' => ['w2'],
    'Pantoprazol für 14 Tage' => [], 'seit 6 Monaten Schmerzen' => [], 'vor 3 Wochen gestürzt' => [], 'Kontrolle beim Hausarzt' => [], 'in 45 Jahren' => [], 'in 6 Montagen' => [], 'am 31.02.2031' => [], 'jährlings' => []] as $t => $soll) check($a($t) === $soll, "$t: " . json_encode($a($t)));
check(Erinnern::plus('2026-08-31', 'm6') === '2027-02-28' && Erinnern::plus('2026-12-20', 't14') === '2027-01-03' && Erinnern::text('t14') === '14 Tage' && Erinnern::text('m24') === '2 Jahre' && Erinnern::text('m12') === '1 Jahr' && Erinnern::text('w1') === '1 Woche', 'Rechnen und Wortlaut');

// ---- Vorschlag mit der wörtlichen Stelle ------------------------------------------------------------------------------------------
$brief = "Sehr geehrte Frau Kollegin,\nwir berichten über Max Mustermann, geb. 01.04.1970.\nDiagnosen: Leichte Aortenklappenstenose. Pantoprazol 40 mg für 14 Tage.\n\nProcedere: Echokardiographische Verlaufs-\nkontrolle in 6 Mona-\nten empfohlen. Labor beim Hausarzt in 6 Monaten. Impfung jährlich.\nMit freundlichen Grüßen";
$basis = ['text' => $brief, 'datum' => '2026-12-01'];
$v = Erinnern::vorschlag($basis, 'Verlaufskontrolle Echo in 6 Monaten', '2026-12-23');
check($v['abstand'] === 'm6' && $v['termin'] === '2027-06-01' && $v['text'] === '6 Monate' && $v['vorbei'] === '' && str_contains($v['stelle'], 'Verlaufskontrolle in 6 Monaten empfohlen') && !str_contains($v['stelle'], 'Labor'), 'ab Briefdatum, passender Satz: ' . json_encode($v, JSON_UNESCAPED_UNICODE));
check(str_contains(Erinnern::vorschlag($basis, 'Labor in 6 Monaten', '2026-12-23')['stelle'], 'Labor beim Hausarzt in 6 Monaten'), 'anderer Punkt, anderer Satz');
check(Erinnern::vorschlag($basis, 'Kontrolle in 3 Monaten', '2026-12-23')['stelle'] === '', 'steht so nicht im Brief: keine Stelle, die Seite sagt es');
check(Erinnern::vorschlag($basis, 'Rezept ausstellen') === null && Erinnern::vorschlag($basis, 'Keine Kontrolle in 6 Monaten nötig') === null, 'ohne Zeitangabe bzw. verneint: kein Vorschlag');
check(Erinnern::vorschlag($basis, 'Fäden ex in 2 Wochen, Kontrolle in 6 Monaten', '2026-12-23')['abstand'] === 'm6' && Erinnern::vorschlag($basis, 'Kontrolle in 6 Wochen, dann jährlich', '2026-12-23')['abstand'] === 'w6', 'die Zeit der Kontrolle, nicht die davor');
check(Erinnern::vorschlag(['text' => 'Empfehlung: Fadenzug in 2 Wochen, Kontrolle 2x jährlich.', 'datum' => '2026-12-01'], '', '2026-12-23')['termin'] === '2027-06-01', '„2x jährlich“ ist alle 6 Monate, nicht einmal im Jahr');
$v = Erinnern::vorschlag(['datum' => '2025-01-10'] + $basis, 'Kontrolle in 6 Monaten', '2026-12-23');
check($v['termin'] === '2026-12-23' && $v['vorbei'] === '2025-07-10', 'alter Brief: gesagt, dass es schon vorbei ist');
check(Erinnern::vorschlag(['datum' => ''] + $basis, 'Kontrolle in 6 Monaten', '2026-12-23')['termin'] === '2027-06-23', 'ohne Briefdatum ab heute');
check(str_contains(Erinnern::vorschlag($basis, '', '2026-12-23')['stelle'], 'Verlaufskontrolle in 6 Monaten'), 'ohne Punkt: die Kontrolle aus dem Text');
$lang = Erinnern::vorschlag(['text' => str_repeat('Äußerst langer Befund ohne Punkt ', 40) . 'Kontrolle in 6 Monaten ' . str_repeat('und noch mehr Text ', 40), 'datum' => ''], 'Kontrolle in 6 Monaten');
check(mb_strlen($lang['stelle']) < 260 && str_contains($lang['stelle'], 'Kontrolle in 6 Monaten') && mb_check_encoding($lang['stelle'], 'UTF-8'), 'langer Satz gekürzt');

// ---- Vormerken --------------------------------------------------------------------------------------------------------------------
$pdf = static fn(): string => dk_text_pdf([[bin2hex(random_bytes(6)), ...explode("\n", $brief)]]);
$neu = static function (array $felder = []) use ($pdf, $brief): int {
    $id = Dokumente::anlegen('scan', $pdf());
    Dokumente::setzen($id, $felder + ['status' => 'offen', 'text' => $brief, 'datum' => '2026-12-01', 'art' => 'facharzt', 'p_nummer' => '4711', 'p_vorname' => 'Max', 'p_nachname' => 'Mustermann', 'p_geb' => '1970-04-01', 'p_stand' => 'hand',
        'kern' => (string)json_encode(['zu_tun' => ['Verlaufskontrolle Echo in 6 Monaten', 'Rezept Ramipril']], JSON_UNESCAPED_UNICODE)]);
    return $id;
};
$dateien = static fn(): array => glob("$dir/recall/recall-*.json") ?: [];
$zeilen = static fn(): int => (int)Speicher::pdo()->query('SELECT COUNT(*) FROM erinnerungen')->fetchColumn();
$id = $neu();
$marke = static fn(int $id): string => Akte::patientMarke(Dokumente::eins($id));
$merken = static fn(int $id, int $anlass = 0, string $termin = '2027-06-01', ?string $gesehen = null): string => Erinnern::vormerken($k, $id, $anlass, $termin, 'Verlaufskontrolle Echo in 6 Monaten', $gesehen ?? $marke($id), 'Anna Muster', strtotime('2026-12-23 12:00:00'));
wirft(fn() => $merken($id), 'Anlass');                        // ältere Basis: keine Liste
file_put_contents("$dir/recall/erinnerung-anlaesse.json", json_encode(['format' => 1, 'anlaesse' => [['id' => 0, 'name' => 'Kontrolltermin', 'vorlauf' => 2, 'wann' => 'einmal'], ['id' => 2, 'name' => 'Gesundheitsuntersuchung', 'vorlauf' => 0, 'wann' => 'alle 3 Jahre'], ['id' => '3', 'name' => 'falsch'], 'x']]));
check(array_column(Erinnern::anlaesse($k), 'name') === ['Kontrolltermin', 'Gesundheitsuntersuchung'], 'Anlässe der Basis, Ungültiges fehlt');
wirft(fn() => $merken($id, 9), 'Anlass'); wirft(fn() => $merken($id, 0, '2026-12-22'), 'zurück'); wirft(fn() => $merken($id, 0, '2027-02-30'), 'Tag'); wirft(fn() => $merken($id, 0, '2045-01-01'), 'Jahre');
wirft(fn() => $merken($id, 0, '2027-06-01', 'x'), 'geändert');
check($dateien() === [] && $zeilen() === 0, 'abgelehnt: nichts gemeldet, nichts gemerkt');
$kn = $merken($id);
$m = json_decode((string)file_get_contents($dateien()[0]), true);
check(basename($dateien()[0]) === "recall-$kn.json" && $m === ['format' => 1, 'kennung' => $kn, 'nummer' => '4711', 'geburt' => '1970-04-01', 'anlass' => 0, 'termin' => '2027-06-01', 'zeit' => strtotime('2026-12-23 12:00:00')], 'Meldung genau wie beschrieben: ' . json_encode($m));
check((fileperms($dateien()[0]) & 0777) === 0660 && !preg_match('/ustermann|Echo|Verlauf|Aorten|Anna/', (string)file_get_contents($dateien()[0])), 'kein Name, kein Text aus dem Brief');
$l = Erinnern::liste(Dokumente::eins($id));
check(count($l) === 1 && $l[0]['anlass'] === 'Kontrolltermin' && !$l[0]['fremd'] && $l[0]['wer'] === 'Anna Muster' && str_contains(json_encode(Dokumente::bearbeitung(Dokumente::eins($id)), JSON_UNESCAPED_UNICODE), 'Erinnerung vorgemerkt: Kontrolltermin am 01.06.2027'), 'am Dokument vermerkt, wer es war');
wirft(fn() => $merken($id), 'schon vorgemerkt');
// Die Basis nimmt genau diese Datei an (gemeinsamer Aufbau)
foreach (['Zeiten', 'RecallAblauf', 'Recall'] as $c) require_once dirname(__DIR__, 3) . "/core/php/$c.php";
$lesen = new ReflectionMethod(Praxisherz\Core\Recall::class, 'briefLesen');
check(($lesen->invoke(null, $dateien()[0], time() + 86400)['termin'] ?? '') === '2027-06-01', 'Recall der Basis versteht die Meldung');
// Patient danach geändert: steht rot am Dokument; zurücknehmen
Dokumente::setzen($id, ['p_nachname' => 'Mustermann-Neu']); check(!Erinnern::liste(Dokumente::eins($id))[0]['fremd'], 'nur der Name geändert: derselbe Patient');
Dokumente::setzen($id, ['p_nummer' => '4712']); check(Erinnern::liste(Dokumente::eins($id))[0]['fremd'], 'anderer Patient: gewarnt');
wirft(fn() => Erinnern::zuruecknehmen($k, $id + 1, $kn, 'Anna Muster'), 'schon zurückgenommen');
Erinnern::zuruecknehmen($k, $id, $kn, 'Anna Muster');
check(json_decode((string)file_get_contents($dateien()[0]), true) === ['format' => 1, 'kennung' => $kn, 'geloescht' => true] && Erinnern::liste(Dokumente::eins($id)) === [], 'zurückgenommen');
wirft(fn() => Erinnern::zuruecknehmen($k, $id, $kn, 'Anna Muster'), 'schon zurückgenommen');
array_map('unlink', $dateien());

// ---- Unzustellbare Erinnerung: Marke an den Recall, sonst an das Telefon ----------------------------------------------------------------
$zurueck = static fn(): array => glob("$dir/recall/zustellfehler-*.json") ?: [];
check(Erinnern::mailZurueck($k, '0a1b2c3d4e5f6a7b', strtotime('2026-12-20 08:00:00')) && !Erinnern::mailZurueck($k, '../x', 1) && count($zurueck()) === 1, 'zurückgekommen: gemeldet, kaputte Marke nicht');
check(json_decode((string)file_get_contents($zurueck()[0]), true) === ['format' => 1, 'marke' => '0a1b2c3d4e5f6a7b', 'zeit' => strtotime('2026-12-20 08:00:00')] && (fileperms($zurueck()[0]) & 0777) === 0660, 'nur Marke und Zeit');
array_map('unlink', $zurueck());

// ---- Nur bei sicher zugeordnetem Patienten -------------------------------------------------------------------------------------------
foreach ([['p_nummer' => ''], ['p_geb' => ''], ['p_stand' => 'mehrdeutig'], ['p_stand' => 'unbekannt'], ['p_geb' => '1970-04-02'], ['p_nummer' => '9999'], ['p_nachname' => ''],
    ['text' => 'Ein ganz anderer Brief über Erika Beispiel, geboren am 02.03.1960, mit genügend Text zum Prüfen.'], ['p_stand' => 'ki', 'kern' => '{"sicher":{"patient":"niedrig"}}']] as $x) { $u = $neu($x); wirft(fn() => $merken($u), 'nicht sicher zugeordnet'); }
$u = $neu(['status' => 'papierkorb']); wirft(fn() => $merken($u), 'gerade nichts vormerken');
check($dateien() === [], 'nichts gemeldet');
// Die Meldung lässt sich nicht schreiben: auch am Dokument und im Verlauf steht nichts
$n1 = $zeilen(); $u = $neu(); $v1 = count(Dokumente::verlauf($u));
stream_wrapper_register('halb', NurLesen::class); NurLesen::$inhalt = (string)file_get_contents("$dir/recall/erinnerung-anlaesse.json"); Erinnern::$ordner = 'halb://recall';
wirft(fn() => $merken($u), 'nicht erreichbar'); Erinnern::$ordner = null;
check($zeilen() === $n1 && count(Dokumente::verlauf($u)) === $v1, 'nicht geschrieben: nichts gemerkt, nichts im Verlauf');
// Recall fehlt: auch hier nichts gemerkt
$n0 = $zeilen(); Erinnern::$ordner = "$dir/fort"; mkdir("$dir/fort"); copy("$dir/recall/erinnerung-anlaesse.json", "$dir/fort/erinnerung-anlaesse.json"); $u = $neu();
mkdir("$dir/fort2"); rename("$dir/fort", "$dir/weg"); wirft(fn() => $merken($u), 'Anlass'); check($zeilen() === $n0, 'Recall fehlt: nichts gemerkt'); Erinnern::$ordner = null;

// Löschfrist: Die Erinnerung (Anlass, Termin, Prüfwert des Patienten) geht mit dem Dokument; so steht es auch in den Übersichten der Basis
$u = $neu(); $merken($u); $da = $zeilen(); array_map('unlink', $dateien());
Dokumente::setzen($u, ['status' => 'papierkorb']); Speicher::pdo()->exec('UPDATE dokumente SET geaendert = ' . (time() - 8 * 86400) . " WHERE id = $u");
Dokumente::aufraeumen();
check(Dokumente::eins($u) === null && $zeilen() === $da - 1, 'mit dem Dokument gelöscht');
check(str_contains((string)json_encode(PraxisherzDokumente\Auskunft::sammeln()['fristen'], JSON_UNESCAPED_UNICODE), '"was":"Vorgemerkte Erinnerungen (Anlass und Termin; der Eintrag im Recall bleibt)","nach":"dem Löschen des Dokuments"'), 'Übersichten nennen die Frist');

// ---- NIE von selbst (Wunsch des Nutzers) ------------------------------------------------------------------------------------------------
$ruhig = static function (string $was) use ($dateien, $zeilen, $n0): void { check($dateien() === [] && $zeilen() === $n0, "$was merkt nie etwas für den Recall vor"); };
Ki::speichern($k, ['anbieter' => 'a1b2c3d4']);
$gefragt = 0;
PraxisherzModul::$kiNachbau = static function () use (&$gefragt): string { $gefragt++; return (string)json_encode(['art' => 'facharzt', 'absender' => 'Praxis Beispiel', 'datum' => '2026-12-01', 'betreff' => 'Echo', 'patient' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.04.1970'],
    'zusammenfassung' => 'Kontrolle in 6 Monaten.', 'dringend' => false, 'dringend_grund' => '', 'zu_tun' => ['Kontrolle in 6 Monaten, bitte Patient erinnern'], 'recall' => ['anlass' => 0, 'termin' => '2027-06-01'], 'erinnern' => true, 'sicher' => ['patient' => 'hoch']], JSON_UNESCAPED_UNICODE); };
$kiDok = $neu(['status' => 'lesen']);
Ki::lauf($k);
check($gefragt > 0 && Dokumente::kern(Dokumente::eins($kiDok))['zu_tun'] === ['Kontrolle in 6 Monaten, bitte Patient erinnern'], 'die KI hat gelesen');
$ruhig('Die KI');
Wissen::regelSpeichern(['name' => 'Alles', 'wort' => 'Verlaufs', 'art' => 'facharzt', 'arzt' => '*'], []);
Wissen::anwenden($kiDok, true); Wissen::vorlegen(); $ruhig('Eine Regel');
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$vi = $neu(); Dokumente::vidierenMitAufgaben($vi, 'Kontrolle in 6 Monaten', ['0', '1'], true, $erika, []);
check(count(Dokumente::aufgaben($vi)) === 3, 'Aufgaben entstehen'); Akte::nachVidieren($k, $vi); $ruhig('„Gesehen“ mit Aufgaben');
$s1 = $neu(); $s2 = $neu(); check(Dokumente::stapel([$s1, $s2], 'erledigen', 'Anna Muster') === 2, 'Stapel erledigt'); $ruhig('Die Stapelbearbeitung');
// Es gibt genau einen Aufrufer: die Aktion „erinnern“ (Klick auf „Vormerken“) – und dort steht sie hinter POST, Sitzungsmarke und Recht
$wo = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__), FilesystemIterator::SKIP_DOTS)) as $f) if (!str_contains((string)$f, '/tests/') && preg_match('/\.(php|py|sh)$|\/bin\//', (string)$f)) {
    $t = (string)file_get_contents((string)$f);
    foreach (['Erinnern::vormerken(' => 'aufruf', 'INSERT INTO erinnerungen' => 'tabelle', "'/recall-'" => 'datei'] as $such => $art) for ($i = substr_count($t, $such); $i > 0; $i--) $wo[$art][] = basename((string)$f);
}
check($wo === ['aufruf' => ['index.php'], 'tabelle' => ['Erinnern.php'], 'datei' => ['Erinnern.php']] || $wo == ['aufruf' => ['index.php'], 'tabelle' => ['Erinnern.php'], 'datei' => ['Erinnern.php']], 'einzige Stelle: ' . json_encode($wo));
$index = (string)file_get_contents(dirname(__DIR__) . '/public/index.php');
check(substr_count($index, "case 'erinnern':") === 1 && strpos($index, "if (\$rel === '/aktion')") < strpos($index, "case 'erinnern':"), 'nur als eigene Aktion');

// ---- Seite: Anzeige und Aktion wie im Browser ---------------------------------------------------------------------------------------------
Speicher::pdo()->exec("UPDATE dokumente SET status = 'erledigt'");
$id = $neu();
define('MARKE', str_repeat('b', 64));
$aufruf = static function (string $uri, string $rechte, ?array $post = null, array $um = []) use ($dir): string {
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/dokumente', 'PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => MARKE, 'HTTP_HOST' => 'praxisherz.example.org'];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $wurzel = dirname(__DIR__, 3);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . '; register_shutdown_function(function () { echo "\n#ORT=" . ($GLOBALS["dk_ort"] ?? ""); });'
        . "require '$wurzel/core/php/modul/Praxisherz.php'; \$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', \$_SERVER, '$dir/verbindungen', '$dir/schluessel'); require '$wurzel/modules/dokumente/public/index.php';";
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $um + ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_DOKUMENTE_TELEFON' => "$dir/austausch", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PATH' => '/usr/bin:/bin']);
    fclose($pipes[0]); $aus = (string)stream_get_contents($pipes[1]); $err = (string)stream_get_contents($pipes[2]); proc_close($p);
    check(!preg_match('/(Warning|Notice|Deprecated|Fatal|Uncaught)/', $err), "PHP-Meldung bei $uri: $err");
    return $aus;
};
$post = static fn(array $f): array => $f + ['aktion' => 'erinnern', 'csrf' => MARKE, 'zurueck' => "/dokumente/?id=$id", 'id' => (string)$id, 'anlass' => '0', 'termin' => date('Y-m-d', time() + 180 * 86400), 'punkt' => 'Verlaufskontrolle Echo in 6 Monaten', 'gesehen' => $marke($id)];
$s = $aufruf("/dokumente/?id=$id", 'eingang');
check(str_contains($s, 'Patient erinnern: 6 Monate') && str_contains($s, 'So steht es im Brief:') && str_contains($s, 'Verlaufskontrolle in 6 Monaten empfohlen') && str_contains($s, '>Vormerken</button>') && str_contains($s, 'Einwilligung fehlt') && str_contains($s, 'Kontrolltermin (einmal)'), 'Aufklappfeld mit Vorschlag und Stelle');
check(substr_count($s, 'data-dk-erinnern>') === 2 && !str_contains($s, 'style="') && preg_match('/<summary>[^<]*(<svg.*?<\/svg>)?Patient erinnern<\/summary>/s', $s) === 1, 'dazu im Menü „Mehr“, am Rezept nicht');
check($dateien() === [], 'Ansehen merkt nichts vor');
$aufruf("/dokumente/aktion?aktion=erinnern&id=$id&termin=2027-06-01&anlass=0", 'eingang'); check($dateien() === [], 'nur per Klick (POST)');
$aufruf('/dokumente/aktion', 'eingang', $post(['csrf' => 'x'])); $aufruf('/dokumente/aktion', 'fax', $post([])); $aufruf('/dokumente/aktion', 'eingang', $post(['anlass' => ''])); check($dateien() === [], 'ohne Marke, Recht oder Anlass nichts');
$aus = $aufruf('/dokumente/aktion', 'vidieren', $post([])); check(count($dateien()) === 1 && str_contains($aus, 'ok=erinnert'), 'auch die Ärztin darf es: ' . substr($aus, -200));
check(!preg_match('/ustermann|4711|Echo/', substr($aus, (int)strrpos($aus, '#ORT='))), 'nichts vom Patienten in der Adresse');
$s = $aufruf("/dokumente/?id=$id&ok=erinnert", 'eingang'); check(str_contains($s, 'Im Recall vorgemerkt.') && str_contains($s, 'dk-erliste') && str_contains($s, 'Rückgängig') && !str_contains($s, 'Patient erinnern: 6 Monate'), 'steht am Dokument, am Punkt nur noch die Marke');
preg_match('/name="kennung" value="([0-9a-f]{16})"/', $s, $m); $aufruf('/dokumente/aktion', 'eingang', $post(['aktion' => 'erinnern-weg', 'kennung' => $m[1]]));
check((json_decode((string)file_get_contents($dateien()[0]), true)['geloescht'] ?? false) === true && !str_contains($aufruf("/dokumente/?id=$id", 'eingang'), 'dk-erliste'), 'Rückgängig');
// Beim Vidieren: liegt das Dokument beim Arzt, steht „Patient erinnern“ auch im Menü „Mehr“ (auch ohne das Recht auf den Posteingang) und in der Übersicht „Neu für Sie“
array_map('unlink', $dateien()); Dokumente::setzen($id, ['status' => 'arzt']);
foreach (['eingang' => "/dokumente/?id=$id&bereich=arzt", 'vidieren' => "/dokumente/vidieren?id=$id"] as $recht => $seite) { $s = $aufruf($seite, $recht); check(substr_count($s, 'data-dk-erinnern>') === 2 && str_contains($s, 'Patient erinnern</summary>'), "beim Arzt mit Recht $recht"); }
$zwei = $neu(['status' => 'arzt']); $s = $aufruf('/dokumente/vidieren?ansicht=uebersicht', 'vidieren');
preg_match_all('/ id="([^"]+)"/', $s, $ids); check(substr_count($s, 'data-dk-erinnern>') === 2 && count($ids[1]) === count(array_unique($ids[1])), 'in der Übersicht je Dokument, jede Kennung einmal');
check(!preg_match('/<form\b(?:(?!<\/form>).)*<form\b/s', $s), 'keine Formulare ineinander');
$aus = $aufruf('/dokumente/aktion', 'vidieren', $post(['zurueck' => "/dokumente/vidieren?ansicht=uebersicht"])); check(str_contains($s, "id=\"ue-$id\"") && str_contains($aus, "#ORT=/dokumente/vidieren?ansicht=uebersicht&ok=erinnert#ue-$id"), 'zurück in die Übersicht');
$aufruf('/dokumente/aktion', 'vidieren', $post([])); check(count($dateien()) === 1, 'doppelter Klick: eine Meldung');
check(str_contains($s = $aufruf('/dokumente/vidieren?ansicht=uebersicht', 'vidieren'), 'dk-erliste') && str_contains($s, 'Rückgängig'), 'dort steht es und lässt sich zurücknehmen');
Dokumente::setzen($id, ['status' => 'offen']); Dokumente::setzen($zwei, ['status' => 'erledigt']); foreach (Erinnern::liste(Dokumente::eins($id)) as $e) Erinnern::zuruecknehmen($k, $id, $e['kennung'], 'Anna Muster');
// Vertretungspatient: kein Vorschlag, auch nicht über eine alte Seite; schon Vorgemerktes steht noch da und lässt sich zurücknehmen
array_map('unlink', $dateien()); $aufruf('/dokumente/aktion', 'eingang', $post([])); check(count($dateien()) === 1, 'vor dem Markieren vorgemerkt'); $V::$nurLesen = false; $V::zuruecksetzen(); $rid = (int)$V::nachPatientennummer('4711')['rid']; $V::vertretungSetzen($rid, true, 'Test'); $V::zuruecksetzen();
$s = $aufruf("/dokumente/?id=$id", 'eingang'); check(!str_contains($s, 'Patient erinnern: ') && !str_contains($s, '>Vormerken</button>') && str_contains($s, 'nur zur Vertretung hier') && str_contains($s, 'dk-erliste') && str_contains($s, 'Rückgängig'), 'Vertretungspatient: Grund statt Vorschlag');
wirft(static fn() => Erinnern::vormerken($k, $id, 0, date('Y-m-d', time() + 200 * 86400), '', $marke($id), 'Anna Muster'), 'nur zur Vertretung'); check(count($dateien()) === 1 && count(Erinnern::liste(Dokumente::eins($id))) === 1, 'nichts vorgemerkt');
$V::zuruecksetzen(); $V::$nurLesen = false; $V::vertretungSetzen($rid, false, 'Test'); $V::zuruecksetzen(); foreach (Erinnern::liste(Dokumente::eins($id)) as $e) Erinnern::zuruecknehmen($k, $id, $e['kennung'], 'Anna Muster'); check(str_contains($aufruf("/dokumente/?id=$id", 'eingang'), 'Patient erinnern: 6 Monate'), 'zurückgenommen: Vorschlag wieder da');
Dokumente::setzen($id, ['p_stand' => 'mehrdeutig']); $s = $aufruf("/dokumente/?id=$id", 'eingang'); check(str_contains($s, 'nicht sicher zugeordnet') && !str_contains($s, '>Vormerken</button>'), 'Patient unklar: kein Knopf, sondern was fehlt');
unlink("$dir/recall/erinnerung-anlaesse.json"); $s = $aufruf("/dokumente/?id=$id", 'eingang'); check(!str_contains($s, 'Patient erinnern') && str_contains($s, 'Als Aufgabe anlegen'), 'ohne Recall der Basis: alles wie bisher');
echo "dokumente: Patient erinnern ok\n";
