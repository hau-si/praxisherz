<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Verschieben über den Link der SMS und „neue Zeit wählen“ nach einer Absage der Praxis: Aufbau des Links, Regeln für die Homepage, Tausch, jede Ablehnung, Rückgabe der Zeiten,
// Wortlaut und Länge der SMS, nach außen immer gleich. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Absage, Absagelink, Aenderlink, Aktionen, Klaeren, Nachricht, Online, Speicher, Terminarten, Termine, Verschieben, Zeit};

const NEU = ['plugin' => '0.18.0'];
const ONLINE = ['online' => '1', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'];
$jetzt = Zeit::$jetzt;
$sms = static fn(): array => array_map(static fn(string $f): string => (string)json_decode((string)file_get_contents($f), true)['text'], glob($GLOBALS['dir'] . '/ausgang/*.json') ?: []);
$leeren = static function (): void { array_map('unlink', glob($GLOBALS['dir'] . '/ausgang/*') ?: []); };
/** Frische Praxis mit eingeschalteter Online-Buchung */
$praxis = static function (array $mehr = []) use ($jetzt): PraxisherzModul {
    global $wp, $dir;
    $dir = einrichten();
    mkdir("$dir/homepage", 0770);
    verbinden($dir, [], [], ['texte' => $mehr + ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel']]]);
    Zeit::$jetzt = $jetzt;
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
    $k = modul($dir);
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    check((int)Terminarten::eine('akut')['verschieben'] === 0, 'Vorgabe: aus');
    Online::speichern($k, 'akut', ONLINE, 'Dr. Beispiel');
    Verschieben::regeln('akut', ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '15', 'warn' => '0', 'warn_text' => '']);
    bote(NEU); Online::schritt($k); bote(NEU);
    return $k;
};
/** Der Patient wählt über seinen Link eine andere Zeit. */
$tauscht = static function (string $code, int $von, string $uhr, string $tag = '2027-01-12') use (&$k): string {
    global $wp;
    $b = bin2hex(random_bytes(16));
    $z = array_values(array_filter($wp['angebot'], static fn(array $a): bool => $a['beginn'] === uhr($tag, $uhr)))[0] ?? null;
    check($z !== null, "$tag $uhr steht auf der Homepage");
    unset($wp['angebot'][$z['platz']]);
    $wp['buchungen'][$b] = $z['platz'];
    eingang($b, $z['platz'], ['art' => 'verschieben', 'buchung' => $b, 'platz' => $z['platz'], 'code' => $code, 'von' => $von]);
    melden(NEU);
    Online::schritt($k);
    return $b;
};
$codeVon = static function (int $id) use (&$k): string { return Termine::absageCode($k, (string)Termine::eins($k, $id)['link']); };
/** Vormerken und danach den nächsten Takt abwarten */
$takt = static function () use (&$k): void { $j = Zeit::$jetzt; Zeit::$jetzt += 240; Online::schritt($k); Zeit::$jetzt = $j; };
$termin = static fn(string $b): int => (int)Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$b])['termin'];

// ---- Aufbau des Links: Kalender und Plugin prüfen gegen dieselbe Datei ----
$muster = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/homepage/tests/termin-link-beispiel.json'), true);
$k = $praxis();
foreach ($muster['links'] as $l) check(str_ends_with($l['link'], '#AbCdEfGhIjKlMnOpQrSt-_' . Aenderlink::zusatz($l['beginn'], $l['nr'], $l['neu'])), 'Link wie vereinbart: ' . $l['link'] . ' ' . Aenderlink::zusatz($l['beginn'], $l['nr'], $l['neu']));
check(Aenderlink::zusatz(1799056801, 3) === '' && Aenderlink::zusatz(1799056800, 0) === '' && Aenderlink::zusatz(1799056800, 64) === '', 'was nicht hineinpasst, bleibt weg');
// Ein Link für mehrere Termine: Teile mit Punkt dazwischen, Nummer 0 = nur absagen
$zeichen = new ReflectionMethod(Aenderlink::class, 'zeichen');
check(str_ends_with($muster['alle']['link'], '#' . implode('.', array_map(static fn(array $x): string => $x['code'] . $zeichen->invoke(null, $x['beginn'], $x['nr']), $muster['alle']['teile']))), 'gemeinsamer Link wie vereinbart');
check(count($muster['alle']['teile']) <= Aenderlink::ALLE_MAX && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/homepage/wordpress/praxisherz-hinweise/anfrage.js'), 'LINK_ALLE = ' . Aenderlink::ALLE_MAX . ';'), 'gleiche Obergrenze auf beiden Seiten');

// ---- Regeln für die Homepage: nur Nummern und Einstellungen ----
$texte = soll()['texte'];
check($texte['nr'] === 1 && $texte['neu'] === 7 && $texte['vermerk'] === false, json_encode($texte));
check(array_keys($texte['regeln']['1']) === array_keys($muster['texte']['regeln']['3']) && $texte['regeln']['1'] === ['v' => true, 'bis' => 15, 'warn' => 0, 'text' => '', 'vor' => '', 'a' => false], json_encode($texte['regeln']));
check(!str_contains(json_encode($texte['regeln']), 'Akut'), 'kein Name einer Terminart');
$folge = soll()['folge'];
Aktionen::tun($k, ['aktion' => 'art-speichern', 'art' => 'akut', 'mehr' => 'name', 'vorbereitung' => 'Bitte nüchtern kommen.'], 'carla', 'Carla Muster'); Online::schritt($k);
check(soll()['texte']['regeln']['1']['vor'] === '' && soll()['folge'] === $folge, 'Vorbereitung ohne Haken geht nicht hinaus');
Aktionen::tun($k, ['aktion' => 'art-speichern', 'art' => 'akut', 'mehr' => 'name', 'vorbereitung' => 'Bitte  nüchtern kommen.', 'vorbereitung_link' => '1'], 'carla', 'Carla Muster'); Online::schritt($k);
check(soll()['texte']['regeln']['1']['vor'] === 'Bitte nüchtern kommen.' && soll()['folge'] > $folge, 'mit Haken schon');
scheitert(fn() => Terminarten::speichern($k, 'akut', ['vorbereitung' => 'Zum Akuttermin nüchtern.', 'vorbereitung_link' => '1']), InvalidArgumentException::class, 'Name der Terminart verrät etwas');
scheitert(fn() => Terminarten::speichern($k, 'akut', ['vorbereitung' => str_repeat('x', 161)]), InvalidArgumentException::class, 'zu lang');
Verschieben::regeln('akut', ['warn' => '24', 'warn_text' => '']);
check((int)Terminarten::eine('akut')['verschieben'] === 1 && (int)Terminarten::eine('akut')['warn_minuten'] === 1440, 'ohne „wahl“ bleibt das Verschieben, wie es war');
Verschieben::regeln('akut', ['wahl' => '1', 'verschieben' => '1', 'aendern_bis' => '15', 'warn' => '0', 'warn_text' => '']);
foreach ([['aendern_bis' => '10081'], ['aendern_bis' => '-1'], ['aendern_bis' => ''], ['warn' => '337'], ['warn_text' => str_repeat('x', 301)]] as $falsch) scheitert(fn() => Verschieben::regeln('akut', $falsch + ['wahl' => '1', 'aendern_bis' => '15', 'warn' => '0']), InvalidArgumentException::class, json_encode($falsch));

// ---- Der Tausch: neue Zeit gilt, alles geht mit, der alte Platz ist für das Team sofort frei ----
$k = $praxis();
$b0 = bucht('10:25'); melden(NEU); Online::schritt($k);
$alt = $termin($b0); $code = $codeVon($alt);
$takt();
$erste = $sms();
check(count($erste) === 1 && preg_match('~^(Guten Tag, )?Ihr Termin ist am Dienstag, 12\. Januar um 10:25 Uhr\. Ändern oder absagen: https://www\.example\.org/\?pt#([A-Za-z0-9_-]{26}) Ihre Praxis Dr\. Beispiel$~u', $erste[0], $m) === 1 && $m[2] === $code . Aenderlink::zusatz(uhr('2027-01-12', '10:25'), 1), 'Bestätigung: ' . json_encode($erste, JSON_UNESCAPED_UNICODE));
check(mb_strlen($erste[0]) <= 160, 'eine SMS');
$leeren(); bote(NEU);
$b1 = $tauscht($code, uhr('2027-01-12', '10:25'), '10:15');
$neu = $termin($b1); $t = Termine::eins($k, $neu);
check($t['stand'] === 'gebucht' && $t['uhr'] === '10:15' && Termine::eins($k, $alt)['stand'] === 'verlegt', 'getauscht');
$z = Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$neu]);
check((int)$z['geaendert'] === 1 && (int)$z['ersetzt'] === $alt && $z['quelle'] === 'homepage' && $t['patient']['nachname'] === 'Mustermann' && $t['handy'] === '+491701234567', 'Person, Nummer und Zähler gehen mit');
check(array_column(Speicher::zeilen('SELECT anliegen FROM termin_anliegen WHERE termin = ? ORDER BY anliegen', [$neu]), 'anliegen') == [1, 3], 'Anlässe gehen mit');
check(Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$alt]) === 0 && Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$neu]) > 0 && (int)$z['eingeschoben'] === 0, 'alter Platz frei, neuer belegt');
check(in_array($b1, soll()['quittung'], true) && !in_array($b0, soll()['frei'], true), 'quittiert; die alte Zeit gibt die Homepage noch nicht frei');
check(Speicher::zeile('SELECT stand FROM online WHERE beginn = ? ORDER BY nr DESC', [uhr('2027-01-12', '10:15')])['stand'] === 'gebucht', 'die Zeit gilt dort als gebucht');
$v = Speicher::zeile("SELECT wer FROM verlauf WHERE termin = ? AND was = 'verlegt'", [$neu]);
check($v && $v['wer'] === 'Patient', 'im Verlauf steht der Patient');
$takt();
check(count($sms()) === 1 && str_starts_with($sms()[0], 'Ihr Termin ist jetzt am Dienstag, 12. Januar um 10:15 Uhr.') && str_contains($sms()[0], $code . Aenderlink::zusatz(uhr('2027-01-12', '10:15'), 1)) && mb_strlen($sms()[0]) <= 160, 'SMS: ' . json_encode($sms(), JSON_UNESCAPED_UNICODE));
$leeren();
// dieselbe Datei noch einmal: nichts doppelt
eingang($b1, (string)$wp['buchungen'][$b1], ['art' => 'verschieben', 'buchung' => $b1, 'platz' => $wp['buchungen'][$b1], 'code' => $code, 'von' => uhr('2027-01-12', '10:25')]); Online::schritt($k);
check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht'") === 1 && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE art = 'verlegt'") === 1, 'genau einmal');
// zur nächsten Viertelstunde gibt die Homepage alles Getauschte gesammelt frei
Zeit::$jetzt = uhr('2027-01-12', '09:14'); Online::schritt($k); check(!in_array($b0, soll()['frei'], true), 'vor der Viertelstunde nicht');
Zeit::$jetzt = uhr('2027-01-12', '09:15'); Online::schritt($k); check(in_array($b0, soll()['frei'], true) && !in_array($b1, soll()['frei'], true), 'danach die alte Zeit');
Zeit::$jetzt = $jetzt;

// ---- Ablehnungen: Der Termin bleibt, das Team sieht den Wunsch, der Patient bekommt noch einmal die geltende Zeit ----
$ablehnung = static function (string $was, string $grund, callable $vorher, ?int $von = null) use (&$k, $praxis, $termin, $codeVon, $tauscht, $sms, $leeren, $takt): array {
    $k = $praxis();
    $b0 = bucht('10:25'); melden(NEU); Online::schritt($k); $id = $termin($b0); $code = $codeVon($id); $takt(); $leeren(); bote(NEU);
    $id = $vorher($id) ?? $id;
    $gilt = Termine::eins($k, $id);
    $b = $tauscht($code, $von ?? $gilt['beginn'], '10:15');
    $o = array_values(array_filter(Klaeren::offen(), static fn(array $z): bool => $z['grund'] === $grund));
    check(count($o) === 1 && (int)$o[0]['termin'] === $id, "$was: steht unter „Bitte klären“ " . json_encode(Klaeren::offen()));
    check(Termine::eins($k, $id)['stand'] === 'gebucht' && Termine::eins($k, $id)['beginn'] === $gilt['beginn'], "$was: der Termin bleibt");
    check(Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin IS NULL AND zelle = ?', [intdiv(uhr('2027-01-12', '10:15'), 300)]) === 0, "$was: die gewünschte Zeit gehört wieder dem Team");
    check(in_array($b, soll()['quittung'], true) && !in_array($b, soll()['frei'], true), "$was: außen wie ein Tausch");
    $takt();
    $s = $sms();
    check(count($s) === 1 && str_contains($s[0], 'Ihr Termin ist am ' . Zeit::satz($gilt['tag'], $gilt['uhr'])), "$was: SMS mit der geltenden Zeit " . json_encode($s, JSON_UNESCAPED_UNICODE));
    Zeit::$jetzt = max(Zeit::$jetzt, uhr('2027-01-12', '09:16')); Online::schritt($k);
    check(in_array($b, soll()['frei'], true), "$was: danach gibt die Homepage die Zeit frei");
    return $o[0];
};
$o = $ablehnung('dreimal', 'verschieben_oft', static function (int $id): ?int { Speicher::tun('UPDATE termine SET geaendert = 3 WHERE id = ?', [$id]); return null; });
check(Klaeren::text($o) === 'wollte online auf Di 12.01., 10:15 verschieben. Schon dreimal verschoben. Der Termin gilt weiter wie bisher.', Klaeren::text($o));
$ablehnung('Praxis hat inzwischen verlegt', 'verschieben_alt', static function (int $id) use (&$k): int { return Termine::verlegen($k, $id, ['tag' => '2027-01-14', 'uhr' => '10:00', 'schon' => 1, 'trotz' => 'einschieben', 'einschieben' => 1], 'x')['id']; }, uhr('2027-01-12', '10:25'));
$ablehnung('zu kurz vorher', 'verschieben_spaet', static function (int $id): ?int { Speicher::tun('UPDATE terminarten SET aendern_bis = 120'); return null; });
$ablehnung('Haken aus', 'verschieben_spaet', static function (int $id): ?int { Speicher::tun('UPDATE terminarten SET verschieben = 0'); return null; });
// Verlegt das Team danach, ist der Wunsch erledigt; zurückgenommen steht er wieder da
$ablehnung('danach verlegt', 'verschieben_oft', static function (int $id): ?int { Speicher::tun('UPDATE termine SET geaendert = 3 WHERE id = ?', [$id]); return null; });
$id = (int)Klaeren::offen()[0]['termin'];
$n = Termine::verlegen($k, $id, ['tag' => '2027-01-14', 'uhr' => '10:00', 'schon' => 1], 'x')['id'];
check(Klaeren::offen() === [], 'mit dem Verlegen erledigt');
Termine::verlegenZurueck($k, $n, 'x');
check(count(Klaeren::offen()) === 1, 'zurückgenommen: wieder offen');

// ---- Unbekannter Code, selbst abgesagt, vorbei: nichts, keine SMS, außen wie immer ----
$k = $praxis();
$b0 = bucht('10:25'); melden(NEU); Online::schritt($k); $id = $termin($b0); $code = $codeVon($id); $takt(); $leeren(); bote(NEU);
$b = $tauscht(str_repeat('A', 22), uhr('2027-01-12', '10:25'), '10:15'); $takt();
check($sms() === [] && in_array($b, soll()['quittung'], true) && Klaeren::offen() === [] && Termine::eins($k, $id)['stand'] === 'gebucht', 'unbekannter Code');
sagtAb($code); Online::schritt($k); $takt(); $leeren();
$b = $tauscht($code, uhr('2027-01-12', '10:25'), '10:05'); $takt();
check($sms() === [] && in_array($b, soll()['quittung'], true) && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht'") === 0, 'wer selbst abgesagt hat, bekommt über den Link keinen neuen');

// ---- Die PRAXIS hat abgesagt: SMS mit Link zu den freien Zeiten, der Patient wählt neu ----
foreach (['einzeln', 'Ausfall'] as $weg) {
    $k = $praxis();
    $b0 = bucht('10:25'); melden(NEU); Online::schritt($k); $id = $termin($b0); $code = $codeVon($id); $takt(); $leeren(); bote(NEU);
    Speicher::tun('UPDATE termine SET sicher = 1 WHERE id = ?', [$id]);
    Termine::angabenAendern($k, $id, ['anliegen' => [1, 3], 'handy' => '0170 1234567'], 'x');         // vom Team geprüft: Jetzt darf eine SMS dorthin
    if ($weg === 'einzeln') Aktionen::tun($k, ['aktion' => 'absagen', 'id' => $id, 'von' => 'praxis'], 'carla', 'Carla Muster');
    else {
        Aktionen::tun($k, ['aktion' => 'ausfall-eintragen', 'marke' => str_repeat('a', 32), 'von' => (string)Zeit::jetzt(), 'bis' => (string)uhr('2027-01-13', '00:00'), 'wer' => '0', 'weiter' => 'link', 'gezeigt' => (string)$id, 'ids' => [(string)$id]], 'carla', 'Carla Muster');
        Zeit::$jetzt += 181; Absage::lauf($k);
    }
    $s = $sms();
    check(count($s) === 1 && $s[0] === 'Ihr Termin am Dienstag, 12. Januar um 10:25 Uhr entfällt leider. Neue Zeit wählen: https://www.example.org/?pt#' . $code . Aenderlink::zusatz(uhr('2027-01-12', '10:25'), 1, true) . ' Ihre Praxis Dr. Beispiel' || (count($s) === 1 && mb_strlen($s[0]) <= 160 && str_contains($s[0], $code . Aenderlink::zusatz(uhr('2027-01-12', '10:25'), 1, true) . ' Ihre')), "$weg: " . json_encode($s, JSON_UNESCAPED_UNICODE));
    check(mb_strlen($s[0]) <= 160 && !str_contains($s[0], 'rufen'), "$weg: eine SMS, " . mb_strlen($s[0]));
    $leeren();
    Zeit::$jetzt = $jetzt + 1200; Online::schritt($k); bote(NEU);
    $b = $tauscht($code, uhr('2027-01-12', '10:25'), '10:05', '2027-01-14');
    $neu = $termin($b); $t = Termine::eins($k, $neu); $z = Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$neu]);
    check($t['stand'] === 'gebucht' && $t['tag'] === '2027-01-14' && $t['uhr'] === '10:05' && $t['patient']['nachname'] === 'Mustermann' && (int)$z['geaendert'] === 0, "$weg: neuer Termin");
    check(Termine::eins($k, $id)['stand'] === 'verlegt' && (int)$z['ersetzt'] === $id && $t['link'] !== '', "$weg: steht nicht mehr bei den Abgesagten");
    $takt();
    check(count($sms()) === 1 && str_contains($sms()[0], 'Ihr Termin ist am Donnerstag, 14. Januar um 10:05 Uhr.'), "$weg: Bestätigung " . json_encode($sms(), JSON_UNESCAPED_UNICODE));
    $leeren();
    // Ein zweites Mal mit demselben Link: Der neue Termin gilt, das Team sieht den Wunsch
    $b = $tauscht($code, uhr('2027-01-12', '10:25'), '10:15', '2027-01-14');
    check(array_column(Klaeren::offen(), 'grund') === ['verschieben_alt'] && Termine::eins($k, $neu)['uhr'] === '10:05', "$weg: kein zweiter Termin");
}
// Frist: bis sieben Tage nach dem abgesagten Termin
foreach ([[6, true], [8, false]] as [$tage, $geht]) {
    $k = $praxis();
    $b0 = bucht('10:25'); melden(NEU); Online::schritt($k); $id = $termin($b0); $code = $codeVon($id);
    Termine::absagen($k, $id, 'x');
    Zeit::$jetzt = $jetzt + $tage * 86400;
    for ($i = 0; $i < 4; $i++) { bote(NEU); Online::schritt($k); bote(NEU); Zeit::$jetzt += 660; }
    $b = $tauscht($code, uhr('2027-01-12', '10:25'), array_values(angebot($tag = date('Y-m-d', Zeit::$jetzt + 86400)))[0], $tag);
    check((bool)Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht'") === $geht, "$tage Tage danach");
}
// Ohne neues Plugin, ohne Online-Buchung oder mit überlanger Adresse bleibt es beim Anruf
$k = $praxis();
$b0 = bucht('10:25'); melden(NEU); Online::schritt($k); $t = Termine::eins($k, $termin($b0));
check(str_contains(Nachricht::text($k, $t, 'absage', true), 'Neue Zeit'), 'mit allem: Link');
bote(['plugin' => '0.17.0']); check(str_ends_with(Nachricht::text($k, $t, 'absage', true), 'entfällt leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel') && !Aenderlink::lang() && strlen(Aenderlink::code($k, $t)) === 22, 'älteres Plugin'); bote(NEU);
Speicher::tun('UPDATE terminarten SET online = 0'); check(str_contains(Nachricht::text($k, $t, 'absage', true), 'rufen Sie uns an'), 'keine freien Zeiten dort'); Speicher::tun('UPDATE terminarten SET online = 1');
Online::anhalten($k, 'x'); check(str_contains(Nachricht::text($k, $t, 'absage', true), 'rufen Sie uns an'), 'angehalten'); Online::weiter($k, false);

// ---- Länge: jede SMS höchstens 160 Zeichen, am ganzen Jahr derselbe Wortlaut; hinter dem Link kein Satzzeichen ----
bote(NEU);
foreach ([[], ['nennen' => ['name', 'termin']]] as $mehr) foreach (['Praxis Dr. Beispiel', 'Gemeinschaftspraxis Dr. Beispiel und Kollegen'] as $name) {
    verbinden($dir, [], [], ['texte' => $mehr + ['rueck' => 10, 'praxis' => ['name' => $name]]]);
    $k2 = modul($dir);
    foreach (['neu', 'verlegt', 'absage'] as $art) foreach ([true, false] as $eigen) {
        $formen = [];
        for ($monat = 1; $monat <= 12; $monat++) foreach (['8:05', '10:30'] as $uhr) {
            $tag = sprintf('2027-%02d-%02d', $monat, 2 * $monat);
            $s = Nachricht::text($k2, ['tag' => $tag, 'uhr' => $uhr] + $t, $art, $eigen);
            check(mb_strlen($s) <= 160 || $mehr || $name !== 'Praxis Dr. Beispiel', "$art: " . mb_strlen($s) . " $s");
            if ($art === 'absage' && !str_contains($s, 'rufen')) check(mb_strlen($s) <= 160, 'Absage immer eine SMS: ' . $s);
            check(!preg_match('~\?pt#\S*[.,;:]~u', $s) && !str_contains($s, '.,'), $s);
            $formen[str_replace([Zeit::satz($tag, $uhr), Zeit::tagMonat($tag) . ' um ' . $uhr . ' Uhr'], '#', $s)] = 1;
        }
        check(count($formen) === 1, "$art: Wortlaut hängt nicht am Datum: " . json_encode(array_keys($formen), JSON_UNESCAPED_UNICODE));
    }
}
// Vorschau = verschickter Text, auch dort, wo nur der Name der Terminart bekannt ist
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel']]]);
check(Nachricht::text($k, ['hinweis' => $t['hinweis'], 'art_name' => $t['art_name'], 'patient' => $t['patient'], 'tag' => $t['tag'], 'uhr' => $t['uhr']], 'neu', true) === Nachricht::text($k, $t, 'neu', true), 'Vorschau ohne Kennung der Terminart');
echo "Verschieben über den Link, neue Zeit nach Absage der Praxis: ok\n";
