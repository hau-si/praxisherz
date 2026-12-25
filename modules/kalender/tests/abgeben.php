<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Freie Zeiten abgeben: Stichtag in Praxistagen, Mitternacht, andere Dauer, zwei Terminarten zugleich (20 Prozesse), keine Kette, gemeinsame Person, Pausen und „unterbesetzt“ des Gebers, online.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027.
if (($argv[1] ?? '') === 'lauf') {
    require __DIR__ . '/hilfe.php';
    [, , $dir, $nr, $start, $arten] = $argv;
    \PraxisherzKalender\Speicher::$data = "$dir/daten"; \PraxisherzKalender\Zeit::$jetzt = uhr('2027-01-18', '08:00'); $k = modul($dir); \PraxisherzKalender\Speicher::pdo();
    foreach (['Termine', 'Terminarten', 'Frei', 'Abgeben', 'Ressourcen', 'Oeffnung', 'Angaben', 'Kontakt', 'Belegt'] as $c) class_exists('PraxisherzKalender\\' . $c);
    while (microtime(true) < (float)$start) usleep(100);
    try { echo \PraxisherzKalender\Termine::vergeben($k, ['patient' => ['nachname' => "Beispiel$nr"], 'terminart' => explode(',', $arten)[(int)$nr % 2], 'tag' => '2027-01-21', 'uhr' => '15:00'], 'x')['id']; }
    catch (\PraxisherzKalender\Belegt $e) { if ($e->mehr) echo 'falsch'; }
    exit(0);
}
require __DIR__ . '/seitenhilfe.php';
use PraxisherzKalender\{Abgeben, Absagelink, Belegt, Besetzung, Frei, Oeffnung, Online, Ressourcen, Speicher, T2medSperre, Terminarten, Termine, Wunsch, Zeit, Zeitplan};

$texte = ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]];
$urlaub = ['id' => 'u1', 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2027-02-08', 'bis' => '2027-02-19'];
verbinden($dir, [$urlaub], [['datum' => '2027-02-04', 'name' => 'Erfundener Feiertag']], $texte); $k = modul($dir); Speicher::$data = "$dir/daten"; Besetzung::$ordner = "$dir/personal";
$paket = Oeffnung::paket($k);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$check = Terminarten::speichern($k, '', ['name' => 'Check-up', 'dauer' => 30]); Terminarten::zeitenSpeichern($k, $check, ['do' => '15-16']);
$jetzt = static function (string $tag, string $uhr = '08:00'): void { Zeit::$jetzt = uhr($tag, $uhr); };
$frei = static fn(string $art, string $t): array => array_values(array_column(array_filter(Frei::tag($art, $t, $paket)['plaetze'], static fn(array $p): bool => $p['frei']), 'uhr'));
$nm = static fn(string $t, string $art = 'akut'): array => array_values(array_filter($frei($art, $t), static fn(string $u): bool => $u >= '15:00'));
$vergeben = static fn(string $art, string $tag, string $uhr, array $mehr = []): int => Termine::vergeben($k, $mehr + ['patient' => ['nachname' => 'Beispiel'], 'terminart' => $art, 'tag' => $tag, 'uhr' => $uhr, 'schon' => 1], 'Carla')['id'];
$klar = static fn(string $h): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('/<\/?(li|p|div|small|span|summary|button|a|label|option|h[2-4])\b[^>]*>/', ' ', substr($h, (int)strpos($h, '<main')))), ENT_QUOTES)));
$zwoelf = array_map(static fn(int $i): string => Zeit::uhr(900 + 5 * $i), range(0, 11));

// ==== Stichtag ============================================================================================================
check($nm('2027-01-21') === [] && Abgeben::wert(Terminarten::eine($check)) === 'nein', 'von Haus aus: nein');
Abgeben::speichern($check, ['reserve_tage' => '3', 'an' => ['akut']]);
check(Abgeben::wert(Terminarten::eine($check)) === 'ab 3 Praxistagen vorher an Akuttermin', 'Wert');
$ab = static fn(string $t): ?string => Abgeben::offenAb(Terminarten::eine($check), $t, $paket);
check($ab('2027-01-21') === '2027-01-18' && $ab('2027-01-25') === '2027-01-20', 'über das Wochenende');
check($ab('2027-02-05') === '2027-02-01', 'der Feiertag zählt nicht: ' . $ab('2027-02-05'));
check($ab('2027-02-23') === '2027-02-03', 'über den Urlaub: ' . $ab('2027-02-23'));
$jetzt('2027-01-17', '23:59'); check($nm('2027-01-21') === [] && $nm('2027-01-21', $check) === ['15:00', '15:30'], 'eine Minute vor Mitternacht');
$jetzt('2027-01-18', '00:00'); check($nm('2027-01-21') === $zwoelf && $nm('2027-01-21', $check) === ['15:00', '15:30'], 'Mitternacht: gehört beiden');
$p = array_values(array_filter(Frei::tag('akut', '2027-01-21', $paket)['plaetze'], static fn(array $p): bool => $p['uhr'] === '15:00'))[0];
check($p['geliehen'] === 'Check-up' && $p['fenster'] < 0 && $nm('2027-01-28') === [], 'nur dieser Tag');
check(array_column(Wunsch::suchen('akut', $paket, 'do nachmittags')['tage'], 'tag') === ['Do 21.01.'], 'die Suche findet sie');
// „Leer: An diesem Tag gibt es keine Akuttermine“ heißt auch: keine von anderen
\PraxisherzKalender\Zeitplaene::tagSetzen($k, '2027-01-21', ['akut' => ''], 'x'); check($frei('akut', '2027-01-21') === [] && $nm('2027-01-21', $check) === ['15:00', '15:30'], 'leerer Tag bleibt leer');
\PraxisherzKalender\Zeitplaene::tagWieImmer($k, '2027-01-21');
Abgeben::speichern($check, ['reserve_tage' => '0', 'an' => ['akut']]);
check($nm('2027-01-21') === [], 'am selben Tag: noch nicht'); $jetzt('2027-01-21'); check($nm('2027-01-21') === $zwoelf, 'am selben Tag');
Abgeben::speichern($check, ['reserve_tage' => '3', 'an' => ['akut']]);
foreach ([['reserve_tage' => '4', 'an' => ['akut']], ['reserve_tage' => 'x', 'an' => ['akut']], ['reserve_tage' => '3'], ['reserve_tage' => '3', 'an' => ['weg']], ['reserve_tage' => '3', 'an' => [$check]], ['reserve_tage' => ['3'], 'an' => ['akut']]] as $in) scheitert(fn() => Abgeben::speichern($check, $in), InvalidArgumentException::class, json_encode($in));
check(Abgeben::wert(Terminarten::eine($check)) === 'ab 3 Praxistagen vorher an Akuttermin', 'nichts halb gespeichert');

// ==== Beide zugleich ======================================================================================================
$jetzt('2027-01-18');
$lauf = static function (string $arten) use ($dir): array {
    Speicher::zuruecksetzen();
    $start = sprintf('%.3f', microtime(true) + 0.8); $p = $ids = [];
    for ($i = 0; $i < 20; $i++) $p[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'lauf', $dir, (string)$i, $start, $arten], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
    foreach ($p as [$h, $r]) { $aus = (string)stream_get_contents($r[1]); $f = (string)stream_get_contents($r[2]); proc_close($h); check($f === '' && $aus !== 'falsch', "Prozess: $aus $f"); if ($aus !== '') $ids[] = (int)$aus; }
    return $ids;
};
$ids = $lauf("akut,$check"); check(count($ids) === 1, 'wer zuerst kommt: ' . count($ids));
Termine::absagen($k, $ids[0], 'Carla');
// Andere Dauer: Ein Akuttermin nimmt dem Check-up genau seine Zeit
$a = $vergeben('akut', '2027-01-21', '15:10');
check(Speicher::zahl('SELECT reserve FROM termine WHERE id = ?', [$a]) === 1 && !Termine::eins($k, $a)['eingeschoben'] && $nm('2027-01-21', $check) === ['15:30'], 'nimmt nur 15:00');
$c = $vergeben($check, '2027-01-21', '15:30'); check($nm('2027-01-21') === ['15:00', '15:05', '15:15', '15:20', '15:25'] && Speicher::zahl('SELECT reserve FROM termine WHERE id = ?', [$c]) === 0, implode(' ', $nm('2027-01-21')));
$h = $klar(anfrage('/?tag=2027-01-12')['html']); check(!str_contains($h, 'von Check-up'), 'am 12. noch nichts');
// Danach ausgeschaltet: Der Termin bleibt und steht nicht unter „Nicht mehr in den Terminzeiten“
Abgeben::speichern($check, ['reserve_tage' => '']); check(Abgeben::an($check) === [] && $nm('2027-01-21') === [] && Termine::klaeren($k) === [], 'ausgeschaltet');
Termine::absagen($k, $a, 'Carla'); Termine::zurueckholen($k, $a, 'Carla'); check(Speicher::zahl('SELECT reserve FROM termine WHERE id = ?', [$a]) === 1 && Termine::klaeren($k) === [], 'zurückgeholt');
Termine::absagen($k, $a, 'Carla'); Termine::absagen($k, $c, 'Carla');
Abgeben::speichern($check, ['reserve_tage' => '3', 'an' => ['akut']]);
// Eigene Zeiten gehen vor, nichts doppelt
Terminarten::zeitenSpeichern($k, 'akut', ['do' => '10-11, 15:30-16:30'] + WOCHE);
$u = array_column(Frei::tag('akut', '2027-01-21', $paket)['plaetze'], 'uhr'); check(count($u) === count(array_unique($u)) && in_array('15:25', $u, true) && in_array('16:25', $u, true), 'Überschneidung nur einmal');
check($vergeben('akut', '2027-01-21', '15:30') > 0 && Speicher::zahl('SELECT reserve FROM termine ORDER BY id DESC LIMIT 1') === 0, 'eigene Zeit ist nicht geliehen');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE); Speicher::tun("UPDATE termine SET stand = 'abgesagt'"); Speicher::tun('DELETE FROM zellen');

// ==== Keine Kette, keine gemeinsame Person ================================================================================
$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10]); Terminarten::zeitenSpeichern($k, $blut, ['do' => '8-9']);
Abgeben::speichern('akut', ['reserve_tage' => '3', 'an' => [$blut]]);
check(in_array('10:00', $frei($blut, '2027-01-21'), true) && $nm('2027-01-21', $blut) === [], 'Geliehenes geht nicht weiter');
$mfa = Ressourcen::speichern(0, ['name' => 'MFA', 'art' => 'person', 'spuren' => '1']); Ressourcen::bedarfSpeichern($k, $blut, [$mfa], []);
check(!in_array('10:00', $frei($blut, '2027-01-21'), true) && Abgeben::moeglich('akut', $blut) === 'braucht MFA, hier ist Praxis eingeteilt', Abgeben::moeglich('akut', $blut));
scheitert(fn() => Abgeben::speichern($check, ['reserve_tage' => '3', 'an' => [$blut]]), InvalidArgumentException::class, 'keine gemeinsame Person');
Abgeben::speichern('akut', []);
// Der Geber arbeitet mit zwei Personen: vergeben wird nur bei der gemeinsamen
Ressourcen::bedarfSpeichern($k, $check, [1, $mfa], []);
$x = $vergeben('akut', '2027-01-21', '15:00'); check(Ressourcen::jeTermin('2027-01-21')[$x]['name'] === 'Praxis' && in_array('15:00', $nm('2027-01-21', $check), true), 'bei der gemeinsamen Person');
Termine::absagen($k, $x, 'Carla'); Ressourcen::bedarfSpeichern($k, $check, [1], []);

// ==== Pausen und unterbesetzt des Gebers ==================================================================================
Terminarten::zeitenSpeichern($k, $check, ['do' => '15-17']);
$alle = count($nm('2027-01-21')); check($alle === 24, "zwei Stunden: $alle");
Speicher::tun('UPDATE terminarten SET luft = 2 WHERE kennung = ?', [$check]);
$gruende = static fn(): array => array_count_values(array_column(array_filter(Frei::tag('akut', '2027-01-21', $paket)['plaetze'], static fn(array $p): bool => $p['uhr'] >= '15:00' && !$p['frei']), 'grund'));
check($gruende() === [Frei::LUFT => 6] && !in_array('16:00', $nm('2027-01-21'), true) && in_array('16:30', $nm('2027-01-21'), true), 'Luft bleibt Luft: ' . json_encode($gruende(), JSON_UNESCAPED_UNICODE));
Speicher::tun('UPDATE terminarten SET luft = 0 WHERE kennung = ?', [$check]);
Terminarten::zeitenSpeichern($k, $check, []); check($nm('2027-01-21') === [] && $nm('2027-01-21', $check) === [], 'ohne Zeiten nichts abzugeben');
Terminarten::zeitenSpeichern($k, $check, ['do' => '15-16']);
Terminarten::speichern($k, $check, ['aktiv' => 0]); check($nm('2027-01-21') === [], 'ausgeschaltete Terminart gibt nichts ab'); Terminarten::speichern($k, $check, ['aktiv' => 1]);
check($nm('2027-01-21') === $zwoelf, 'wieder da');
// Eine Terminart nur aus abgegebenen Zeiten
Terminarten::zeitenSpeichern($k, 'akut', []); check(Zeitplan::hatZeiten('akut') && !Zeitplan::hatEigene('akut') && $nm('2027-01-21') === $zwoelf && Frei::naechste('akut', $paket, 5)[0]['tag'] === '2027-01-21', 'nur Geliehenes');
$h = anfrage('/einstellungen?art=akut')['html']; check(str_contains($h, 'Tragen Sie ein, wann es Akuttermine gibt.') && str_contains($h, 'id="abgeben"'), 'das Wochenformular bleibt');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);

// ==== Seiten (heute = Di 12.01., 10:02) ===================================================================================
Terminarten::zeitenSpeichern($k, $check, ['do' => '15-16', 'fr' => '15-16']); $jetzt('2027-01-12', '10:02');
$h = anfrage("/einstellungen?art=$check&mehr=abgeben")['html'];
check(preg_match('/<details class="kal-mehr" id="abgeben" open>/', $h) === 1 && preg_match('/value="' . $blut . '"[^>]* disabled/', $h) === 1, 'unpassende grau');
$t = $klar($h);
check(str_contains($t, 'Freie Zeiten abgeben ab 3 Praxistagen vorher an Akuttermin') && str_contains($t, 'nein am selben Tag 1 Praxistag vorher 2 Praxistage vorher 3 Praxistage vorher 5 Praxistage vorher 10 Praxistage vorher') && str_contains($t, 'Blutabnahme braucht MFA, hier ist Praxis eingeteilt.')
    && str_contains($t, 'Do 21. Januar: 2 Zeiten bleiben bis So 17. Januar nur für Termine „Check-up“. Ab Mo 18. Januar darf sie auch Akuttermin nutzen.'), substr($t, (int)strpos($t, 'Freie Zeiten abgeben'), 900));
$probe = static fn(array $in): string => trim(strip_tags(str_replace('</p><p>', ' ', ((array)json_decode(anfrage('/zeiten-probe', $in + ['aktion' => 'art-abgeben', 'art' => $check], 'einstellen', ['HTTP_X_PRAXISHERZ_CSRF' => CSRF])['html'], true))['texte']['abgeben'] ?? 'nichts')));
check($probe(['reserve_tage' => '']) === 'Diese Zeiten bleiben immer nur für Termine „Check-up“.' && $probe(['reserve_tage' => '3']) === 'Bitte wählen, welche Terminarten die freien Zeiten nutzen dürfen.' && $probe(['reserve_tage' => '0', 'an' => ['akut']]) === 'Do 14. Januar: 2 Zeiten bleiben bis Mi 13. Januar nur für Termine „Check-up“. Ab Do 14. Januar darf sie auch Akuttermin nutzen.', $probe(['reserve_tage' => '0', 'an' => ['akut']]));
$a = $tun(['aktion' => 'art-abgeben', 'art' => $check, 'mehr' => 'abgeben', 'reserve_tage' => '1', 'an' => ['akut']]); check($text($a) === 'Gespeichert. Vergebene Termine bleiben.' && str_ends_with($a['ort'], '#abgeben'), $a['ort']);
check($text($tun(['aktion' => 'art-abgeben', 'art' => $check, 'reserve_tage' => ''], 'kalender')) !== 'Gespeichert. Vergebene Termine bleiben.' && Abgeben::an($check) === ['akut'], 'nur mit dem Recht „einstellen“');
Abgeben::speichern($check, ['reserve_tage' => '3', 'an' => ['akut']]);
$h = $klar(anfrage('/?tag=2027-01-14')['html']); check(str_contains($h, '15:05 frei von Check-up') && str_contains($h, '15:00 frei'), substr($h, 0, 3000));
$h = $klar(anfrage('/woche?tag=2027-01-14')['html']); check(str_contains($h, 'Akuttermin von Check-up'), $h);
check(!str_contains($klar(anfrage('/woche?tag=2027-01-21')['html']), 'von Check-up'), 'vor dem Stichtag kein leerer Block');
check(str_contains($klar(anfrage('/druck?tag=2027-01-14')['html']), '15:05'), 'Druck');

// ==== Online ==============================================================================================================
mkdir("$dir/homepage", 0770); Online::$austausch = "$dir/homepage"; Absagelink::setzen(true);
Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '14', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
$runden = static function (int $n = 3) use ($k): void { for ($i = 0; $i < $n; $i++) { Zeit::$jetzt += 601; bote(); Online::schritt($k); } bote(); };
Online::schritt($k); $runden();
$on = static fn(string $t): array => array_values(array_filter(angebot($t), static fn(string $u): bool => $u >= '15:00'));
check(count($on('2027-01-14')) === 0 && count(angebot('2027-01-14')) === 6, 'Geliehenes geht erst hinaus, wenn die Zeiten der Check-ups in T2med gesperrt sind');
check(str_contains($probe(['reserve_tage' => '3', 'an' => ['akut']]), 'Akuttermine sind online buchbar, dann gehen auch diese Zeiten hinaus.'), $probe(['reserve_tage' => '3', 'an' => ['akut']]));
$offen = T2medSperre::offen($paket); check(str_contains($offen[0]['satz'], 'Check-up'), 'Bitte in T2med sperren: ' . json_encode($offen, JSON_UNESCAPED_UNICODE));
T2medSperre::bestaetigen('', 'Dr. Beispiel', $paket);
Online::schritt($k); $runden(4);
check($on('2027-01-14') === ['15:05', '15:15', '15:25', '15:35', '15:45', '15:55'] && $on('2027-01-21') === [], 'nur, was schon offen ist: ' . implode(' ', $on('2027-01-14')));
$nr = static fn(): array => array_column(Speicher::zeilen("SELECT nr FROM online WHERE stand = 'angeboten' AND tag > '2027-01-12' ORDER BY nr"), 'nr'); $vorher = $nr(); $runden(3); check($nr() === $vorher, 'bleibt ruhig stehen');
bucht('15:05', [], '2027-01-14'); Online::schritt($k); $runden(2);
check(Speicher::zahl("SELECT reserve FROM termine WHERE quelle = 'homepage' ORDER BY id DESC LIMIT 1") === 1, 'online auf geliehener Zeit');
check(array_column(Frei::tag($check, '2027-01-14', $paket)['plaetze'], 'grund') === ['belegt', 'online angeboten'], 'was draußen steht, bekommt der Check-up nicht zugleich');
Abgeben::speichern($check, []); Online::schritt($k); $runden(4); check($on('2027-01-14') === [] && Termine::klaeren($k) === [], 'zurückgenommen: ' . implode(' ', $on('2027-01-14')));
check(!preg_match('/Check-up|reserve|geliehen/i', (string)json_encode(array_diff_key(soll(), ['texte' => 1]), JSON_UNESCAPED_UNICODE)), 'nach außen steht nie, woher eine Zeit kommt');
echo "Kalender: Freie Zeiten abgeben in Ordnung.\n";
