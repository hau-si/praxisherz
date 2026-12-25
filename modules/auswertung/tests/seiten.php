<?php
declare(strict_types=1);
// Seiten des Moduls: Router, Rechte, Sitzungsschutz, Einlesen über die Seite, Hinweise. Jede Anfrage in einem eigenen Prozess mit open_basedir wie im Betrieb.
if (($argv[1] ?? '') === 'anfrage') {
    $a = json_decode(base64_decode($argv[3]), true); $dir = $argv[2];
    $_SERVER = $a['server'] + $_SERVER; $_GET = $a['get']; $_POST = $a['post'];
    require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', $_SERVER, "$dir/verb", "$dir/schluessel");
    register_shutdown_function(static function (): void { echo "\n@@" . json_encode(['code' => http_response_code() ?: 200, 'ort' => $GLOBALS['aw_ort'] ?? '']); });
    require dirname(__DIR__) . '/public/index.php';
    exit;
}
require __DIR__ . '/hilfe.php';
use PraxisherzAuswertung\{Angaben, Einlesen, Einst, Regeln, Speicher, Vergleich, Gruppen};

$dir = einrichten(); $wurzel = dirname(__DIR__, 3);
const CSRF = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';
/** @return array{code:int, ort:string, html:string} */
function anfrage(string $pfad, ?array $post = null, string $rechte = 'admin', array $server = [], ?string $koerper = null): array {
    global $dir, $wurzel;
    parse_str((string)parse_url($pfad, PHP_URL_QUERY), $get);
    $a = ['server' => $server + ['REQUEST_METHOD' => $post === null && $koerper === null ? 'GET' : 'POST', 'REQUEST_URI' => '/auswertung' . $pfad, 'PRAXISHERZ_PFAD' => '/auswertung', 'PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_NAME' => 'Dr.%20Erika%20Beispiel', 'PRAXISHERZ_ROLLE' => $rechte === 'admin' ? 'admin' : 'mitarbeiter',
        'PRAXISHERZ_RECHTE' => $rechte === 'admin' ? '' : $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/auswertung/' => 'Auswertung', '/tasks/' => 'Aufgaben'], 'ids' => ['/auswertung/' => 'auswertung', '/tasks/' => 'tasks']]))], 'get' => $get, 'post' => $post ?? []];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', "open_basedir=$dir:$wurzel", __FILE__, 'anfrage', $dir, base64_encode((string)json_encode($a))], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PRAXISHERZ_AUSWERTUNG_JETZT' => (string)getenv('PRAXISHERZ_AUSWERTUNG_JETZT')]);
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
check(str_contains($h, 'data-aw-frage hidden') && str_contains($h, '<option value="2026-3" selected>3. Quartal 2026') && str_contains($h, '4. Quartal 2026 (läuft noch)') && str_contains($h, '<option value="hausarzt" selected>') && str_contains($h, '<option value="-">Bitte wählen') && str_contains($h, 'EBM-Ziffern'), 'erste Seite zum Einlesen: Frage, Quartal vorgewählt');
file_put_contents("$dir/verb/auswertung.json", json_encode(['zeiten' => ['feiertage' => ['tage' => [['datum' => '2027-01-06', 'name' => 'Heilige Drei Könige'], ['datum' => '2026-08-15', 'name' => 'Mariä Himmelfahrt']]]]]));
check(str_contains(anfrage('/einlesen')['html'], '<option value="BY" selected>Bayern'), 'Bayern an den Feiertagen vorgeschlagen');

// ---- Einlesen
$a = $pruefen("Ziffer;Leistungstext;Anzahl;Summe (€);Name\n1;x;1;1;Mustermann\n"); check($a['code'] === 422 && str_contains($a['j']['error'], 'Patienten') && !str_contains($a['html'], 'Mustermann'), 'Patientenliste abgelehnt');
$e = $pruefen(aw_beispiel('ebm')); check($e['code'] === 200 && $e['j']['art'] === 'EBM' && $e['j']['zeilen'] === 35 && count($e['j']['lagen']) === 21 && !str_contains($e['html'], '03230'), 'Vorschau: ' . $e['html']);
check($nehmen(['dateien' => [['id' => $e['j']['id'], 'quartal' => '2026-3']]])['code'] === 422 && $nehmen(['fach' => 'hausarzt', 'hzv' => '-', 'dateien' => [['id' => $e['j']['id'], 'quartal' => '2026-3']]])['code'] === 422, 'beim ersten Mal: Fachrichtung und Bundesland nötig');
check($nehmen(['fach' => 'hausarzt', 'hzv' => 'BY', 'dateien' => [['id' => 'weg', 'quartal' => '2026-3']]])['code'] === 422 && !Einst::gefragt(), 'scheitert das Übernehmen, bleibt auch die Wahl offen');
$x = $nehmen(['fach' => 'hausarzt', 'hzv' => 'BY', 'dateien' => [['id' => $e['j']['id'], 'quartal' => '2026-3'], ['id' => $pruefen(aw_beispiel('hzv'))['j']['id'], 'quartal' => '2026-3'], ['id' => $pruefen(aw_beispiel('goae'))['j']['id'], 'quartal' => '2026-3']]], 'ansehen,einlesen');
check($x['code'] === 200 && preg_match('#^/auswertung/\?q=2026-3&lauf=[0-9a-f]{16}$#', $x['j']['ziel']) === 1 && Einst::fach() === 'hausarzt' && Einst::hzv() === 'BY', $x['html']);
check(!str_contains(anfrage('/einlesen')['html'], 'data-aw-frage'), 'gefragt wird nur einmal');

// ---- Start ohne Vergleich
$h = anfrage(substr($x['j']['ziel'], 11))['html'];
check(str_contains($h, 'Noch kein Vergleich') && str_contains($h, '3. Quartal 2025') && str_contains($h, 'Größte Posten') && str_contains($h, 'Summen laut Statistik') && str_contains($h, 'Rückgängig</button>') && !str_contains($h, 'Das läuft gut') && str_contains($h, 'ohne HZV-Grundpauschalen'), 'ohne Vergleich trotzdem sinnvoll');
check(str_contains($h, 'AOK Bayern') && str_contains($h, '>IGeL<') && str_contains($h, 'KVB I-III') && str_contains($h, 'Arztkontakte (0000): 1.665') && !preg_match('/HZV-Patienten:|99999990/', $h), 'Summen je Vertrag und Abrechnungsart');
foreach (['ebm', 'hzv', 'goae'] as $art) lies(aw_beispiel($art, true), '2025-3');

// ---- Start mit Vergleich
$h = anfrage('/', null, 'ansehen')['html'];
check(str_contains($h, 'verglichen mit 3. Quartal 2025') && str_contains($h, 'Das sollten Sie ansehen') && str_contains($h, 'Das läuft gut') && str_contains($h, 'Eingelesen am 05.10.2026') && str_contains($h, 'Den Grund zeigt die Zahl nicht. In T2med') && str_contains($h, 'data-aw-aufgabe') && str_contains($h, 'Alle zusammen'), 'Überblick');
check(!preg_match('/vergessen|verlieren|verpasst/i', strip_tags(substr($h, (int)strpos($h, '<main')))) && !preg_match('/ style="|<script>/', $h), 'keine Vorwürfe, keine Inline-Stile');
check(!str_contains(anfrage('/', null, 'ansehen', ['PRAXISHERZ_MENUE' => rawurlencode('{"apps":{"/auswertung/":"Auswertung"},"ids":{"/auswertung/":"auswertung"}}')])['html'], 'data-aw-aufgabe'), 'ohne das Modul Aufgaben kein Knopf');
$w = new Vergleich('2026-3', new Gruppen()); $r = array_values(array_filter(Regeln::fuer($w), static fn(array $x): bool => $x['titel'] === 'Weniger: Hausärztliches Gespräch'))[0];
$h = anfrage('/?q=2026-3&h=' . $r['kennung'])['html']; check(str_contains($h, '<h2>Hausärztliches Gespräch (03230)</h2>') && preg_match('~<td>MM</td><td class="z"><strong>157</strong></td><td class="z muted">249</td>.*?−37 %~s', $h) === 1 && str_contains($h, 'Geprüft, ist in Ordnung</button>'), 'Einzelheiten je Arzt');
$a = $tun(['aktion' => 'geprueft', 'kennung' => $r['kennung'], 'q' => '2026-3'], 'ansehen'); check($a['code'] === 303 && $text($a) === 'Als geprüft vermerkt.', json_encode($a));
$h = anfrage('/?q=2026-3&h=' . $r['kennung'], null, 'ansehen')['html']; check(str_contains($h, 'Geprüft (1)') && str_contains($h, 'Geprüft, ist in Ordnung: Dr. Erika Beispiel, 05.10.2026') && str_contains($h, 'Aufheben</button>'), 'Vermerk');
$a = $tun(['aktion' => 'geprueft-weg', 'kennung' => $r['kennung'], 'q' => '2026-3'], 'ansehen'); check(str_contains($a['ort'], 'h=' . $r['kennung']) && Regeln::geprueft() === [], 'aufgehoben');

// ---- Aktionen: Recht, CSRF, fremde Seite, Meldung nur mit Unterschrift
foreach (['paket', 'hinweise', 'personen', 'je-benutzer', 'gruppe', 'gruppe-weg', 'gruppen-vorgabe', 'aufbewahrung', 'angaben-kv', 'angaben-hzv', 'betraege', 'betrag-zurueck', 'quartal', 'zurueck', 'entfernen', 'unbekannt'] as $x) check($tun(['aktion' => $x], 'ansehen')['code'] === 403, "$x nicht mit „ansehen“");
check($tun(['aktion' => 'paket'], 'ansehen,einlesen')['code'] === 403 && $tun(['aktion' => 'geprueft', 'kennung' => $r['kennung'], 'q' => '2026-3'], 'einlesen')['code'] === 403 && $tun(['aktion' => 'hinweise'], 'admin', ['HTTP_SEC_FETCH_SITE' => 'cross-site'])['code'] === 403, 'fremd');
$a = $tun(['aktion' => 'geprueft', 'kennung' => $r['kennung'], 'q' => '2026-3', 'praxisherz-csrf' => 'x']); check(str_contains($text($a), 'Sitzung abgelaufen') && Regeln::geprueft() === [], 'ohne CSRF nichts');
check(!str_contains(anfrage('/?ok=Gefaelscht&s=x')['html'], 'Gefaelscht'), 'fremde Meldung nicht gezeigt');

// ---- Ziffern
$h = anfrage('/ziffern', null, 'ansehen')['html'];
check(substr_count($h, '<tr data-b=') === count($w->zeilen) && str_contains($h, 'data-aw-stark') && str_contains($h, '<option value="v:AOK_BY_HZV_S15">HZV AOK Bayern</option>') && str_contains($h, '<option value="a:KVB I-III">Privat, KVB I-III</option>') && str_contains($h, 'deutlich weniger') && str_contains($h, '4.898,47 €'), 'Tabelle');
check(str_contains($h, 'data-suche="1410 1410 01410 ') && str_contains($h, 'data-suche="01410 1410 01410 '), 'mit und ohne führende Null zu finden');
$h = anfrage('/ziffern?arzt=MM')['html']; check(str_contains($h, 'Nur Zahlen von MM') && !str_contains($h, '4.898,47 €') && str_contains($h, 'data-n="157"'), 'je Arzt ohne Beträge');
$h = anfrage('/ziffern?ansicht=gruppen')['html']; check(str_contains($h, '>Geriatrie</a>') && preg_match('~EBM 120 · HZV AOK Bayern 26 · HZV BKK 11~', $h) === 1 && str_contains($h, '>Sonstige</a>'), 'Leistung über alle Verträge');
$h = anfrage('/ziffern?q=2026-3&b=ebm&v=&z=03230&a=')['html']; check(str_contains($h, 'id="verlauf"') && str_contains($h, '3/2025') && str_contains($h, '6.301,55 €'), 'Verlauf');
check(!str_contains(anfrage('/ziffern?b=ebm&z=%3Cscript%3E')['html'], '<script>') && anfrage('/ziffern?q[]=1&arzt[]=x&z[]=y')['code'] === 200, 'Unfug in der Adresse');
check(str_contains(anfrage('/ziffern?nutzer=cm')['html'], '>Alle Ärzte</a>') && !str_contains(anfrage('/ziffern?nutzer=cm')['html'], 'Je Benutzer'), 'je Benutzer ab Werk aus');

// ---- Einstellungen
$h = anfrage('/einstellungen')['html'];
check(substr_count($h, '<details class="fold"') === 8 && str_contains($h, 'Leistungskontrolle von Beschäftigten') && str_contains($h, 'name="name[MM]"') && str_contains($h, 'EBM: 03230') && !str_contains($h, 'name="name[cm]"') && str_contains($h, 'Angaben ohne Gewähr'), 'Einstellungen');
check($text($tun(['aktion' => 'personen', 'name' => ['MM' => 'Dr. Max Muster']])) === 'Gespeichert.' && str_contains(anfrage('/ziffern')['html'], '>Dr. Max Muster</a>'), 'Name statt Kürzel');
check($text($tun(['aktion' => 'hinweise', 'schwelle' => '30', 'mindest' => '50'])) === 'Gespeichert.' && Einst::schwelle() === 30 && str_contains($text($tun(['aktion' => 'hinweise', 'schwelle' => '1', 'mindest' => '50'])), 'Liste'), 'Schwellen');
check($text($tun(['aktion' => 'gruppe', 'id' => 'gespraech', 'name' => 'Gespräche', 'muster' => "EBM: 03230\nPrivat: 1"])) === 'Gespeichert.' && str_contains(anfrage('/ziffern?ansicht=gruppen')['html'], '>Gespräche</a>') && str_contains($text($tun(['aktion' => 'gruppe', 'id' => 'gespraech', 'name' => 'Gespräche', 'muster' => 'xx'])), 'muss mit'), 'Gruppe ändern');
check(str_contains($text($tun(['aktion' => 'gruppe-weg', 'id' => 'gespraech'])), 'Sonstige') && $text($tun(['aktion' => 'gruppen-vorgabe'])) === 'Die Vorgabe gilt wieder.', 'löschen und zurück');
check($text($tun(['aktion' => 'je-benutzer', 'an' => '1'])) !== '' && $pruefen(aw_beispiel('ebm', true))['code'] === 200, 'je Benutzer an');
lies(aw_beispiel('ebm', true), '2026-3', true); $h = anfrage('/ziffern?nutzer=cm')['html']; check(str_contains($h, 'Je Benutzer') && str_contains($h, 'Nur Zahlen von cm') && !str_contains($h, '6.301,55'), 'je Benutzer, nie Beträge');
$tun(['aktion' => 'je-benutzer', 'an' => '0']); check(Speicher::zahl("SELECT COUNT(*) FROM anteile WHERE art = 'benutzer'") === 0 && Speicher::zahl('SELECT COUNT(*) FROM vorschau') === 0, 'aus: gelöscht');
check($text($tun(['aktion' => 'paket', 'fach' => '', 'hzv' => ''])) === 'Gespeichert.' && str_contains(anfrage('/ziffern')['html'], 'HZV AOK_BY_HZV_S15') && str_contains(anfrage('/ziffern?ansicht=gruppen')['html'], 'braucht es Ziffergruppen'), 'ohne Pakete läuft alles weiter');
check(str_contains($text($tun(['aktion' => 'paket', 'fach' => 'x', 'hzv' => ''])), 'Liste'), 'unbekanntes Paket'); Einst::paketeSetzen('hausarzt', 'BY');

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
$h = anfrage('/zuschlaege?q=2026-3')['html']; check(str_contains($h, 'Für das 3. Quartal 2026 sind die Abrechnungsregeln nicht geprüft') && !str_contains($h, 'Gesamtschätzung'), 'ohne geprüften Stand nichts gerechnet');
check(str_contains(anfrage('/?q=2026-3')['html'], 'sind die Abrechnungsregeln nicht geprüft'), 'auch auf der Startseite');
$h = anfrage('/zuschlaege?q=2026-4')['html']; check(str_contains($h, 'Zwischenstand.') && str_contains($h, 'Regeln geprüft am 25.12.2026'), 'laufend: Zwischenstand');
heute('2027-01-15'); lies(aw_beispiel('ebm', dazu: true), '2026-4', true); lies(aw_beispiel('hzv'), '2026-4', false);
check((int)Speicher::zeile("SELECT punkte FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND e.quartal = '2026-4' AND ziffer = '03230'")['punkte'] === 39800, 'Punkte aus der Datei');
$h = anfrage('/zuschlaege')['html'];
foreach (['EBM: Dazu kommt voraussichtlich', '<b>03040</b>', 'Bitte eintragen</a>', '/auswertung/einstellungen?q=2026-4#f-labor_fallwert', '/auswertung/zuschlaege?q=2026-4&amp;ansicht=zahlen#f-e-AOK_BY_HZV', '/auswertung/einstellungen?q=2026-4#f-88349', 'nicht der Honorarbescheid', 'Näherung</span>', 'Die 0000 steht 812-mal da', 'Das rechnet Praxisherz nicht', 'Bis dahin ist die Schätzung zu niedrig', '#f-ti_fehlt'] as $t) check(str_contains($h, $t), "Zuschläge: $t");
check(!preg_match('/ style="|<script>|vergessen|verschenk|verlier/i', substr($h, (int)strpos($h, '<header class="seitenkopf"'))), 'keine Inline-Stile, kein Drängen');
check(str_contains($h, 'noch nicht gerechnet') && !preg_match('/Summe [^<]+<\/td><td class="z">0,00/', $h), 'fehlt alles, steht nie 0,00 €');
$h = anfrage('/?q=2026-4')['html']; preg_match('/<h2>Dazu kommt voraussichtlich.*?<\/section>/s', $h, $m); preg_match_all('/<td class="z">(−?[\d.]+)\D*<\/td>/u', $m[0] ?? '', $x); $n = array_map(static fn(string $s): int => (int)strtr($s, ['.' => '', '−' => '-']), $x[1]);
check(count($n) >= 4 && abs(array_sum(array_slice($n, 0, -1)) - end($n)) <= 3 && str_contains($m[0], 'laut Statistik'), 'Startseite: Die Zeilen ergeben zusammen die Gesamtschätzung: ' . json_encode($n));
$h = anfrage('/zuschlaege?q=2026-4&ansicht=voraussetzungen')['html']; check(str_contains($h, 'je Fall mit Versichertenpauschale.') || !str_contains($h, '€ je Fall'), '97009 zählt 2026 nur Versichertenpauschalen');
$h = anfrage('/zuschlaege', null, 'ansehen')['html']; check(!str_contains($h, 'Bitte eintragen</a>') && str_contains($h, 'Kann ein Admin eintragen') && !str_contains($h, 'Zahlen zum Quartal</a>') && !str_contains(anfrage('/zuschlaege?ansicht=zahlen', null, 'ansehen')['html'], '<form'), 'Eintragen nur Admin');
$h = anfrage('/zuschlaege?ansicht=voraussetzungen', null, 'ansehen')['html'];
check(substr_count($h, 'class="aw-nr"') === 10 && preg_match('/\d+ von 10 erfüllt, \d offen/', $h) === 1 && str_contains($h, '99340 steht in diesem Quartal') && str_contains($h, 'Sicherstellung (97009)') && str_contains($h, 'nötig 25 %') && str_contains($h, 'was wirklich erbracht wurde'), 'Voraussetzungen');
$h = anfrage('/')['html']; check(str_contains($h, 'aw-paarkarten') && substr_count($h, 'erfüllt</span>') + substr_count($h, 'verfehlt</span>') + substr_count($h, 'offen</span>') === 10 && str_contains($h, 'ansicht=voraussetzungen'), 'Karten auf der Startseite');

// ---- Einstellungen und Zahlen zum Quartal
file_put_contents("$dir/verb/auswertung.json", json_encode(['zeiten' => ['woche' => ['sprech' => ['mi' => ['14:00-17:00']]]]]));
$h = anfrage('/einstellungen')['html']; check(str_contains($h, 'id="f-napa"') && str_contains($h, 'id="f-verah_std"') && str_contains($h, 'Mittwoch 15:00 bis 17:00 Uhr') && str_contains($h, 'id="f-punktwert"') && str_contains($h, 'id="f-AOK_BY_HZV-p1a"') && !preg_match('/id="f-(napa|bag|psycho)"[^>]* checked/', $h) && preg_match('/id="f-videoabschlag"[^>]* checked/', $h) === 1, 'Vorgaben leer oder nein');
$a = $tun(['aktion' => 'angaben-kv', 'a' => ['aerzte' => '1,5', 'napa' => '1', 'labor_bonus' => '100', 'ti_fehlt' => '0', 'randzeiten' => 'ja', 'verah_std' => '36']]); check($text($a) === 'Gespeichert.' && str_ends_with($a['ort'], '#zuschlaege') && ($d = Angaben::dauerhaft())['aerzte'] === 1.5 && $d['napa'] === true && $d['bag'] === false && !isset($d['verah_std']), 'Angaben gespeichert, nur die gezeigten Felder');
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
Einst::paketeSetzen('hausarzt', 'BY', ''); check(str_contains(anfrage('/zuschlaege?q=2026-4')['html'], 'Für Ihre KV gibt es noch keine Regeln') && str_contains(anfrage('/einstellungen')['html'], 'keine Regeln für Ihre KV'), 'andere KV'); Einst::paketeSetzen('hausarzt', 'BY', 'BY');
heute('2027-05-20'); lies(aw_beispiel('ebm', dazu: true), '2027-1', true); lies(aw_beispiel('hzv'), '2027-1', true); lies(aw_beispiel('ebm', false, 40, dazu: true), '2027-2');
check(str_contains(anfrage('/zuschlaege?q=2027-2')['html'], 'Regeln für dieses Quartal nicht geprüft') && str_contains(anfrage('/hinweise')['html'], 'Abrechnungsregeln') && !str_contains(anfrage('/hinweise', null, 'einlesen')['html'], 'Abrechnungsregeln'), 'veralteter Stand: deutliche Warnung, Hinweis an Admins');
check(str_contains(anfrage('/zuschlaege?q=2027-1')['html'], 'Im Vergleich'), 'Vergleich mit dem Vorquartal');
Einst::setzen('aufheben', 3); Einst::setzen('quartal:2020-1', ['krit_vor' => 1]); Einlesen::aufraeumen(); check(Angaben::quartal('2020-1') === [] && Angaben::quartal('2026-4') !== [], 'Zahlen zum Quartal werden mit gelöscht'); Einst::setzen('aufheben', 0); heute('2026-10-05');

// ---- Hinweise der Module, feste Dateien, Haken
check(json_decode(anfrage('/hinweise', null, 'ansehen')['html'], true) === ['hinweise' => []] && anfrage('/hinweise', [])['code'] === 405, 'Hinweise');
check(str_contains(anfrage('/assets/auswertung.css', null, '')['html'], '.aw-zwei') && anfrage('/assets/..%2findex.php')['code'] === 404, 'feste Dateien ohne Recht');
foreach (['install' => 0, 'health' => 0, 'busy' => 0, 'remove' => 0, 'quatsch' => 2] as $was => $soll) { exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/haken.php') . " $was", $aus, $code); check($code === $soll, "Haken $was"); }
$u = json_decode((string)shell_exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/ueberblick.php')), true); check($u['items'][1]['state'] === 'done' && count($u['auskunft']['fristen']) === 3, 'Überblick');
echo "Auswertung, Seiten: ok\n";
