<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Zusammenspiel: Erinnerung, Verschieben und Absage über den Link gegen Personen, Höchstzahl, Luft, Sperren, Unterbesetzung, abgegebene Zeiten, andere Zeiten, Pflege und Umstellung.
// Aufruf mit einem Teil des Namens: nur diese Abschnitte. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
if (($argv[1] ?? '') === 'oeffnen') {            // Unterprozess: im selben Augenblick wie die anderen den alten Bestand öffnen und gleich etwas tun
    \PraxisherzKalender\Speicher::$data = "$argv[2]/daten"; $k = modul($argv[2]); class_exists('PraxisherzKalender\\UmstellungZeiten'); class_exists('PraxisherzKalender\\UmstellungErinnerung');
    while (microtime(true) < (float)$argv[3]) usleep(100);
    echo \PraxisherzKalender\Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-22', 'uhr' => sprintf('10:%02d', 5 * (int)$argv[4]), 'patient' => ['nachname' => 'Beispiel'], 'schon' => 1], 'x')['id'];
    exit(0);
}
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Ausfall, Abgeben, Belegt, Besetzung, Erinnerung, Frei, Klaeren, Obergrenze, Oeffnung, Online, Pflege, Ressourcen, Speicher, T2medSperre, Tagessperre, Terminarten, Termine, Verschieben, Zaehler, Zeit, Zeitplaene, Zeitsperre};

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
/** Die ganze Praxis fällt an diesem Tag aus; genau das, was die Vorschau zeigt. @return array{0:int, 1:list<int>} Nummer des Ausfalls, abgesagte Termine */
$faelltAus = static function (PraxisherzModul $k, string $tag): array {
    $v = Ausfall::vorschau($k, ['wann' => 'eigen', 'von_tag' => $tag, 'bis_tag' => $tag, 'wer' => '0']);
    check($v['fehler'] === '' && $v['schon'] === null, 'Vorschau: ' . $v['fehler']);
    $ids = array_column($v['termine'], 'id');
    return [Ausfall::eintragen($k, bin2hex(random_bytes(16)), 0, $v['von'], $v['bis'], true, 'link', '', $ids, $ids, 'x')['id'], $ids];
};

$teile = [];

// ==== Personen =============================================================================================================
$teile['Person: online gebucht, abgesagt, zurückgeholt'] = static function () use ($praxis, $bei, $termin, $zeile, $personal, $faelltAus): void {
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
    [$aus, $ids] = $faelltAus($k, '2027-01-12'); check($ids === [$id] && Termine::eins($k, $id)['stand'] === 'abgesagt', 'Arzt fällt aus: allen abgesagt');
    Ausfall::rueckgaengig($k, $aus, 'Carla'); check($bei($id) === 'Dr. Muster', '„Arzt fällt aus“ zurückgenommen: bei ' . $bei($id));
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

$teile['Zurückholen: Die Zeit steht inzwischen auf der Homepage'] = static function () use ($praxis, $termin, $spaeter, $vergibt): void {
    global $k;
    $k = $praxis(); $b = bucht('10:15', [], DO_TAG); melden(NEU); Online::schritt($k); $id = $termin($b);
    Termine::absagen($k, $id, 'Carla'); Online::schritt($k); $spaeter(); $spaeter();
    check(in_array('10:15', angebot(DO_TAG), true), 'wieder im Angebot');
    check(($m = scheitert(fn() => Termine::zurueckholen($k, $id, 'Carla'), Belegt::class, 'online')) === 'Die Zeit Do 14.01., 10:15 Uhr ist inzwischen online angeboten.', $m);
    Online::holen($k, 'akut', uhr(DO_TAG, '10:15'), 'Carla'); bote(NEU); Online::schritt($k);
    Termine::zurueckholen($k, $id, 'Carla'); check(Termine::eins($k, $id)['stand'] === 'gebucht' && !Termine::eins($k, $id)['eingeschoben'], 'erst holen, dann zurückholen');
    // Umgekehrt: Der Patient tauscht, inzwischen vergibt das Team die alte Zeit; der Weg zurück geht nicht über einen anderen Patienten
    $id = $vergibt('2027-01-13', '08:00'); $n = Termine::verlegen($k, $id, ['tag' => DO_TAG, 'uhr' => '10:00'], 'Carla')['id']; $vergibt('2027-01-13', '08:00', ['patient' => ['nachname' => 'Beispiel']]);
    check(($m = scheitert(fn() => Termine::verlegenZurueck($k, $n, 'Carla'), Belegt::class, 'vergeben')) === 'Die Zeit Mi 13.01., 08:00 Uhr ist inzwischen vergeben.' && Termine::eins($k, $n)['stand'] === 'gebucht', $m);
};
$teile['Verlegen zurück: ein abgelehnter Wunsch hängt danach am alten Termin'] = static function () use ($praxis, $termin, $vergibt, $code, $tauscht): void {
    global $k;
    $k = $praxis(); $id = $vergibt('2027-01-13', '08:00'); $c = $code($id);
    $n = Termine::verlegen($k, $id, ['tag' => DO_TAG, 'uhr' => '10:00'], 'Carla')['id'];
    $b = $tauscht($c, uhr('2027-01-13', '08:00'), '10:15', DO_TAG); check($termin($b) === $n && array_column(Klaeren::offen(), 'grund') === ['verschieben_alt'], 'abgelehnt');
    Termine::verlegenZurueck($k, $n, 'Carla'); check($termin($b) === $id && Klaeren::offen()[0]['termin'] === $id, 'gehört zum Termin, der wieder gilt');
};
// ==== Aufräumen, Umstellung =================================================================================================
$teile['Pflege: von verschobenen, erinnerten und abgesagten Terminen bleibt nichts übrig'] = static function () use ($praxis, $vergibt, $code, $tauscht, $termin, $spaeter): void {
    global $k;
    $k = $praxis(static function (PraxisherzModul $k): void { Zaehler::einschalten(); }, true);
    $id = $vergibt('2027-01-13', '08:00', ['bei' => '2']); $n = $termin($tauscht($code($id), uhr('2027-01-13', '08:00'), '10:15', DO_TAG));
    $b = bucht('10:25', [], DO_TAG); melden(NEU); Online::schritt($k); Termine::absagen($k, $weg = $termin($b), 'Carla'); $spaeter();
    $neu = $termin($tauscht($code($weg), uhr(DO_TAG, '10:25'), '10:35', '2027-01-15')); check($neu !== 0 && Termine::eins($k, $neu)['tag'] === '2027-01-15', 'neue Zeit nach der Absage');
    foreach ([$n, $neu] as $t) Speicher::tun("INSERT INTO erinnerungen(termin, stufe, weg, stand, zeit) VALUES(?, 1, 'sms', 'gesendet', ?)", [$t, Zeit::jetzt()]);
    Zeitplaene::speichern($k, 'akut', 'tag', ['ab' => DO_TAG, 'zeiten' => '10-12'], 'Carla'); Besetzung::setzen(DO_TAG, 'knapp', 'Carla');
    // Der frühere Termin ist schon gelöscht, der spätere noch nicht
    Speicher::tun("INSERT OR REPLACE INTO einstellungen(name, wert) VALUES('loeschen_tage', '14')");
    Zeit::$jetzt = uhr('2027-01-28', '09:00'); Pflege::lauf($k);
    check(Termine::eins($k, $id) === null && Termine::eins($k, $n) !== null && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'der Nachfolger bleibt');
    Zeit::$jetzt = uhr('2027-01-29', '09:00'); Pflege::lauf($k); check(Termine::eins($k, $n) === null && Termine::eins($k, $neu) !== null, 'einen Tag später auch er');
    Zeit::$jetzt = uhr('2027-03-02', '09:00'); Pflege::lauf($k);
    $bleibt = ['terminarten', 'anliegen', 'anliegen_woerter', 'ressourcen', 'bedarf', 'fenster', 'fenster_arten', 'einstellungen', 'zeitplaene', 't2med_gesperrt', 'sqlite_sequence', 'online_eingang', 'praxisurlaube', 'zaehler', 'personen', 'muster', 'wochen'];                    // wochen: nur Summen
    foreach (array_diff(array_column(Speicher::zeilen("SELECT name FROM sqlite_master WHERE type = 'table'"), 'name'), $bleibt) as $t) check(Speicher::zahl("SELECT COUNT(*) FROM $t") === 0, "$t ist leer: " . json_encode(Speicher::zeilen("SELECT * FROM $t LIMIT 2")));
    check(Speicher::zahl('SELECT COUNT(*) FROM online_eingang WHERE termin IS NOT NULL') === 0 && !Speicher::zahl('SELECT COUNT(*) FROM personen WHERE id NOT IN (SELECT person FROM zaehler)') && Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE regel = 'tag'") === 0, 'auch keine Verweise und keine vergangenen Tage');
};

$teile['Umstellung: gleichzeitig geöffnet, danach geht das Verschieben mit dem Link von früher'] = static function () use ($jetzt, $tauscht, $spaeter): void {
    global $k, $dir, $wp;
    for ($v = 1; $v < Speicher::VERSION; $v++) {
        $dir = einrichten(); mkdir("$dir/homepage", 0770); mkdir("$dir/personal"); Zeit::$jetzt = $jetzt;
        verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel']]]);
        $db = new PDO("sqlite:$dir/daten/kalender.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $db->exec((string)file_get_contents(__DIR__ . "/bestand/fassung-$v.sql")); $vorher = (int)$db->query('SELECT COUNT(*) FROM termine')->fetchColumn(); $db = null;
        $start = sprintf('%.3f', microtime(true) + 0.5); $p = [];
        for ($i = 0; $i < 8; $i++) $p[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'oeffnen', $dir, $start, (string)$i], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
        foreach ($p as [$h, $r]) { $aus = (string)stream_get_contents($r[1]); $f = (string)stream_get_contents($r[2]); proc_close($h); check($f === '' && ctype_digit($aus), "Fassung $v: $aus $f"); }
        Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Besetzung::$ordner = "$dir/personal"; $k = modul($dir);
        check(Speicher::zahl('PRAGMA user_version') === Speicher::VERSION && Speicher::zahl('SELECT COUNT(*) FROM termine') === $vorher + 8 && Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE terminart = 'akut'") === 1 && Speicher::zeilen('PRAGMA foreign_key_check') === [], "Fassung $v: einmal umgestellt, acht Termine dazu");
        if ($v < 4) continue;                                                                        // Links gibt es seit Fassung 4
        $wp = ['folge' => (int)Speicher::wert('online_folge', '0'), 'angebot' => [], 'buchungen' => [], 'zeit' => Zeit::jetzt()];
        melden(NEU); Online::schritt($k);
        Online::speichern($k, 'akut', ONLINE, 'Dr. Beispiel'); Verschieben::regeln('akut', ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '15', 'warn' => '0', 'warn_text' => '']); $spaeter(); $spaeter();
        $t = (array)Speicher::zeile("SELECT * FROM termine WHERE link_hash IS NOT NULL AND stand = 'gebucht' AND tag >= ? ORDER BY beginn DESC", [DO_TAG]);
        $tauscht(Termine::absageCode($k, (string)$t['link_kennung']), (int)$t['beginn'], angebot('2027-01-13')[0], '2027-01-13');
        $n = (array)Speicher::zeile('SELECT * FROM termine WHERE ersetzt = ?', [$t['id']]);
        check(($n['tag'] ?? '') === '2027-01-13' && $n['stand'] === 'gebucht' && (int)$n['geaendert'] === 1 && Termine::eins($k, (int)$n['id'])['name'] === Termine::eins($k, (int)$t['id'])['name'], "Fassung $v: mit dem Link von früher verschoben");
    }
};

// ==== Alles durcheinander ===================================================================================================
/** Nach jedem Schritt muss der Bestand in sich stimmen. */
$stimmt = static function (string $nach): void {
    global $k;
    $je = [];
    foreach (Speicher::zeilen('SELECT z.termin, z.ressource, z.zelle, z.art, r.art AS was FROM zellen z JOIN ressourcen r ON r.id = z.ressource WHERE z.termin IS NOT NULL') as $z) { if ($z['was'] !== 'geraet') $je[(int)$z['termin']]['wer'][(int)$z['ressource']] = 1; $je[(int)$z['termin']]['n'][$z['ressource']][] = (int)$z['zelle']; }
    $leute = count(Ressourcen::bedarf('akut')['personen']);
    foreach (Speicher::zeilen('SELECT * FROM termine') as $t) {
        $id = (int)$t['id'];
        if (in_array($t['stand'], ['abgesagt', 'verlegt'], true)) { check(!isset($je[$id]) && !Speicher::zahl('SELECT COUNT(*) FROM kontingent WHERE termin = ?', [$id]), "$nach: $id ist {$t['stand']} und belegt noch etwas"); continue; }
        if (!(int)$t['eingeschoben']) check(count($je[$id]['wer'] ?? []) === 1 && count(array_unique(array_map('count', $je[$id]['n']))) === 1 && count(reset($je[$id]['n'])) >= ((int)$t['ende'] - (int)$t['beginn']) / 300, "$nach: Termin $id belegt genau eine Person ganz: " . json_encode($je[$id] ?? null));
        $bei = json_decode($k->entschluesseln((string)$t['daten'], 'termin'), true)['bei'] ?? 0;
        if ($leute > 1 && isset($je[$id]['wer'])) check(isset($je[$id]['wer'][$bei]), "$nach: Termin $id merkt sich $bei, ist aber bei " . json_encode(array_keys($je[$id]['wer'])));
        check(!$t['ersetzt'] || !Speicher::zahl("SELECT COUNT(*) FROM termine WHERE id = ? AND stand NOT IN ('verlegt')", [$t['ersetzt']]), "$nach: der Vorgänger von $id gilt noch");
    }
    // Kästchen ohne Termin gehören zu einer Zeit, die noch auf der Homepage steht
    $dort = []; foreach (Speicher::zeilen("SELECT zellen FROM online WHERE stand IN ('angeboten', 'wird_geholt', 'gesperrt')") as $z) foreach ((array)json_decode((string)$z['zellen'], true) as [$r, $sp, $nr]) $dort["$r.$sp.$nr"] = 1;
    foreach (Speicher::zeilen('SELECT ressource, spur, zelle FROM zellen WHERE termin IS NULL') as $z) { check(isset($dort["{$z['ressource']}.{$z['spur']}.{$z['zelle']}"]), "$nach: Kästchen gehört niemandem"); unset($dort["{$z['ressource']}.{$z['spur']}.{$z['zelle']}"]); }
    check($dort === [], "$nach: eine angebotene Zeit hat ihre Kästchen verloren");
    check(!Speicher::zahl("SELECT COUNT(*) FROM online_eingang e WHERE art = 'buchung' AND ergebnis = 'ok' AND termin NOT IN (SELECT id FROM termine)") && Speicher::zeilen('PRAGMA foreign_key_check') === [], "$nach: Verweise");
    foreach (Speicher::zeilen('SELECT link_hash, COUNT(*) AS n FROM termine WHERE link_hash IS NOT NULL GROUP BY link_hash') as $z) check((int)$z['n'] === 1, "$nach: Link doppelt");
};
$teile['Durcheinander: Bestand stimmt nach jedem Schritt'] = static function () use ($praxis, $stimmt, $personal, $code, $tauscht, $vergibt, $spaeter, $faelltAus, &$argv): void {
    global $k, $wp;
    foreach (range((int)($argv[2] ?? 1), (int)($argv[2] ?? 1) + (int)($argv[3] ?? 2) - 1) as $lauf) {
        mt_srand($lauf);
        $k = $praxis(static function (PraxisherzModul $k) use ($lauf): void {
            if ($lauf % 2) Obergrenze::speichern('akut', ['max_tag' => '9']);
            if ($lauf % 3 === 0) Speicher::tun('UPDATE fenster_arten SET hoechstens = 7');
            if ($lauf % 4 === 1) Ressourcen::bedarfSpeichern($k, 'akut', [1, 2], [Ressourcen::speichern(0, ['name' => 'EKG', 'art' => 'geraet', 'spuren' => '1'])]);
            if ($lauf % 3 === 1) { $c = Terminarten::speichern($k, '', ['name' => 'Check-up', 'dauer' => 30]); Terminarten::zeitenSpeichern($k, $c, ['di' => '11-12', 'do' => '11-12']); Ressourcen::bedarfSpeichern($k, $c, [2], []); Abgeben::speichern($c, ['reserve_tage' => '2', 'an' => ['akut']]); T2medSperre::bestaetigen('', 'Dr. Beispiel', Oeffnung::paket($k)); }
            Speicher::tun("UPDATE terminarten SET luft = CAST(? AS INTEGER), puffer_nach = CAST(? AS INTEGER), knapp_art = 'anteil', knapp_wert = 50", [$lauf % 5 === 0 ? 3 : 0, $lauf % 2 ? 5 : 0]);
        }, true);
        $z = static fn(int $a, int $b): int => mt_rand($a, $b);
        $eins = static fn(array $l): mixed => $l[mt_rand(0, count($l) - 1)];
        $tage = ['2027-01-12', '2027-01-13', DO_TAG, '2027-01-15'];
        $rueck = [];
        for ($i = 0; $i < 120; $i++) {
            Zeit::$jetzt += 45; $paket = Oeffnung::paket($k); $was = $z(0, 14); $tag = $eins($tage);
            $offen = array_map('intval', array_column(Speicher::zeilen("SELECT id FROM termine WHERE stand = 'gebucht' AND beginn > CAST(? AS INTEGER)", [Zeit::jetzt()]), 'id'));
            $weg = array_map('intval', array_column(Speicher::zeilen("SELECT id FROM termine WHERE stand = 'abgesagt'"), 'id'));
            $frei = array_values(array_filter(Frei::tag('akut', $tag, $paket)['plaetze'], static fn(array $p): bool => $p['frei']));
            $wo = array_values($wp['angebot']); $nach = "Lauf $lauf, Schritt $i, Fall $was";
            try {
                if ($was < 3 && $frei) $vergibt($tag, $eins($frei)['uhr'], ['patient' => ['nachname' => "Beispiel$i"], 'bei' => (string)$z(0, 2)]);
                elseif ($was === 3 && $wo) { $p = $eins($wo); bucht(Zeit::uhrVon($p['beginn']), ['nachname' => "Muster$i", 'handy' => '+4917' . $z(10000000, 99999999)], Zeit::tagVon($p['beginn'])); melden(NEU); Online::schritt($k); }
                elseif ($was < 7 && $wo && ($offen || $weg)) { $id = $eins([...$offen, ...$offen, ...$weg, ...($offen ? [] : $weg)]); $p = $eins($wo); $c = Termine::absageCode($k, (string)Speicher::zeile('SELECT CASE WHEN link_kennung = \'\' THEN kennung ELSE link_kennung END AS x FROM termine WHERE id = ?', [$id])['x']); if (in_array($id, $offen, true)) $code($id); $tauscht($c, (int)Termine::eins($k, $id)['beginn'], Zeit::uhrVon($p['beginn']), Zeit::tagVon($p['beginn'])); }
                elseif ($was === 7 && $offen && $frei) { $n = Termine::verlegen($k, $eins($offen), ['tag' => $tag, 'uhr' => $eins($frei)['uhr'], 'bei' => (string)$z(0, 2), 'mehr' => 1], 'x')['id']; $rueck[] = $n; }
                elseif ($was === 8 && $rueck) Termine::verlegenZurueck($k, array_pop($rueck), 'x');
                elseif ($was === 9 && $offen) Termine::absagen($k, $eins($offen), 'x');
                elseif ($was === 10 && $weg) Termine::zurueckholen($k, $eins($weg), 'x', (bool)$z(0, 1));
                elseif ($was === 11 && $offen) { sagtAb($code($eins($offen))); Online::schritt($k); }
                elseif ($was === 12) $personal($z(0, 1) ? ['muster' => [$tag => $eins(['ganz', 'vm'])]] : [], $z(0, 1) ? [$tag] : []);
                elseif ($was === 13 && $z(0, 2) === 0) Zeitsperre::setzen(['tag' => $tag, 'von' => '10:' . $z(0, 4) . '0', 'bis' => '10:55', 'wie' => 'einmal', 'fuer' => (string)$z(0, 2)], 'x', $paket);
                elseif ($was === 13 && $z(0, 1) === 0) { if ($z(0, 1)) Zeitplaene::speichern($k, 'akut', 'tag', ['ab' => $tag, 'zeiten' => $eins(['9-11', '10:30-11:30', '10-10:30'])], 'x'); else Zeitplaene::tagWieImmer($k, $tag); T2medSperre::bestaetigen('', 'Dr. Beispiel', Oeffnung::paket($k)); }
                elseif ($was === 13) Tagessperre::setzen($tag, (bool)$z(0, 1) && !Tagessperre::gilt($tag), 'x');
                elseif ($was === 14 && $offen && $z(0, 3) === 0) { [$aus] = $faelltAus($k, $tag); $stimmt("$nach, allen abgesagt"); Ausfall::rueckgaengig($k, $aus, 'x'); }
            } catch (Belegt | InvalidArgumentException) { }
            $stimmt($nach);
            if ($i % 4 === 0) { $spaeter($z(0, 1) ? 660 : 60); $stimmt("$nach, danach"); }
        }
        $n = Speicher::zeilen("SELECT id FROM verlauf WHERE was = 'verlegt' AND wer = 'Patient'");
        check(count($n) > 0, "Lauf $lauf: es ist auch etwas geschehen: " . count($n));
    }
};

$nur = $argv[1] ?? '';
foreach ($teile as $name => $tun) if ($nur === '' || str_contains($name, $nur)) { if ($nur !== '') echo "$name\n"; $tun(); }
echo "Kalender: Zusammenspiel von Verschieben, Absage und Erinnerung mit Zeiten, Personen und Höchstzahl in Ordnung.\n";
