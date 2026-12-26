<?php
declare(strict_types=1);
// Seiten des Moduls: Router, Rechte, Sitzungsschutz, Einlesen über die Seite, Hinweise. Jede Anfrage in einem eigenen Prozess mit open_basedir wie im Betrieb.
if (($argv[1] ?? '') === 'anfrage') {
    $a = json_decode(base64_decode($argv[3]), true); $dir = $argv[2];
    $_SERVER = $a['server'] + $_SERVER; $_GET = $a['get']; $_POST = $a['post']; $_COOKIE = $a['server']['cookie'] ?? [];
    require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', $_SERVER, "$dir/verb", "$dir/schluessel");
    register_shutdown_function(static function (): void { echo "\n@@" . json_encode(['code' => http_response_code() ?: 200, 'ort' => $GLOBALS['aw_ort'] ?? '']); });
    require dirname(__DIR__) . '/public/index.php';
    exit;
}
require __DIR__ . '/hilfe.php';
use PraxisherzAuswertung\{Angaben, Einlesen, Einst, Regeln, Speicher, Vergleich, Gruppen};

$dir = einrichten(); $wurzel = dirname(__DIR__, 3);
/** „ansehen“ mit den beiden Rechten, die bisher dazugehörten */
const VOLL = 'ansehen,betraege,aerzte';
const CSRF = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';
/** @return array{code:int, ort:string, html:string} */
function anfrage(string $pfad, ?array $post = null, string $rechte = 'admin', array $server = [], ?string $koerper = null): array {
    global $dir, $wurzel;
    parse_str((string)parse_url($pfad, PHP_URL_QUERY), $get);
    $a = ['server' => $server + ['REQUEST_METHOD' => $post === null && $koerper === null ? 'GET' : 'POST', 'REQUEST_URI' => '/auswertung' . $pfad, 'PRAXISHERZ_PFAD' => '/auswertung', 'PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_NAME' => 'Dr.%20Erika%20Beispiel', 'PRAXISHERZ_ROLLE' => $rechte === 'admin' ? 'admin' : 'mitarbeiter',
        'PRAXISHERZ_RECHTE' => $rechte === 'admin' ? '' : $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/auswertung/' => 'Auswertung', '/tasks/' => 'Aufgaben'], 'ids' => ['/auswertung/' => 'auswertung', '/tasks/' => 'tasks']]))], 'get' => $get, 'post' => $post ?? []];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', "open_basedir=$dir:$wurzel", __FILE__, 'anfrage', $dir, base64_encode((string)json_encode($a))], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PRAXISHERZ_AUSWERTUNG_JETZT' => (string)getenv('PRAXISHERZ_AUSWERTUNG_JETZT'), 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten"]);
    fwrite($r[0], (string)$koerper); fclose($r[0]);
    $aus = (string)stream_get_contents($r[1]); $fehler = (string)stream_get_contents($r[2]); proc_close($p);
    check($fehler === '', "$pfad: $fehler");
    [$html, $rest] = explode("\n@@", $aus . "\n@@{}");
    return ['html' => glatt($html)] + (array)json_decode($rest, true) + ['code' => 0, 'ort' => ''];
}
$tun = static fn(array $p, string $rechte = 'admin', array $server = []): array => anfrage('/aktion', $p + ['praxisherz-csrf' => CSRF], $rechte, $server);
$text = static function (array $a): string { parse_str((string)parse_url($a['ort'], PHP_URL_QUERY), $q); return (string)($q['ok'] ?? $q['fehler'] ?? ''); };
$kopf = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF];
$pruefen = static fn(string $csv, string $rechte = 'einlesen', array $s = []): array => ($a = anfrage('/einlesen/pruefen', null, $rechte, $s + $kopf, $csv)) + ['j' => (array)json_decode($a['html'], true)];
$nehmen = static fn(array $in, string $rechte = 'einlesen', array $s = []): array => ($a = anfrage('/einlesen/uebernehmen', null, $rechte, $s + $kopf, (string)json_encode($in))) + ['j' => (array)json_decode($a['html'], true)];

// ---- Rechte
foreach (['/' => 'ansehen', '/ziffern' => 'ansehen', '/zuschlaege' => 'ansehen', '/einlesen' => 'einlesen'] as $s => $recht) {
    check(anfrage($s, null, $recht)['code'] === 200, "$s mit $recht"); check(anfrage($s, null, '')['code'] === 403, "$s ohne Recht"); check(anfrage($s)['code'] === 200, "$s Admin");
}
check(anfrage('/ziffern', null, 'einlesen')['code'] === 403 && anfrage('/einlesen', null, 'ansehen')['code'] === 403 && anfrage('/', null, 'einlesen')['ort'] === '/auswertung/einlesen', 'nur das eigene Recht');
check(anfrage('/einstellungen', null, 'ansehen,einlesen')['code'] === 403 && anfrage('/einstellungen')['code'] === 200, 'Einstellungen nur Admin');
check(anfrage('/gibtsnicht')['code'] === 404 && anfrage('/', [])['code'] === 405, '404 und 405');
foreach (['pruefen' => aw_beispiel('ebm'), 'uebernehmen' => '{}'] as $w => $b) {
    check(anfrage("/einlesen/$w", null, 'ansehen', $kopf, $b)['code'] === 403 && anfrage("/einlesen/$w", null, 'einlesen', [], $b)['code'] === 403 && anfrage("/einlesen/$w", null, 'einlesen', ['HTTP_SEC_FETCH_SITE' => 'cross-site'] + $kopf, $b)['code'] === 403 && anfrage("/einlesen/$w", null, 'einlesen')['code'] === 405, "$w: Recht, CSRF, fremde Seite, GET");
}
check(Speicher::zahl('SELECT COUNT(*) FROM vorschau') === 0, 'nichts angenommen');

// ---- Leer
$h = anfrage('/', null, 'ansehen')['html'];
check(str_contains($h, 'Noch keine Statistik eingelesen') && !str_contains($h, 'Statistik einlesen</a>') && !str_contains($h, '/auswertung/einstellungen"'), 'leer, ohne Recht einzulesen: kein Knopf');
$h = anfrage('/einlesen')['html'];
check(str_contains($h, 'data-aw-frage hidden') && str_contains($h, '<option value="2026-3" selected>3. Quartal 2026') && str_contains($h, '4. Quartal 2026 (läuft noch)') && str_contains($h, '<option value="hausarzt" selected>') && str_contains($h, 'Ihr Bundesland ist noch nicht bekannt') && str_contains($h, 'EBM-Ziffern'), 'erste Seite zum Einlesen: Frage, Quartal vorgewählt');
file_put_contents("$dir/verb/auswertung.json", json_encode(['zeiten' => ['feiertage' => ['land' => 'BY', 'land_name' => 'Bayern', 'tage' => []]]]));
check(str_contains(anfrage('/einlesen')['html'], 'Bundesland: Bayern, wie bei den Feiertagen') && Einst::land() === 'BY', 'Bundesland aus der Basis, nichts doppelt gefragt');

// ---- Einlesen
$a = $pruefen("Ziffer;Leistungstext;Anzahl;Summe (€);Name\n1;x;1;1;Mustermann\n"); check($a['code'] === 422 && str_contains($a['j']['error'], 'Patienten') && !str_contains($a['html'], 'Mustermann'), 'Patientenliste abgelehnt');
$e = $pruefen(aw_beispiel('ebm')); check($e['code'] === 200 && $e['j']['art'] === 'EBM' && $e['j']['zeilen'] === 35 && count($e['j']['lagen']) === 21 && !str_contains($e['html'], '03230'), 'Vorschau: ' . $e['html']);
check($nehmen(['dateien' => [['id' => $e['j']['id'], 'quartal' => '2026-3']]])['code'] === 422 && $nehmen(['fach' => 'unbekannt', 'dateien' => [['id' => $e['j']['id'], 'quartal' => '2026-3']]])['code'] === 422, 'beim ersten Mal: Fachrichtung nötig');
check($nehmen(['fach' => 'hausarzt', 'dateien' => [['id' => 'weg', 'quartal' => '2026-3']]])['code'] === 422 && !Einst::gefragt(), 'scheitert das Übernehmen, bleibt auch die Wahl offen');
$x = $nehmen(['fach' => 'hausarzt', 'dateien' => [['id' => $e['j']['id'], 'quartal' => '2026-3'], ['id' => $pruefen(aw_beispiel('hzv'))['j']['id'], 'quartal' => '2026-3'], ['id' => $pruefen(aw_beispiel('goae'))['j']['id'], 'quartal' => '2026-3']]], 'ansehen,einlesen');
check($x['code'] === 200 && preg_match('#^/auswertung/\?q=2026-3&lauf=[0-9a-f]{16}$#', $x['j']['ziel']) === 1 && Einst::fach() === 'hausarzt' && count(Einst::vertraege()) === 6 && !Einst::vertraegeGewaehlt(), $x['html']);
check(!str_contains(anfrage('/einlesen')['html'], 'data-aw-frage'), 'gefragt wird nur einmal');
$h = glatt(anfrage('/einstellungen')['html']); check(str_contains($h, 'Bis dahin gelten alle außer Bosch BKK und SVLFG (LKK). Diese zählen, sobald') && preg_match('/value="(BKK_BOSCH_BY_HZV|LKK_BY_HZV)" checked/', $h) === 0 && substr_count($h, 'name="vertrag[]"') === 8 && !str_contains((string)strstr($h, 'Was hier gilt'), 'Bosch') && !str_contains(anfrage('/zuschlaege?q=2026-3')['html'] . anfrage('/zuschlaege?ansicht=fragen&q=2026-3')['html'] . anfrage('/ziffern?q=2026-3')['html'] . anfrage('/')['html'], 'Bosch'), 'Bosch BKK und SVLFG nur zur Wahl');

// ---- Start ohne Vergleich
$h = anfrage(substr($x['j']['ziel'], 11))['html'];
check(str_contains($h, 'Noch kein Vergleich') && str_contains($h, '3. Quartal 2025') && str_contains($h, 'Größte Posten') && str_contains($h, 'Zahlen aus T2med ohne Zuschläge') && str_contains($h, 'Rückgängig</button>') && !str_contains($h, 'Das läuft gut') && str_contains($h, 'ohne HZV-Grundpauschalen'), 'ohne Vergleich trotzdem sinnvoll');
check(str_contains($h, 'AOK Bayern') && str_contains($h, '>IGeL<') && str_contains($h, 'KVB I-III') && str_contains($h, 'Arztkontakte (0000): 1.665') && !preg_match('/HZV-Patienten:|99999990/', $h), 'Summen je Vertrag und Abrechnungsart');
foreach (['ebm', 'hzv', 'goae'] as $art) lies(aw_beispiel($art, true), '2025-3');

// ---- Start mit Vergleich
$h = anfrage('/', null, VOLL)['html'];
check(str_contains($h, 'verglichen mit 3. Quartal 2025') && str_contains($h, 'Das sollten Sie ansehen') && str_contains($h, 'Das läuft gut') && str_contains($h, 'Eingelesen am 05.10.2026') && str_contains($h, 'Den Grund zeigt die Zahl nicht. In T2med') && str_contains($h, 'data-aw-aufgabe') && str_contains($h, 'Alle zusammen'), 'Übersicht');
check(!preg_match('/vergessen|verlieren|verpasst/i', strip_tags(substr($h, (int)strpos($h, '<main')))) && !preg_match('/ style="|<script>/', $h), 'keine Vorwürfe, keine Inline-Stile');
check(!str_contains(anfrage('/', null, 'ansehen', ['PRAXISHERZ_MENUE' => rawurlencode('{"apps":{"/auswertung/":"Auswertung"},"ids":{"/auswertung/":"auswertung"}}')])['html'], 'data-aw-aufgabe'), 'ohne das Modul Aufgaben kein Knopf');
$w = new Vergleich('2026-3', new Gruppen()); $r = array_values(array_filter(Regeln::fuer($w), static fn(array $x): bool => $x['titel'] === 'Weniger: Hausärztliches Gespräch'))[0];
$h = anfrage('/?q=2026-3&h=' . $r['kennung'])['html']; check(str_contains($h, '<h2>Hausärztliches Gespräch (03230)</h2>') && preg_match('~<td>MM</td><td class="z"><strong>157</strong></td><td class="z muted">249</td>.*?−37 %~s', $h) === 1 && str_contains($h, 'Geprüft, ist in Ordnung</button>'), 'Einzelheiten je Arzt');
$a = $tun(['aktion' => 'geprueft', 'kennung' => $r['kennung'], 'q' => '2026-3'], 'ansehen'); check($a['code'] === 303 && $text($a) === 'Als geprüft vermerkt.', json_encode($a));
$h = anfrage('/?q=2026-3&h=' . $r['kennung'], null, 'ansehen')['html']; check(str_contains($h, 'Geprüft (1)') && str_contains($h, 'Geprüft, ist in Ordnung: Dr. Erika Beispiel, 05.10.2026') && str_contains($h, 'Aufheben</button>'), 'Vermerk');
$a = $tun(['aktion' => 'geprueft-weg', 'kennung' => $r['kennung'], 'q' => '2026-3'], 'ansehen'); check(str_contains($a['ort'], 'h=' . $r['kennung']) && Regeln::geprueft() === [], 'aufgehoben');

// ---- Aktionen: Recht, CSRF, fremde Seite, Meldung nur mit Unterschrift
foreach (['paket', 'hinweise', 'personen', 'je-benutzer', 'gruppe', 'gruppe-weg', 'gruppen-vorgabe', 'aufbewahrung', 'marke', 'marke-weg', 'vergleich', 'pruefzeit-arzt', 'fragen', 'preis', 'preis-weg', 'angaben-kv', 'angaben-hzv', 'betraege', 'betrag-zurueck', 'quartal', 'zurueck', 'entfernen', 'unbekannt'] as $x) check($tun(['aktion' => $x], 'ansehen')['code'] === 403, "$x nicht mit „ansehen“");
check($tun(['aktion' => 'paket'], 'ansehen,einlesen')['code'] === 403 && $tun(['aktion' => 'geprueft', 'kennung' => $r['kennung'], 'q' => '2026-3'], 'einlesen')['code'] === 403 && $tun(['aktion' => 'hinweise'], 'admin', ['HTTP_SEC_FETCH_SITE' => 'cross-site'])['code'] === 403, 'fremd');
$a = $tun(['aktion' => 'geprueft', 'kennung' => $r['kennung'], 'q' => '2026-3', 'praxisherz-csrf' => 'x']); check(str_contains($text($a), 'Sitzung abgelaufen') && Regeln::geprueft() === [], 'ohne CSRF nichts');
check(!str_contains(anfrage('/?ok=Gefaelscht&s=x')['html'], 'Gefaelscht'), 'fremde Meldung nicht gezeigt');

// ---- Ziffern
$h = anfrage('/ziffern', null, VOLL)['html'];
check(substr_count($h, '<tr data-b=') === count($w->zeilen) && str_contains($h, 'data-aw-stark') && str_contains($h, '<option value="v:AOK_BY_HZV_S15">HZV AOK Bayern</option>') && str_contains($h, '<option value="a:KVB I-III">Privat, KVB I-III</option>') && str_contains($h, 'deutlich weniger') && str_contains($h, '4.898,47 €'), 'Tabelle');
check(str_contains($h, 'data-suche="1410 1410 01410 ') && str_contains($h, 'data-suche="01410 1410 01410 '), 'mit und ohne führende Null zu finden');
$h = anfrage('/ziffern?arzt=MM')['html']; check(str_contains($h, 'Nur Zahlen von MM') && !str_contains($h, '4.898,47 €') && str_contains($h, 'data-n="157"'), 'je Arzt ohne Beträge');
$h = anfrage('/ziffern?ansicht=gruppen')['html']; check(str_contains($h, '>Geriatrie</a>') && preg_match('~EBM 120 · HZV AOK Bayern 26 · HZV BKK 11~', $h) === 1 && str_contains($h, '>Sonstige</a>'), 'Leistung über alle Verträge');
$h = anfrage('/ziffern?q=2026-3&b=ebm&v=&z=03230&a=')['html']; check(str_contains($h, 'id="verlauf"') && str_contains($h, '3/2025') && str_contains($h, '6.301,55 €'), 'Verlauf');
check(!str_contains(anfrage('/ziffern?b=ebm&z=%3Cscript%3E')['html'], '<script>') && anfrage('/ziffern?q[]=1&arzt[]=x&z[]=y')['code'] === 200, 'Unfug in der Adresse');
check(str_contains(anfrage('/ziffern?nutzer=cm')['html'], '>Alle Ärzte</a>') && !str_contains(anfrage('/ziffern?nutzer=cm')['html'], 'Je Benutzer'), 'je Benutzer ab Werk aus');

// ---- Übersicht: Kacheln, Diagramm, Tabelle, Beträge ausblenden, Rechte, Excel und PDF
$s = '/uebersicht?q=2026-3'; $h = anfrage($s, null, VOLL)['html'];
check(substr_count($h, 'class="aw-kachel') - substr_count($h, 'class="aw-kacheln"') === 4 && str_contains($h, 'aw-kachel an" href="/auswertung/uebersicht?q=2026-3&amp;k=umsatz"') && str_contains($h, '<svg class="aw-dflaeche"') && str_contains($h, 'Grenzen im Quartal') && str_contains($h, 'Vergleich mit anderen Hausarztpraxen') && str_contains($h, 'role="switch" aria-checked="false"') && str_contains($h, 'aria-current="page"'), 'Kacheln und Diagramm');
check(!str_contains($h, 'Marke setzen') && str_contains(anfrage($s, null, VOLL . ',einlesen')['html'], 'Marke setzen') && !preg_match('/ style="|<script>/', $h), 'Marke setzen nur mit „einlesen“');
$h = anfrage('/uebersicht?q=2026-3&k=je_kasse')['html']; check(str_contains($h, 'Von Hand eintragen</a>') && str_contains($h, '>fehlt</strong>'), 'was fehlt, heißt „fehlt“'); check(!str_contains(anfrage('/uebersicht?q=2026-3&k=je_kasse', null, VOLL)['html'], 'Von Hand eintragen'), 'eintragen nur Admin');
$h = anfrage('/zuschlaege?q=2026-3&ansicht=zahlen')['html']; check(str_contains($h, 'id="f-kassenpatienten"') && str_contains($h, 'id="f-hzv_satz"') && str_contains($h, 'ohne reine HZV-Fälle'), 'auch ohne Regelstand einzutragen');
check($text($tun(['aktion' => 'quartal', 'q' => '2026-3', 'a' => ['faelle_kv' => '980', 'kassenpatienten' => '1500', 'hzv_patienten' => '650', 'hzv_satz' => '97,20']])) === 'Gespeichert.', 'Zahlen zum Quartal');
$h = anfrage('/uebersicht?q=2026-3&k=hzv_pat')['html']; check(str_contains($h, '97,20 €') && str_contains($h, '43,3 %') && str_contains($h, 'HZV laut Nachweis der HÄVG'), 'eigene Zahlen gelten');
// Übersicht: Fachgruppe an der Kachel, Vorjahr gestrichelt, Bereiche; ohne Hinweise-Lieferung weder Patientenkarte noch Kalender, dafür für Admins der Weg dorthin
$h = anfrage($s, null, VOLL)['html']; check(str_contains($h, 'Fachgruppe: 810 je Arzt') && str_contains($h, 'Fachgruppe: 78,11 €') && str_contains($h, 'aw-c-davor') && str_contains($h, 'EBM, HZV und GOÄ') && !str_contains($h, 'Abrechnung prüfen <') && !str_contains($h, 'aw-kal') && !str_contains($h, 'aw-alter') && !str_contains($h, 'kommen mit dem Schalter') && str_contains(anfrage($s)['html'], 'kommen mit dem Schalter'), 'Karten der Übersicht');
$h = anfrage($s, null, 'ansehen')['html']; check(str_contains($h, 'aw-bereiche') && str_contains($h, ' Fälle</strong>') && !str_contains($h, 'je Fall</small>'), 'EBM, HZV und GOÄ ohne Beträge zeigt Fälle'); check(str_contains(anfrage("$s&k=je_kasse", null, VOLL)['html'], 'vg-chip on" href="/auswertung/uebersicht?q=2026-3&amp;k=je_kasse"'), 'weitere Kennzahlen unter dem Diagramm');
// ohne Beträge: kein Euro der Praxis auf keiner Seite, auch nicht versteckt; Admins und Personen mit Recht blenden nur aus
foreach ([$s, "$s&k=umsatz", '/ziffern?q=2026-3', '/ziffern?q=2026-3&b=ebm&v=&z=03230&a=', '/zuschlaege?q=2026-3', '/sicherung'] as $x) { $h = anfrage($x, null, 'ansehen'); check($h['code'] === 200 && !preg_match('/\d €|data-s="|Tsd\. €|Beträge ausblenden|Zahlen aus T2med ohne Zuschläge|Größte Posten|Dazu kommt/', $h['html']), "$x ohne Beträge: " . (preg_match('/.{60}(\d €|data-s="|Tsd\. €|Beträge ausblenden|Summen laut|Größte Posten|Dazu kommt).{30}/s', $h['html'], $m) ? $m[0] : '')); }
$h = anfrage('/ziffern?arzt=MM', null, 'ansehen,betraege')['html']; check(!str_contains($h, 'Nur Zahlen von MM') && !str_contains($h, '>Alle Ärzte</a>') && !str_contains($h, 'arzt='), 'ohne „Zahlen je Arzt“ kein Arzt, auch nicht über die Adresse');
check(str_contains(anfrage('/uebersicht?q=2026-3&h=' . $r['kennung'], null, VOLL)['html'], '<td>MM</td>') && !str_contains(anfrage('/uebersicht?q=2026-3&h=' . $r['kennung'], null, 'ansehen,betraege')['html'], '<td>MM</td>'), 'Einzelheiten je Arzt nur mit Recht');
$a = anfrage('/uebersicht?q=2026-3&k=faelle&betraege=aus&sicht=tabelle', null, VOLL); check($a['code'] === 303 && $a['ort'] === '/auswertung/uebersicht?q=2026-3&k=faelle', 'gemerkt, Adresse wieder sauber: ' . json_encode($a));
$keks = ['cookie' => ['aw_betraege' => 'aus', 'aw_sicht' => 'tabelle']]; $h = anfrage($s, null, VOLL, $keks)['html']; check(str_contains($h, '<section class="card aw-acht">') && str_contains($h, 'aria-checked="true"') && !preg_match('/\d €|Tsd/', $h) && str_contains($h, 'KV-Fälle') && !str_contains($h, 'aw-kachel '), 'Tabelle ohne Beträge');
check(str_contains(anfrage('/ziffern?q=2026-3', null, VOLL, $keks)['html'], 'Beträge sind ausgeblendet.') && !str_contains(anfrage('/ziffern?q=2026-3', null, 'ansehen', $keks)['html'], 'Einblenden</a>'), 'Einblenden nur mit Recht'); check(!str_contains(anfrage($s, null, 'ansehen', ['cookie' => ['aw_betraege' => 'an']])['html'], 'Tsd'), 'ein Cookie ersetzt kein Recht');
$h = anfrage($s, null, VOLL, ['cookie' => ['aw_sicht' => 'tabelle']])['html']; check(preg_match('~>Zusammen, Tsd\. €</a>~', $h) === 1 && substr_count($h, 'class="aw-gruppenzeile"') === 4, 'Tabelle mit vier Gruppen');
$tun(['aktion' => 'quartal', 'q' => '2026-3', 'a' => ['faelle_kv' => '980']], 'admin', $keks); check(Angaben::quartal('2026-3')['hzv_satz'] === 97.2 && !isset(Angaben::quartal('2026-3')['kassenpatienten']), 'ausgeblendetes Feld wird nicht geleert');
$a = $tun(['aktion' => 'marke', 'q' => '2026-3', 'k' => 'faelle', 'ab' => '2026-3', 'text' => 'Neue <b>MFA</b>'], 'ansehen,einlesen'); check($text($a) === 'Marke gesetzt.' && str_starts_with($a['ort'], '/auswertung/uebersicht?q=2026-3&k=faelle') && str_contains($h = anfrage($s . '&k=faelle')['html'], 'Neu: Neue &lt;b&gt;MFA') && !str_contains($h, '<b>MFA'), 'Marke');
check($text($tun(['aktion' => 'marke-weg', 'id' => PraxisherzAuswertung\Marken::alle()[0]['id']], 'einlesen')) === 'Marke gelöscht.' && $text($tun(['aktion' => 'vergleich', 'wert' => '81,40', 'vq' => '2025-4'])) === 'Gespeichert.' && str_contains(anfrage($s . '&k=kv_fall')['html'], '81,40 €') && str_contains($text($tun(['aktion' => 'vergleich', 'wert' => 'x', 'vq' => '2025-4'])), 'Zahl') && $text($tun(['aktion' => 'vergleich', 'wert' => ''])) === 'Gespeichert.', 'eigener Vergleichswert');
check(!str_contains(anfrage($s)['html'], '<h3>Prüfzeit je Arzt') && str_starts_with($text($tun(['aktion' => 'pruefzeit-arzt', 'an' => '1'])), 'Eingeschaltet') && str_contains(anfrage($s, null, VOLL)['html'], '<h3>Prüfzeit je Arzt</h3>') && !str_contains(anfrage($s, null, 'ansehen,betraege')['html'], '<h3>Prüfzeit je Arzt') && str_starts_with($text($tun(['aktion' => 'pruefzeit-arzt', 'an' => '0'])), 'Ausgeschaltet'), 'Prüfzeit je Arzt: ab Werk aus, eigenes Recht');
foreach (['xlsx' => 'PK', 'pdf' => '%PDF'] as $art => $anfang) { check(str_starts_with(($a = anfrage("/uebersicht.$art?q=2026-3", null, 'ansehen'))['html'], $anfang) && anfrage("/uebersicht.$art", null, 'einlesen')['code'] === 403, "Ausgabe $art"); }
check(!str_contains(anfrage('/uebersicht.xlsx?q=2026-3', null, 'ansehen')['html'], 'Zusammen') && str_contains(anfrage('/uebersicht.xlsx?q=2026-3', null, VOLL)['html'], 'Zusammen') && !str_contains(anfrage('/uebersicht.xlsx?q=2026-3', null, VOLL, $keks)['html'], 'Zusammen'), 'Excel richtet sich nach Recht und Schalter');
Einst::weg('quartal:2026-3');

// ---- Vergleich mit der Fachgruppe und Grenzen
require __DIR__ . '/beispiel-pruefstelle.php'; $v = '/ziffern?q=2026-3&ansicht=vergleich';
$pdf = static fn(string $b, string $rechte = 'einlesen', array $s = []): array => ($a = anfrage('/einlesen/pruefstelle', null, $rechte, $s + $kopf, $b)) + ['j' => (array)json_decode($a['html'], true)];
check($pdf(aw_hw0021(), 'ansehen')['code'] === 403 && $pdf(aw_hw0021(), 'einlesen', ['HTTP_X_PRAXISHERZ_CSRF' => 'x'])['code'] === 403 && $pdf(aw_hw0021(), 'einlesen', ['HTTP_SEC_FETCH_SITE' => 'cross-site'])['code'] === 403 && Speicher::zahl('SELECT COUNT(*) FROM pruefstatistik') === 0, 'Prüfungsstelle: Rechte');
$h = anfrage($v, null, 'ansehen')['html']; check(str_contains($h, 'Bundeswerte: Rot gibt es damit nicht') && str_contains($h, '<span class="aw-bund">Bund</span>') && !str_contains($h, 'aw-kasten rot') && !str_contains($h, 'Statistik der Prüfungsstelle einlesen</a>') && !str_contains(anfrage('/hinweise', null, VOLL)['html'], 'Fachgruppe'), 'nur Bundeswerte: kein Rot, kein Hinweis');
$a = $pdf(aw_hw0021()); check($a['code'] === 200 && str_ends_with($a['j']['ziel'], '#pruefstelle') && !preg_match('/Erika|99999/', $a['html']), 'HW0021 über die Seite: ' . $a['html']); check($pdf(aw_hw0024())['code'] === 200 && str_contains($pdf(aw_hw0021())['j']['ziel'], 'ersetzt'), 'HW0024, noch einmal'); check($pdf(aw_hw0021('2/2026', ['summe' => ['20' => 1]]))['code'] === 422 && $pdf('x')['code'] === 422, 'abgelehnt');
$h = anfrage('/einlesen', null, 'einlesen')['html']; check(str_contains($h, 'id="pruefstelle"') && str_contains($h, 'Häufigkeitsstatistik (HW0021)') && str_contains($h, 'data-loeschen="Entfernen?"') && str_contains($h, '.pdf'), 'Bestand der Prüfungsstelle');
$h = anfrage('/ziffern?q=2026-2&ansicht=vergleich', null, VOLL)['html']; check(str_contains($h, 'aw-kasten rot" role="alert"') && str_contains($h, 'Zahlen der Prüfungsstelle.') && str_contains($h, 'Leistungsgruppen') && str_contains($h, 'Alter der Patienten') && str_contains($h, '8.120 €') && !preg_match('/ style="|<script>/', $h), 'genauer Vergleich, auch ohne EBM-Datei dieses Quartals');
$h = anfrage($v, null, VOLL)['html']; check(str_contains($h, 'geschätzt: Werte der Fachgruppe aus dem 2. Quartal 2026') && str_contains($h, 'data-aw-lage="oefter"') && str_contains($h, 'Häufigkeitsstatistik der Prüfungsstelle') && str_contains($h, 'eigene Rechnung') && str_contains($h, 'arzt=MM') && preg_match('~aw-kasten (rot|gelb)~', $h) === 1, 'geschätzter Vergleich');
foreach ([$v, "$v&z=35100", '/ziffern?q=2026-2&ansicht=vergleich', '/ziffern?q=2026-3&ansicht=grenzen', '/ziffern?q=2026-3&ansicht=grenzen&g=35100', '/ziffern?q=2026-3&ansicht=grenzen&g=aok', '/ziffern?q=2026-3&ansicht=grenzen&g=video', '/ziffern?q=2026-3&ansicht=grenzen&g=pruefzeit'] as $x) {
    $h = anfrage($x, null, 'ansehen'); check($h['code'] === 200 && !preg_match('/\d €/', $h['html']) && !str_contains($h['html'], 'arzt=') && !str_contains($h['html'], '<h2>Je Arzt'), "$x ohne Beträge und ohne Ärzte"); check(anfrage($x, null, 'einlesen,patienten')['code'] === 403, "$x nur mit „ansehen“");
}
check(!str_contains(anfrage("$v&arzt=MM", null, 'ansehen,betraege')['html'], 'neben der ganzen Praxis') && str_contains($h = anfrage("$v&arzt=MM", null, VOLL)['html'], 'neben der ganzen Praxis') && !str_contains($h, 'class="tag err"'), 'je Arzt nur mit Recht und ohne Farbe'); check(str_contains(anfrage("$v&z=35100")['html'], 'id="verlauf"') && !str_contains(anfrage("$v&z=%3Cb%3E")['html'], '<b>%3C') && anfrage('/ziffern?ansicht=vergleich&q[]=1&z[]=2&arzt[]=3')['code'] === 200 && anfrage('/ziffern?ansicht=grenzen&g[]=x')['code'] === 200, 'Verlauf, Unfug');
$h = anfrage('/ziffern?q=2026-3&ansicht=grenzen&g=03230', null, VOLL)['html']; check(str_contains($h, 'Umsatz der Ziffer') && str_contains($h, '<h2>Je Arzt</h2>') && str_contains($h, 'Nur zur Information: Die Grenze gilt für die ganze Praxis.') && str_contains($h, 'Das gehört dazu') && str_contains($h, '50,0 je 100'), 'Einzelansicht 03230');
$h = anfrage('/ziffern?q=2026-3&ansicht=grenzen', null, 'ansehen')['html']; check(str_contains($h, 'Feste Grenzen, 3. Quartal 2026') && str_contains($h, 'Gespräche 03230</strong>') && str_contains($h, 'Prüfzeit KV</strong>') && str_contains($h, 'Ohne Höchstzahl: Vergleich mit der Fachgruppe') && str_contains($h, 'Psychosomatik 35100</strong>') && str_contains($h, 'aria-current="true">Alle</a>') && !preg_match('/\d €| style="/', $h), 'alle Grenzen auf einen Blick, ohne Beträge');
$u = anfrage('/uebersicht?q=2026-3', null, 'ansehen')['html']; foreach (['Gespräche 03230</strong>', 'Psychosomatik 35100</strong>'] as $x) check(str_contains($u, $x), "Übersicht zeigt $x");
$h = anfrage('/ziffern?q=2026-3&ansicht=grenzen&g=35110', null, VOLL)['html']; check(str_contains($h, 'Eine feste Höchstzahl gibt es bei der KV nicht') && !str_contains($h, '<span>Grenze</span>') && str_contains($h, 'Fachgruppe'), '35110 ohne Ziel');
check(str_contains(anfrage('/ziffern?q=2026-3&ansicht=grenzen&g=pruefzeit')['html'], 'Ausgeschaltet.') && !str_contains(anfrage('/ziffern?q=2026-3&ansicht=grenzen&g=pruefzeit', null, VOLL)['html'], '<h2>Je Arzt'), 'Prüfzeit je Arzt ab Werk aus');
foreach (['xlsx' => 'PK', 'pdf' => '%PDF'] as $art => $anfang) check(str_starts_with(anfrage("/vergleich.$art?q=2026-3", null, 'ansehen')['html'], $anfang) && anfrage("/vergleich.$art?q=2026-3", null, 'einlesen')['code'] === 403 && anfrage("/vergleich.$art?q=2019-1", null, 'ansehen')['code'] === 404, "Vergleich als $art");
$h = anfrage('/hinweise', null, 'ansehen')['html']; check(str_contains($h, 'Vergleich mit der Fachgruppe') && preg_match('/"stufe":"(err|warn)"/', $h) === 1 && !str_contains($h, '€') && !str_contains(anfrage('/hinweise', null, 'einlesen')['html'], 'Fachgruppe'), 'Zähler: ' . $h);
check($tun(['aktion' => 'warn-gelb', 'gelb' => '40'], VOLL)['code'] === 403 && $text($tun(['aktion' => 'warn-gelb', 'gelb' => '40'])) === 'Gespeichert.' && $text($tun(['aktion' => 'warn-gelb', 'gelb' => '90'])) !== 'Gespeichert.' && str_contains(anfrage('/einstellungen')['html'], '<option value="40" selected>40 % der Schwelle'), 'Gelb nur früher'); Einst::weg('warn_gelb');
check($tun(['aktion' => 'pruefstelle-weg', 'q' => '2026-2', 'art' => 'gruppen'], 'ansehen')['code'] === 403 && $text($tun(['aktion' => 'pruefstelle-weg', 'q' => '2026-2', 'art' => 'gruppen'], 'einlesen')) === 'Entfernt.' && $text($tun(['aktion' => 'pruefstelle-weg', 'q' => '2026-2', 'art' => 'gruppen'], 'einlesen')) === 'Diese Statistik ist nicht mehr da.' && $text($tun(['aktion' => 'pruefstelle-weg', 'q' => '2026-2', 'art' => 'ziffern'], 'einlesen')) === 'Entfernt.', 'entfernen');


// ---- Einstellungen
$h = anfrage('/einstellungen')['html'];
check(substr_count($h, '<details class="fold"') === 10 && str_contains($h, 'Leistungskontrolle von Beschäftigten') && str_contains($h, 'name="name[MM]"') && str_contains($h, 'EBM: 03230') && !str_contains($h, 'name="name[cm]"') && str_contains($h, 'Angaben ohne Gewähr'), 'Einstellungen');
check($text($tun(['aktion' => 'personen', 'name' => ['MM' => 'Dr. Max Muster']])) === 'Gespeichert.' && str_contains(anfrage('/ziffern')['html'], '>Dr. Max Muster</a>'), 'Name statt Kürzel');
check($text($tun(['aktion' => 'hinweise', 'schwelle' => '30', 'mindest' => '50'])) === 'Gespeichert.' && Einst::schwelle() === 30 && str_contains($text($tun(['aktion' => 'hinweise', 'schwelle' => '1', 'mindest' => '50'])), 'Liste'), 'Schwellen');
check($text($tun(['aktion' => 'gruppe', 'id' => 'gespraech', 'name' => 'Gespräche', 'muster' => "EBM: 03230\nPrivat: 1"])) === 'Gespeichert.' && str_contains(anfrage('/ziffern?ansicht=gruppen')['html'], '>Gespräche</a>') && str_contains($text($tun(['aktion' => 'gruppe', 'id' => 'gespraech', 'name' => 'Gespräche', 'muster' => 'xx'])), 'muss mit'), 'Gruppe ändern');
check(str_contains($text($tun(['aktion' => 'gruppe-weg', 'id' => 'gespraech'])), 'Sonstige') && $text($tun(['aktion' => 'gruppen-vorgabe'])) === 'Die Vorgabe gilt wieder.', 'löschen und zurück');
check($text($tun(['aktion' => 'je-benutzer', 'an' => '1'])) !== '' && $pruefen(aw_beispiel('ebm', true))['code'] === 200, 'je Benutzer an');
lies(aw_beispiel('ebm', true), '2026-3', true); $h = anfrage('/ziffern?nutzer=cm')['html']; check(str_contains($h, 'Je Benutzer') && str_contains($h, 'Nur Zahlen von cm') && !str_contains($h, '6.301,55'), 'je Benutzer, nie Beträge');
$tun(['aktion' => 'je-benutzer', 'an' => '0']); check(Speicher::zahl("SELECT COUNT(*) FROM anteile WHERE art = 'benutzer'") === 0 && Speicher::zahl('SELECT COUNT(*) FROM vorschau') === 0, 'aus: gelöscht');
check($text($tun(['aktion' => 'paket', 'fach' => ''])) === 'Gespeichert.' && str_contains(anfrage('/ziffern')['html'], 'HZV AOK_BY_HZV_S15') && str_contains(anfrage('/ziffern?ansicht=gruppen')['html'], 'braucht es Ziffergruppen'), 'ohne Pakete läuft alles weiter');
check(str_contains($text($tun(['aktion' => 'paket', 'fach' => 'x'])), 'Liste'), 'unbekanntes Paket'); praxis();

// ---- Zurückholen, entfernen
$id = (int)Einlesen::aktiv('2026-3', 'ebm')['id']; check(str_contains(anfrage('/einlesen')['html'], 'Vorigen Stand zurückholen') && $text($tun(['aktion' => 'entfernen', 'id' => (string)$id], 'einlesen')) === 'Der vorige Stand gilt wieder.', 'voriger Stand');
$id = (int)Einlesen::aktiv('2026-3', 'ebm')['id']; check($text($tun(['aktion' => 'entfernen', 'id' => (string)$id], 'einlesen')) === 'Entfernt.' && str_contains($text($tun(['aktion' => 'entfernen', 'id' => (string)$id])), 'nicht mehr'), 'entfernt');
check(str_contains(anfrage('/')['html'], 'nicht eingelesen: EBM'), 'sagt, was fehlt');

// ---- Laufendes Quartal
$v = $pruefen(aw_beispiel('ebm', false, 30)); $nehmen(['dateien' => [['id' => $v['j']['id'], 'quartal' => '2026-4']]]);
$h = anfrage('/?q=2026-4')['html']; check(str_contains($h, '4. Quartal 2026 läuft noch, Stand 05.10.') && !str_contains($h, 'Weniger:'), 'läuft noch');
check(str_contains(anfrage('/')['html'], 'aria-current="true">3. Quartal 2026'), 'vorgewählt ist das letzte ganze Quartal');

// ---- Texte aus der Datei bleiben Text; Ganzes nie neben Halbem; Vorquartal nur mit Hinweis
lies("Ziffer;Leistungstext;Anzahl;Summe (€);Arztrolle: <b>X\n<img src=x>;\"<script>alert(1)</script>\";50;5;50\n=1+1;\"' onclick=x\";60;6;60\n01410;Besuch;40;4;40\n", '2024-1');
foreach (['/?q=2024-1', '/ziffern?q=2024-1', '/ziffern?q=2024-1&b=ebm&v=&z=%3Cimg%20src%3Dx%3E&a=', '/einstellungen'] as $s) { $h = anfrage($s)['html']; check(!str_contains($h, '<img src=x') && !str_contains($h, '<script>') && !str_contains($h, "' onclick") && !str_contains($h, '<b>X'), "$s: Text bleibt Text"); }
lies("Ziffer;Leistungstext;Anzahl;Summe (€)\n01410;Besuch;55;5\n", '2024-2'); lies("Vertrag;Ziffer;Leistungstext;Anzahl;Summe\nTK_HZV;1410;Besuch;30;3\nTK_HZV;0000;K;90;0\n", '2024-2');
check(str_contains(anfrage('/?q=2024-2')['html'], 'verglichen mit 1. Quartal 2024, weil das Vorjahr fehlt.'), 'Vorquartal wird gesagt');
$h = anfrage('/ziffern?q=2024-2&ansicht=gruppen')['html']; check(preg_match('~>Besuche</a>.*?<strong>85</strong></td><td class="z muted">–</td>~s', $h) === 1, 'HZV fehlt im früheren Quartal: keine Vergleichszahl für EBM und HZV zusammen');

// ---- Zuschläge: vor dem ersten Regelstand nur eine Warnung
$h = anfrage('/zuschlaege?q=2024-2')['html']; check(str_contains($h, 'Für das 2. Quartal 2024 sind die Abrechnungsregeln nicht geprüft') && !str_contains($h, 'Gesamtschätzung'), 'ohne geprüften Stand nichts gerechnet');
check(str_contains(anfrage('/?q=2024-2')['html'], 'sind die Abrechnungsregeln nicht geprüft'), 'auch auf der Startseite');
$h = anfrage('/zuschlaege?q=2026-4')['html']; check(str_contains($h, 'Zwischenstand.') && str_contains($h, 'Regeln geprüft am 25.12.2026'), 'laufend: Zwischenstand');
// Fehlende Dokumentationen (DMP): Wer die Basis verwaltet, landet gleich bei der Zuordnung, alle anderen auf der Seite mit dem Stand
$vorher = \PraxisherzAuswertung\Angaben::dauerhaft(); \PraxisherzAuswertung\Einst::setzen('angaben', ['programme' => true] + $vorher); $basis = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/auswertung/' => 'Auswertung'], 'ids' => ['/auswertung/' => 'auswertung'], 'admin' => true]))];
check(str_contains(anfrage('/zuschlaege?q=2026-4', null, 'admin', $basis)['html'], 'href="/verwaltung/t2med?reiter=auswertung#zuordnung"') && !str_contains($h = anfrage('/zuschlaege?q=2026-4')['html'], '#zuordnung"') && str_contains($h, 'href="/auswertung/sicherung"'), 'Knopf zu den Dokumentationen'); \PraxisherzAuswertung\Einst::setzen('angaben', $vorher);
heute('2027-01-15'); lies(aw_beispiel('ebm', dazu: true), '2026-4', true); lies(aw_beispiel('hzv'), '2026-4', false);
check((int)Speicher::zeile("SELECT punkte FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND e.quartal = '2026-4' AND ziffer = '03230'")['punkte'] === 39800, 'Punkte aus der Datei');
$h = anfrage('/zuschlaege')['html'];
foreach (['EBM: Dazu kommt voraussichtlich', '<b>03040</b>', 'Bitte eintragen</a>', '/auswertung/einstellungen?q=2026-4#f-labor_fallwert', '/auswertung/zuschlaege?q=2026-4&amp;ansicht=zahlen#f-e-AOK_BY_HZV', '/auswertung/einstellungen?q=2026-4#f-88349', 'nicht der Honorarbescheid', 'Näherung</span>', 'Die 0000 steht 812-mal da', 'Das rechnet Praxisherz nicht', 'Bis dahin ist die Schätzung zu niedrig', '#f-ti_fehlt'] as $t) check(str_contains($h, $t), "Zuschläge: $t");
check(!preg_match('/ style="|<script>|vergessen|verschenk|verlier/i', substr($h, (int)strpos($h, '<header class="seitenkopf"'))), 'keine Inline-Stile, kein Drängen');
check(str_contains($h, 'noch nicht gerechnet') && !preg_match('/Summe [^<]+<\/td><td class="z">0,00/', $h), 'fehlt alles, steht nie 0,00 €');
$h = anfrage('/?q=2026-4')['html']; preg_match('/<h2>Dazu kommt voraussichtlich.*?<\/section>/s', $h, $m); preg_match_all('/<td class="z">(−?[\d.]+)\D*<\/td>/u', $m[0] ?? '', $x); $n = array_map(static fn(string $s): int => (int)strtr($s, ['.' => '', '−' => '-']), $x[1]);
check(count($n) >= 3 && abs(array_sum(array_slice($n, 0, -1)) - end($n)) <= 3 && str_contains($m[0], 'laut Statistik'), 'Startseite: Die Zeilen ergeben zusammen die Gesamtschätzung: ' . json_encode($n));
$h = anfrage('/zuschlaege?q=2026-4&ansicht=voraussetzungen')['html']; check(str_contains($h, 'je Fall mit Versichertenpauschale.') || !str_contains($h, '€ je Fall'), '97009 zählt 2026 nur Versichertenpauschalen');
$h = anfrage('/zuschlaege', null, VOLL)['html']; check(!str_contains($h, 'Bitte eintragen</a>') && str_contains($h, 'Kann ein Admin eintragen') && !str_contains($h, 'Zahlen zum Quartal</a>') && !str_contains(anfrage('/zuschlaege?ansicht=zahlen', null, 'ansehen')['html'], '<form'), 'Eintragen nur Admin');
$h = anfrage('/zuschlaege?ansicht=voraussetzungen', null, 'ansehen')['html'];
check(substr_count($h, 'class="aw-nr"') === 10 && preg_match('/\d+ von 10 erfüllt, \d offen/', $h) === 1 && str_contains($h, '99340 steht in diesem Quartal') && str_contains($h, 'Sicherstellung (97009)') && str_contains($h, 'nötig 25 %') && str_contains($h, 'was wirklich erbracht wurde'), 'Voraussetzungen');
$h = anfrage('/')['html']; check(str_contains($h, 'aw-paarkarten') && substr_count($h, 'erfüllt</span>') + substr_count($h, 'verfehlt</span>') + substr_count($h, 'offen</span>') === 10 && str_contains($h, 'ansicht=voraussetzungen'), 'Karten auf der Startseite');

// ---- Einstellungen und Zahlen zum Quartal
file_put_contents("$dir/verb/auswertung.json", json_encode(['zeiten' => ['woche' => ['sprech' => ['mi' => ['14:00-17:00']]]]]));
$h = anfrage('/einstellungen')['html']; check(str_contains($h, 'id="f-napa"') && str_contains($h, 'id="f-verah_std"') && str_contains($h, 'Mittwoch 15:00 bis 17:00 Uhr') && str_contains($h, 'id="f-punktwert"') && str_contains($h, 'id="f-AOK_BY_HZV-p1a"') && !preg_match('/id="f-(napa|bag|psycho)"[^>]*><option value="">nicht angegeben<\/option><option value="1" selected/', $h) && preg_match('/id="f-napa"[^>]*><option value="">nicht angegeben/', $h) === 1 && preg_match('/id="f-videoabschlag"[^>]* checked/', $h) === 1, 'Vorgaben leer oder nein');
$a = $tun(['aktion' => 'angaben-kv', 'a' => ['aerzte' => '1,5', 'napa' => '1', 'labor_bonus' => '100', 'ti_fehlt' => '0', 'randzeiten' => 'ja', 'verah_std' => '36']]); check($text($a) === 'Gespeichert.' && str_ends_with($a['ort'], '#zuschlaege') && ($d = Angaben::dauerhaft())['aerzte'] === 1.5 && $d['napa'] === true && !isset($d['bag']) && !isset($d['verah_std']), 'Angaben gespeichert, nur die gezeigten Felder');
check($text($tun(['aktion' => 'angaben-hzv', 'a' => ['verah_std' => '36', 'verah_seit' => '', 'verband' => '1']])) === 'Gespeichert.' && ($d = Angaben::dauerhaft())['napa'] === true && $d['verah_std'] === '36', 'HZV lässt die KV-Angaben stehen');
foreach ([['aerzte', '0', '0,25'], ['aerzte', 'zwei', 'Zahl wie'], ['labor_bonus', '120', 'bis 100'], ['randzeiten', 'x', 'Liste']] as [$n, $w, $t]) check(str_contains($text($tun(['aktion' => 'angaben-kv', 'a' => [$n => $w]])), $t), "$n=$w abgelehnt");
$h = anfrage('/zuschlaege?ansicht=zahlen')['html']; check(str_contains($h, 'Zahlen zum 4. Quartal 2026') && str_contains($h, 'id="f-e-AOK_BY_HZV"') && str_contains($h, 'id="f-k1-BKK_BY_HZV"') && !str_contains($h, 'id="f-e-EK_BY_HZV"') && !str_contains($h, 'data-wert='), 'Zahlen: nur Verträge der Praxis, kein Vorschlag ohne Vorquartal');
$a = $tun(['aktion' => 'quartal', 'q' => '2026-4', 'a' => ['e.AOK_BY_HZV' => '1.250', 'k.AOK_BY_HZV' => '900', 'krit_vor' => '6', 'faelle_kv' => '']]); check($text($a) === 'Gespeichert.' && str_contains($a['ort'], 'ansicht=zahlen&q=2026-4') && Angaben::quartal('2026-4') === ['krit_vor' => 6, 'e.AOK_BY_HZV' => 1250, 'k.AOK_BY_HZV' => 900], json_encode(Angaben::quartal('2026-4')));
foreach ([['krit_vor', '11'], ['e.AOK_BY_HZV', '12,5'], ['e.AOK_BY_HZV', '-1'], ['k.AOK_BY_HZV', '1.5']] as [$n, $w]) check(str_contains($text($tun(['aktion' => 'quartal', 'q' => '2026-4', 'a' => [$n => $w]])), 'ganze Zahl') && count(Angaben::quartal('2026-4')) === 3, "$n=$w abgelehnt");
check(str_contains($text($tun(['aktion' => 'quartal', 'q' => '2020-1', 'a' => []])), 'nicht mehr da'), 'nur eingelesene Quartale');
lies(aw_beispiel('ebm', false, 20, dazu: true), '2027-1'); lies(aw_beispiel('hzv', false, 20), '2027-1');
$h = anfrage('/zuschlaege?q=2027-1&ansicht=zahlen')['html']; check(str_contains($h, 'Im 4. Quartal 2026: 1250') && str_contains($h, 'data-wert="1250"') && str_contains($h, 'Gerechnet für 4. Quartal 2026') && preg_match('/id="f-e-AOK_BY_HZV"[^>]* value=""/', $h) === 1 && Angaben::quartal('2027-1') === [], 'Vorquartal nur als Vorschlag');

// ---- Eigene Beträge
$b = $tun(['aktion' => 'betraege', 'teil' => 'kv', 'q' => '2026-4', 'a' => ['88349' => '16', '97009.4' => '5', 'punktwert' => '']]); check($text($b) === 'Gespeichert.' && Angaben::eigene() === ['88349' => ['2026-4' => '16']], 'nur Abweichungen gespeichert: ' . json_encode(Angaben::eigene()));
$h = anfrage('/zuschlaege?q=2026-4')['html']; check(str_contains($h, 'eigener Betrag</span>') && str_contains($h, '704,00 €') && !str_contains($h, '#f-88349"'), 'COVID-Impfung mit eigenem Betrag');
$h = anfrage('/einstellungen?q=2027-1')['html']; check(str_contains($h, 'gilt seit 4. Quartal 2026 weiter, obwohl es neue Regeln gibt') && str_contains($h, 'auf Vorgabe zurück</button>'), 'neuer Stand: Hinweis auf den eigenen Betrag');
check($text($tun(['aktion' => 'betrag-zurueck', 'teil' => 'kv', 'q' => '2027-1', 'schluessel' => '88349'])) === 'Die Vorgabe gilt wieder.' && Angaben::eigene() === ['88349' => ['2026-4' => '16', '2027-1' => null]], 'zurück ab dem neuen Stand, das alte Quartal bleibt');
check(str_contains($text($tun(['aktion' => 'betraege', 'teil' => 'kv', 'q' => '2026-4', 'a' => ['97009.4' => 'viel']])), 'Zahl wie') && str_contains($text($tun(['aktion' => 'betraege', 'teil' => 'kv', 'q' => '2020-1'])), 'keine Regeln'), 'Unsinn abgelehnt');
$h = anfrage('/zuschlaege?q=2026-4')['html']; check(str_contains($h, 'Gesamtschätzung') && str_contains($h, 'Im Vergleich') === false, 'kein Vergleich ohne früheren Stand');
praxis('HE', 'Hessen'); check(str_contains(anfrage('/zuschlaege?q=2026-4')['html'], 'Für Hessen fehlen die Regeln der KV') && str_contains($h = anfrage('/einstellungen')['html'], '<h2>Angaben zur Praxis</h2>') && str_contains($h, 'id="f-aerzte"') && str_contains($h, 'id="f-bag"') && !str_contains($h, '<h2>Zuschläge der KV</h2>') && preg_match('/id="f-(napa|labor_bonus|randzeiten|ti_fehlt|videoabschlag)"/', $h) === 0, 'andere KV: nur Felder, die dort wirken'); praxis();
heute('2027-05-20'); lies(aw_beispiel('ebm', dazu: true), '2027-1', true); lies(aw_beispiel('hzv'), '2027-1', true); lies(aw_beispiel('ebm', false, 40, dazu: true), '2027-2');
check(str_contains(anfrage('/zuschlaege?q=2027-2')['html'], 'Regeln für dieses Quartal nicht geprüft') && str_contains(anfrage('/hinweise')['html'], 'Abrechnungsregeln') && !str_contains(anfrage('/hinweise', null, 'einlesen')['html'], 'Abrechnungsregeln'), 'veralteter Stand: deutliche Warnung, Hinweis an Admins');
check(str_contains(anfrage('/zuschlaege?q=2027-1')['html'], 'Im Vergleich'), 'Vergleich mit dem Vorquartal');
Einst::setzen('aufheben', 3); Einst::setzen('quartal:2020-1', ['krit_vor' => 1]); Einlesen::aufraeumen(); check(Angaben::quartal('2020-1') === [] && Angaben::quartal('2026-4') !== [], 'Zahlen zum Quartal werden mit gelöscht'); Einst::setzen('aufheben', 0); heute('2026-10-05');

// ---- Hinweise der Module, feste Dateien, Haken
check(json_decode(anfrage('/hinweise', null, 'ansehen')['html'], true) === ['hinweise' => []] && anfrage('/hinweise', [])['code'] === 405, 'Hinweise');
check(str_contains(anfrage('/assets/auswertung.css', null, '')['html'], '.aw-zwei') && anfrage('/assets/..%2findex.php')['code'] === 404, 'feste Dateien ohne Recht');
foreach (['install' => 0, 'health' => 0, 'busy' => 0, 'remove' => 0, 'quatsch' => 2] as $was => $soll) { exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/haken.php') . " $was", $aus, $code); check($code === $soll, "Haken $was"); }
$u = json_decode((string)shell_exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/ueberblick.php')), true); check($u['items'][1]['state'] === 'done' && count($u['auskunft']['fristen']) === 4, 'Überblick');
// ---- Hinweise je Patient: eigenes Recht, Startseite, Abarbeiten, keine Patientendaten in Adressen
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php'; require __DIR__ . '/beispiel-patienten.php';
file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); heute('2026-12-20'); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); aw_verzeichnis("$dir/patienten"); praxis();
$an = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['t2med_zahlen' => ['marke' => '', 'hinweise' => 'platz-1']]))]; $aus = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['t2med_zahlen' => ['marke' => '', 'hinweise' => '']]))];
$pat = static fn(string $pfad, string $rechte = 'patienten'): array => anfrage($pfad, null, $rechte, $an);
check(str_contains(anfrage('/', null, 'patienten', $aus)['html'], 'ausgeschaltet') && str_contains($pat('/')['html'], 'der nächsten Sicherung') && str_contains(anfrage('/', null, 'ansehen', $an)['html'], 'Acht Quartale'), 'ohne Lieferung');
$vom = ['PRAXISHERZ_OEFFENTLICH' => 'agent', 'REQUEST_URI' => '/agent/auswertung', 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => 'platz-1', 't2med_zahlen' => ['marke' => '', 'hinweise' => 'platz-1']]))];
$sag = static fn(array $in): array => (array)json_decode(anfrage('/agent', null, '', $vom, (string)json_encode($in + ['lieferung' => 'hinweise']))['html'], true);
$b = $sag(['action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('a', 64), 'marke' => '']);
check(($b['weiter'] ?? false) && $sag(['action' => 'teil', 'lauf' => $b['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung(aw_patienten('2026-12-18'), '2026-12-19T20:00:00Z')[0], $b, 1, 1)]) === ['ok' => true, 'fertig' => true], 'Lieferung über den Eingang des Agents');
$h = $pat('/')['html']; check(str_contains($h, 'Muster, Hanna') && str_contains($h, 'Bisher abgerechnet') && str_contains($h, 'Nur eintragen, was gemacht und dokumentiert ist.') && !str_contains($h, '€') && !str_contains($h, 'mit-icon" href="/auswertung/ziffern"'), 'Patienten ist die Startseite, ohne Beträge und ohne Seiten, für die das Recht fehlt');
preg_match_all('/(?:href|action)="([^"]*)"/', $h, $x); check(preg_match('/Muster|61204|01630|F01/', implode(' ', $x[1])) === 0, 'keine Patientendaten in Adressen');
foreach (['/patienten', '/patienten/suche?g=geriatrie', '/patienten/suche?z=03220&da=1', '/patienten/suche?v=2', '/patienten/suche?i=zoster', '/patienten/suche?n=neu-besuch-mfa', '/patienten/uebersicht', '/patienten/uebersicht?art=nachtrag&wo=kv', '/patienten?r=ebm-chroniker-fehlt&b=quartal', '/patienten/listen', '/patienten/listen?l=chroniker&g=weg', '/patienten/chroniker.csv?g=weg', '/patienten/listen?l=dmp', '/patienten/listen?l=hzv', '/patienten/regeln'] as $s) { check($pat($s)['code'] === 200, $s); check(anfrage($s, null, 'ansehen,einlesen', $an)['code'] === 403, "$s nur mit eigenem Recht"); }
check(!str_contains(anfrage('/', null, 'ansehen', $an)['html'], 'Muster, Hanna') && str_contains(anfrage('/uebersicht', null, 'ansehen,patienten', $an)['html'], 'Acht Quartale') && str_contains($pat('/uebersicht', 'ansehen,patienten,einlesen')['html'], '/auswertung/einlesen"') && $pat('/uebersicht')['code'] === 303, 'Übersicht daneben');
foreach (['/?q[]=1&k[]=1', '/patienten?b[]=1&p[]=1&r[]=1', '/patienten/suche?g[]=1&z[]=1', '/patienten/uebersicht?art[]=1&wo[]=1', '/patienten/listen?l[]=1&g[]=1', '/patienten/chroniker.csv?g[]=1', '/ziffern?ansicht[]=1&g[]=1'] as $s) check(in_array($pat($s, 'ansehen,patienten')['code'], [200, 303], true), "Liste statt Text in der Adresse: $s");
check($tun(['aktion' => 'hinweis-geprueft', 'q' => '2026-4', 'b' => ['1'], 'p' => ['1'], 'regel' => ['1']], 'patienten', $an)['code'] === 303, 'Liste statt Text im Formular');
check(str_contains($pat('/patienten/suche?z=<b>')['html'], 'role="alert"') && !str_contains($pat('/patienten/suche?z=%3Cb%3E')['html'], '<b>') && !str_contains($pat('/patienten/regeln')['html'], 'role="switch"') && str_contains($pat('/patienten/regeln', 'admin')['html'], 'role="switch"') && str_contains($pat('/patienten/regeln')['html'], 'Nicht prüfbar, weil'), 'Eingaben und Regeln');
$suche = static fn(string $t, string $rechte = 'patienten', array $s = []): array => anfrage('/patienten/finden', null, $rechte, $s + $an + $kopf, (string)json_encode(['text' => $t, 'b' => 'quartal']));
check(json_decode($suche('probst')['html'], true)['zahl'] === 1 && str_contains($suche('01630')['html'], 'Muster, Hanna') && $suche('probst', 'ansehen')['code'] === 403 && $suche('probst', 'patienten', ['HTTP_X_PRAXISHERZ_CSRF' => 'x'])['code'] === 403, 'Suche');
// Eine Zeile je Hinweis, Je Regel mit Beträgen nur mit Recht, Voraussetzungen mit Klick auf genau deren Ziffern
check(str_contains($h, '<span class="tag err">Gestrichen</span><span class="aw-z">01630</span>') && str_contains($h, '<p class="aw-anzahl">Ein Hinweis</p>') && str_contains($h, 'aria-label="Geprüft"') && str_contains($h, 'aria-label="Aufgabe anlegen"'), 'eine Zeile je Hinweis');
$ue = $pat('/patienten/uebersicht')['html']; $ub = $pat('/patienten/uebersicht', 'patienten,betraege')['html'];
check(str_contains($ue, 'r=ebm-chroniker-fehlt') && !str_contains($ue, '€') && !str_contains($ue, 'data-eu') && !preg_match('/Muster, |61204/', $ue) && str_contains($ub, 'data-eu') && str_contains($ub, 'noch nie abgerechnet haben') && str_contains($pat('/patienten?r=ebm-chroniker-fehlt&b=quartal')['html'], 'Alle zeigen'), 'Je Regel');
preg_match('/name="ziffer" value="(neu-[a-z0-9-]+)"/', $ue, $w); check($tun(['aktion' => 'ziffer-weg', 'q' => '2026-4', 'ziffer' => $w[1]], 'ansehen,einlesen', $an)['code'] === 403 && $text($tun(['aktion' => 'ziffer-weg', 'q' => '2026-4', 'ziffer' => $w[1]], 'patienten', $an)) === 'Ausgeblendet.' && str_contains($pat('/patienten/uebersicht')['html'], 'Machen wir nicht (1)') && $text($tun(['aktion' => 'ziffer-wieder', 'q' => '2026-4', 'ziffer' => $w[1]], 'patienten', $an)) === 'Steht wieder da.' && $text($tun(['aktion' => 'ziffer-weg', 'q' => '2026-4', 'ziffer' => 'neu-x'], 'patienten', $an)) === 'Diesen Eintrag gibt es nicht mehr.', 'Machen wir nicht');
$zu = $pat('/zuschlaege?q=2026-4', 'ansehen,patienten')['html']; check(str_contains($zu, 'q=2026-4&amp;v=2">Ein Patient ansehen') || str_contains($zu, 'q=2026-4&v=2">Ein Patient ansehen'), 'Voraussetzung 2 mit Klick'); check(!str_contains($pat('/zuschlaege?q=2026-4', 'ansehen')['html'], '/patienten/suche?q='), 'ohne Recht kein Klick');
check(str_contains($pat('/patienten/suche?v=2')['html'], 'Probst, Ilse') && str_contains($pat('/patienten/suche?v=9')['html'], 'gibt es in diesem Quartal nicht') && !str_contains($pat('/patienten/suche?v=1')['html'], 'href="/verwaltung/hausbesuche?neu=1') && str_contains(anfrage('/patienten/suche?v=1', null, 'patienten', $an + ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/auswertung/' => 'Auswertung'], 'ids' => ['/auswertung/' => 'auswertung'], 'basis' => ['hausbesuche']]))])['html'], 'button secondary mit-icon" href="/verwaltung/hausbesuche?neu=1'), 'Suche zur Voraussetzung');
$ch = $pat('/patienten/listen?l=chroniker&g=weg')['html']; preg_match_all('/(?:href|action)="([^"]*)"/', $ch, $x); check(str_contains($ch, 'Schablone, Petra') && str_contains($ch, 'nur bei medizinischem Anlass') && str_contains($ch, 'data-print') && str_contains($ch, 'data-pk-nummer="61926"') && preg_match('/Schablone|61926/', implode(' ', $x[1])) === 0, 'Chroniker'); check(str_contains($pat('/patienten/chroniker.csv?g=weg')['html'], '"Schablone";"Petra"'), 'CSV');
preg_match('/name="p" value="([0-9a-f]{20})"/', $h, $p); preg_match('/name="regel" value="([a-z0-9-]+)"/', $h, $g); $post = ['aktion' => 'hinweis-geprueft', 'q' => '2026-4', 'b' => 'quartal', 'p' => $p[1], 'regel' => $g[1]];
check($tun($post, 'ansehen,einlesen', $an)['code'] === 403 && $tun(['aktion' => 'regel', 'regel' => $g[1], 'an' => '0'], 'patienten', $an)['code'] === 403, 'Schritte nur mit Recht');
$z = $tun($post, 'patienten', $an); check($text($z) === 'Geprüft.' && !str_contains($z['ort'], $p[1]) && str_contains($pat('/patienten?b=fertig')['html'], 'Muster, Hanna'), 'geprüft, der nächste Patient kommt'); check($text($tun($post, 'patienten', $an)) === 'Dieser Hinweis ist schon erledigt.', 'schon erledigt');
check($text($tun(['aktion' => 'hinweis-wieder'] + $post, 'patienten', $an)) === 'Wieder offen.' && $text($tun(['q' => '2025-1'] + $post, 'patienten', $an)) === 'Diesen Hinweis gibt es nicht mehr.', 'wieder öffnen, fremdes Quartal');
check($text($tun(['aktion' => 'suche-merken', 'q' => '2026-4', 'g' => 'geriatrie', 'name' => 'Geriatrie offen'], 'patienten', $an)) === 'Suche gemerkt.' && str_contains($pat('/patienten/suche')['html'], 'Geriatrie offen'), 'Suche merken');
check($text($tun(['aktion' => 'regel', 'regel' => $g[1], 'an' => '0', 'auf' => 'r-1'], 'admin', $an)) === 'Ausgeschaltet.' && $text($tun(['aktion' => 'regel-angaben', 'genehmigung' => ['haut'], 'eigene' => ['dmp' => '99100']], 'admin', $an)) === 'Gespeichert.', 'Regel und Angaben');
// Patientenkarte in den anderen Modulen: nur dass es etwas gibt, und nur mit Recht
$karte = static fn(string $rechte): string => anfrage('/patient-karte', null, $rechte, $an + $kopf, (string)json_encode(['patient' => ['nummer' => '61377']]))['html'];
check(str_contains($karte('patienten'), 'Abrechnung prüfen') && !str_contains($karte('patienten'), '35100') && !str_contains($karte('ansehen,einlesen'), 'Abrechnung prüfen'), 'Patientenkarte');
check(str_contains(anfrage('/hinweise', null, 'patienten', $an)['html'], 'Patienten prüfen') && preg_match('/Muster|61204|01630/', anfrage('/hinweise', null, 'patienten', $an)['html']) === 0, 'Hinweis nur als Zahl');
// „Nicht mehr bei uns“: fehlt in den Listen, ein Satz nennt die Zahl, der Umschalter zeigt sie; Nummern stehen nie in Adressen
$h = $pat('/patienten/suche?z=03220')['html']; check(str_contains($h, 'Vorlage, Renate') && !str_contains($h, 'aw-weg') && !str_contains($h, 'Ohne Termin') && !str_contains($h, 'id="aw-uebergabe"'), 'Suche vorher');
(new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET weg = 'pin' WHERE nummer = '61703'");
$h = $pat('/patienten/suche?z=03220')['html']; check(!str_contains($h, 'Vorlage, Renate') && str_contains($h, 'Ein Patient, der nicht mehr bei Ihnen ist') && str_contains($h, 'aus=1'), 'ausgelassen mit Satz');
$h = $pat('/patienten/suche?z=03220&aus=1')['html']; check(str_contains($h, 'Vorlage, Renate') && str_contains($h, 'Dabei: Ein Patient'), 'auch Ausgelassene');
foreach (['/patienten', '/patienten/listen?l=dmp', '/patienten/listen?l=hzv'] as $s) check($pat($s)['code'] === 200 && $pat($s . (str_contains($s, '?') ? '&' : '?') . 'aus=1')['code'] === 200, "$s mit Ausgelassenen");
check(str_contains($pat('/einstellungen', 'admin')['html'], 'id="termine"') && $tun(['aktion' => 'termine', 'an' => '1'], 'patienten', $an)['code'] === 403 && $text($tun(['aktion' => 'termine', 'an' => '1'], 'admin', $an)) !== '', 'Termine einschalten nur Admin');
// ---- Haftungssatz: auf jeder Seite genau einmal, auch im Fuß beim Drucken; Land ohne eigene Pakete
$satz = PraxisherzAuswertung\Ansicht::HAFTUNG; $seiten = ['/uebersicht', '/ziffern', '/ziffern?ansicht=vergleich', '/ziffern?ansicht=grenzen', '/zuschlaege', '/zuschlaege?ansicht=zahlen', '/zuschlaege?ansicht=voraussetzungen', '/einlesen', '/sicherung', '/einstellungen', '/patienten', '/patienten/uebersicht', '/patienten/suche?g=palliativ', '/patienten/listen', '/patienten/listen?l=hzv', '/patienten/listen?l=chroniker&sort=alt&ot=1&aus=1', '/patienten/suche?z=03220&aus=1', '/patienten/suche?i=grippe', '/patienten/regeln'];
// Jede Seite und jeder Export des Moduls gehört in diesen Test; Exporte prüfen kennzahlen.php, fachgruppe.php und patienten.php
$router = (string)file_get_contents(dirname(__DIR__) . '/public/index.php'); check(preg_match('/\$recht = str_starts_with.*/', $router, $m) === 1, 'Liste der Seiten im Router'); preg_match_all("~'(/[a-z][a-z/-]*)'~", $m[0], $m);
$da = array_map(static fn(string $s): string => explode('?', $s)[0], $seiten); check(count($m[1]) > 8 && array_diff($m[1], $da) === [], 'Seiten ohne Prüfung des Haftungssatzes: ' . implode(', ', array_diff($m[1], $da)));
preg_match_all("~'(/[a-z/]+\.(?:csv|xlsx|pdf))'~", $router, $m); $aus = array_values(array_unique($m[1])); sort($aus); check($aus === ['/patienten/chroniker.csv', '/uebersicht.pdf', '/uebersicht.xlsx', '/vergleich.pdf', '/vergleich.xlsx'], 'Exporte: ' . implode(', ', $aus));
$holen = static function () use ($seiten, $satz, $an): array { $aus = []; foreach ($seiten as $s) { $a = anfrage($s, null, 'admin', $an); check($a['code'] === 200 && substr_count($a['html'], $satz) === 1, "$s: Haftungssatz " . $a['code'] . ' ' . substr_count($a['html'], $satz)); $aus[$s] = $a['html']; } return $aus; };
$by = $holen(); foreach ([['/ziffern?ansicht=grenzen', 'Psychosomatik AOK'], ['/patienten/listen', 'HZV ohne Kontakt'], ['/einstellungen', 'Noch nicht festgelegt']] as [$a, $b]) check(str_contains($by[$a], $b), "$a: $b fehlt: " . substr(strip_tags($by[$a]), -900)); check(str_contains($by['/ziffern?ansicht=grenzen'], 'Psychosomatik AOK') && str_contains($by['/patienten/listen'], 'HZV ohne Kontakt') && str_contains($by['/einstellungen'], 'Noch nicht festgelegt. Bis dahin gelten alle') && !str_contains($by['/einstellungen'], 'Bundesland hat sich geändert'), 'Bayern: alles da');
check(!str_contains((string)json_encode(anfrage('/hinweise', null, 'admin', $an)['html']), 'Gewähr'), 'nicht in den Hinweisen für die Startseite');
$tun(['aktion' => 'paket', 'fach' => 'hausarzt', 'mit_vertraegen' => '1', 'vertrag' => ['TK_HZV', 'GIBTSNICHT']], 'admin', $an); check(Einst::vertraege() === ['TK_HZV'], 'Verträge gewählt'); $h = anfrage('/patienten/regeln', null, 'admin', $an)['html']; check(!str_contains($h, 'value="hzv-aok') && !str_contains($h, 'AOK Bayern:</strong>') && str_contains($by['/patienten/regeln'], 'value="hzv-aok') && !str_contains(anfrage('/ziffern?ansicht=grenzen', null, 'admin', $an)['html'], 'Psychosomatik AOK'), 'abgewählt: seine Regeln und Grenzen sind weg');
check(str_contains($h, 'Module und Geräte für die HZV') && str_contains($h, 'value="abi"') && !str_contains($h, 'value="heimvertrag"'), 'Module und Geräte: nur die der gewählten Verträge');
$verb = (string)file_get_contents("$dir/verb/auswertung.json"); $x = json_decode($verb, true); $x['zeiten']['feiertage'] = ['land' => 'HE', 'land_name' => 'Hessen'] + ($x['zeiten']['feiertage'] ?? []); file_put_contents("$dir/verb/auswertung.json", json_encode($x));
check(str_contains(anfrage('/einstellungen', null, 'admin', $an)['html'], 'Das Bundesland hat sich geändert: Hessen.') && Einst::land() === 'BY', 'anderes Bundesland: erst fragen'); check($tun(['aktion' => 'land'], 'ansehen', $an)['code'] === 403 && $text($tun(['aktion' => 'land'], 'admin', $an)) === 'Umgestellt auf Hessen.' && Einst::land() === 'HE', 'umgestellt');
$he = $holen(); check(str_contains($he['/einstellungen'], 'Für dieses Bundesland gibt es noch kein HZV-Paket.') && str_contains($he['/einstellungen'], 'Für Hessen fehlen die Regeln der KV'), 'ein ruhiger Satz');
// Quellen und die Kürzel aus der eigenen Datei dürfen stehen bleiben
$inhalt = static fn(string $h): string => (string)preg_replace('~<script\b.*?</script>|Quelle: [^<]*|[A-Z_]+_HZV(_S\d+)?~s', '', substr($h, (int)strpos($h, '<header class="seitenkopf"')));
foreach ($he as $s => $h) check(!preg_match('/Arztkontakte \\(0000\\)|Fallwert HZV|Psychosomatik HZV/', $inhalt($h), $m), "$s in Hessen ohne HZV-Paket: " . ($m[0] ?? ''));
foreach ($he as $s => $h) check(preg_match('/AOK Bayern|BKK|IKK|KVB|Bayern|97010|97009/', $inhalt($h), $m) === 0, "$s in Hessen: " . ($m[0] ?? '') . ' … ' . substr($inhalt($h), max(0, (int)strpos($inhalt($h), $m[0] ?? '') - 120), 260));
check(preg_match('/wo=hzv/', $he['/patienten'] . $he['/patienten/uebersicht']) === 0 && preg_match('/wo=hzv/', $by['/patienten/uebersicht']) === 1 && str_contains($he['/uebersicht'], 'HZV') && !str_contains($he['/patienten/listen'], 'HZV ohne Kontakt') && !str_contains($he['/ziffern?ansicht=grenzen'], 'Psychosomatik AOK'), 'HZV-Umsatz als Summe bleibt, Listen und Grenzen nicht');
$x['zeiten']['feiertage'] = ['land' => 'BY', 'land_name' => 'Bayern'] + $x['zeiten']['feiertage']; file_put_contents("$dir/verb/auswertung.json", json_encode($x)); $tun(['aktion' => 'land'], 'admin', $an); check(Einst::vertraege() === ['TK_HZV'], 'zurück in Bayern: die Wahl gilt wieder'); Einst::weg('vertraege');
// Über die KV abgerechnet, obwohl eingeschrieben: überall KV, nie eine HZV-Zeile, die es nicht gab
$neu = ['nr' => '61999', 'faelle' => [['q' => '2026-4', 'b' => 'ebm', 'v' => '', 'l' => [['2026-12-17', 1, ['03003', '03220', '89111'], 'persoenlich']], 'd' => [], 'gesichert' => false, 'schein' => 'eigen'], ['q' => '2026-4', 'b' => 'hzv', 'v' => 'AOK_BY_HZV', 'l' => [['2026-10-05', 1, ['0000'], 'persoenlich']], 'd' => [], 'gesichert' => false]], 'dauer' => [], 'letzte' => new stdClass(), 'hzv' => [['AOK_BY_HZV', 'aktiv', '2024-1']]];
$b = $sag(['action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('b', 64), 'marke' => '']); check(($x = $sag(['action' => 'teil', 'lauf' => $b['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung([...aw_patienten('2026-12-18'), $neu], '2026-12-20T05:00:00Z')[0], $b, 1, 1)])) === ['ok' => true, 'fertig' => true], 'zweite Lieferung: ' . json_encode([$b, $x]));
$h = $pat('/patienten?r=hzv-kranz-kv&b=quartal&wo=kv')['html']; $bisher = substr($h, (int)strpos($h, 'Bisher abgerechnet'));
check(str_contains($h, 'über die KV abgerechnet. Gehört das zur HZV?') && str_contains($h, 'KV · 17.12.') && !str_contains($h, 'HZV · 17.12.'), 'Kranz: der Hinweis nennt die KV');
foreach (['03003', '03220', '89111'] as $zi) { preg_match_all('~<strong>' . $zi . '</strong>.*?</tr>~s', $bisher, $m); check(count($m[0]) === 1 && str_contains($m[0][0], '<small>KV</small>') && str_contains($m[0][0], 'prüfen'), "$zi steht einmal, bei der KV"); }
$x = $pat('/patienten/uebersicht')['html']; check(str_contains($x, 'r=hzv-kranz-kv') && preg_match('~wo=kv[^"]*r=hzv-kranz-kv|r=hzv-kranz-kv[^"]*wo=kv~', $x) === 1, 'Je Regel: über die KV');
// Ausgeschaltet: mit der nächsten Anfrage ist alles weg, gleich von wem
$da = is_file("$dir/daten/patient/patient.db"); $c = anfrage('/hinweise', null, 'ansehen', $aus)['code']; clearstatcache();
check($da && $c === 200 && !is_file("$dir/daten/patient/patient.db") && !is_file("$dir/daten/pflege.an"), 'ausgeschaltet: sofort gelöscht');

echo "Auswertung, Seiten: ok\n";
