<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Prüfregel „nach außen immer gleich“: Wer auf der Homepage bucht, darf nicht erkennen, ob jemand hier Patient ist, schon einen Termin hat, gesperrt vermerkt ist oder keine SMS
// möchte. Verglichen werden je Fall das nächste Angebot (soll.json), Empfänger, Wortlaut und Zeitpunkt der SMS und das Angebot danach. Dazu Abbrüche an jeder Stelle: nie zwei
// Termine, nie zwei SMS, nichts verloren. Und Team gegen Homepage im selben Augenblick. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Belegt, Frei, Klaeren, Nachricht, Oeffnung, Online, Speicher, Terminarten, Termine, Verzug, Zeit};

const TEXTE = ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]];
/** Eigener Datenordner mit eingeschalteter Online-Buchung und bestätigtem Angebot. */
function neuePraxis(array $texte = []): array {
    global $wp;
    $dir = einrichten();
    foreach (['homepage', 'patienten', 'meldungen'] as $o) mkdir("$dir/$o", 0770);
    verbinden($dir, [], [], ['texte' => $texte + TEXTE['texte']]);
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
    $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '0', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
    bote(); Online::schritt($k); bote();
    return [$dir, $k];
}
function sms(string $dir): array { return array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []); }

// ---- ein Kind, das an der gewünschten Stelle stirbt bzw. im selben Augenblick bucht ----
if (($argv[1] ?? '') === 'kind') {
    [, , $was, $dir, $jetzt, $arg] = $argv;
    Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Zeit::$jetzt = (int)$jetzt;
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
    $k = modul($dir);
    if ($was === 'stirbt') {
        Speicher::pdo()->sqliteCreateFunction('sterben', static function (): void { posix_kill(getmypid(), SIGKILL); });
        Speicher::pdo()->exec("CREATE TEMP TRIGGER ende $arg BEGIN SELECT sterben(); END");
        Online::schritt($k);
        echo 'lebt';
    } elseif ($was === 'homepage') { $s = (float)$arg; while (microtime(true) < $s) usleep(50); echo Online::schritt($k); }
    else {
        [$s, $beginn] = explode('|', $arg);
        while (microtime(true) < (float)$s) usleep(50);
        try { Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => (int)$beginn, 'patient' => ['nachname' => 'Team' . $was]], 'x'); echo 'vergeben'; } catch (Belegt) { echo 'belegt'; }
    }
    exit(0);
}
function kind(string ...$arg): array { $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'kind', ...$arg], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r); return [$p, $r]; }
function ende(array $k): string { $a = stream_get_contents($k[1][1]) . stream_get_contents($k[1][2]); proc_close($k[0]); return $a; }

// ---- Gleich nach außen ----
$schreiben = static function (string $dir): void { PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); };
$max = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01'];
$faelle = [
    'bekannt' => static function () use ($max) { Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient'); },
    'unbekannt' => static function () { Verzeichnis::speichern(0, ['nummer' => '1', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '1980-01-01'], 'patient'); },
    'falsches Geburtsdatum' => static function () use ($max) { Verzeichnis::speichern(0, ['geburt' => '1971-05-02'] + $max + ['handy' => '0170 1234567'], 'patient'); },
    'andere Nummer hinterlegt' => static function () use ($max) { Verzeichnis::speichern(0, $max + ['handy' => '0171 7654321'], 'patient'); },
    'gesperrt vermerkt' => static function (PraxisherzModul $k) use ($max) {
        Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient');
        $t = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-21', '10:00'), 'patient' => MAX], 'x')['id'];
        $p = (int)Speicher::zeile('SELECT person FROM termine WHERE id = ?', [$t])['person'];
        Speicher::pdo()->exec('PRAGMA ignore_check_constraints=ON'); Speicher::pdo()->exec('DROP TRIGGER IF EXISTS sperren_nur_nach_rueckfrage');
        Speicher::pdo()->exec('PRAGMA foreign_keys=OFF');
        Speicher::tun("INSERT INTO sperren(person, rueckfrage, von, bis, begruendung, wer) VALUES(?, 1, '2027-01-01', '2027-12-31', 'erfundene Begründung', 'x')", [$p]);
        Termine::absagen($k, $t, 'x');
    },
    'schon ein Termin' => static function (PraxisherzModul $k) use ($max) { Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient'); Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-14', '10:00'), 'patient' => MAX], 'x'); },
    'möchte keine SMS' => static function () use ($max) { Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient'); (new PDO('sqlite:' . PraxisherzPatienten::$ordner . '/patienten.sqlite'))->exec("UPDATE patienten SET einw_sms = 'nein'"); },
    'keine SMS, andere Nummer hinterlegt' => static function () use ($max) { Verzeichnis::speichern(0, $max + ['handy' => '0171 7654321'], 'patient'); (new PDO('sqlite:' . PraxisherzPatienten::$ordner . '/patienten.sqlite'))->exec("UPDATE patienten SET einw_sms = 'nein'"); },
    'Nummer eines anderen' => static function () use ($max) { Verzeichnis::speichern(0, $max, 'patient'); Verzeichnis::speichern(0, ['nummer' => '9', 'vorname' => 'Karin', 'nachname' => 'Musterfrau', 'geburt' => '1950-01-01', 'handy' => '0170 1234567'], 'patient'); },
    'Nummer eines Heims' => static function () use ($max) { Verzeichnis::speichern(0, $max, 'patient'); Verzeichnis::speichern(0, ['name' => 'Pflegeheim Beispiel', 'telefon' => '0170 1234567'], 'fest'); },
    'viele mit dieser Nummer' => static function (PraxisherzModul $k) {
        Verzeichnis::speichern(0, ['nummer' => '1', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '1980-01-01'], 'patient');
        foreach (['10:00', '10:10'] as $i => $u) Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-14', $u), 'patient' => ['nachname' => "Muster$i"], 'handy' => '0170 1234567'], 'x');
        Speicher::tun("UPDATE termine SET quelle = 'homepage'");
    },
    'Verzeichnis nicht lesbar' => null,
];
$soll = null;
foreach ([[], ['nennen' => ['name', 'termin']]] as $runde => $texte) foreach ($faelle as $name => $anlegen) {
    [$dir, $k] = neuePraxis($texte);
    if ($anlegen) { $schreiben($dir); $anlegen($k); Verzeichnis::zuruecksetzen(); } else { file_put_contents("$dir/patienten/patienten.sqlite", 'kaputt'); }
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Verzeichnis::$ordner = "$dir/patienten";
    Verzeichnis::zuruecksetzen();
    Online::schritt($k); bote();
    $bild = [];
    $b = bucht('10:25');
    Online::schritt($k);
    $bild['danach'] = [angebot(), angebot('2027-01-13'), soll()['buchen'], soll()['zeigen'], array_keys(soll()['quittung'], $b, true) !== [], soll()['frei'], strlen(json_encode(soll()['texte']))];
    $n = Speicher::zeilen("SELECT ab FROM nachrichten WHERE wer = 'Homepage'");
    $takt = Zeit::$jetzt + 120;                                                        // 09:00:00 ist selbst ein Takt: der nächste zählt
    check(count($n) === 1 && $n[0]['ab'] >= $takt && $n[0]['ab'] <= $takt + 60, "$name: Zeitpunkt der SMS");
    $vorher = Zeit::$jetzt;
    Zeit::$jetzt = $takt - 1; Online::schritt($k);
    check(sms($dir) === [], "$name: vor dem Takt nichts");
    Zeit::$jetzt = $takt + 60; Online::schritt($k);
    $s = sms($dir);
    check(count($s) === 1, "$name: genau eine SMS");
    if ($name === 'viele mit dieser Nummer') check(in_array('viele', array_column(Klaeren::offen(), 'grund'), true), 'das Team erfährt es');
    $bild['sms'] = [$s[0]['an'], preg_replace('/\?pt#[A-Za-z0-9_-]{22}/', '?pt#…', $s[0]['text'], -1, $z), $z];
    Zeit::$jetzt = uhr('2027-01-12', '09:10'); bote(); Online::schritt($k);
    $bild['zehn Minuten später'] = [angebot(), angebot('2027-01-13')];
    // „Wir liegen zurück“: Auch hier verrät eine fehlende SMS nichts. Nur an seine hinterlegte Nummer gilt „keine SMS“ – dort liest sie niemand Fremdes
    foreach (glob("$dir/ausgang/*.json") as $f) { file_put_contents(substr($f, 0, -5) . '.ergebnis', '{"stand":"gesendet","meldung":""}'); unlink($f); }
    Verzug::setzen($k, 30, 'x');
    $t = (int)Speicher::zeile("SELECT MAX(id) AS id FROM termine WHERE quelle = 'homepage' AND tag = '2027-01-12'")['id'];
    Verzug::informieren($k, 30, [$t], 'x');
    $bild['verzug'] = $name === 'möchte keine SMS' ? [['+491701234567', Nachricht::verzugText($k, 30)]] : array_map(static fn(array $s): array => [$s['an'], $s['text']], sms($dir));
    if ($name === 'möchte keine SMS') check(sms($dir) === [] && Verzug::lage($k)['anrufen'][0]['grund'] === 'möchte keine SMS', 'das Team ruft an');
    Zeit::$jetzt = $vorher;
    check(!glob("$dir/meldungen/*"), "$name: nichts von selbst ins Verzeichnis");
    check($bild['verzug'] === [['+491701234567', 'Guten Tag, heute warten Sie etwa 30 Minuten länger. Bitte kommen Sie trotzdem pünktlich. Ihre Praxis Dr. Beispiel']], "$name: SMS bei Verzug " . json_encode($bild['verzug'], JSON_UNESCAPED_UNICODE));
    if ($runde && $name === 'bekannt') { check(str_contains($bild['sms'][1], 'Herr Mustermann') || str_contains($bild['sms'][1], 'Max Mustermann'), 'mit Freigabe steht der Name nur in der SMS an die hinterlegte Nummer: ' . $bild['sms'][1]); continue; }
    if ($runde && in_array($name, ['gesperrt vermerkt', 'schon ein Termin', 'möchte keine SMS'], true)) { check(str_contains($bild['sms'][1], 'Mustermann'), "$name: wie bekannt"); continue; }
    $soll ??= $bild;
    check($bild === $soll, "$name sieht außen anders aus: " . json_encode([$soll, $bild], JSON_UNESCAPED_UNICODE));
}
check($soll['sms'] === ['+491701234567', 'Guten Tag, Ihr Termin ist am Dienstag, 12. Januar um 10:25 Uhr. Absagen: https://www.example.org/?pt#… Ihre Praxis Dr. Beispiel', 1], json_encode($soll['sms'], JSON_UNESCAPED_UNICODE));

// ---- Verschieben über den Link: Getauscht, abgelehnt oder unbekannter Code – die Homepage zeigt bis zur nächsten Viertelstunde jedes Mal dasselbe. Danach kann eine Zeit wieder frei sein, wie nach jeder Absage ----
$faelle = ['getauscht' => '', 'schon dreimal' => 'UPDATE termine SET geaendert = 3', 'zu spät' => 'UPDATE terminarten SET aendern_bis = 600', 'Termin inzwischen weg' => "UPDATE termine SET stand = 'verlegt'", 'unbekannter Code' => null, 'Praxis hat abgesagt' => 'absagen'];
$soll = null;
foreach ($faelle as $name => $sql) {
    [$dir, $k] = neuePraxis();
    $neu = ['plugin' => '0.18.0'];
    PraxisherzKalender\Verschieben::regeln('akut', ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '15', 'warn' => '0']);
    Online::schritt($k); bote($neu);
    $b = bucht('10:25'); Online::schritt($k); bote($neu);
    $t = (int)Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$b])['termin'];
    $code = $sql === null ? str_repeat('B', 22) : Termine::absageCode($k, (string)Termine::eins($k, $t)['link']);
    if ($sql === 'absagen') Termine::absagen($k, $t, 'x'); elseif ($sql) Speicher::pdo()->exec($sql);
    $b2 = bin2hex(random_bytes(16));
    $z = array_values(array_filter($wp['angebot'], static fn(array $a): bool => $a['beginn'] === uhr('2027-01-12', '10:15')))[0];
    unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b2] = $z['platz'];
    eingang($b2, $z['platz'], ['art' => 'verschieben', 'buchung' => $b2, 'platz' => $z['platz'], 'code' => $code, 'von' => uhr('2027-01-12', '10:25')]);
    melden($neu); Online::schritt($k);
    $bild = [angebot(), angebot('2027-01-13'), in_array($b2, soll()['quittung'], true), array_diff(soll()['frei'], [$b]), soll()['buchen'], array_keys(soll())];
    bote($neu);
    foreach ([660, 180] as $s) { Zeit::$jetzt += $s; melden(['zeit' => Zeit::$jetzt] + $neu); $wp['zeit'] = Zeit::$jetzt; bote($neu); Online::schritt($k); bote($neu); }
    // Hat die Praxis abgesagt, gab schon das die Zeit frei, ganz gleich, ob danach jemand wählt
    array_push($bild, $sql === 'absagen' ? array_values(array_diff(angebot(), ['10:25'])) : angebot(), angebot('2027-01-13'), array_diff(soll()['frei'], [$b]));
    foreach ([120, 660] as $s) { Zeit::$jetzt += $s; $wp['zeit'] = Zeit::$jetzt; bote($neu); Online::schritt($k); bote($neu); }
    check(!in_array('10:15', angebot(), true), "$name: die gewünschte Zeit steht heute nicht noch einmal da");
    if ($name === 'getauscht') check(in_array('10:25', angebot(), true), 'die frei gewordene Zeit geht wieder hinaus: ' . json_encode(angebot()));
    Zeit::$jetzt -= 1620;
    $soll ??= $bild;
    check($bild === $soll, "Verschieben, $name sieht außen anders aus: " . json_encode([$soll, $bild], JSON_UNESCAPED_UNICODE));
}

// ---- Unlesbare zählen nur nacheinander: Kam dazwischen eine lesbare, passt der Schlüssel, und nur die einzelne Zeit bleibt gesperrt ----
$klar = static function (string $b): array { global $wp; return ['buchung' => $b, 'platz' => $wp['buchungen'][$b], 'link' => str_repeat('A', 22)] + PATIENT; };
[$dir, $k] = neuePraxis();
foreach (['un', 'un', 'fremd', 'un', 'un', 'un'] as $i => $was) {
    Zeit::$jetzt += 1;
    $z1 = reset($wp['angebot']);
    $bu = bucht(Zeit::uhrVon($z1['beginn']), [], Zeit::tagVon($z1['beginn']));
    eingang($bu, $wp['buchungen'][$bu], $was === 'un' ? null : $klar($bu));
    Online::schritt($k);
    check(Speicher::zeile('SELECT ergebnis FROM online_eingang WHERE buchung = ?', [$bu])['ergebnis'] === ($was === 'un' ? 'unlesbar' : 'fremd') && in_array('unlesbar', array_column(Klaeren::offen(), 'grund'), true), "Nr. $i ($was): Zeit gesperrt, zu klären");
    check((Online::halt()['grund'] ?? '') === ($i === 5 ? 'unlesbar' : ''), "Nr. $i ($was): angehalten erst nach drei nacheinander");
}

// ---- Abbruch an jeder Stelle: Der nächste Schritt holt nach, nichts doppelt, nichts verloren ----
[$dir, $k] = neuePraxis();
foreach (['AFTER INSERT ON main.termine', 'AFTER UPDATE ON main.zellen', 'AFTER INSERT ON main.verlauf', 'AFTER INSERT ON main.nachrichten', "AFTER UPDATE ON main.online WHEN new.stand = 'gebucht'", 'AFTER INSERT ON main.online_eingang', "AFTER UPDATE ON main.einstellungen WHEN new.name = 'online_folge'"] as $i => $wo) {
    if (!angebot()) { [$dir, $k] = neuePraxis(); }
    $uhr = angebot()[0];
    $b = bucht($uhr, ['handy' => '+49160' . random_int(1000000, 9999999)]);
    Speicher::zuruecksetzen();
    check(ende(kind('stirbt', $dir, (string)Zeit::$jetzt, $wo)) === '', "Abbruch: $wo");
    check(is_file("$dir/homepage/eingang/$b.json") || Speicher::zahl('SELECT COUNT(*) FROM online_eingang WHERE buchung = ?', [$b]) === 1, "$wo: Paket noch da");
    Online::schritt($k); Online::schritt($k);
    check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE beginn = ? AND stand = 'gebucht'", [uhr('2027-01-12', $uhr)]) === 1 && Speicher::zahl('SELECT COUNT(*) FROM nachrichten WHERE termin = (SELECT termin FROM online_eingang WHERE buchung = ?)', [$b]) === 1 && in_array($b, soll()['quittung'], true)
        && !glob("$dir/homepage/eingang/*.json"), "$wo: genau ein Termin, eine Bestätigung");
    bote();
}
// Dasselbe beim Verschieben: ein Termin, eine SMS, nichts dazwischen
foreach (["AFTER UPDATE ON main.termine WHEN new.stand = 'verlegt'", 'AFTER INSERT ON main.termine', 'AFTER UPDATE ON main.zellen', "AFTER UPDATE ON main.online WHEN new.stand = 'gebucht'", 'AFTER INSERT ON main.online_eingang'] as $wo) {
    [$dir, $k] = neuePraxis();
    PraxisherzKalender\Verschieben::regeln('akut', ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '15', 'warn' => '0']);
    Online::schritt($k); bote();
    $b = bucht('10:25'); Online::schritt($k); bote();
    $t = Termine::eins($k, (int)Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$b])['termin']);
    $b2 = bucht('10:15', ['art' => 'verschieben', 'code' => Termine::absageCode($k, (string)$t['link']), 'von' => $t['beginn']]);
    Speicher::zuruecksetzen();
    check(ende(kind('stirbt', $dir, (string)Zeit::$jetzt, $wo)) === '', "Verschieben, Abbruch: $wo");
    check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht' AND beginn = ?", [$t['beginn']]) === 1 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1, "$wo: nichts Halbes");
    Online::schritt($k); Online::schritt($k);
    check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht'") === 1 && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht' AND beginn = ?", [uhr('2027-01-12', '10:15')]) === 1
        && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE art = 'verlegt'") === 1 && in_array($b2, soll()['quittung'], true), "$wo: getauscht, eine SMS");
}
// Nach dem COMMIT, aber vor dem Löschen der Datei bzw. vor soll.json: dieselbe Datei kommt noch einmal, soll.json ist alt
[$dir, $k] = neuePraxis();
$alt = (string)file_get_contents("$dir/homepage/soll.json");
$b = bucht('10:15'); $paket = (string)file_get_contents("$dir/homepage/eingang/$b.json");
Online::schritt($k);
$neu = soll();
file_put_contents("$dir/homepage/soll.json", $alt); file_put_contents("$dir/homepage/eingang/$b.json", $paket);
Online::schritt($k);
check(soll() === $neu && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1, 'nach dem COMMIT abgebrochen: nachgeholt, nicht doppelt');
// Abbruch zwischen „beansprucht“ und „abgelegt“: lieber keine SMS als zwei; das Team erfährt es
Zeit::$jetzt += 200;
Speicher::zuruecksetzen();
ende(kind('stirbt', $dir, (string)Zeit::$jetzt, "AFTER UPDATE ON main.nachrichten WHEN new.job <> 'abgelegt'"));
Online::schritt($k);
check(count(sms($dir)) === 1, 'nie eine zweite SMS');
Zeit::$jetzt += 3700; PraxisherzKalender\Nachricht::abgleichen($k);
check(count(PraxisherzKalender\Nachricht::gescheitert()) === 1, 'ungeklärte SMS steht beim Team');
Zeit::$jetzt -= 3900;
// Abbruch beim Anbieten: Nichts geht hinaus, was hier nicht belegt ist
[$dir, $k] = neuePraxis();
Online::anhalten($k, 'x'); bote(); Online::schritt($k); bote();
Speicher::setzen('online_halt', ''); Speicher::setzen('online_sammel', '0');
Speicher::zuruecksetzen();
ende(kind('stirbt', $dir, (string)Zeit::$jetzt, 'AFTER INSERT ON main.online WHEN (SELECT COUNT(*) FROM main.online WHERE stand = \'angeboten\') = 3'));
check(soll()['angebot'] === [] && kaestchen() === 0 && Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'angeboten'") === 0, 'Abbruch beim Anbieten: nichts Halbes');
Online::schritt($k);
check(count(soll()['angebot']) === 12, 'danach vollständig');

// ---- Vergeben, geholt, gesperrt mit Grund, Luft: Die Homepage sieht jedes Mal dasselbe, nämlich eine Zeit weniger ----
$bilder = [];
foreach (['vergeben', 'geholt', 'gesperrt', 'jede Woche gesperrt', 'Luft'] as $weg) {
    [$dir, $k] = neuePraxis();
    $z = uhr('2027-01-12', '10:25');
    if (in_array($weg, ['vergeben', 'geholt'], true)) Online::holen($k, 'akut', $z, 'x');
    elseif ($weg === 'Luft') Terminarten::speichern($k, 'akut', ['luft' => 11]);                  // 10:55 wird Luft
    else PraxisherzKalender\Zeitsperre::setzen(['tag' => '2027-01-12', 'von' => '10:25', 'bis' => '10:30', 'grund' => 'Teambesprechung'] + ($weg === 'gesperrt' ? [] : ['wie' => 'woche']), 'Carla Muster');
    Online::schritt($k); bote(); Online::schritt($k);
    if ($weg === 'vergeben') Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => $z, 'patient' => ['nachname' => 'Beispiel']], 'x');
    Online::schritt($k); bote(); Online::schritt($k);
    $s = soll();
    foreach (['Teambesprechung', 'Carla', 'Luft', 'luft', 'sperre', 'bleibt', 'warum', 'freigabe'] as $wort) check(!str_contains(json_encode(array_diff_key($s, ['texte' => 1])), $wort), "$weg: „{$wort}“ geht nicht hinaus");
    $heute = array_values(array_filter(array_column($s['angebot'], 'beginn'), static fn(int $b): bool => Zeit::tagVon($b) === '2027-01-12'));
    $bilder[$weg] = json_encode([array_keys($s), array_keys($s['angebot'][0]), count($heute), $s['texte']]);
}
check(count(array_unique($bilder)) === 1, 'von außen nicht zu unterscheiden: ' . json_encode(array_map(static fn(string $b): string => substr($b, 0, 200), $bilder)));

// ---- Weitere Terminart, „für alle“: bekannt, unbekannt, schon ein Termin – und ob jemand einen Terminlink hat, sieht man dem öffentlichen Angebot nicht an ----
$soll = null;
foreach (['bekannt', 'unbekannt', 'schon ein Termin', 'mit Terminlink', 'Terminlink einer anderen Terminart', 'passt nicht zu den Regeln', 'online gesperrt'] as $name) {
    [$dir, $k] = neuePraxis();
    $schreiben($dir);
    if ($name === 'unbekannt') Verzeichnis::speichern(0, ['nummer' => '1', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '1980-01-01'], 'patient'); else Verzeichnis::speichern(0, $max + ['handy' => '0170 1234567'], 'patient');
    Verzeichnis::zuruecksetzen();
    $alle = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10]); $link = Terminarten::speichern($k, '', ['name' => 'Besprechung', 'dauer' => 10]);
    foreach ([[$alle, 'alle', ['do' => '8-9']], [$link, 'link', ['do' => '9-12', 'mo' => '9-12']]] as [$a, $weg, $zeiten]) { Terminarten::zeitenSpeichern($k, $a, $zeiten); }
    $wp['plugin'] = '0.19.0'; Online::schritt($k); bote(); Online::schritt($k);
    foreach ([[$alle, 'alle'], [$link, 'link']] as [$a, $weg]) PraxisherzKalender\OnlineArten::speichern($k, $a, ['online' => $weg, 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x');
    Online::schritt($k); bote(); Online::schritt($k); bote();
    if ($name === 'schon ein Termin') Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-14', '10:00'), 'patient' => MAX], 'x');
    if ($name === 'passt nicht zu den Regeln') PraxisherzKalender\Regeln::speichern($alle, ['alter_von' => '90', 'versicherung' => ['privat']]);
    if ($name === 'online gesperrt') PraxisherzKalender\Regeln::gesprochen($k, Speicher::schreiben(fn() => Termine::person($k, MAX)), ['gesprochen' => 1, 'begruendung' => 'erfundene Begründung', 'monate' => 3], 'x', true);
    if (str_contains($name, 'Terminlink')) PraxisherzKalender\Terminlink::anlegen($k, ['terminart' => $name === 'mit Terminlink' ? $alle : $link, 'patient' => MAX, 'handy' => '+491701234567', 'handy_von' => 'verzeichnis', 'vonSelbst' => true], 'x');
    $nr = (int)Terminarten::eine($alle)['nr'];      // versicherung steht im Angebot, weil die Praxis es so eingestellt hat: für alle Besucher gleich
    $aussen = static fn(): array => [angebot(), zeitenVon($nr), array_values(array_map(static fn(array $a): array => array_diff_key($a, ['angebot' => 1, 'versicherung' => 1]), array_filter(soll()['arten'], static fn(array $a): bool => $a['alle']))), soll()['texte'], soll()['buchen'], soll()['zeigen'], soll()['frei']];
    Online::schritt($k); bote(); Online::schritt($k); bote();
    $bild = ['vorher' => $aussen()];
    $b = bucht(substr($bild['vorher'][1][0], 11), ['anlaesse' => [], 'au' => null, 'beratung' => false, 'text' => ''], '2027-01-14'); Online::schritt($k);
    $bild['danach'] = [$aussen(), in_array($b, soll()['quittung'], true)];
    Zeit::$jetzt = uhr('2027-01-12', '09:10'); bote(); Online::schritt($k); bote(); Online::schritt($k);
    $bild['später'] = $aussen();
    $bild['sms'] = array_values(array_filter(array_map(static fn(array $s): array => [$s['an'], preg_replace('/\?pt#[A-Za-z0-9_-]+/', '?pt#…', $s['text'])], sms($dir)), static fn(array $s): bool => !str_contains($s[1], '?pb#')));
    if (in_array($name, ['passt nicht zu den Regeln', 'online gesperrt'], true)) check(in_array('regel', array_column(Klaeren::offen(), 'grund'), true), "$name: Das Team erfährt es");
    check(count($bild['sms']) === 1 && $bild['vorher'][1] !== [] && $bild['später'][1] !== $bild['vorher'][1], "$name: eine Bestätigung");
    Zeit::$jetzt = uhr('2027-01-12', '09:00');
    $soll ??= $bild;
    check($bild === $soll, "Weitere Terminart, $name sieht außen anders aus: " . json_encode([$soll, $bild], JSON_UNESCAPED_UNICODE));
}
unset($wp['plugin']);

// ---- Team und Homepage im selben Augenblick: je Zeit genau ein Termin ----
[$dir, $k] = neuePraxis();
$zeiten = [];
foreach (['10:05', '10:15', '10:25', '10:35'] as $u) { bucht($u); $zeiten[] = uhr('2027-01-12', $u); }
Online::holen($k, 'akut', uhr('2027-01-12', '10:45'), 'x');
bote(); $zeiten[] = uhr('2027-01-12', '10:45');
Speicher::zuruecksetzen();
$start = sprintf('%.3f', microtime(true) + 0.6);
$kinder = [];
for ($i = 0; $i < 3; $i++) $kinder[] = kind('homepage', $dir, (string)Zeit::$jetzt, $start);
foreach ($zeiten as $i => $z) for ($j = 0; $j < 2; $j++) $kinder[] = kind("$i$j", $dir, (string)Zeit::$jetzt, "$start|$z");
$aus = array_map('ende', $kinder);
check(!array_filter($aus, static fn(string $a): bool => !preg_match('/^(\d+|vergeben|belegt)$/D', $a)), implode(' | ', $aus));
Online::schritt($k);
foreach ($zeiten as $i => $z) check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE beginn = ? AND stand = 'gebucht'", [$z]) === ($i < 4 ? 1 : Speicher::zahl("SELECT COUNT(*) FROM termine WHERE beginn = ? AND quelle <> 'homepage'", [$z])) && Speicher::zahl('SELECT COUNT(*) FROM termine WHERE beginn = ? AND eingeschoben = 1', [$z]) === 0, 'je Zeit höchstens ein Termin');
check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE quelle = 'homepage'") === 4 && Klaeren::offen() !== null, 'alle Online-Buchungen angekommen');
// „Nächster freier“ und das Anliegen im Telefon kennen nur Zeiten des Teams und warten nie auf die Homepage
check(!array_filter(Frei::naechste('akut', Oeffnung::paket($k), 10), static fn(array $p): bool => $p['online']), 'nur Zeiten des Teams');
echo "Online, nach außen gleich, Abbrüche und Gleichzeitigkeit: ok\n";
