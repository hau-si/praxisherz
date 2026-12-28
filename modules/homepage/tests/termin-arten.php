<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul homepage: weitere Terminarten und Terminlinks (Plugin ab 0.19.0). Gegen eine echte MariaDB: öffentliche Zeiten, gleiche Antwort für jeden ungültigen Link,
// gleichzeitige Buchungen mit demselben Link, abgelehnte Übertragungen, ältere Praxisserver; dazu das Modul als Bote und mit Node der ganze Weg Link → Buchung.
// Ohne MariaDB laufen nur die Prüfungen, die keine brauchen. Nur erfundene Daten.
require __DIR__ . '/termin-hilfen.php';
use PraxisherzHomepage\{Anfragen, Homepage, Speicher, Termine};

if (($argv[1] ?? '') === 'prozess') {      // „prozess buchen <Kennung> <Platz> <Wert des Links>“: ein einzelner Aufruf wie beim Webserver
    $d = ['link' => $argv[5]] + sendung($argv[3], $argv[4]);
    warten_auf_los();
    $g = praxisherz_termin_annehmen($d, time(), ip());
    echo $g === '' ? 'ok' : $g;
    exit(0);
}

$beispiel = (array)json_decode((string)file_get_contents(__DIR__ . '/terminart-beispiel.json'), true);
/** Zeit in $tage Tagen und $minuten Minuten; die Kästchen gehören nur ihr. */
function zeitIn(int $tage, int $minuten = 0, int $dauer = 10): array { $z = zeit($tage * 1440 + $minuten, [], $dauer); return ['zellen' => ['1.0.' . $z['beginn'], '1.0.' . ($z['beginn'] + 300)]] + $z; }
function art(int $nr, bool $alle, array $angebot, array $mehr = []): array { return $mehr + ['nr' => $nr, 'alle' => $alle, 'name' => $alle ? 'Terminart ' . $nr : '', 'anruf' => false, 'hinweis' => '', 'frage' => null, 'angebot' => $angebot]; }
function wert(string $code): string { return hash('sha256', 'praxisherz-terminlink-v1|' . $code); }
function terminlink(string $code, int $nr, array $mehr = []): array { return $mehr + ['h' => hash('sha256', wert($code)), 'nr' => $nr, 'ab' => time() - 3600, 'bis' => time() + 14 * DAY_IN_SECONDS]; }
function fragen(mixed $wert): array { $a = praxisherz_terminlink_route(new WP_REST_Request(is_string($wert) ? (string)json_encode(['link' => $wert]) : (string)json_encode($wert), [])); return ['status' => $a->status] + $a->data; }
const CODE = 'AbCdEfGhIjKlMnOpQrSt-_';

// ---- Aufbau prüfen ----
$mitTag = static function (array $a, int $jetzt): array { return praxisherz_termine_bereinigen(uebertragung([], $a), $jetzt)['stand'] ?? []; };
$tag = 1799500000;      // fester Zeitpunkt vor den Beispielzeiten (09.01.2027)
$s = praxisherz_termine_bereinigen(uebertragung([], ['lauf' => $tag * 1000, 'folge' => $tag * 1000, 'arten' => $beispiel['arten'], 'links' => $beispiel['links'], 'texte' => ['frage' => $beispiel['frage']] + TEXTE]), $tag)['stand'];
check($s['arten'][2] == array_diff_key($beispiel['arten'][0], ['nr' => 1, 'angebot' => 1]) && $s['arten'][3] == ['alle' => false, 'name' => '', 'anruf' => true, 'hinweis' => '', 'frage' => null] && $s['texte']['frage'] == $beispiel['frage'], 'Beispiel kommt unverändert an: ' . json_encode($s['arten']));
check($s['angebot']['1799660400.15']['nr'] === 3 && $s['links'] === [hash('sha256', $beispiel['link']['wert']) => ['nr' => 3, 'ab' => 1799622000, 'bis' => 1800831600]] && wert($beispiel['link']['code']) === $beispiel['link']['wert'], 'Zeiten tragen die Nummer, der Link nur seinen Prüfwert');
check(!str_contains((string)json_encode($s), CODE), 'der Code steht nie dort');
$ohne = praxisherz_termine_bereinigen(uebertragung([zeit(60, ['1.1'])]), time())['stand'];
check(!array_intersect_key($ohne, ['arten' => 1, 'links' => 1]) && !isset($ohne['texte']['frage']), 'älterer Praxisserver: Stand wie bisher');
$art = art(2, true, [zeitIn(3)]);
$l = terminlink(CODE, 3);
$gut = static fn(array $mehr, array $angebot = []): bool => praxisherz_termine_bereinigen(uebertragung($angebot, $mehr), time()) !== null;
check($gut(['arten' => [$art, art(3, false, [zeitIn(99)])], 'links' => [$l]]) && $gut(['arten' => [art(2, true, [])]]) && $gut(['arten' => [], 'links' => []]), 'gültig, auch ohne Zeiten');
foreach ([['nr' => 0], ['nr' => 64], ['nr' => '2'], ['alle' => 1], ['anruf' => null], ['name' => ''], ['name' => '<>'], ['name' => null], ['hinweis' => 5], ['angebot' => null], ['frage' => []], ['frage' => ['text' => '', 'richtig' => 'ja', 'hinweis' => '']], ['frage' => ['text' => 'Ja?', 'richtig' => 'vielleicht', 'hinweis' => '']],
    ['angebot' => [zeitIn(101)]], ['angebot' => [['zellen' => []] + zeitIn(3)]], ['angebot' => [zeitIn(3), zeitIn(3)]]] as $w) check(!$gut(['arten' => [$w + $art]]), 'Terminart abgelehnt: ' . json_encode($w));
foreach ([['besuch' => 'x'], ['besuch' => 5], ['zweit_ab' => 91], ['zweit_ab' => -2], ['zweit_ab' => '7'], ['zweit_wen' => 'hzv'], ['versicherung' => ['privat']], ['neu' => 1], ['bogen' => 'ja']] as $w) check(!$gut(['arten' => [$w + $art]]), 'für wen, abgelehnt: ' . json_encode($w));
check($gut(['arten' => [['neu' => true, 'bogen' => true, 'besuch' => 'zweit', 'zweit_ab' => -1, 'zweit_wen' => 'gesetzlich', 'versicherung' => 'privat'] + $art]]) && $gut(['arten' => [['neu' => false, 'besuch' => '', 'zweit_ab' => 0] + $art]]), 'für wen, angenommen');
$fuer = static fn(array $w): mixed => praxisherz_termine_bereinigen(uebertragung([], ['arten' => [$w + $art]]), time())['stand']['arten'][2]['fuer']['erinnern'] ?? null;
check($fuer(['erinnern' => 2]) === 2 && $fuer(['erinnern' => 0]) === null && $fuer(['erinnern' => '2']) === null && $fuer([]) === null, 'Frage nach der Erinnerung');
check(!$gut(['arten' => [$art, ['angebot' => []] + $art]]) && !$gut(['arten' => 'x']) && !$gut(['arten' => ['x']]), 'Nummer doppelt, falscher Aufbau');
check(!$gut(['arten' => [$art], 'texte' => ['nr' => 2] + TEXTE]) && $gut(['arten' => [$art], 'texte' => ['nr' => 1] + TEXTE]), 'die Nummer des Akuttermins gehört nicht zu den weiteren');
check(!$gut(['arten' => [art(2, true, [zeitIn(3)])]], [zeitIn(3)]) && !$gut(['texte' => ['frage' => ['text' => 'Ja?', 'richtig' => '']] + TEXTE]), 'Zeit schon beim Akuttermin, falsche Frage vor dem Akuttermin');
foreach ([['h' => 'x'], ['h' => strtoupper(str_repeat('ab', 32))], ['nr' => 0], ['ab' => -1], ['bis' => '5'], ['bis' => time() + 500 * DAY_IN_SECONDS], ['ende' => '5'], ['ende' => 1]] as $w) check(!$gut(['links' => [$w + $l]]), 'Link abgelehnt: ' . json_encode($w));
check($gut(['links' => [['ende' => time() + DAY_IN_SECONDS] + $l]]), 'Link mit letztem Tag');
$viele = static fn(int $n): array => array_map(static fn(int $i): array => ['h' => hash('sha256', (string)$i)] + $l, range(1, $n));
check($gut(['links' => $viele(300)]) && !$gut(['links' => $viele(301)]) && !$gut(['links' => [$l, $l]]), 'höchstens 300 Links, keiner doppelt');
$zeiten = static fn(int $n, int $ab): array => array_map(static fn(int $i): array => zeitIn(2, $ab + $i * 10), range(1, $n));
check($gut(['arten' => [art(2, true, $zeiten(200, 0)), art(3, false, $zeiten(100, 5000))]]) && !$gut(['arten' => [art(2, true, $zeiten(200, 0)), art(3, false, $zeiten(101, 5000))]]) && !$gut(['arten' => array_map(static fn(int $i): array => art($i, true, []), range(1, 21))]), 'höchstens 300 Zeiten und 20 Terminarten');
$geheim = praxisherz_termine_bereinigen(uebertragung([], ['arten' => [['alle' => false, 'name' => 'Sonderfall', 'hinweis' => 'Sonderfall', 'frage' => ['text' => 'Sonderfall?', 'richtig' => 'ja', 'hinweis' => '']] + $art]]), time());
check($geheim !== null && !str_contains((string)json_encode($geheim), 'Sonderfall'), 'nur mit Terminlink: Name, Hinweis und Frage werden gar nicht erst gespeichert');

// ---- Kacheln, Formular und Seite ----
update_option('praxisherz_termin', ['an' => false, 'telefon' => '030 23125100', 'arten' => ['Blutabnahme', 'Impfung', 'Vorsorge <40', 'Beratung']]);
$nur = praxisherz_anfrage_knopf();
check(str_contains($nur, '<span>Termin</span></button>') && str_contains($nur, 'ph-termin ph-arten"') && !str_contains($nur, 'ph-af-huelle') && !str_contains($nur, 'akut krank'), 'nur weitere Terminarten: Das Fenster beginnt gleich dort');
update_option('praxisherz_anfrage', ['schluessel' => $oeffentlich, 'arten' => ['rezept', 'sonstiges'], 'knopf' => true, 'termin' => 'https://termine.example.org/']);
$ohneAkut = praxisherz_anfrage_knopf();
check(substr_count($ohneAkut, 'ph-t-kachel') === 0 && str_contains($ohneAkut, '<b>Termin buchen</b><small data-namen="Blutabnahme, Impfung, Vorsorge &lt;40 und mehr">Bitte rufen Sie uns an: 030 23125100</small>') && str_contains($ohneAkut, '<b>Andere Termine '), 'Kachel mit höchstens drei Namen, der bisherige Link heißt „Andere Termine“');
check($wp_kurzcodes['praxisherz_termin']([]) === '', '[praxisherz_termin] bleibt der Akuttermin');
update_option('praxisherz_termin', ['an' => true] + get_option('praxisherz_termin'));
$alles = praxisherz_anfrage_knopf();
$reihe = array_map(static fn(string $x): int|false => strpos($alles, $x), ['ph-t-kachel"', 'ph-a-kachel"', 'ph-af-termin"', 'value="rezept"', 'value="sonstiges"']);
$sortiert = $reihe;
sort($sortiert);
check(!in_array(false, $reihe, true) && $reihe === $sortiert, 'Reihenfolge der Kacheln: ' . json_encode($reihe));
$kurz = $wp_kurzcodes['praxisherz_termin']([]);
check(substr_count($kurz, 'ph-a-hin" hidden') === 2 && !str_contains($alles, 'ph-a-hin'), 'Kurzcode: vom Akuttermin geht es zu den weiteren Terminarten, dort fehlen die Kacheln');
// Terminart für neue Patienten (ab 0.22.0): eigene Kachel; nur solche: keine Kachel „Termin buchen“
check(!str_contains($alles, 'ph-n-kachel'), 'ohne sie keine Kachel');
$vorNeu = get_option('praxisherz_termin');
update_option('praxisherz_termin', ['arten' => ['Blutabnahme', 'Erstvorstellung'], 'neu' => 1] + $vorNeu);
$mitNeu = praxisherz_anfrage_knopf();
check(str_contains($mitNeu, 'data-namen="Blutabnahme"') && preg_match('~ph-a-kachel".*ph-n-kachel" disabled>.*<b>Ich bin neu in der Praxis</b><small data-text="Termin zur Erstvorstellung">Bitte rufen~s', $mitNeu) === 1 && formular_offen($mitNeu) === [], 'Kachel für neue Patienten');
update_option('praxisherz_termin', ['arten' => ['Erstvorstellung'], 'neu' => 1] + $vorNeu);
check(!str_contains(praxisherz_anfrage_knopf(), 'ph-a-kachel"') && str_contains(praxisherz_anfrage_knopf(), 'ph-n-kachel'), 'nur für neue Patienten: „Termin buchen“ entfällt');
delete_option('praxisherz_anfrage'); update_option('praxisherz_termin', ['an' => false, 'telefon' => '', 'arten' => ['Blutabnahme', 'Erstvorstellung'], 'neu' => 1]);
check(str_contains(praxisherz_anfrage_knopf(), 'ph-af-huelle') && str_contains(praxisherz_anfrage_knopf(), 'ph-n-kachel'), 'ohne Online-Anfrage und Akuttermin: die beiden Kacheln');
update_option('praxisherz_termin', ['an' => false, 'telefon' => '', 'arten' => ['Erstvorstellung'], 'neu' => 1]); check(!str_contains(praxisherz_anfrage_knopf(), 'ph-af-huelle'), 'nur die eine: gleich dort');
update_option('praxisherz_termin', $vorNeu);
check(str_contains(praxisherz_anfrage_knopf(), 'ph-af-huelle') && str_contains(praxisherz_anfrage_knopf(), 'ph-t-kachel') && str_contains(praxisherz_anfrage_knopf(), 'ph-a-kachel') && !str_contains(praxisherz_anfrage_knopf(), 'ph-af-frage'), 'ohne Online-Anfrage: nur die beiden Kacheln');
$seite = praxisherz_termin_huelle(praxisherz_terminlink_seite());
foreach ([$nur, $ohneAkut, $alles, $kurz, $seite] as $html) check(formular_offen($html) === [], 'ohne Skript ist nichts bedienbar: ' . json_encode(formular_offen($html)));
foreach ([$nur, $ohneAkut, $alles, $kurz] as $html) { preg_match_all('~ id="([^"]+)"~', $html, $m); check(count($m[1]) === count(array_unique($m[1])), 'keine Kennung doppelt: ' . json_encode(array_diff_assoc($m[1], array_unique($m[1])))); }
check(str_contains($seite, 'Über diesen Link geht gerade nichts mehr. Haben Sie schon gebucht, steht alles in Ihrer SMS. Sonst rufen Sie uns bitte an.') && str_contains($seite, '<noscript><p class="ph-l-satz">Zum Wählen braucht diese Seite JavaScript.') && str_contains($seite, 'href="tel:112"') && str_contains($seite, 'tel:03023125100') && str_contains($seite, 'noindex') && !preg_match('~(src|href)="(?!https://www\.example\.org/|tel:)~', $seite) && !str_contains($seite, 'Blutabnahme'), 'Seite hinter dem Link: ohne Skript der neutrale Satz, keine fremden Adressen, keine Terminart');
check(!str_contains($alles . $seite, 'data-angebot') && !preg_match('~style="~', $alles . $seite), 'keine Zeiten in der Seite');

$ordner = datenbank('Prüfungen der weiteren Terminarten');
update_option('praxisherz_hinweise_signaturschluessel', bin2hex(sodium_crypto_sign_publickey($paar)));

// ---- Öffentliche Zeiten ----
$akut = zeit(60, ['1.1']); $blut = [zeitIn(2), zeitIn(3), zeitIn(3, 30)]; $sonder = [zeitIn(2, 60), zeitIn(6, 60), zeitIn(9, 60)];
$frage = $beispiel['frage'];
$mehr = ['arten' => [art(2, true, $blut, ['name' => 'Blutabnahme', 'hinweis' => 'Bitte nüchtern kommen.', 'frage' => $frage]), art(3, false, $sonder, ['anruf' => true]), art(4, true, [], ['name' => 'Beratung am Telefon', 'anruf' => true])], 'links' => [terminlink(CODE, 3), terminlink('zweiter', 3, ['ab' => $sonder[1]['beginn']]), terminlink('vorbei', 3, ['bis' => time() - 1]), terminlink('blut', 2)]];
$a = abgleich([$akut], $mehr);
check($a['ok'] && get_option('praxisherz_termin') === ['an' => true, 'telefon' => '030 23125100', 'arten' => ['Blutabnahme', 'Beratung am Telefon']], 'angenommen, für die Kachel nur die Namen „für alle“: ' . json_encode(get_option('praxisherz_termin')));
$f = frei();
check(array_column($f['zeiten'], 'platz') === [$akut['platz']], 'altes Skript aus einem Zwischenspeicher bekommt nur Akutzeiten');
check(array_column($f['arten'], 'nr') === [2, 4] && array_keys($f['arten'][0]) === ['nr', 'name', 'anruf', 'hinweis', 'frage', 'zeiten'] && array_column($f['arten'][0]['zeiten'], 'platz') === array_column($blut, 'platz') && array_keys($f['arten'][0]['zeiten'][0]) === ['platz', 'beginn', 'ende']
    && $f['arten'][0]['frage'] == $frage && $f['arten'][1]['zeiten'] === [] && $f['arten'][1]['anruf'] === true && $f['frage'] === null, 'weitere Terminarten: ' . json_encode($f['arten']));
$a = abgleich([$akut], ['arten' => [['neu' => true, 'bogen' => true] + art(5, true, [zeitIn(4)], ['name' => 'Erstvorstellung']), ['besuch' => 'zweit', 'zweit_ab' => 14, 'versicherung' => 'gesetzlich'] + $mehr['arten'][0], ...array_slice($mehr['arten'], 1)]] + $mehr); $g = array_column(frei()['arten'], null, 'nr');
check(get_option('praxisherz_termin')['arten'] === ['Blutabnahme', 'Beratung am Telefon', 'Erstvorstellung'] && get_option('praxisherz_termin')['neu'] === 1 && $g[5]['neu'] === true && $g[5]['bogen'] === true && $g[2]['besuch'] === 'zweit' && $g[2]['zweit_ab'] === 14 && $g[2]['versicherung'] === 'gesetzlich' && !isset($g[2]['neu']), 'für neue Patienten zuletzt, für wen steht dabei: ' . json_encode($g));
$mehr['links'][] = terminlink('kurz', 3, ['ende' => $sonder[1]['beginn']]);
abgleich([$akut], $mehr);
foreach ($sonder as $z) check(!str_contains((string)json_encode($f), $z['platz']), 'Zeiten nur mit Terminlink stehen in keiner öffentlichen Antwort');

// ---- Terminlink ----
$r = fragen(wert(CODE));
check(array_keys($r) === ['status', 'ok', 'zeiten', 'anruf', 'bis', 'schluessel', 'telefon', 'jetzt'] && $r['status'] === 200 && array_column($r['zeiten'], 'platz') === array_column($sonder, 'platz') && $r['anruf'] === true && $r['bis'] === $mehr['links'][0]['bis'] && $r['schluessel'] === $oeffentlich && $r['telefon'] === '030 23125100', 'gültiger Link: ' . json_encode($r));
check(!str_contains((string)json_encode($r), '"nr"') && !isset($r['zeiten'][0]['nr']), 'die Terminart wird nicht genannt');
check(array_column(fragen(wert('zweiter'))['zeiten'], 'platz') === [$sonder[1]['platz'], $sonder[2]['platz']], 'nur Zeiten ab dem frühesten Tag');
check(array_column(fragen(wert('kurz'))['zeiten'], 'platz') === [$sonder[0]['platz']], 'nur Zeiten bis zum letzten Tag');
check(array_column(fragen(wert('blut'))['zeiten'], 'platz') === array_column($blut, 'platz') && fragen(wert('blut'))['anruf'] === false, 'Link auch zu einer Terminart „für alle“');
$gleich = static fn(array $r): string => (string)json_encode(['jetzt' => 0] + $r);
$nein = $gleich(fragen(wert('gibt es nicht')));
foreach (['vorbei' => wert('vorbei'), 'der Code selbst' => CODE, 'der Prüfwert' => hash('sha256', wert(CODE)), 'groß geschrieben' => strtoupper(wert(CODE)), 'leer' => '', 'Liste' => ['link' => [wert(CODE)]], 'Unsinn' => 5, 'zu lang' => str_repeat('a', 5000)] as $n => $w) check($gleich(fragen($w)) === $nein, "ungültiger Link, gleiche Antwort ($n)");
check(json_decode($nein, true) == ['status' => 200, 'ok' => true, 'zeiten' => [], 'anruf' => false, 'bis' => 0, 'schluessel' => $oeffentlich, 'telefon' => '030 23125100', 'jetzt' => 0], 'ungültig: dieselben Felder, nichts darin');

// ---- Buchen ----
$buchen = static fn(array $z, string $code = '', string $id = ''): string => senden($id ?: kennung(), $z['platz'], null, $code === '' ? [] : ['link' => wert($code)]);
check($buchen($sonder[0]) === 'weg', 'nur mit Terminlink, ohne Link: wie eine vergebene Zeit');
check($buchen($sonder[0], 'gibt es nicht') === 'zu' && $buchen($sonder[0], 'vorbei') === 'zu' && $buchen($blut[0], CODE) === 'zu' && $buchen($akut, CODE) === 'zu' && $buchen($sonder[0], 'zweiter') === 'zu', 'falscher Link, falsche Terminart, zu früh');
check(senden(kennung(), $sonder[0]['platz'], null, ['link' => [wert(CODE)]]) === 'zu' && $buchen(zeitIn(20), CODE) === 'weg', 'falscher Aufbau, unbekannte Zeit');
check(zahl('SELECT COUNT(*) FROM wp_praxisherz_termin_zelle') === 0, 'nichts davon belegt etwas');
$offen = kennung();
check($buchen($blut[0], '', $offen) === '' && $buchen($blut[0]) === 'weg' && count(frei()['arten'][0]['zeiten']) === 2, 'öffentliche Zeit einer weiteren Terminart: genau einmal');
$id = kennung();
check($buchen($sonder[1], CODE, $id) === '' && $buchen($sonder[1], CODE, $id) === '', 'mit Link gebucht; die Wiederholung derselben Buchung sagt noch einmal ja');
$zellen = $wpdb->get_col("SELECT zelle FROM wp_praxisherz_termin_zelle WHERE buchung = '$id' ORDER BY zelle");
check(count($zellen) === 3 && $zellen[2] === 'l.' . substr($mehr['links'][0]['h'], 0, 30) && zahl("SELECT MIN(bis) FROM wp_praxisherz_termin_zelle WHERE buchung = '$id'") >= $mehr['links'][0]['bis'], 'ein Kästchen für den Link, solange er gälte: ' . json_encode($zellen));
check($gleich(fragen(wert(CODE))) === $nein && $buchen($sonder[2], CODE) === 'zu', 'benutzter Link: gleiche Antwort wie ein unbekannter');
check(array_column(fragen(wert('zweiter'))['zeiten'], 'platz') === [$sonder[2]['platz']], 'der andere Link sieht nur, was noch frei ist');
$a = abgleich([$akut], $mehr);
check(in_array(['buchung' => $id, 'platz' => $sonder[1]['platz']], $a['buchungen'], true) && count($a['pakete']) === 2 && !str_contains((string)json_encode($a), substr(wert(CODE), 0, 20)), 'der Praxisserver bekommt die Buchungen wie gewohnt, ohne den Wert des Links');
// Übernommen: Der Kalender nimmt den Link heraus, später gibt er die Buchung frei (Patient sagt ab)
$danach = ['links' => array_slice($mehr['links'], 1)] + $mehr;
abgleich([$akut], ['quittung' => [$id, $offen], 'frei' => [$id]] + $danach);
check($gleich(fragen(wert(CODE))) === $nein && zahl("SELECT COUNT(*) FROM wp_praxisherz_termin_zelle WHERE buchung = '$id'") === 0 && count(fragen(wert('zweiter'))['zeiten']) === 2, 'freigegeben: Die Zeit ist wieder da, der Link bleibt benutzt');

// ---- Nichts frei hinter einem gültigen Link; angehalten; abgelehnte Übertragung ----
abgleich([$akut], ['arten' => [$mehr['arten'][0], art(3, false, [], ['anruf' => true])]] + $danach);
$r = fragen(wert('zweiter'));
check($r['zeiten'] === [] && $r['bis'] === $mehr['links'][1]['bis'] && $r['anruf'] === true, 'gültiger Link ohne freie Zeit sagt, wie lange er gilt');
abgleich([$akut], ['buchen' => false] + $danach);
check(fragen(wert('zweiter'))['zeiten'] === [] && fragen(wert('zweiter'))['bis'] > 0 && $buchen($sonder[2], 'zweiter') === 'zu' && array_column(frei()['arten'], 'zeiten') === [[], []] && frei()['zeiten'] === [], 'angehalten: nirgends eine Zeit, die Kachel bleibt');
abgleich([$akut], $danach);
$vorher = [frei()['arten'], fragen(wert('zweiter'))['zeiten']];
$a = praxisherz_termine_abgleichen(uebertragung([$akut], ['arten' => [['nr' => 99] + $mehr['arten'][0]], 'links' => []]), time());
check($a[0]['grund'] === 'format' && $a[1] === 422 && [frei()['arten'], fragen(wert('zweiter'))['zeiten']] === $vorher, 'eine ungültige Terminart: nichts ändert sich');
abgleich([$akut], $danach, time() - 1000);
check(fragen(wert('zweiter'))['zeiten'] === [] && $buchen($sonder[2], 'zweiter') === 'zu', 'Praxisserver seit 15 Minuten still: nichts buchbar');
abgleich([$akut]);
check(frei()['arten'] === [] && get_option('praxisherz_termin') === ['an' => true, 'telefon' => '030 23125100'] && $gleich(fragen(wert('zweiter'))) === $nein, 'ohne „arten“ und „links“ (älterer Praxisserver oder ausgeschaltet) wie bisher');

// ---- Zugleich ----
leeren();
$plaetze = array_map(static fn(int $i): array => zeitIn(4, $i * 10), range(0, 19));
abgleich([], ['arten' => [art(3, false, $plaetze)], 'links' => [terminlink(CODE, 3)]]);
$aus = prozesse(array_map(static fn(array $z): array => ['buchen', kennung(), $z['platz'], wert(CODE)], $plaetze));
check(count(array_keys($aus, 'ok', true)) === 1 && !array_diff($aus, ['ok', 'weg', 'zu']), 'zwanzig Zeiten zugleich mit demselben Link: genau eine Buchung: ' . json_encode(array_count_values($aus)));
check(zahl("SELECT COUNT(*) FROM wp_praxisherz_termin WHERE platz <> ''") === 1 && zahl('SELECT COUNT(*) FROM wp_praxisherz_termin_zelle') === 3, 'nichts Halbes bleibt liegen');
leeren();
abgleich([], ['arten' => [art(3, false, [$plaetze[0]])], 'links' => array_map(static fn(int $i): array => terminlink("p$i", 3), range(1, 12))]);
$aus = prozesse(array_map(static fn(int $i): array => ['buchen', kennung(), $plaetze[0]['platz'], wert("p$i")], range(1, 12)));
check(count(array_keys($aus, 'ok', true)) === 1, 'zwölf Links zugleich auf dieselbe Zeit: ' . json_encode(array_count_values($aus)));
$frei = array_filter(range(1, 12), static fn(int $i): bool => fragen(wert("p$i"))['bis'] > 0);
check(count($frei) === 11, 'wer nichts bekommen hat, behält seinen Link: ' . count($frei));

// ---- Modul Homepage als Bote ----
leeren();
$o = "$ordner/praxis";
foreach (['daten', 'verb', 'schluessel', 'austausch'] as $d) mkdir("$o/$d", 0770, true);
file_put_contents("$o/schluessel/homepage.key", bin2hex(random_bytes(32)));
file_put_contents("$o/verb/homepage.json", '{}');
Speicher::$data = "$o/daten"; Termine::$austausch = "$o/austausch";
$k = $GLOBALS['hp_test_modul'] = new PraxisherzModul('homepage', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin'], "$o/verb", "$o/schluessel");
for ($port = 0; !$port;) { $x = random_int(20000, 60000); if ($s = @stream_socket_server("tcp://127.0.0.1:$x")) { fclose($s); $port = $x; } }
$url = "http://127.0.0.1:$port";
$server = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-S', "127.0.0.1:$port", __DIR__ . '/wp-server.php'], [1 => ['file', "$ordner/server.log", 'w'], 2 => ['file', "$ordner/server.log", 'a']], $r, __DIR__, ['WP_HOME' => $url] + getenv());
for ($t = 0; $t < 100 && !@fsockopen('127.0.0.1', $port); $t++) usleep(100000);
delete_option('praxisherz_hinweise_signaturschluessel');
Homepage::einrichten($k, $url, praxisherz_hinweise_schluessel());
check(Homepage::uebertragen($k)['ok'], 'Homepage verbunden');
$dienst = sodium_crypto_box_keypair();
$soll = static function (array $mehr) use ($o, $dienst): void {
    static $folge = 0;
    file_put_contents("$o/austausch/soll.json", json_encode($mehr + ['format' => 1, 'folge' => ++$folge, 'zeit' => time(), 'buchen' => true, 'zeigen' => false, 'angebot' => [], 'texte' => TEXTE, 'quittung' => [], 'frei' => [], 'dienst' => base64_encode(sodium_crypto_box_publickey($dienst))], JSON_UNESCAPED_UNICODE));
};
$soll([]);
check(Termine::lauf($k)['ok'] && !array_intersect_key(praxisherz_termin_stand(), ['arten' => 1, 'links' => 1]) && Termine::arten() === [] && Termine::zustand()['art'] === 'aus', 'Kalender ohne weitere Terminarten: Übertragung wie bisher');
$fast = ['bis' => time() - 1] + zeitIn(3, 200);
$soll(['arten' => [art(2, true, [...$blut, $fast], ['name' => 'Blutabnahme']), art(3, false, $sonder)], 'links' => [terminlink(CODE, 3), terminlink('vorbei', 3, ['bis' => time() - 5])]]);
$a = Termine::lauf($k);
$st = praxisherz_termin_stand();
check($a['ok'] && count($st['angebot']) === 6 && array_keys($st['links']) === [hash('sha256', wert(CODE))], 'Bote reicht Terminarten und Links weiter, Abgelaufenes bleibt weg: ' . json_encode($a));
check(Termine::arten() === ['Blutabnahme'] && !Termine::sichtbar() && PraxisherzHomepage\Texte::terminKachel() === 'Andere Termine' && str_starts_with(Termine::zustand()['text'], '7 Zeiten angeboten.') && Termine::zustand()['art'] === 'ok', 'Anzeige im Modul: ' . json_encode(Termine::zustand()));
$soll(['zeit' => time() - 700, 'arten' => [art(2, true, $blut)], 'links' => [terminlink(CODE, 3)]]);
check(Termine::lauf($k)['ok'] && praxisherz_termin_stand()['angebot'] === [] && isset(praxisherz_termin_stand()['arten'][2]), 'Kalender meldet sich nicht: keine Zeiten, Kachel bleibt');
// Zu viel für eine Übertragung: Die spätesten Zeiten weiterer Terminarten bleiben weg, der Akuttermin nie
$dick = static fn(array $z): array => ['zellen' => array_map(static fn(int $i): string => '1.0.' . str_pad((string)$i, 9, '0', STR_PAD_LEFT) . '.' . $z['beginn'], range(1, 36))] + $z;
$soll(['zeigen' => true, 'angebot' => [zeit(60, ['1.1'])], 'arten' => [art(2, true, array_map($dick, $zeiten(200, 0))), art(3, false, array_map($dick, $zeiten(100, 5000)))]]);
$a = Termine::lauf($k);
$st = praxisherz_termin_stand();
$da = array_count_values(array_map(static fn(array $x): int => $x['nr'] ?? 0, $st['angebot']));
check($a['ok'] && $da[0] === 1 && $da[2] === 200 && ($da[3] ?? 0) < 100 && strlen((string)json_encode($st)) > 200000, 'zu viele Zeiten: gekürzt statt abgelehnt: ' . json_encode([$a, $da]));

// ---- Mit Node: Link öffnen, buchen, abholen ----
if (trim((string)shell_exec('command -v node')) === '') { echo "Node fehlt – der ganze Weg mit dem Skript übersprungen.\n"; exit(0); }
$soll(['arten' => [art(2, true, $blut), art(3, false, $sonder)], 'links' => [terminlink(CODE, 3)]]);
Termine::lauf($k);
$js = 'const a = require(process.argv[1]), r = process.argv[2], c = process.argv[3]; (async () => { const w = await a.linkWert(c), l = await (await fetch(r + "/termin/link", {method: "POST", body: JSON.stringify({link: w})})).json(), v = a.ticketVorrat(r);'
    . 'const d = {art: "buchung", buchung: process.argv[4], platz: l.zeiten[0].platz, link: c}; console.log(await a.terminSenden(r, v, l.schluessel, d, d.platz, "", w)); })().catch(e => { console.error(e); process.exit(1); });';
$id = kennung();
$aus = trim((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg((string)realpath(PLUGIN . '/anfrage.js')) . ' ' . escapeshellarg("$url/?rest_route=/praxisherz/v1") . ' ' . escapeshellarg(CODE) . ' ' . $id . ' 2>&1'));
check($aus === 'ok', 'Skript bucht über den Link: ' . $aus);
check(Termine::lauf($k)['neu'] === 1, 'abgeholt');
$e = json_decode((string)file_get_contents("$o/austausch/eingang/$id.json"), true);
$d = json_decode((string)sodium_crypto_box_seal_open((string)base64_decode($e['daten']), $dienst), true);
check($e['platz'] === $sonder[0]['platz'] && $d === ['art' => 'buchung', 'buchung' => $id, 'platz' => $sonder[0]['platz'], 'link' => CODE], 'im Paket nur Zeit und Code, nichts zur Person: ' . json_encode($d));
check(array_keys($d) === array_keys($beispiel['paket_link']), 'Paket wie im Beispiel');
echo "Weitere Terminarten im WordPress-Plugin: alle Tests bestanden.\n";
