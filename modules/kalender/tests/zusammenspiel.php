<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Zusammenspiel: Erinnerung, Verschieben und Absage über den Link gegen Personen, Höchstzahl, Luft, Sperren, Unterbesetzung, abgegebene Zeiten, andere Zeiten, Pflege und Umstellung.
// Aufruf mit einem Teil des Namens: nur diese Abschnitte. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Belegt, Besetzung, Erinnerung, Frei, Klaeren, Obergrenze, Oeffnung, Online, Pflege, Ressourcen, Speicher, Tagessperre, Terminarten, Termine, Verschieben, Zeit, Zeitplaene, Zeitsperre};

const NEU = ['plugin' => '0.18.0'];
const ONLINE = ['online' => '1', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'];
const DO_TAG = '2027-01-14';
$jetzt = Zeit::$jetzt;
/** Frische Praxis; $vorher stellt ein, bevor „Online buchen“ eingeschaltet wird. $zwei = Akuttermine bei Dr. Beispiel (1) und Dr. Muster (2, Konto muster) */
$praxis = static function (?callable $vorher = null, bool $zwei = false) use ($jetzt): PraxisherzModul {
    global $wp, $dir, $k;
    $dir = einrichten();
    mkdir("$dir/homepage", 0770); mkdir("$dir/personal");
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel']]]);
    Zeit::$jetzt = $jetzt;
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Besetzung::$ordner = "$dir/personal";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
    $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    if ($zwei) {
        Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1']);
        $m = Ressourcen::speichern(0, ['name' => 'Dr. Muster', 'art' => 'person', 'spuren' => '1', 'login' => 'muster'], ['muster']);
        check($m === 2, 'Nummer der zweiten Person');
        Ressourcen::bedarfSpeichern($k, 'akut', [1, 2], []);
    }
    if ($vorher) $vorher($k);
    Online::speichern($k, 'akut', ONLINE, 'Dr. Beispiel');
    Verschieben::regeln('akut', ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '15', 'warn' => '0', 'warn_text' => '']);
    bote(NEU); Online::schritt($k); bote(NEU);
    return $k;
};
/** Laut Modul Personal nicht da oder unterbesetzt */
$personal = static function (array $weg, array $knapp = []) use (&$dir): void { file_put_contents("$dir/personal/besetzung.json", json_encode(['format' => 1, 'von' => '2027-01-12', 'bis' => '2027-04-14', 'mindest' => true, 'knapp' => $knapp, 'weg' => (object)$weg])); };
$vergibt = static fn(string $tag, string $uhr, array $mehr = []): int => Termine::vergeben($GLOBALS['k'], $mehr + ['patient' => MAX, 'terminart' => 'akut', 'tag' => $tag, 'uhr' => $uhr, 'schon' => 1], 'Carla')['id'];
$bei = static fn(int $t): string => Ressourcen::jeTermin((string)Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$t])['tag'])[$t]['name'] ?? '';
$termin = static fn(string $b): int => (int)(Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$b])['termin'] ?? 0);
$zeile = static fn(int $t): array => (array)Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$t]);
/** Was beim Verlegen im Verlauf steht */
$verlauf = static fn(int $t): string => $GLOBALS['k']->entschluesseln((string)Speicher::zeile("SELECT inhalt FROM verlauf WHERE termin = ? AND was = 'verlegt' ORDER BY id DESC", [$t])['inhalt'], 'termin');
/** Der Link, den der Patient in der Hand hat */
$code = static function (int $id): string { global $k; Speicher::schreiben(static fn() => Termine::linkGeben($k, $id)); return Termine::absageCode($k, (string)Termine::eins($k, $id)['link']); };
/** Der Patient wählt über seinen Link eine andere Zeit. $schritt = der Kalender liest es gleich */
$tauscht = static function (string $code, int $von, string $uhr, string $tag, bool $schritt = true): string {
    global $wp, $k;
    $b = bin2hex(random_bytes(16));
    $z = array_values(array_filter($wp['angebot'], static fn(array $a): bool => $a['beginn'] === uhr($tag, $uhr)))[0] ?? null;
    check($z !== null, "$tag $uhr steht auf der Homepage: " . implode(' ', angebot($tag)));
    unset($wp['angebot'][$z['platz']]);
    $wp['buchungen'][$b] = $z['platz'];
    eingang($b, $z['platz'], ['art' => 'verschieben', 'buchung' => $b, 'platz' => $z['platz'], 'code' => $code, 'von' => $von]);
    melden(NEU);
    if ($schritt) Online::schritt($k);
    return $b;
};
/** Nächste volle zehn Minuten: neue Zeiten gehen hinaus */
$spaeter = static function (int $sekunden = 660): void { global $k; Zeit::$jetzt += $sekunden; bote(NEU); Online::schritt($k); bote(NEU); };

$teile = [];

// ==== Personen =============================================================================================================
$teile['Person: online gebucht, abgesagt, zurückgeholt'] = static function () use ($praxis, $bei, $termin, $zeile, $personal): void {
    global $k;
    // Dr. Beispiel fehlt: Die Zeiten auf der Homepage sind bei Dr. Muster
    $k = $praxis(static function (PraxisherzModul $k) use ($personal): void { Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1', 'login' => 'beispiel'], ['beispiel', 'muster']); $personal(['beispiel' => ['2027-01-12' => 'ganz']]); }, true);
    $b = bucht('10:15'); melden(NEU); Online::schritt($k); $id = $termin($b);
    check($bei($id) === 'Dr. Muster', 'online bei ' . $bei($id));
    $personal([]);
    Termine::absagen($k, $id, 'Carla'); Termine::zurueckholen($k, $id, 'Carla');
    check($bei($id) === 'Dr. Muster', 'zurückgeholt bei ' . $bei($id));
    $n = Termine::verlegen($k, $id, ['tag' => DO_TAG, 'uhr' => '10:00', 'bei' => '1'], 'Carla')['id'];
    check($bei($n) === 'Dr. Beispiel' && Termine::verlegenZurueck($k, $n, 'Carla') === $id && $bei($id) === 'Dr. Muster', 'Verlegen zurück: bei ' . $bei($id));
    check(Termine::allenAbsagen($k, '2027-01-12', [$id], 'Carla') === [$id], 'allen abgesagt');
    Termine::zurueckholen($k, $id, 'Carla', false, false); check($bei($id) === 'Dr. Muster', '„Allen absagen“ zurück: bei ' . $bei($id));
};
$teile['Person: beim Verschieben bleibt sie, wenn sie da frei ist'] = static function () use ($praxis, $bei, $termin, $code, $tauscht, $vergibt, $personal, $spaeter, $zeile, $verlauf): void {
    global $k;
    $k = $praxis(null, true);
    $id = $vergibt('2027-01-13', '08:00', ['bei' => '2']); $von = uhr('2027-01-13', '08:00');
    check($bei($id) === 'Dr. Muster', 'vergeben bei ihr');
    $n = $termin($tauscht($code($id), $von, '10:15', DO_TAG));
    check($bei($n) === 'Dr. Muster' && Termine::eins($k, $n)['uhr'] === '10:15' && (int)$zeile($n)['eingeschoben'] === 0, 'weiter bei ihr: ' . $bei($n));
    check(Speicher::zahl("SELECT COUNT(*) FROM zellen WHERE termin IS NULL AND zelle = ?", [intdiv(uhr(DO_TAG, '10:15'), 300)]) === 0, 'der andere Platz ist wieder frei');
    // Sie ist dann nicht da oder hat schon einen Patienten: Es gilt die Zeit bei dem anderen, der Verlauf nennt es
    foreach (['weg', 'belegt'] as $was) {
        $k = $praxis(null, true); $id = $vergibt('2027-01-13', '08:00', ['bei' => '2']);
        if ($was === 'weg') $personal(['muster' => [DO_TAG => 'ganz']]); else $vergibt(DO_TAG, '10:15', ['bei' => '2', 'patient' => ['nachname' => 'Beispiel']]);
        $n = $termin($tauscht($code($id), $von, '10:15', DO_TAG));
        check($bei($n) === 'Dr. Beispiel' && (int)$zeile($n)['eingeschoben'] === 0, "$was: " . $bei($n));
        Termine::absagen($k, $n, 'Carla'); Termine::zurueckholen($k, $n, 'Carla'); check($bei($n) === 'Dr. Beispiel', "$was, zurückgeholt: " . $bei($n));
        check(str_contains($v = $verlauf($n), 'bei Dr. Muster'), "$was: Verlauf $v");
    }
};

// ==== Die Zeit gilt hier nicht mehr, steht dort aber noch ====================================================================
$teile['Verschieben: Zeit inzwischen gesperrt, geschlossen oder gestrichen'] = static function () use ($praxis, $code, $tauscht, $vergibt, $personal, $zeile, $termin): void {
    global $k, $dir;
    $faelle = [
        'Tag gesperrt' => static function (): void { Tagessperre::setzen(DO_TAG, true, 'Carla'); },
        'Zeit gesperrt' => static function (): void { Zeitsperre::setzen(['tag' => DO_TAG, 'von' => '10:10', 'bis' => '10:30', 'wie' => 'einmal'], 'Carla'); },
        'nicht da' => static function () use ($personal): void { Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1', 'login' => 'beispiel'], ['beispiel']); $personal(['beispiel' => [DO_TAG => 'ganz']]); },
        'geschlossen' => static function (): void { global $dir, $k; verbinden($dir, [['art' => 'schliessung', 'von' => DO_TAG, 'bis' => DO_TAG, 'titel' => 'Fortbildung', 'zeiten' => [], 'stunden' => []]], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel']]]); $k = modul($dir); },
        'andere Zeiten' => static function (): void { global $k; Zeitplaene::speichern($k, 'akut', 'tag', ['ab' => DO_TAG, 'zeiten' => '8-9'], 'Carla'); },
    ];
    foreach ($faelle as $was => $vorher) {
        $k = $praxis(); $id = $vergibt('2027-01-13', '08:00'); $c = $code($id);
        $b = $tauscht($c, uhr('2027-01-13', '08:00'), '10:15', DO_TAG, false);
        $vorher(); Online::schritt($k);
        check(Termine::eins($k, $id)['stand'] === 'gebucht' && $termin($b) === $id, "$was: der bisherige Termin bleibt");
        check(array_column(Klaeren::offen(), 'grund') === ['verschieben_weg'], "$was: das Team sieht den Wunsch " . json_encode(Klaeren::offen()));
        check(in_array($b, soll()['quittung'], true) && !in_array($b, soll()['frei'], true), "$was: außen wie ein Tausch");
        check(Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin IS NULL AND zelle = ?', [intdiv(uhr(DO_TAG, '10:15'), 300)]) === 0, "$was: die Zeit ist zurück");
    }
    // Nur auf dem Rückweg (das Team hat eine andere Zeit gebraucht): Das geht wie eine Buchung noch durch
    $k = $praxis(); $id = $vergibt('2027-01-13', '08:00'); $c = $code($id);
    $b = $tauscht($c, uhr('2027-01-13', '08:00'), '10:15', DO_TAG, false); Speicher::tun("UPDATE online SET stand = 'wird_geholt' WHERE beginn = ?", [uhr(DO_TAG, '10:15')]);
    Online::schritt($k); check($termin($b) !== $id && Termine::eins($k, $termin($b))['uhr'] === '10:15' && Klaeren::offen() === [], 'wird gerade geholt');
};

// ==== Höchstzahl, Luft, unterbesetzt ========================================================================================
$teile['Höchstzahl: Verschieben verbraucht nichts'] = static function () use ($praxis, $code, $tauscht, $termin, $spaeter, $vergibt): void {
    global $k;
    foreach (['Zeitraum', 'Tag', 'Woche'] as $was) {
        $k = $praxis(static function (PraxisherzModul $k) use ($was): void {
            if ($was === 'Zeitraum') Speicher::tun('UPDATE fenster_arten SET hoechstens = 4'); else Obergrenze::speichern('akut', $was === 'Tag' ? ['max_tag' => '4'] : ['max_woche' => '4']);
            Speicher::tun('INSERT INTO tage(tag, online_aus) VALUES(?, 1), (?, 1), (?, 1)', ['2027-01-12', '2027-01-13', '2027-01-15']);
        });
        check(count(angebot(DO_TAG)) === 2, "$was: die Hälfte von vier: " . implode(' ', angebot(DO_TAG)));
        $b = bucht('10:05', [], DO_TAG); melden(NEU); Online::schritt($k); $id = $termin($b); $spaeter(); $spaeter();
        check(count(angebot(DO_TAG)) === 1, "$was: noch eine: " . implode(' ', angebot(DO_TAG)));
        $n = $termin($tauscht($code($id), uhr(DO_TAG, '10:05'), $u = angebot(DO_TAG)[0], DO_TAG)); $spaeter(); $spaeter(1000); $spaeter();
        check(Termine::eins($k, $n)['uhr'] === $u && count(angebot(DO_TAG)) === 1, "$was: verschoben, weiter ein Termin und eine Zeit: " . implode(' ', angebot(DO_TAG)));
        if ($was === 'Zeitraum') check(Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'gebucht'") === 2, 'zwei Zeilen, ein Termin');
        sagtAb($code($n)); Online::schritt($k); $spaeter(); $spaeter(1000); $spaeter();
        // Je Zeitraum zählt eine abgesagte Buchung weiter zum Anteil der Homepage, wie von Anfang an
        check(count(angebot(DO_TAG)) === ($was === 'Zeitraum' ? 1 : 2), "$was: abgesagt: " . implode(' ', angebot(DO_TAG)));
        // Das Team vergibt den Rest; mehr als vier werden es nie
        $frei = static function () use (&$k): array { return array_column(array_filter(Frei::tag('akut', DO_TAG, Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['frei']), 'uhr'); };
        $eins = 0; while ($f = $frei()) $eins = $vergibt(DO_TAG, $f[0]);
        check(Obergrenze::rest('akut', DO_TAG)['text'] !== '' || $was === 'Zeitraum', "$was: jetzt ist es voll");
        // Ein voller Tag: Verschieben innerhalb geht trotzdem, und danach ist er nicht voller
        $n = $termin($tauscht($code($eins), Termine::eins($k, $eins)['beginn'], angebot(DO_TAG)[0], DO_TAG)); $spaeter(); $spaeter(1000); $spaeter();
        $zahl = Speicher::zahl("SELECT (SELECT COUNT(*) FROM termine WHERE stand = 'gebucht') + (SELECT COUNT(*) FROM online WHERE stand IN ('angeboten', 'wird_geholt'))");
        check(Termine::eins($k, $n)['stand'] === 'gebucht' && $zahl <= 4, "$was: höchstens vier: $zahl");
    }
};
$teile['Luft, unterbesetzt, Zeit davor und danach: der Tausch nimmt nur, was draußen stand'] = static function () use ($praxis, $code, $tauscht, $termin, $spaeter, $vergibt, $personal, $zeile): void {
    global $k;
    $k = $praxis(static function (PraxisherzModul $k) use ($personal): void { Speicher::tun("UPDATE terminarten SET luft = 3, puffer_nach = 5, knapp_art = 'anteil', knapp_wert = 50"); $personal([], [DO_TAG]); });
    $da = angebot(DO_TAG); check($da !== [], 'unterbesetzt geht noch etwas hinaus');
    $grund = array_column(Frei::tag('akut', DO_TAG, Oeffnung::paket($k))['plaetze'], null, 'uhr');
    foreach ($da as $u) check(!$grund[$u]['luft'] && !$grund[$u]['knapp'], "$u ist weder Luft noch gestrichen");
    $id = $vergibt('2027-01-13', '08:00');
    $n = $termin($tauscht($code($id), uhr('2027-01-13', '08:00'), $da[0], DO_TAG));
    check(Termine::eins($k, $n)['uhr'] === $da[0] && Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$id]) === 0 && array_count_values(array_column(Speicher::zeilen('SELECT art FROM zellen WHERE termin = ?', [$n]), 'art')) == ['termin' => intdiv((int)$zeile($n)['ende'] - (int)$zeile($n)['beginn'], 300), 'puffer' => 1], 'samt Zeit danach');
    for ($i = 0; $i < 3; $i++) $spaeter();
    foreach (angebot(DO_TAG) as $u) check(!$grund[$u]['luft'] && !$grund[$u]['knapp'], "auch danach: $u");
};

// ==== Terminerinnerung ======================================================================================================
$teile['Erinnerung: nicht, solange der Termin zu klären ist'] = static function () use ($praxis, $vergibt, $personal, $zeile): void {
    global $k, $dir;
    $start = static function () use ($praxis, $personal, &$dir): void {
        global $k;
        $k = $praxis(static function () use ($personal): void { $personal([]); }, true);
        foreach (['patienten', 'meldungen'] as $o) mkdir("$dir/$o", 0770);
        PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
        Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
        Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0170 1234567'], 'patient');
        (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw_erinnerung = 'ja'"); Verzeichnis::zuruecksetzen();
        Erinnerung::speichern($k, ['an' => '1', 'tage' => '1', 'uhr' => '10', 'weg' => 'sms', 'arten' => ['akut']]);
    };
    $lage = static function (int $id): array { global $k; return Erinnerung::lage($k, (array)Termine::eins($k, $id)); };
    $faelle = [
        'Arzt nicht da' => [static fn() => $personal(['muster' => ['2027-01-15' => 'ganz']]), 'Dr. Muster ist nicht da'],
        'andere Zeiten an dem Tag' => [static function (): void { global $k; Zeitplaene::speichern($k, 'akut', 'tag', ['ab' => '2027-01-15', 'zeiten' => '10:30-11:30'], 'Carla'); }, 'Nicht mehr in den Terminzeiten'],
    ];
    foreach ($faelle as $was => [$tun, $grund]) {
        // vorher bekannt
        $start(); $id = $vergibt('2027-01-15', '10:00', ['bei' => '2']); $da = $vergibt('2027-01-15', '10:40', ['bei' => '1']);
        check($lage($id)['art'] === 'geplant', "$was: erst geplant " . json_encode($lage($id)));
        $tun(); Zeit::$jetzt = uhr(DO_TAG, '10:00');
        check($lage($id) === ['art' => 'keine', 'am' => 0, 'grund' => Erinnerung::KLAEREN, 'frage' => false] && array_column(Termine::klaeren($k), 'grund', 'id') === [$id => $grund], "$was: " . json_encode([$lage($id), Termine::klaeren($k)], JSON_UNESCAPED_UNICODE));
        check(Erinnerung::lauf($k) === 1 && Speicher::zahl('SELECT termin FROM erinnerungen') === $da, "$was: der andere Termin wird erinnert, dieser nicht");
        check(array_sum(Erinnerung::zahlen($k)['akut']['1']) === 1, "$was: er zählt in den Einstellungen nicht mit");
        // erst danach: Die Erinnerung liegt noch im Ausgang und kommt zurück
        $start(); $id = $vergibt('2027-01-15', '10:00', ['bei' => '2']); Zeit::$jetzt = uhr(DO_TAG, '10:00'); check(Erinnerung::lauf($k) === 1 && count(glob("$dir/ausgang/*.json")) === 1, "$was: liegt im Ausgang");
        $tun(); Zeit::$jetzt += 60; Erinnerung::lauf($k); check(glob("$dir/ausgang/*.json") === [], "$was: zurückgeholt");
    }
    // Bewusst trotzdem eingeschoben oder zur neuen Zeit verlegt: Dann gilt er wieder
    $start(); $personal(['muster' => ['2027-01-15' => 'ganz']]); $id = $vergibt('2027-01-15', '10:00', ['bei' => '2', 'einschieben' => 1]);
    check($lage($id)['art'] === 'geplant', 'bewusst eingeschoben: ' . json_encode($lage($id), JSON_UNESCAPED_UNICODE));
    PraxisherzPatienten::$ordner = '/nirgends'; PraxisherzPatienten::verzeichnis();
};

$nur = $argv[1] ?? '';
foreach ($teile as $name => $tun) if ($nur === '' || str_contains($name, $nur)) { if ($nur !== '') echo "$name\n"; $tun(); }
echo "Kalender: Zusammenspiel von Verschieben, Absage und Erinnerung mit Zeiten, Personen und Höchstzahl in Ordnung.\n";
