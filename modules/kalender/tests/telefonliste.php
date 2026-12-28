<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Telefonliste: Reihenfolge, Pause, zwei am selben Patienten (auch wirklich gleichzeitig), neue Zeit antippen, Rückgängig, Nummern, Seiten, Druck, Rechte, nichts vom Patienten in Meldung und Stand.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 10:02 Uhr. Mit „rufen“ aufgerufen beansprucht der Prozess eine Zeile, mit „neu“ vergibt er eine Zeit.
if (in_array($argv[1] ?? '', ['rufen', 'neu'], true)) {
    require __DIR__ . '/hilfe.php';
    [, $was, $dir, $id, $login, $start] = $argv;
    PraxisherzKalender\Speicher::$data = "$dir/daten"; PraxisherzKalender\Zeit::$jetzt = uhr('2027-01-12', '10:02');
    PraxisherzPatienten::$ordner = "$dir/patienten"; $k = modul($dir);
    PraxisherzKalender\Speicher::zahl('SELECT COUNT(*) FROM termine');
    while (microtime(true) < (float)$start) usleep(200);
    if ($was === 'rufen') echo json_encode(PraxisherzKalender\Telefonliste::rufen((int)$id, $login, ucfirst($login) . ' Muster'));
    else try { echo json_encode(PraxisherzKalender\Telefonliste::vergeben($k, (int)$id, (int)$argv[7], (int)$argv[6], 0, bin2hex(random_bytes(16)), null, $login, ucfirst($login) . ' Muster')); }
    catch (\RuntimeException | \InvalidArgumentException $e) { echo json_encode(['fehler' => $e->getMessage()]); }
    exit;
}
require __DIR__ . '/seitenhilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Absage, Aktionen, Anliegen, Ausfall, Belegt, Besetzung, Hinweise, Nachricht, Online, Pflege, Rueckgaengig, Speicher, Tagesplan, Telefonliste, Terminarten, Termine, Zeit};

foreach (['patienten', 'meldungen', 'homepage', 'telefon', 'personal'] as $o) @mkdir("$dir/$o", 0770);
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']], 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Anliegen::$austausch = "$dir/telefon"; Besetzung::$ordner = "$dir/personal";
Zeit::$jetzt = uhr('2027-01-12', '10:02');
// Otto und Ida haben dieselbe Festnetznummer, Tom gar keine, Max bekommt eine SMS
foreach ([['13', 'Otto', 'Muster', '1950-05-05', '', ['030 5550001']], ['14', 'Ida', 'Muster', '1952-06-06', '', ['030 5550001', '030 5550002']], ['15', 'Tom', 'Beispiel', '1990-02-02', '', []], ['4711', 'Max', 'Mustermann', '1970-04-01', '0170 1234567', []]] as [$n, $vn, $nn, $g, $h, $t])
    Verzeichnis::speichern(0, ['nummer' => $n, 'vorname' => $vn, 'nachname' => $nn, 'geburt' => $g, 'handy' => $h, 'email' => '', 'tel' => $t], 'patient');
$p = static fn(string $n, string $vn, string $nn, string $g): array => ['nummer' => $n, 'vorname' => $vn, 'nachname' => $nn, 'geburtsdatum' => $g];
$OTTO = $p('13', 'Otto', 'Muster', '1950-05-05'); $IDA = $p('14', 'Ida', 'Muster', '1952-06-06'); $TOM = $p('15', 'Tom', 'Beispiel', '1990-02-02');
$GLOBALS['kal_test_modul'] = $k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$B = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']);
Terminarten::zeitenSpeichern($k, $B, ['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
$tu = static fn(array $in, string $login = 'carla'): array => Aktionen::tun($k, $in, $login, ucfirst($login) . ' Muster');
$neu = static fn(string $tag, string $uhr, array $patient, array $mehr = []): int => Termine::vergeben($k, $mehr + ['terminart' => $B, 'beginn' => uhr($tag, $uhr), 'patient' => $patient, 'handy' => '', 'schon' => 1], 'Carla')['id'];
$ausfall = static function (array $q = ['wann' => 'heute']) use (&$k, $tu): int {
    $v = Ausfall::vorschau($k, $q); $ids = array_column($v['termine'], 'id');
    $tu(['aktion' => 'ausfall-eintragen', 'marke' => bin2hex(random_bytes(16)), 'von' => (string)$v['von'], 'bis' => (string)$v['bis'], 'wer' => (string)$v['wer'], 'sperren' => '1', 'weiter' => $v['weiter'], 'vertretung' => $v['vertretung'], 'gezeigt' => implode(',', $ids), 'ids' => array_map('strval', $ids)]);
    return (int)Speicher::zeile('SELECT MAX(id) AS m FROM ausfaelle')['m'];
};
$zeile = static fn(int $termin): array => (array)Speicher::zeile('SELECT l.* FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile WHERE x.termin = ?', [$termin]);
$namen = static fn(string $b = 'anrufen', string $s = ''): array => array_map(static fn(array $z): string => $z['t']['patient']['vorname'], Telefonliste::zeilen($k, $b, $s));
$schritt = static fn(int $termin, string $was, array $mehr = [], string $login = 'carla'): array => $tu($mehr + ['aktion' => 'tl-schritt', 'id' => (string)$zeile($termin)['id'], 'fassung' => (string)$zeile($termin)['fassung'], 'was' => $was, 'kennung' => bin2hex(random_bytes(16)), 'notiz' => ''], $login);

// ==== Reihenfolge, Zahlen, Nummern ========================================================================================
$tom = $neu('2027-01-12', '11:40', $TOM); $otto = $neu('2027-01-12', '11:00', $OTTO, ['anlass' => 'Kontrolle', 'notiz' => 'nüchtern']); $ida = $neu('2027-01-12', '11:50', $IDA); $max = $neu('2027-01-12', '11:20', MAX, ['handy' => '0170 1234567']);
$ottoZwei = $neu('2027-01-12', '11:10', $OTTO);
$a = $ausfall();
check($namen() === ['Otto', 'Ida', 'Tom'], 'frühester Termin zuerst, gleiche Nummer gleich darunter, wer eine SMS bekommt, fehlt: ' . json_encode($namen()));
check(Telefonliste::bereiche() === ['anrufen' => 3, 'spaeter' => 0, 'alle' => 4, 'ohne' => 4] && Telefonliste::zahlen() === ['offen' => 3, 'heute' => 3, 'fertig' => 0, 'alle' => 3, 'sagen' => 0], json_encode([Telefonliste::bereiche(), Telefonliste::zahlen()]));
$z = Telefonliste::zeilen($k, 'anrufen');
check(count($z[0]['termine']) === 2 && $z[0]['t']['uhr'] === '11:00' && array_column($z[0]['auch'], 'name') === ['Muster, Ida'] && $z[2]['auch'] === [], 'ein Patient, eine Zeile mit beiden Terminen; wer dieselbe Nummer hat, steht dabei');
check(count($z[0]['nummern']['liste']) === 1 && count($z[1]['nummern']['liste']) === 2 && $z[2]['nummern'] === ['liste' => [], 'ungeprueft' => false], 'Nummern: ' . json_encode(array_column($z, 'nummern')));
check($namen('alle', 'mus tom') === [] && $namen('alle', 'muster') === ['Otto', 'Ida', 'Max'] && $namen('anrufen', 'beispiel tom') === ['Tom'], 'Suche über alle: ' . json_encode($namen('alle', 'muster')));

// ==== Anrufen gehört einer Person =========================================================================================
$r = Telefonliste::rufen($zeile($otto)['id'], 'carla', 'Carla Muster');
check($r['gut'] && $r['text'] === '', 'beansprucht');
$r = Telefonliste::rufen($zeile($otto)['id'], 'dora', 'Dora Muster');
check(!$r['gut'] && $r['text'] === 'Carla Muster ruft gerade an (seit 10:02).', $r['text']);
check(Telefonliste::rufen($zeile($otto)['id'], 'carla', 'Carla Muster')['gut'], 'sie selbst noch einmal');
check(Telefonliste::rufen($zeile($otto)['id'], 'dora', 'Dora Muster', true)['gut'] && $zeile($otto)['ruft_login'] === 'dora', 'trotzdem');
Telefonliste::rufen($zeile($tom)['id'], 'dora', 'Dora Muster');
check($zeile($otto)['ruft_login'] === '' && $zeile($tom)['ruft_login'] === 'dora', 'wer den nächsten anruft, gibt den vorigen frei');
Zeit::$jetzt += Telefonliste::RUFT; check(Telefonliste::rufen($zeile($tom)['id'], 'carla', 'Carla Muster')['gut'], 'nach fünf Minuten wieder frei'); Zeit::$jetzt -= Telefonliste::RUFT;
$s = Telefonliste::stand('carla')[(string)$zeile($tom)['id']];
check($s['ich'] && !$s['fremd'] && $s['satz'] === 'keine Handynummer' && Telefonliste::stand('dora')[(string)$zeile($tom)['id']]['satz'] === 'Carla Muster ruft gerade an (seit 10:07) · keine Handynummer' && !preg_match('/Otto|Ida|Tom|Mustermann|5550|1950/', json_encode(Telefonliste::stand('carla'))), 'Stand ohne Patient und Nummer');
// Wirklich gleichzeitig: genau eine bekommt die Zeile
Speicher::tun("UPDATE telefonliste SET ruft_login = '', ruft_name = '', ruft_seit = 0");
$gleich = static function (array $prozesse) use (&$dir): array {
    $start = (string)(microtime(true) + 0.6); $l = [];
    foreach ($prozesse as [$was, $id, $login, $mehr]) { $l[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', __FILE__, $was, $dir, (string)$id, $login, $start, ...array_map('strval', $mehr)], [1 => ['pipe', 'w']], $r), $r[1]]; }
    return array_map(static function (array $x): array { $o = (array)json_decode((string)stream_get_contents($x[1]), true); proc_close($x[0]); return $o; }, $l);
};
$r = $gleich([['rufen', $zeile($otto)['id'], 'carla', []], ['rufen', $zeile($otto)['id'], 'dora', []], ['rufen', $zeile($otto)['id'], 'emma', []]]);
check(count(array_filter(array_column($r, 'gut'))) === 1 && count(array_filter($r, static fn(array $x): bool => str_contains($x['text'], ' ruft gerade an (seit 10:02).'))) === 2, 'drei gleichzeitig: ' . json_encode($r));
Speicher::tun("UPDATE telefonliste SET ruft_login = '', ruft_name = '', ruft_seit = 0");

// ==== Nicht erreicht: später ==============================================================================================
$alt = (string)$zeile($tom)['fassung'];
check($schritt($tom, 'nicht', ['notiz' => 'Anrufbeantworter'])[0] === 'Nicht erreicht. Der Patient steht jetzt unter „Später“.' && $namen() === ['Otto', 'Ida'] && $namen('spaeter') === ['Tom'], 'Später');
$tu(['aktion' => 'tl-schritt', 'id' => (string)$zeile($tom)['id'], 'fassung' => $alt, 'was' => 'nicht', 'notiz' => '']);
check((int)$zeile($tom)['versuche'] === 1, 'Doppelklick zählt einmal');
check($zeile($tom)['notiz'] !== '' && !str_contains($zeile($tom)['notiz'], 'Anruf') && Telefonliste::zeilen($k, 'spaeter')[0]['notiz'] === 'Anrufbeantworter', 'Notiz verschlüsselt');
Zeit::$jetzt += 901; check($namen('spaeter') === [] && $namen() === ['Otto', 'Ida', 'Tom'], 'nach 15 Minuten wieder unter „Anrufen“'); Zeit::$jetzt -= 901;
$schritt($otto, 'nicht'); Zeit::$jetzt = uhr('2027-01-12', '10:08'); check(in_array('Otto', $namen(), true), 'der Termin ist in weniger als einer Stunde: schon nach fünf Minuten'); Zeit::$jetzt = uhr('2027-01-12', '10:02');
check(scheitert(fn() => $tu(['aktion' => 'tl-schritt', 'id' => (string)$zeile($ida)['id'], 'fassung' => '999', 'was' => 'erreicht']), InvalidArgumentException::class, 'veraltet') === 'Jemand hat hier gerade etwas geändert. Bitte noch einmal ansehen.' && $zeile($ida)['stand'] === 'offen', 'veraltete Seite ändert nichts');

// ==== Neuer Termin: eine Zeit antippen ====================================================================================
$z = Telefonliste::zeilen($k, 'anrufen', 'muster ida')[0];
$frei = Telefonliste::zeiten($z, PraxisherzKalender\Oeffnung::paket($k), 4);
check(count($frei) === 4 && $frei[0]['tag'] === '2027-01-13' && $frei[0]['uhr'] === '08:00', 'erst nach dem Ausfall: ' . json_encode(array_column($frei, 'uhr')));
check(array_column(Telefonliste::zeiten($z, PraxisherzKalender\Oeffnung::paket($k), 12, '2027-01-18'), 'tag')[0] === '2027-01-18', 'andere Zeit ab einem Tag');
[$m, $ziel] = $schritt($otto, 'neu:' . uhr('2027-01-13', '08:00') . ':0', ['notiz' => 'kommt gern']);
$n = (int)Speicher::zeile('SELECT neu FROM ausfall_termine WHERE termin = ?', [$otto])['neu']; $t = Termine::eins($k, $n);
check(str_starts_with($m, 'Neuer Termin vergeben.') && $ziel === '/telefonliste' && $t['stand'] === 'gebucht' && $t['terminart'] === $B && $t['name'] === 'Muster, Otto' && $t['anlass'] === 'Kontrolle' && $t['notiz'] === 'nüchtern', "gleicher Patient, gleiche Terminart, alle Angaben: $m");
check($zeile($otto)['stand'] === 'offen' && $zeile($ottoZwei)['id'] === $zeile($otto)['id'], 'sein zweiter Termin ist noch offen: die Zeile bleibt');
$schritt($ottoZwei, 'neu:' . uhr('2027-01-13', '08:10') . ':0');
check($zeile($otto)['stand'] === 'termin' && $zeile($otto)['wer'] === 'Carla Muster' && !in_array('Otto', $namen(), true), 'jetzt fertig');
check(scheitert(fn() => $schritt($otto, 'erreicht', [], 'dora'), InvalidArgumentException::class, 'fertig') === 'Carla Muster hat hier schon einen Termin vergeben: Mi 13.01., 08:00 Uhr.', 'die andere erfährt, was schon geschah');
// Rückgängig: der neue Termin geht, die Zeile steht wieder da
check($tu(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']])[0] === 'Zurückgenommen. Der Patient steht wieder in der Telefonliste.' && $zeile($otto)['stand'] === 'offen' && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = '2027-01-13' AND stand = 'gebucht'") === 1, 'Rückgängig');
// Doppelklick und zwei gleichzeitig auf dieselbe Zeit
$kennung = bin2hex(random_bytes(16)); $f = ['kennung' => $kennung];
$schritt($ottoZwei, 'neu:' . uhr('2027-01-13', '08:20') . ':0', $f);
check($schritt($ottoZwei, 'neu:' . uhr('2027-01-13', '08:20') . ':0', $f)[0] === 'Dieser Termin steht schon da.', 'Doppelklick');
$r = $gleich([['neu', $zeile($ida)['id'], 'carla', [uhr('2027-01-14', '08:00'), $zeile($ida)['fassung']]], ['neu', $zeile($tom)['id'], 'dora', [uhr('2027-01-14', '08:00'), $zeile($tom)['fassung']]]]);
check(count(array_filter($r, static fn(array $x): bool => isset($x['id']))) === 1 && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE beginn = ? AND stand = 'gebucht'", [uhr('2027-01-14', '08:00')]) === 1, 'dieselbe Zeit gleichzeitig: genau einer bekommt sie: ' . json_encode($r));
$verloren = isset($r[0]['id']) ? $tom : $ida; $gewonnen = $verloren === $tom ? $ida : $tom;
check(str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), 'nicht mehr frei') && $zeile($verloren)['stand'] === 'offen' && $zeile($gewonnen)['stand'] === 'termin', 'der andere bleibt offen');
check(str_starts_with(scheitert(fn() => $schritt($verloren, 'neu:' . uhr('2027-01-14', '08:00') . ':0'), Belegt::class, 'belegt'), 'Diese Zeit ist nicht mehr frei'), 'Meldung');

// ==== Abhaken, Behalten, wer eine Nachricht hat ===========================================================================
check($schritt($verloren, 'erreicht')[0] === 'Von der Liste genommen.' && Telefonliste::zahlen()['offen'] === 0 && $namen() === [], 'Erreicht, kein neuer Termin');
check($tu(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']])[0] === 'Zurückgenommen. Der Patient steht wieder in der Telefonliste.' && $zeile($verloren)['stand'] === 'offen', 'Rückgängig');
$schritt($verloren, 'kommt'); check(Termine::eins($k, $verloren)['stand'] === 'gebucht' && $zeile($verloren)['stand'] === 'kommt' && Ausfall::stehtNoch() === [], 'Doch behalten: der Termin steht wieder und wird nicht noch einmal angemahnt');
check($namen('ohne') === ['Max'], 'ohne neuen Termin: ' . json_encode($namen('ohne')));
// Max ruft an, bevor seine SMS hinausging: neuer Termin am Telefon, die Absage-SMS geht nicht mehr
$person = (int)Speicher::zeile('SELECT person FROM termine WHERE id = ?', [$max])['person'];
check($tu(['aktion' => 'tl-dazu', 'ausfall' => (string)$a, 'person' => (string)$person])[1] === '/telefonliste?z=' . $zeile($max)['id'] . '#z' . $zeile($max)['id'] && $zeile($max)['ruft_login'] === 'carla' && $namen() === ['Max'], 'Rückruf: Zeile öffnen');
$schritt($max, 'neu:' . uhr('2027-01-14', '08:30') . ':0');
Zeit::$jetzt += 181; Absage::lauf($k);
check((glob("$dir/ausgang/*.json") ?: []) === [] && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND stand IN ('wartet', 'gesendet')", [$max]) === 0, 'keine Absage-SMS mehr, wer am Telefon schon einen neuen Termin hat');
Zeit::$jetzt -= 181;
check(scheitert(fn() => $tu(['aktion' => 'tl-dazu', 'ausfall' => (string)$a, 'person' => (string)$person]), InvalidArgumentException::class, 'schon') === 'Dieser Patient hat schon einen neuen Termin.', 'kein zweites Mal');
// Vergeben über die normale Seite hakt die Zeile auch ab
$fall = $neu('2027-01-15', '09:00', $TOM); $b = $ausfall(['wann' => 'tag', 'von' => '2027-01-15']);
check(in_array('Tom', $namen(), true), 'zweiter Ausfall'); $neu('2027-01-18', '09:00', $TOM); check($zeile($fall)['stand'] === 'termin' && !in_array('Tom', $namen(), true), 'über „Termin vergeben“: Zeile fertig');

// Nach „Länger weg“ zwei Zeilen für denselben Patienten: Die offene steht in der Liste, auch wenn die andere jünger und fertig ist
$x = $neu('2027-02-01', '10:00', $TOM); $ausfall(['wann' => 'tag', 'von' => '2027-02-01']); $schritt($x, 'erreicht', [], 'dora');
$c = (int)Speicher::zeile('SELECT ausfall FROM ausfall_termine WHERE termin = ?', [$x])['ausfall']; $y = $neu('2027-02-02', '10:00', $TOM); $v = Ausfall::vorschau($k, ['laenger' => (string)$c, 'wann' => 'eigen', 'von_tag' => '2027-02-01', 'bis_tag' => '2027-02-02']); check(array_column($v['termine'], 'id') === [$y], 'nur der neue Tag');
$tu(['aktion' => 'ausfall-eintragen', 'marke' => bin2hex(random_bytes(16)), 'von' => (string)$v['von'], 'bis' => (string)$v['bis'], 'wer' => '0', 'laenger' => (string)$c, 'sperren' => '1', 'weiter' => 'link', 'gezeigt' => (string)$y, 'ids' => [(string)$y]]); $schritt($y, 'erreicht');
check($zeile($x)['id'] < $zeile($y)['id'] && !in_array('Tom', $namen(), true), 'beide fertig');
$tu(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'dora')['id']], 'dora'); $z = Telefonliste::zeilen($k, 'anrufen');
check(in_array('Tom', $namen(), true) && array_column(array_values(array_filter($z, static fn(array $r): bool => $r['t']['patient']['vorname'] === 'Tom'))[0]['termine'], 'id') === [$x], 'die ältere ist wieder offen und nennt nur ihren Termin'); $schritt($x, 'erreicht');

// ==== Seiten ==============================================================================================================
$frisch = $neu('2027-01-12', '11:30', $p('15', 'Tom', 'Beispiel', '1990-02-02'), ['einschieben' => '1']); $eins = $neu('2027-01-12', '11:15', $OTTO, ['einschieben' => '1', 'anlass' => '<b>x</b>']);
$h = anfrage('/telefonliste')['html'];
check(str_contains($h, '2 Termine stehen noch in einer Zeit, in der niemand da ist.') && substr_count($h, 'value="ausfall-auch"') === 2 && !str_contains(anfrage('/telefonliste', null, 'kalender')['html'], 'value="ausfall-auch"') && substr_count(anfrage('/telefonliste', null, 'kalender')['html'], 'value="ausfall-behalten"') === 2, 'dazugekommen: absagen nur mit Recht, behalten jeder');
foreach ([$frisch, $eins] as $x) check($text($tun(['aktion' => 'ausfall-auch', 'id' => (string)$x, 'seite' => 'telefonliste'])) === 'Auch dieser Termin ist abgesagt.', 'Auch absagen');
check($text($tun(['aktion' => 'ausfall-auch', 'id' => (string)$eins], 'kalender')) === 'Dafür fehlt das Recht.', 'Recht');
$a = anfrage('/telefonliste', null, 'kalender'); $h = $a['html'];
check($a['code'] === 200 && str_contains($h, '<h1>Telefonliste</h1>') && str_contains($h, 'Muster, Otto') && str_contains($h, '&lt;b&gt;x') && str_contains($h, '„Ihr Termin heute um 11:15 Uhr entfällt leider.“') && !str_contains($h, '<b>x') && str_contains($h, 'Zuerst fragen, wer am Apparat ist.') && str_contains($h, 'Bitte rufen Sie die Praxis Dr. Beispiel zurück.'), 'Liste');
check(!preg_match('/ style="| onclick=/', $h) && !preg_match('/krank|Ausfall/i', strip_tags((string)preg_replace('~<script.*?</script>~s', '', $h))), 'keine Stile im HTML; nichts über den Grund');
check(preg_match('/name="was" value="neu:(\d+):0">(Mi 13\.01\.) 08:\d\d</', $h, $m) === 1 && str_contains($h, 'Erreicht, kein neuer Termin</button>') && str_contains($h, 'Nicht erreicht</button>') && str_contains($h, 'Andere Zeit ab'), 'freie Zeiten als Knöpfe');
check(!str_contains($h, '/ausfall?frueher=') && str_contains(anfrage('/telefonliste')['html'], '/ausfall?frueher=1"') && str_contains(anfrage('/telefonliste')['html'], '/ausfall?laenger=1"'), 'Früher zurück und Länger weg nur mit Recht');
foreach (['?bereich=spaeter', '?bereich=alle', '?bereich=ohne', '?suche=otto', '?bereich=quatsch&z=9999', '?z=' . $zeile($eins)['id'] . '&ab=2027-01-18', '?bereich[]=x&suche[]=y&z[]=1&ab[]=2'] as $q) check(anfrage('/telefonliste' . $q, null, 'kalender')['code'] === 200, $q);
check(str_contains(anfrage('/telefonliste?z=' . $zeile($eins)['id'] . '&ab=2027-01-18', null, 'kalender')['html'], 'Mo 18.01. 08:00'), 'Andere Zeit');
// Anrufen: Skript und ohne Skript
check(anfrage('/telefonliste/rufen', [], 'kalender')['code'] === 403 && anfrage('/telefonliste/rufen', null, 'kalender')['code'] === 405 && $zeile($eins)['ruft_login'] === '', 'ohne Sitzungsmarke');      // mit Marke: tests/browser/test_ausfall.py
$ort = $tun(['aktion' => 'tl-rufen', 'id' => (string)$zeile($eins)['id'], 'fassung' => '0'], 'kalender')['ort'];
check(str_starts_with($ort, '/kalender/telefonliste?z=' . $zeile($eins)['id']) && str_ends_with($ort, '#z' . $zeile($eins)['id']) && $zeile($eins)['ruft_login'] === 'carla', "ohne Skript: $ort");
$a = anfrage('/telefonliste/stand', null, 'kalender'); $j = (array)json_decode($a['html'], true);
check($a['code'] === 200 && !preg_match('/Otto|Muster, |5550|1950|Kontrolle/', $a['html']) && $j !== [], 'Stand: ' . $a['html']);
$a = $tun(['aktion' => 'tl-schritt', 'id' => (string)$zeile($eins)['id'], 'fassung' => (string)$zeile($eins)['fassung'], 'was' => 'neu:' . $m[1] . ':0', 'notiz' => 'ruft Tochter an', 'kennung' => bin2hex(random_bytes(16))], 'kalender');
check($a['code'] === 303 && str_starts_with($a['ort'], '/kalender/telefonliste?') && str_starts_with($text($a), 'Neuer Termin vergeben.') && !preg_match('/Otto|Tochter|5550/', urldecode($a['ort'])) && $zeile($eins)['stand'] === 'termin', 'Zeit angetippt, Adresse ohne Patient: ' . $a['ort']);
check(str_contains(anfrage(substr($a['ort'], strlen('/kalender')), null, 'kalender')['html'], 'Rückgängig</button>'), 'mit Rückgängig auf der Liste');
check(str_starts_with($text($tun(['aktion' => 'tl-schritt', 'id' => (string)$zeile($eins)['id'], 'fassung' => '1', 'was' => 'nicht'], 'kalender')), 'Carla Muster hat hier schon einen Termin vergeben'), 'zu spät gekommen');
// Druck
$h = anfrage('/telefonliste/druck', null, 'kalender'); check($h['code'] === 200 && str_contains($h['html'], 'Beispiel, Tom') && !str_contains($h['html'], 'Muster, Otto') && str_contains($h['html'], 'keine Nummer') && str_contains($h['html'], 'neuer Termin am') && str_contains($h['html'], 'Bitte nicht offen liegen lassen.') && !str_contains($h['html'], 'Kontrolle'), 'Druck: nur Offene, ohne Anlass');
foreach (['/telefonliste', '/telefonliste/druck', '/telefonliste/stand', '/ausfall'] as $u) check(anfrage($u, null, 'einstellen')['code'] !== 200, "$u nicht ohne Kalender");
check($text($tun(['aktion' => 'tl-schritt', 'id' => (string)$zeile($frisch)['id'], 'fassung' => '1', 'was' => 'fertig'], 'einstellen')) === 'Dafür fehlt das Recht.', 'Schritte nur mit Recht');
// Nirgends zwei Punkte hintereinander, nirgends der Grund
foreach (['/ausfall', '/ausfall?laenger=1', '/ausfall?frueher=1', '/ausfall?frueher=1&wann=eigen&ab_tag=2027-01-20&ab_uhr=9', '/ausfall?wann=eigen&von_tag=2027-01-14&bis_tag=2027-01-13', '/telefonliste?bereich=alle', '/telefonliste/druck'] as $u) {
    $t = strip_tags((string)preg_replace('~<script.*?</script>~s', '', anfrage($u)['html'])); check(!preg_match('/\.\.(?!\.)|,\.|krank|Notfall/i', $t, $m), "$u: " . ($m[0] ?? ''));
}
// Hinweise: nur Zahlen
$h = Ausfall::hinweise($k, '/kalender'); check($h[0]['titel'] === 'Bitte anrufen' && $h[0]['text'] === 'Ein Patient weiß noch nichts von seiner Absage.' && $h[0]['stufe'] === 'err' && $h[0]['zahl'] === 1 && $h[0]['link'] === '/kalender/telefonliste' && !preg_match('/Tom|Beispiel/', json_encode($h)), 'Hinweis: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
$h = anfrage('/', null, 'kalender')['html']; check(str_contains($h, 'Noch 1 Patienten anrufen.') || str_contains($h, 'Bitte 1 Patienten anrufen.'), 'Kasten auf der Tagesseite');
// Angemeldet bleiben, Termin inzwischen vorbei
Zeit::$jetzt = uhr('2027-01-12', '14:00'); check(Telefonliste::zahlen()['offen'] === 1 && $namen() === ['Tom'], 'der Termin ist vorbei: Anrufen steht weiter da');
check(scheitert(fn() => $schritt($frisch, 'kommt'), InvalidArgumentException::class, 'vorbei') === 'Der Termin ist schon vorbei. Bitte eine neue Zeit wählen.', 'Doch behalten geht nicht mehr');
Zeit::$jetzt = uhr('2027-01-20', '09:00'); Pflege::lauf($k); check(Telefonliste::zahlen()['offen'] === 1, 'offene Zeilen bleiben, bis jemand anruft');
$schritt($frisch, 'fertig'); Zeit::$jetzt = uhr('2027-06-20', '09:00'); Pflege::lauf($k);
check(Speicher::zahl('SELECT COUNT(*) FROM telefonliste') === 0 && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'danach gelöscht');
echo "Kalender: Telefonliste in Ordnung.\n";
