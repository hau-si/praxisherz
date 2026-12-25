<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul homepage: Öffnungszeiten-Karte (Sprechzeiten aus der Basis, Bereitschaftsdienst, Feiertage, Urlaub mit Vertretung) und Plugin-Seite dazu.
// Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
use PraxisherzHomepage\{Ansicht, Mitteilungen, Oeffnung, Praxen, Speicher, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($text === '' || str_contains($e->getMessage(), $text), "$msg: " . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/hp-oe-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
Speicher::$data = $dir;
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
$_SERVER['PRAXISHERZ_PFAD'] = '/homepage';
Mitteilungen::$heute = '2026-12-20';

// Ohne Basis-Paket und ohne Dienste: keine Karte
Zeiten::$paket = null;
check(Oeffnung::woche(null) === null && Oeffnung::fuerHomepage(null) === null, 'ohne Daten keine Karte');

// Vertretungspraxen kommen nur aus der Basis (Paket „zeiten“, Feld praxen)
[$a, $b, $c] = ['aaaaaaaaaaaaaaaa', 'bbbbbbbbbbbbbbbb', '0123456789012345'];   // auch reine Ziffern bleiben Text
$PRAXEN = [['id' => $a, 'name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Musterstraße 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 56789', 'zusatz' => ''],
    ['id' => $b, 'name' => 'Hausarztpraxis Max <Mustermann>', 'strasse' => '', 'ort' => '', 'telefon' => '01234 98765', 'zusatz' => ''],
    ['id' => $c, 'name' => 'Bereitschaftspraxis am Klinikum', 'strasse' => '', 'ort' => '12345 Musterstadt', 'telefon' => '116117', 'zusatz' => '']];
// ---- Bereitschaftsdienst aus der Basis (Paket „zeiten“, Feld dienste; gepflegt in Praxis → Öffnungszeiten) ----
$DIENSTE = [['wann' => 'mi', 'datum' => '', 'von' => '13:00', 'bis' => '19:00', 'praxis' => $a], ['wann' => 'fr', 'datum' => '', 'von' => '18:00', 'bis' => '08:00', 'praxis' => $b],
    ['wann' => 'feiertag', 'datum' => '', 'von' => '08:00', 'bis' => '20:00', 'praxis' => $c], ['wann' => 'datum', 'datum' => '2026-12-24', 'von' => '12:00', 'bis' => '18:00', 'praxis' => $c],
    ['wann' => 'xx', 'von' => '08:00', 'bis' => '09:00', 'praxis' => $a], ['wann' => 'datum', 'datum' => 'morgen', 'von' => '08:00', 'bis' => '09:00', 'praxis' => $a],
    ['wann' => 'mo', 'von' => '8 Uhr', 'bis' => '09:00', 'praxis' => $a], 'kaputt'];
Zeiten::$paket = ['format' => 1, 'stand' => str_repeat('a', 32), 'ereignisse' => [], 'praxen' => $PRAXEN, 'dienste' => $DIENSTE, 'notdienst' => 'Ärztlicher Bereitschaftsdienst: 116 117'];
check(count(Oeffnung::dienste(null)) === 4 && Oeffnung::dienste(null)[3]['praxis'] === $c, 'Dienste aus der Basis, Unsinn verworfen, Kennung aus Ziffern bleibt Text');
check(Oeffnung::wannText('mi') === 'jeden Mittwoch' && Oeffnung::wannText('feiertag') === 'an Feiertagen' && Oeffnung::wannText('datum', '2026-12-24') === 'Do, 24.12.2026', 'Texte');
check(Oeffnung::notdienst(null) === 'Ärztlicher Bereitschaftsdienst: 116 117', 'Hinweis aus der Basis');
Zeiten::$paket['notdienst'] = '';
check(Oeffnung::notdienst(null) === '', 'leerer Hinweis');
Zeiten::$paket['notdienst'] = 'Ärztlicher Bereitschaftsdienst: 116 117';

// Nur Dienste, keine Basis: Karte mit leerer Woche
$d = Oeffnung::fuerHomepage(null);
check($d !== null && $d['woche']['mo'] === [] && count($d['dienste']['woche']) === 2, 'Karte nur mit Diensten');

// ---- Mit Öffnungszeiten aus der Basis ----
Zeiten::$paket = ['format' => 1, 'stand' => str_repeat('b', 32), 'praxen' => $PRAXEN, 'dienste' => $DIENSTE, 'notdienst' => 'Ärztlicher Bereitschaftsdienst: 116 117', 'woche' => ['sprech' => ['mo' => ['08:00-12:00', '14:00-18:00'], 'di' => ['08:00-12:00', '14:00-18:00'],
    'mi' => ['08:00-12:00'], 'do' => ['08:00-12:00', '14:00-18:00'], 'fr' => ['08:00-13:00'], 'sa' => [], 'so' => [], 'xx' => ['01:00-02:00']], 'telefon' => []],
    'ereignisse' => [
        ['id' => 'u1', 'art' => 'urlaub', 'titel' => 'Urlaub', 'von' => '2026-12-28', 'bis' => '2026-12-30', 'zeiten' => [],
         'vertretung' => [['von' => '2026-12-28', 'bis' => '2026-12-29', 'praxen' => [['name' => 'Praxis Dr. med. Anna Muster', 'telefon' => '01234 55555']]]]],
        ['id' => 'f-weihnacht-2026', 'art' => 'feiertag', 'titel' => '1. Weihnachtstag', 'von' => '2026-12-25', 'bis' => '2026-12-25', 'zeiten' => [], 'vertretung' => []],
        ['id' => 's1', 'art' => 'sonder', 'titel' => 'Sonderöffnung', 'von' => '2026-12-31', 'bis' => '2026-12-31', 'zeiten' => ['08:00-12:00', 'kaputt'], 'vertretung' => []],
        ['id' => 'alt', 'art' => 'geschlossen', 'titel' => 'Alt', 'von' => '2026-01-01', 'bis' => '2026-01-02', 'zeiten' => [], 'vertretung' => []],
    ]];
$w = Oeffnung::woche(null);
check($w['mo'] === [['08:00', '12:00'], ['14:00', '18:00']] && $w['sa'] === [] && !isset($w['xx']), 'Woche aus der Basis');
$g = Oeffnung::gruppen($w);
check($g[0] === ['tage' => ['mo', 'di', 'do'], 'label' => 'Mo, Di, Do', 'text' => '08:00–12:00, 14:00–18:00 Uhr'] && $g[1]['label'] === 'Mi' && end($g)['label'] === 'Sa, So' && end($g)['text'] === 'geschlossen', 'Gruppen');
$d = Oeffnung::fuerHomepage(null);
$tage = (array)$d['tage'];
check(isset($tage['2026-12-28'], $tage['2026-12-30'], $tage['2026-12-25']) && !isset($tage['2026-01-01']), 'Schließungen und Feiertage je Tag');
check($tage['2026-12-28']['zeiten'] === [] && $tage['2026-12-28']['grund'] === 'Urlaub' && $tage['2026-12-28']['vertretung'][0]['name'] === 'Praxis Dr. med. Anna Muster'
    && $tage['2026-12-30']['vertretung'] === [], 'Vertretung nur in ihrem Zeitraum');
check($tage['2026-12-25']['feiertag'] === true && $tage['2026-12-31']['zeiten'] === [['08:00', '12:00']], 'Feiertag, Sonderöffnung');
$dt = (array)$d['dienste']['tage'];
check(count($d['dienste']['woche']) === 2 && $d['dienste']['woche'][1]['tag'] === 'fr' && $d['dienste']['woche'][1]['bis'] === '08:00' && $d['dienste']['feiertag'][0]['praxis']['name'] === 'Bereitschaftspraxis am Klinikum'
    && array_keys($dt) === ['2026-12-24'] && $d['notdienst'] === 'Ärztlicher Bereitschaftsdienst: 116 117', 'Dienste für die Homepage');

// Stundenweise Schließung: verbleibende Sprechzeiten je Tag; eine ganze Schließung am selben Tag geht vor (in beiden Reihenfolgen)
$teil = ['id' => 't1', 'art' => 'fortbildung', 'titel' => 'Fortbildung', 'von' => '2026-12-21', 'bis' => '2026-12-23', 'stunden' => ['12:00-18:00'], 'zeiten' => [], 'vertretung' => [],
    'offen' => ['2026-12-21' => ['08:00-12:00'], '2026-12-22' => ['08:00-12:00'], '2026-12-23' => ['08:00-12:00']]];
$ganz = ['id' => 'g1', 'art' => 'geschlossen', 'titel' => 'Geschlossen', 'von' => '2026-12-22', 'bis' => '2026-12-22', 'zeiten' => [], 'vertretung' => []];
$basis = Zeiten::$paket;
foreach ([[$teil, $ganz], [$ganz, $teil]] as $folge) {
    Zeiten::$paket = $basis;
    Zeiten::$paket['ereignisse'] = $folge;
    $t = (array)Oeffnung::fuerHomepage(null)['tage'];
    check($t['2026-12-21']['zeiten'] === [['08:00', '12:00']] && $t['2026-12-21']['grund'] === 'Fortbildung' && $t['2026-12-22']['zeiten'] === [] && $t['2026-12-22']['grund'] === 'Geschlossen',
        'stundenweise Schließung: ' . json_encode($t));
}
Zeiten::$paket = $basis;

// Feiertag innerhalb eines Urlaubs: Der Urlaub deckt ihn im Paket ab, der Feiertagsdienst gilt trotzdem. 24.12. und 31.12. nur mit Eintrag mit Datum.
$merke = Zeiten::$paket;
Zeiten::$paket['ereignisse'] = [['id' => 'u9', 'art' => 'urlaub', 'titel' => 'Urlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'zeiten' => [], 'vertretung' => []]];
Zeiten::$paket['feiertage'] = ['tage' => [['datum' => '2026-12-24', 'name' => 'Heiligabend'], ['datum' => '2026-12-25', 'name' => '1. Weihnachtstag'], ['datum' => '2026-12-31', 'name' => 'Silvester']]];
$ft = array_map(static fn($t) => $t['feiertag'], (array)Oeffnung::fuerHomepage(null)['tage']);
check($ft['2026-12-25'] && !$ft['2026-12-24'] && !$ft['2026-12-31'] && !$ft['2026-12-28'], 'Feiertag im Urlaub: ' . json_encode($ft));
Zeiten::$paket['feiertage']['tage'][1]['dienst'] = false;   // wie Rosenmontag: Dienst wie am Wochentag
check(!((array)Oeffnung::fuerHomepage(null)['tage'])['2026-12-25']['feiertag'], 'dienst = false zählt nicht als Feiertag');
unset(Zeiten::$paket['feiertage']['tage'][1]['dienst']);
$datei = "$dir/oeffnung.json";
file_put_contents($datei, json_encode(praxisherz_oeffnung_bereinigen(json_decode((string)json_encode(Oeffnung::fuerHomepage(null)), true))));
$js = 'const o=require(process.argv[1]);const d=JSON.parse(require("fs").readFileSync(process.argv[2]));'
    . 'console.log(JSON.stringify([[25,10],[24,13],[31,10],[30,14]].map(([t,h])=>{const s=o.status(d,new Date(2026,11,t,h));return s.dienst?s.dienst.praxis.name:null})))';
if (trim((string)shell_exec('command -v node')) !== '') {
    $n = json_decode((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg(dirname(__DIR__) . '/wordpress/praxisherz-hinweise/oeffnung.js') . ' ' . escapeshellarg($datei)), true);
    check($n === ['Bereitschaftspraxis am Klinikum', 'Bereitschaftspraxis am Klinikum', null, 'Praxis Dr. med. Erika Beispiel'], 'Karte im Browser: ' . json_encode($n));
    // „Jedes Jahr wiederholen“ und Bayerns 24.12./31.12. liefert die Basis fertig mit Datum: Der 31.12. (Donnerstag) hat dann den Dienst von 9 bis 21 Uhr.
    foreach (['2026-12-31', '2027-12-31', '2028-12-31'] as $tag) Zeiten::$paket['dienste'][] = ['wann' => 'datum', 'datum' => $tag, 'von' => '09:00', 'bis' => '21:00', 'praxis' => $c];
    $oe = praxisherz_oeffnung_bereinigen(json_decode((string)json_encode(Oeffnung::fuerHomepage(null)), true));
    check(isset($oe['dienste']['tage']['2026-12-31'], $oe['dienste']['tage']['2027-12-31']) && !isset($oe['dienste']['tage']['2028-12-31']), 'Einträge mit Datum bis ' . Oeffnung::TAGE_VORAUS . ' Tage voraus');
    file_put_contents($datei, json_encode($oe));
    $n = json_decode((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg(dirname(__DIR__) . '/wordpress/praxisherz-hinweise/oeffnung.js') . ' ' . escapeshellarg($datei)), true);
    check($n[2] === 'Bereitschaftspraxis am Klinikum', 'Karte am 31.12.: ' . json_encode($n));
}
// Liste der Urlaube mit Bereitschaftsdienst
Zeiten::$paket['ereignisse'][0]['bereitschaft'] = [['wann' => 'Am Wochenende und an Feiertagen', 'zeit' => '8–20 Uhr', 'praxis' => $c]];
$u = praxisherz_urlaube_bereinigen(Oeffnung::urlaubeFuerHomepage(null));
check($u[0]['bereitschaft'] === ['Am Wochenende und an Feiertagen: Bereitschaftspraxis am Klinikum, 12345 Musterstadt, 8–20 Uhr'], 'Urlaub mit Dienst: ' . json_encode($u, JSON_UNESCAPED_UNICODE));
check(str_contains(praxisherz_urlaube_liste($u, 12, '', true, '2026-12-20'), '<br><span class="ph-ur-vertretung">Am Wochenende und an Feiertagen: Bereitschaftspraxis am Klinikum')
    && !str_contains(praxisherz_urlaube_liste($u, 12, '', false, '2026-12-20'), 'Bereitschaft'), 'Urlaubsliste');
unset($u[0]['bereitschaft']);
check(str_contains(praxisherz_urlaube_liste($u, 12, '', true, '2026-12-20'), '23.12.2026'), 'früher gespeicherte Urlaube ohne das Feld');
Zeiten::$paket = $merke;

// ---- Praxisurlaube als Liste (Kurzcode [praxisherz_urlaube]) ----
$heuteU = PraxisherzHomepage\Mitteilungen::heute();
$tagU = static fn(int $n): string => date('Y-m-d', (int)strtotime($heuteU . ' 12:00:00 ' . ($n >= 0 ? '+' : '') . $n . ' days'));
$merk = Zeiten::$paket;
Zeiten::$paket = ['ereignisse' => [
    ['art' => 'urlaub', 'von' => $tagU(200), 'bis' => $tagU(214), 'titel' => 'Sommerurlaub', 'vertretung' => [['von' => $tagU(200), 'bis' => $tagU(214), 'praxen' => [['name' => 'Praxis Dr. Muster', 'telefon' => '01234 55555']]]]],
    ['art' => 'urlaub', 'von' => $tagU(-3), 'bis' => $tagU(2), 'titel' => 'Brückentage'],
    ['art' => 'urlaub', 'von' => $tagU(-20), 'bis' => $tagU(-10), 'titel' => 'Vorbei'],
    ['art' => 'urlaub', 'von' => $tagU(30), 'bis' => $tagU(30), 'titel' => 'Halber Tag', 'stunden' => true],
    ['art' => 'fortbildung', 'von' => $tagU(40), 'bis' => $tagU(41), 'titel' => 'Fortbildung'],
    ['art' => 'urlaub', 'von' => $tagU(500), 'bis' => $tagU(510), 'titel' => 'Übernächstes Jahr'],
]] + (is_array($merk) ? $merk : []);
$ur = Oeffnung::urlaubeFuerHomepage(null);
check(array_column($ur, 'titel') === ['Brückentage', 'Sommerurlaub', 'Übernächstes Jahr'] && $ur[1]['vertretung'] === [['name' => 'Praxis Dr. Muster', 'telefon' => '01234 55555']], 'Praxisurlaube für die Homepage: ' . json_encode(array_column($ur, 'titel'), JSON_UNESCAPED_UNICODE));
Zeiten::$paket = $merk;
$sauber = praxisherz_urlaube_bereinigen(array_merge($ur, [['von' => 'x', 'bis' => 'y'], 'Unsinn', ['von' => $tagU(5), 'bis' => $tagU(4)]]));
check(count($sauber) === 3 && $sauber[1]['vertretung'][0]['name'] === 'Praxis Dr. Muster', 'Plugin säubert die Liste');
$liste = praxisherz_urlaube_liste($sauber, 12, 'Praxisurlaub <b>', true, $heuteU);
check(substr_count($liste, '<li>') === 2 && str_contains($liste, 'Sommerurlaub') && str_contains($liste, 'Vertretung: Praxis Dr. Muster, Tel. 01234 55555') && !str_contains($liste, 'Übernächstes') && str_contains($liste, 'Praxisurlaub &lt;b&gt;'), 'Liste der nächsten zwölf Monate: ' . $liste);
check(substr_count(praxisherz_urlaube_liste($sauber, 24, '', false, $heuteU), '<li>') === 3 && !str_contains(praxisherz_urlaube_liste($sauber, 24, '', false, $heuteU), 'Vertretung'), '24 Monate, ohne Vertretung und Überschrift');
check(substr_count(praxisherz_urlaube_liste($sauber, 1, 'Urlaub', true, $heuteU), '<li>') === 1 && praxisherz_urlaube_liste([], 12, '', true, $heuteU) === '' && str_contains(praxisherz_urlaube_liste([], 12, 'Urlaub', true, $heuteU), 'kein Urlaub geplant'), 'ein Monat; ohne Urlaub leer bzw. Hinweis');

// ---- Plugin: Bereinigung und gleiches Markup wie die Vorschau im Modul ----
$roh = json_decode((string)json_encode($d), true);
$p = praxisherz_oeffnung_bereinigen($roh);
check($p['woche']['mo'] === [['08:00', '12:00'], ['14:00', '18:00']] && $p['tage']['2026-12-28']['vertretung'][0]['telefon'] === '01234 55555' && count($p['dienste']['woche']) === 2
    && $p['dienste']['tage']['2026-12-24'][0]['von'] === '12:00', 'Plugin übernimmt die Daten');
$boese = $roh;
$boese['woche']['mo'] = [['08:00', '12:00'], ['<b>', 'x'], ['12:00', '08:00']];
$boese['tage']['kein-datum'] = ['zeiten' => []];
$boese['dienste']['woche'][] = ['tag' => 'xx', 'von' => '08:00', 'bis' => '09:00', 'praxis' => ['name' => 'X']];
$boese['dienste']['woche'][] = ['tag' => 'mo', 'von' => '08:00', 'bis' => '09:00', 'praxis' => ['name' => '']];
$q = praxisherz_oeffnung_bereinigen($boese);
check($q['woche']['mo'] === [['08:00', '12:00']] && !isset($q['tage']['kein-datum']) && count($q['dienste']['woche']) === 2, 'Plugin verwirft Unsinn');
check(praxisherz_oeffnung_bereinigen('x') === null, 'kein Aufbau');
check(praxisherz_oeffnung_karte($p) === Ansicht::karte($p), 'Karte im Plugin und in der Vorschau gleich');
$karte = praxisherz_oeffnung_karte($p, 'Sprechzeiten <i>');
check(str_contains($karte, '<h3 class="ph-oe-titel">Sprechzeiten &lt;i&gt;</h3>') && str_contains($karte, '<tr data-tage="mo di do"><th scope="row">Mo, Di, Do</th><td>08:00–12:00, 14:00–18:00 Uhr</td></tr>')
    && str_contains($karte, 'Max \\u003CMustermann\\u003E') && !str_contains($karte, '<Mustermann>') && str_contains($karte, 'class="ph-oe-notdienst"'), 'Karte maskiert: ' . substr($karte, 0, 200));
check(praxisherz_oeffnung_karte(null) === '' && !str_contains(praxisherz_oeffnung_karte($p, ''), 'ph-oe-titel'), 'ohne Daten leer, ohne Überschrift');
// Empfang über die Schnittstelle des Plugins speichert die Karte; Kurzcode gibt sie aus
$GLOBALS['wp_optionen_speicher'] = [];
$schluessel = praxisherz_hinweise_schluessel();
$koerper = (string)json_encode(['format' => 1, 'zeit' => time(), 'hinweise' => [], 'oeffnung' => $d], JSON_UNESCAPED_UNICODE);
$antwort = praxisherz_hinweise_empfangen(new WP_REST_Request($koerper, ['X-Praxisherz-Zeit' => (string)json_decode($koerper, true)['zeit'],
    'X-Praxisherz-Signatur' => hash_hmac('sha256', json_decode($koerper, true)['zeit'] . "\n" . $koerper, $schluessel)]));
check($antwort->status === 200 && is_array(get_option('praxisherz_oeffnung')), 'empfangen');
check(str_contains(($GLOBALS['wp_kurzcodes']['praxisherz_oeffnungszeiten'])(['titel' => 'Sprechzeiten']), '<h3 class="ph-oe-titel">Sprechzeiten</h3>'), 'Kurzcode');
$koerper = (string)json_encode(['format' => 1, 'zeit' => time() + 1, 'hinweise' => []]);
praxisherz_hinweise_empfangen(new WP_REST_Request($koerper, ['X-Praxisherz-Zeit' => (string)(time() + 1), 'X-Praxisherz-Signatur' => hash_hmac('sha256', (time() + 1) . "\n" . $koerper, $schluessel)]));
check(get_option('praxisherz_oeffnung', null) === null && ($GLOBALS['wp_kurzcodes']['praxisherz_oeffnungszeiten'])() === '', 'ohne Karte gelöscht');

// Status-Rechnung im Browser (oeffnung.js) mit node, falls vorhanden
if (trim((string)shell_exec('command -v node')) !== '') {
    $aus = [];
    exec('node ' . escapeshellarg(__DIR__ . '/oeffnung.test.js') . ' 2>&1', $aus, $rc);
    check($rc === 0, "oeffnung.test.js:\n" . implode("\n", $aus));
} else {
    echo "node fehlt – Test von oeffnung.js übersprungen.\n";
}

echo "Öffnungszeiten: alle Tests bestanden.\n";
