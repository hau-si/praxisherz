<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Personen, Räume und Geräte: gleichzeitige Termine, zwei Plätze, Person oder Person plus Gerät mit 20 gleichzeitigen Klicks, eigene Zeiten je Person, Urlaub laut Personal, Sperre für eine Person,
// online je Uhrzeit nur ein Angebot. Nur erfundene Daten; heute = Dienstag, 12.01.2027.
if (($argv[1] ?? '') === 'lauf') {
    require __DIR__ . '/hilfe.php';
    [, , $dir, $nr, $start, $art] = $argv;
    \PraxisherzKalender\Speicher::$data = "$dir/daten"; $k = modul($dir); \PraxisherzKalender\Speicher::pdo();
    foreach (['Termine', 'Terminarten', 'Frei', 'Ressourcen', 'Oeffnung', 'Angaben', 'Kontakt', 'Belegt'] as $c) class_exists('PraxisherzKalender\\' . $c);
    while (microtime(true) < (float)$start) usleep(100);
    try { echo \PraxisherzKalender\Termine::vergeben($k, ['patient' => ['nachname' => "Beispiel$nr"], 'terminart' => $art, 'tag' => '2027-01-14', 'uhr' => '10:00'], 'x')['id']; }
    catch (\PraxisherzKalender\Belegt $e) { if ($e->mehr) echo 'falsch'; }
    exit(0);
}
require __DIR__ . '/seitenhilfe.php';
use PraxisherzKalender\{Absagelink, Belegt, Besetzung, Frei, Oeffnung, Online, Ressourcen, Speicher, Tagesplan, Terminarten, Termine, Zeit, Zeitplaene, Zeitplan, Zeitsperre};

$texte = ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]];
verbinden($dir, [], [], $texte); $k = modul($dir); Speicher::$data = "$dir/daten"; Besetzung::$ordner = "$dir/personal"; mkdir("$dir/personal");
$paket = Oeffnung::paket($k);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$klar = static fn(string $h): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('/<\/?(li|p|div|small|span|summary|button|a|label|option|h[2-4])\b[^>]*>/', ' ', substr($h, (int)strpos($h, '<main')))), ENT_QUOTES)));

// ==== Eine reine Akutpraxis sieht davon nichts =============================================================================
$e = anfrage('/einstellungen?art=akut')['html']; $e = substr($e, (int)strpos($e, '<main'));
$zeiten = substr($e, (int)strpos($e, 'id="zeiten"'), (int)strpos($e, 'id="online"') - (int)strpos($e, 'id="zeiten"'));
preg_match_all('/class="kal-mehr"[^>]*>(?:<summary>)?<strong>([^<]*)/', $zeiten, $mm);
check(!str_contains($e, 'kal-artkopf') && $mm[1] === ['Name, Dauer und Hinweise', 'Pausen und Luft', 'Höchstzahl', 'Wenn wir unterbesetzt sind', 'Online buchen und absagen'], 'nur eine Terminart: ihr Name steht einmal da, fünf Zeilen darunter: ' . implode(', ', $mm[1]));
check(str_contains($zeiten, '<a class="kal-mehr" id="absagen" href="#online"><strong>Online buchen und absagen</strong><span class="muted">Aus</span></a>') && !str_contains($zeiten, 'aendern-speichern')
    && substr_count($e, 'Wenn Patienten absagen oder verschieben') === 1 && substr_count($e, 'nur absagen') === 1, 'Absagen und Verschieben stehen beim Akuttermin nur einmal da, unter „Online buchen“');
check(!preg_match("/id=\"(personen|abgeben|braucht)\"/", $e, $mm) && !preg_match("/.{60}(Gerät|abgeben).{40}/su", $e, $mm), "Einstellungen ohne Personen und Abgeben: " . ($mm[0] ?? ""));
foreach (['/?tag=2027-01-14', '/vergeben?art=akut', '/?tag=2027-01-14&sperren=1', '/woche?tag=2027-01-14', '/druck?tag=2027-01-14'] as $s) { $h = $klar(anfrage($s)['html']); check(!preg_match('/\bBei:|Für: alle|frei bei|frei Praxis/', $h), "$s: $h"); }

// ==== Einträge ============================================================================================================
$tun(['aktion' => 'art-speichern', 'art' => '', 'name' => 'Blutabnahme', 'dauer' => '10']);
$blut = (string)Terminarten::liste()[1]['kennung'];
Terminarten::zeitenSpeichern($k, $blut, ['do' => '10-11']);
$e = anfrage('/einstellungen?art=akut')['html'];
check(str_contains($e, 'id="personen"') && str_contains($e, 'id="braucht"') && str_contains($klar($e), 'Personen, Arbeitsplätze und Geräte nur „Praxis“') && str_contains($klar($e), 'Wer oder was gebraucht wird Praxis'), 'ab zwei Terminarten da');
$h = anfrage('/einstellungen?person=neu')['html'];
check(preg_match('/id="personen"[^>]* open/', $h) === 1 && str_contains($h, 'value="person-speichern"') && str_contains($h, '>Hinzufügen</button>') && !str_contains($h, 'name="login"'), 'Formular; ohne Modul Personal kein Konto');
$a = $tun(['aktion' => 'person-speichern', 'name' => 'MFA', 'art' => 'person', 'spuren' => '1']);
check(str_starts_with($text($a), 'Hinzugefügt.') && str_ends_with($a['ort'], '#personen'), $text($a));
$id = static fn(string $n): int => array_column(Ressourcen::liste(), 'id', 'name')[$n];
$tun(['aktion' => 'person-speichern', 'person' => '1', 'name' => 'Dr. Beispiel', 'spuren' => '1']);
Ressourcen::speichern(0, ['name' => 'Ultraschall', 'art' => 'geraet', 'spuren' => '1']);
check(array_column(Ressourcen::liste(), 'name') === ['Dr. Beispiel', 'MFA', 'Ultraschall'] && Ressourcen::personen() === [1 => 'Dr. Beispiel', $id('MFA') => 'MFA'], 'Personen zuerst');
foreach ([['name' => ''], ['name' => 'MFA', 'art' => 'person', 'spuren' => '1'], ['name' => 'X', 'spuren' => '1'], ['name' => 'X', 'art' => 'praxis', 'spuren' => '1'], ['name' => 'X', 'art' => 'person', 'spuren' => '7'], ['name' => 'X', 'art' => 'person', 'spuren' => '0'], ['name' => 'X', 'art' => 'person', 'spuren' => '1', 'login' => 'fremd']] as $in) scheitert(fn() => Ressourcen::speichern(0, $in, ['muster']), InvalidArgumentException::class, json_encode($in));
$a = $tun(['aktion' => 'person-speichern', 'name' => 'MFA', 'art' => 'person', 'spuren' => '1']);
check($text($a) === 'Diesen Namen gibt es schon.' && str_contains($a['ort'], '?person=neu') && str_ends_with($a['ort'], '#person'), $a['ort']);
check($tun(['aktion' => 'person-loeschen', 'person' => '1'], 'kalender')['ort'] !== '' && count(Ressourcen::liste()) === 3, 'nur mit dem Recht „einstellen“');

// ==== Beim Arzt und bei der MFA zugleich ===================================================================================
$vergeben = static fn(string $art, string $uhr, array $mehr = [], string $tag = '2027-01-14'): int => Termine::vergeben($k, $mehr + ['patient' => ['nachname' => 'Beispiel'], 'terminart' => $art, 'tag' => $tag, 'uhr' => $uhr, 'schon' => 1], 'Carla')['id'];
$platz = static fn(string $art, string $t, string $u, int $person = 0): array => array_values(array_filter(Frei::tag($art, $t, $paket, 0, $person)['plaetze'], static fn(array $p): bool => $p['uhr'] === $u))[0] ?? ['frei' => false, 'grund' => 'keine Zeit', 'bei' => []];
$bei = static fn(int $t): string => Ressourcen::jeTermin((string)Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$t])['tag'])[$t]['name'] ?? '';
$t1 = $vergeben('akut', '10:00');
check($platz($blut, '2027-01-14', '10:00')['grund'] === 'belegt', 'vorher teilen sich beide „Praxis“');
$satz = static fn(array $in): string => trim(strip_tags(str_replace('</p><p>', ' ', ((array)json_decode(anfrage('/zeiten-probe', $in + ['aktion' => 'art-bedarf', 'art' => $blut], 'einstellen', ['HTTP_X_PRAXISHERZ_CSRF' => CSRF])['html'], true))['texte']['bedarf'] ?? 'nichts')));
check($satz(['personen' => ['1']]) === 'Blutabnahme und Akuttermin brauchen beide Dr. Beispiel: Sie werden nie gleichzeitig vergeben.' && $satz(['personen' => [(string)$id('MFA')]]) === 'Blutabnahme geht gleichzeitig mit Akuttermin.' && $satz([]) === 'Bitte mindestens eine Person oder einen Arbeitsplatz wählen.', $satz(['personen' => ['1']]));
$a = $tun(['aktion' => 'art-bedarf', 'art' => $blut, 'mehr' => 'braucht', 'personen' => [(string)$id('MFA')]]);
check($text($a) === 'Gespeichert. Vergebene Termine bleiben.' && str_ends_with($a['ort'], '#braucht'), $a['ort']);
$t2 = $vergeben($blut, '10:00');
check($bei($t1) === 'Dr. Beispiel' && $bei($t2) === 'MFA', 'zugleich');
scheitert(fn() => $vergeben($blut, '10:00'), Belegt::class, 'MFA ist belegt');
check(Ressourcen::gleichzeitig($blut) === 1, 'eine');
// Zwei Stühle
Ressourcen::speichern($id('MFA'), ['name' => 'MFA', 'spuren' => '2']);
$t3 = $vergeben($blut, '10:00');
scheitert(fn() => $vergeben($blut, '10:00'), Belegt::class, 'beide Stühle belegt');
check($bei($t3) === 'MFA' && Ressourcen::gleichzeitig($blut) === 2 && array_sum(Zeitplan::moeglich(Terminarten::eine($blut), Zeitplan::je(Zeitplan::normal($blut, Zeit::heute())))) === 12, 'zwei Stühle');
check(Zeitplaene::probe($blut, 'normal', ['zeit' => ['mo' => '8-10', 'di' => '8-10', 'mi' => '8-10', 'do' => '8-10', 'fr' => '8-10']], $paket)['satz'][1] === '120 Termine in der Woche statt 12', '120 in der Woche');
check(Zeitplaene::probe($blut, 'normal', ['zeit' => ['mo' => '8-10']], $paket)['zeilen'][0] === 'Je Uhrzeit sind 2 Patienten möglich.', 'je Uhrzeit');

// ==== Arzt oder Ärztin plus Gerät: 20 Prozesse ============================================================================
Ressourcen::speichern(0, ['name' => 'Dr. Muster', 'art' => 'person', 'spuren' => '1', 'login' => 'muster'], ['muster']);
$schall = Terminarten::speichern($k, '', ['name' => 'Ultraschall-Untersuchung', 'dauer' => 20]); Terminarten::zeitenSpeichern($k, $schall, ['do' => '10-11']);
Termine::absagen($k, $t1, 'Carla');
$lauf = static function (string $art) use ($dir): array {
    Speicher::zuruecksetzen();
    $start = sprintf('%.3f', microtime(true) + 0.8); $p = $ids = [];
    for ($i = 0; $i < 20; $i++) $p[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'lauf', $dir, (string)$i, $start, $art], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
    foreach ($p as [$h, $r]) { $aus = (string)stream_get_contents($r[1]); $f = (string)stream_get_contents($r[2]); proc_close($h); check($f === '' && $aus !== 'falsch', "Prozess: $aus $f"); if ($aus !== '') $ids[] = (int)$aus; }
    return $ids;
};
Ressourcen::bedarfSpeichern($k, $schall, [1, $id('Dr. Muster')], [$id('Ultraschall')]);
$ids = $lauf($schall);
check(count($ids) === 1 && $platz($schall, '2027-01-14', '10:00')['grund'] === 'belegt' && $platz($schall, '2027-01-14', '10:20')['frei'], 'ein Gerät, zwei Ärzte: ' . count($ids));
Termine::absagen($k, $ids[0], 'Carla'); Terminarten::speichern($k, $schall, ['aktiv' => 0]);
Ressourcen::bedarfSpeichern($k, 'akut', [1, $id('Dr. Muster')], []);
$ids = $lauf('akut'); $wer = array_map($bei, $ids); sort($wer);
check($wer === ['Dr. Beispiel', 'Dr. Muster'], 'zwei Ärzte: ' . implode(', ', $wer));

// ==== Bei wem? =============================================================================================================
check($platz('akut', '2027-01-14', '10:05')['bei'] === [1, $id('Dr. Muster')], 'beide frei');
$m = $vergeben('akut', '10:05', ['bei' => (string)$id('Dr. Muster')]);
check($bei($m) === 'Dr. Muster' && $platz('akut', '2027-01-14', '10:05')['bei'] === [1] && $platz('akut', '2027-01-14', '10:05', $id('Dr. Muster'))['grund'] === 'belegt', 'gewünschte Person');
scheitert(fn() => $vergeben('akut', '10:05', ['bei' => (string)$id('Dr. Muster')]), Belegt::class, 'bei ihr belegt, auch wenn er frei ist');
// Zurückholen: wieder bei derselben Person
Termine::absagen($k, $m, 'Carla'); Termine::zurueckholen($k, $m, 'Carla'); check($bei($m) === 'Dr. Muster', 'zurückgeholt bei ' . $bei($m));
Termine::absagen($k, $m, 'Carla'); $x = $vergeben('akut', '10:05', ['bei' => (string)$id('Dr. Muster')]);
scheitert(fn() => Termine::zurueckholen($k, $m, 'Carla'), Belegt::class, 'nicht still zu jemand anderem');
$h = $klar(anfrage('/?tag=2027-01-14')['html']);
check(str_contains($h, '10:05 frei bei Dr. Beispiel') && str_contains($h, '10:10 frei bei Dr. Beispiel, Dr. Muster') && str_contains($h, 'Dr. Muster Akuttermin'), $h);
$h = anfrage('/vergeben?art=akut&beginn=' . uhr('2027-01-14', '10:10'))['html'];
check(str_contains($klar($h), 'Bei: egal Dr. Beispiel Dr. Muster') && !str_contains($h, 'name="bei"') && !str_contains($h, 'data-bei'), 'Vorgabe egal');
$h = anfrage('/vergeben?art=akut&bei=' . $id('Dr. Muster'))['html'];
check(str_contains($h, 'name="bei" value="' . $id('Dr. Muster') . '"') && str_contains($h, 'data-bei="' . $id('Dr. Muster') . '"'), 'Wahl im Formular');
$w = json_decode(anfrage('/frei?art=akut&tag=2027-01-14&bei=' . $id('Dr. Muster'))['html'], true);
check(!in_array('10:05', array_column($w['zeiten'], 'uhr'), true) && in_array('10:05', array_column(json_decode(anfrage('/frei?art=akut&tag=2027-01-14')['html'], true)['zeiten'], 'uhr'), true), 'freie Zeiten nur bei ihr');
$h = anfrage('/verlegen?id=' . $x)['html']; check(str_contains($h, 'name="bei" value="' . $id('Dr. Muster') . '"'), 'Verlegen: zuerst dieselbe Person');
check(!str_contains(anfrage('/verlegen?id=' . $x . '&bei=0')['html'], 'name="bei"'), 'egal gewählt');
$a = $tun(['aktion' => 'vergeben', 'von_seite' => 'vergeben', 'terminart' => 'akut', 'beginn' => (string)uhr('2027-01-14', '10:05'), 'bei' => (string)$id('Dr. Muster'), 'kennung' => bin2hex(random_bytes(16)), 'patient' => ['nachname' => 'Beispiel', 'geburtsdatum' => '1970-04-01']]);
check(str_contains($a['ort'], '&bei=' . $id('Dr. Muster')), 'nach „belegt“ bleibt die Wahl: ' . $a['ort']);
$h = anfrage('/woche?tag=2027-01-14')['html']; check(preg_match_all('/title="10:00 Beispiel\d+, Dr\. (Beispiel|Muster)"/', $h) === 2 && str_contains($klar(anfrage('/druck?tag=2027-01-14')['html']), 'Beispiel (Dr. Muster)'), 'Woche und Druck nennen beide: ' . implode(' ', preg_match_all('/title="[^"]*10:0[^"]*"/', $h, $mm) ? $mm[0] : []));

// Nur die MFA hat dort Zeiten: Die freie Zeile nennt die Terminart
Terminarten::zeitenSpeichern($k, $blut, ['do' => '10-11, 14-15']); check(str_contains($klar(anfrage('/?tag=2027-01-14')['html']), '14:00 frei für Blutabnahme Eintragen'), 'Terminart in der freien Zeile'); Terminarten::zeitenSpeichern($k, $blut, ['do' => '10-11']);

// ==== Nicht da (Modul Personal) ============================================================================================
$melden = static function (array $weg) use ($dir): void { file_put_contents("$dir/personal/besetzung.json", json_encode(['format' => 1, 'von' => '2027-01-12', 'bis' => '2027-04-14', 'mindest' => true, 'knapp' => [], 'weg' => $weg])); };
Terminarten::zeitenSpeichern($k, 'akut', ['do' => '10-13'] + WOCHE);
$melden(['muster' => ['2027-01-14' => 'ganz', '2027-01-21' => 'vm', '2027-01-28' => 'nm']]);
check($platz('akut', '2027-01-14', '10:10')['bei'] === [1] && $platz('akut', '2027-01-21', '11:55')['bei'] === [1] && count($platz('akut', '2027-01-21', '12:00')['bei']) === 2 && count($platz('akut', '2027-01-28', '11:55')['bei']) === 2 && $platz('akut', '2027-01-28', '12:00')['bei'] === [1], 'ganz, vormittags, nachmittags');
check(($p = $platz('akut', '2027-01-14', '10:10', $id('Dr. Muster')))['grund'] === 'Dr. Muster nicht da' && !$p['mehr'], $p['grund']);
$kl = Termine::klaeren($k); check(array_column($kl, 'grund') === ['Dr. Muster ist nicht da', 'Dr. Muster ist nicht da'], json_encode($kl, JSON_UNESCAPED_UNICODE));
check(!str_contains(anfrage('/verlegen?id=' . $x)['html'], 'name="bei"'), 'wer nicht da ist, ist beim Verlegen nicht vorgewählt');
$melden(['muster' => ['2027-01-14' => 'ganz'], 'beispiel' => ['2027-01-14' => 'ganz']]);
Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1', 'login' => 'beispiel'], ['beispiel', 'muster']);
check($platz('akut', '2027-01-14', '10:10')['grund'] === 'Dr. Beispiel und Dr. Muster nicht da' && Frei::naechste('akut', $paket, 1, '2027-01-14')[0]['tag'] === '2027-01-15', $platz('akut', '2027-01-14', '10:10')['grund']);
$n = count(Termine::klaeren($k)); $ein = $vergeben('akut', '10:10', ['einschieben' => 1]);
check(Termine::eins($k, $ein)['trotz'] === 'Dr. Beispiel nicht da' && count(Termine::klaeren($k)) === $n, 'bewusst eingeschoben wird nicht gemeldet');
$h = anfrage('/einstellungen?person=1', null, 'einstellen', ['PRAXISHERZ_PERSONEN' => rawurlencode(json_encode([['l' => 'beispiel', 'n' => 'Dr. Erika Beispiel'], ['l' => 'muster', 'n' => 'Dr. Muster']]))])['html'];
check(str_contains($h, '<option value="beispiel" selected>Dr. Erika Beispiel</option>') && str_contains($h, 'Dann gilt Urlaub aus dem Modul Personal auch hier.'), 'Konto');
scheitert(fn() => Ressourcen::speichern($id('MFA'), ['name' => 'MFA', 'spuren' => '2', 'login' => 'muster'], ['muster']), InvalidArgumentException::class, 'Konto doppelt');
unlink("$dir/personal/besetzung.json");
Speicher::tun("UPDATE termine SET stand = 'abgesagt' WHERE tag = '2027-01-14'"); Speicher::tun('DELETE FROM zellen');

// ==== Zeit sperren für eine Person ==========================================================================================
$h = $klar(anfrage('/?tag=2027-01-14&sperren=1')['html']); check(str_contains($h, 'Für: alle Dr. Beispiel MFA Dr. Muster'), $h);
$m1 = $vergeben('akut', '10:20', ['bei' => $id('Dr. Muster')]); $vergeben('akut', '10:25', ['bei' => 1]);
$in = ['tag' => '2027-01-14', 'von' => '10:15', 'bis' => '10:35', 'wie' => 'einmal', 'fuer' => (string)$id('Dr. Muster'), 'grund' => 'Hausbesuch'];
check(Zeitsperre::vorschau($in, $paket) === '1 Termin liegt darin und bleibt: 10:20.', Zeitsperre::vorschau($in, $paket));
$a = $tun(['aktion' => 'zeit-sperren', 'von_tag' => '2027-01-14'] + $in);
check($platz('akut', '2027-01-14', '10:15')['bei'] === [1] && $platz('akut', '2027-01-14', '10:15')['frei'] && $platz('akut', '2027-01-14', '10:15', $id('Dr. Muster'))['grund'] === 'gesperrt: Hausbesuch' && $platz($blut, '2027-01-14', '10:20')['frei'], 'nur sie');
check($platz('akut', '2027-01-14', '10:25')['grund'] === 'belegt', 'er belegt, sie gesperrt');
$h = $klar(anfrage('/?tag=2027-01-14')['html']); check(str_contains($h, 'Gesperrt bis 10:35, nur Dr. Muster') && str_contains($h, '10:15 frei bei Dr. Beispiel') && str_contains($h, 'Do 14.01., 10:15–10:35 für Dr. Muster gesperrt'), $h);
check(str_contains($klar(anfrage('/einstellungen')['html']), 'Do 14.01., 10:15–10:35, nur Dr. Muster'), 'Liste in den Einstellungen');
check(Zeitsperre::setzen($in, 'x', $paket)['neu'] === false && Zeitsperre::setzen(['fuer' => '1'] + $in, 'x', $paket)['neu'] === true, 'dieselbe Sperre einmal, für jemand anderen noch einmal');
check($platz('akut', '2027-01-14', '10:15')['grund'] === 'gesperrt: Hausbesuch' && $platz('akut', '2027-01-14', '10:15')['sperre'] > 0, 'beide gesperrt');
Speicher::tun('DELETE FROM zeitsperren'); scheitert(fn() => Zeitsperre::setzen(['fuer' => '99'] + $in, 'x', $paket), InvalidArgumentException::class, 'unbekannte Person');

// ==== Eigene Zeiten je Person ===============================================================================================
Speicher::tun('UPDATE termine SET stand = \'abgesagt\''); Speicher::tun('DELETE FROM zellen');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$tun(['aktion' => 'art-bedarf', 'art' => 'akut', 'mehr' => 'braucht', 'personen' => ['1', (string)$id('Dr. Muster')], 'je_person' => '1']);
check(Zeitplan::jePerson('akut') && count($platz('akut', '2027-01-14', '10:00')['bei']) === 2 && Terminarten::zeitenText('akut') === 'Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00', 'zuerst für beide dieselben');
$plan = Zeitplan::normal('akut', Zeit::heute()); $mu = $id('Dr. Muster');
$h = anfrage('/einstellungen?art=akut&zeile=' . $plan)['html']; check(str_contains($h, "name=\"zeit[1][mo]\"") && str_contains($h, "name=\"zeit[$mu][mo]\"") && str_contains($h, '<h4>Dr. Muster</h4>'), 'Felder je Person');
$zeit = [1 => ['mo' => '10-11', 'mi' => '10-11', 'fr' => '10-10:30'], $mu => ['di' => '10-11', 'do' => '10-11', 'fr' => '10:15-11']];
$tun(['aktion' => 'zeiten-speichern', 'art' => 'akut', 'zeile' => (string)$plan, 'regel' => 'normal', 'zeit' => $zeit]);
check($platz('akut', '2027-01-13', '10:00')['bei'] === [1] && $platz('akut', '2027-01-14', '10:00')['bei'] === [$mu] && $platz('akut', '2027-01-15', '10:15')['bei'] === [1, $mu] && $platz('akut', '2027-01-15', '10:40')['bei'] === [$mu], 'je Tag');
check(count(array_unique($b = array_column(Frei::tag('akut', '2027-01-15', $paket)['plaetze'], 'beginn'))) === count($b) && $b === (static function (array $x): array { sort($x); return $x; })($b), 'jede Uhrzeit einmal, der Reihe nach');
$h = $klar(anfrage('/einstellungen?art=akut')['html']); check(str_contains($h, 'Dr. Beispiel Mo Mi 10:00–11:00 , Fr 10:00–10:30 · Dr. Muster Di Do 10:00–11:00 , Fr 10:15–11:00') || str_contains(str_replace(' ,', ',', $h), 'Dr. Beispiel Mo Mi 10:00–11:00, Fr 10:00–10:30 · Dr. Muster Di Do 10:00–11:00, Fr 10:15–11:00'), $h);
check(str_contains($h, '63 Zeiten'), 'gezählt je Person: ' . $h);
$sie = $vergeben('akut', '10:15', ['bei' => $mu], '2027-01-15'); $er = $vergeben('akut', '10:15', [], '2027-01-15');
check($bei($sie) === 'Dr. Muster' && $bei($er) === 'Dr. Beispiel', 'überschneidende Zeiten');
// Ihre Zeiten ändern: Nur ihr Termin steht unter „klären“
$zeit[$mu]['fr'] = '';
Zeitplaene::speichern($k, 'akut', 'normal', ['zeit' => $zeit], 'Carla');
check(array_column(Termine::klaeren($k), 'id') === [$sie], 'nur ihr Termin');
Zeitplaene::speichern($k, 'akut', 'normal', ['zeit' => ['fr' => '10-11'] + $zeit[$mu]] + [], 'Carla', 0) ;
Zeitplaene::speichern($k, 'akut', 'normal', ['zeit' => [$mu => ['fr' => '10:15-11'] + $zeit[$mu]] + $zeit], 'Carla');
// Andere Zeiten an einem Tag, je Person
$h = anfrage('/?tag=2027-01-14')['html']; check(str_contains($h, "name=\"zeiten[akut][$mu]\"") && str_contains($h, 'Akuttermin, Dr. Muster'), 'Felder am Tag');
$a = $tun(['aktion' => 'tag-zeiten', 'tag' => '2027-01-14', 'von_tag' => '2027-01-14', 'zeiten' => ['akut' => [1 => '', $mu => '10-11']]]); check($text($a) === 'Es hat sich nichts geändert.', $text($a));
$tun(['aktion' => 'tag-zeiten', 'tag' => '2027-01-14', 'von_tag' => '2027-01-14', 'zeiten' => ['akut' => [1 => '16-17', $mu => '10-11']]]);
check($platz('akut', '2027-01-14', '16:00')['bei'] === [1] && $platz('akut', '2027-01-14', '10:00')['bei'] === [$mu] && $platz('akut', '2027-01-21', '16:00')['grund'] === 'keine Zeit', 'nur an dem Tag');
$tun(['aktion' => 'tag-zeiten', 'tag' => '2027-01-14', 'von_tag' => '2027-01-14', 'zeiten' => ['akut' => [1 => '', $mu => '10-11']]]); check(Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE regel = 'tag'") === 0, 'wieder wie immer');
$s = scheitert(fn() => Zeitplaene::speichern($k, 'akut', 'normal', ['zeit' => [$mu => ['mo' => '8-abends']]], 'x'), InvalidArgumentException::class, 'Unsinn'); check(str_starts_with($s, 'Dr. Muster, Montag: '), $s);
// Ausschalten: alle Zeiten zusammen gelten für jeden
Ressourcen::bedarfSpeichern($k, 'akut', [1, $mu], [], false);
check(!Zeitplan::jePerson('akut') && count($platz('akut', '2027-01-13', '10:00')['bei']) === 2 && Terminarten::zeitenText('akut') === 'Mo Di Mi Do Fr 10:00–11:00', Terminarten::zeitenText('akut'));
// Fällt jemand heraus, bleiben nur die Zeiten der anderen
Ressourcen::bedarfSpeichern($k, 'akut', [1, $mu], [], true); Zeitplaene::speichern($k, 'akut', 'normal', ['zeit' => $zeit], 'Carla');
Ressourcen::bedarfSpeichern($k, 'akut', [1], [], true);
check(!Zeitplan::jePerson('akut') && Terminarten::zeitenText('akut') === 'Mo Mi 10:00–11:00, Fr 10:00–10:30' && Speicher::zahl('SELECT COUNT(*) FROM fenster WHERE ressource <> 0') === 0 && Speicher::zeilen('PRAGMA foreign_key_check') === [], Terminarten::zeitenText('akut'));

// ==== Ausschalten und Löschen ===============================================================================================
Terminarten::zeitenSpeichern($k, 'akut', WOCHE); Ressourcen::bedarfSpeichern($k, 'akut', [1, $mu], []);
$a = $tun(['aktion' => 'person-schalten', 'person' => (string)$id('MFA'), 'an' => '0']); check($text($a) === 'Blutabnahme braucht MFA. Bitte zuerst dort ändern.' && str_ends_with($a['ort'], '#personen'), $text($a));
check($text($tun(['aktion' => 'person-loeschen', 'person' => (string)$id('Ultraschall')])) === 'Ultraschall-Untersuchung braucht Ultraschall. Bitte zuerst dort ändern.', 'auch eine ausgeschaltete Terminart zählt');
$fr = $vergeben('akut', '10:30', ['bei' => $mu], '2027-01-18');
$a = $tun(['aktion' => 'person-schalten', 'person' => (string)$mu, 'an' => '0']); check(str_starts_with($text($a), 'Ausgeschaltet.') && str_contains($text($a), 'vergebene') && $platz('akut', '2027-01-18', '10:00')['bei'] === [] && $platz('akut', '2027-01-18', '10:00')['frei'], $text($a));
scheitert(fn() => Ressourcen::loeschen($mu), InvalidArgumentException::class, 'mit Terminen nicht löschen');
Speicher::tun('DELETE FROM zellen'); Ressourcen::bedarfSpeichern($k, $schall, [1], [$id('Ultraschall')]);
Ressourcen::loeschen($mu); check(!in_array($mu, array_column(Ressourcen::liste(), 'id'), true) && Ressourcen::bedarf('akut', true)['personen'] === [1], 'gelöscht');
check(Ressourcen::speichern(0, ['name' => 'Dr. Neu', 'art' => 'person', 'spuren' => '1']) > $mu, 'Nummer nie zweimal'); scheitert(fn() => Ressourcen::loeschen(1), InvalidArgumentException::class, 'der erste Eintrag bleibt');
for ($i = count(Ressourcen::liste()); $i < 30; $i++) Ressourcen::speichern(0, ['name' => "Raum $i", 'art' => 'geraet', 'spuren' => '1']);
scheitert(fn() => Ressourcen::speichern(0, ['name' => 'Raum 31', 'art' => 'geraet', 'spuren' => '1']), InvalidArgumentException::class, 'höchstens 30');
foreach ([[[], []], [[99], []], [[$id('Ultraschall')], []], [[1], [$id('MFA')]]] as [$p, $d]) scheitert(fn() => Ressourcen::bedarfSpeichern($k, 'akut', $p, $d), InvalidArgumentException::class, json_encode([$p, $d]));

// ==== Online: je Uhrzeit höchstens ein Angebot =============================================================================
$neuP = $id('Dr. Neu'); Ressourcen::speichern($neuP, ['name' => 'Dr. Neu', 'spuren' => '1', 'login' => 'neu'], ['neu']);
Speicher::tun('UPDATE termine SET stand = \'abgesagt\''); Speicher::tun('DELETE FROM zellen');
Ressourcen::bedarfSpeichern($k, 'akut', [1, $neuP], []);
mkdir("$dir/homepage", 0770); Online::$austausch = "$dir/homepage"; Absagelink::setzen(true);
Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '14', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
$runden = static function (int $n = 3) use ($k): void { for ($i = 0; $i < $n; $i++) { Zeit::$jetzt += 601; bote(); Online::schritt($k); } bote(); };
Online::schritt($k); $runden();
$halb = ['10:05', '10:15', '10:25', '10:35', '10:45', '10:55'];
check(angebot('2027-01-14') === $halb, 'jede Uhrzeit einmal: ' . implode(' ', angebot('2027-01-14')));
$nr = static fn(): array => array_column(Speicher::zeilen("SELECT nr FROM online WHERE stand = 'angeboten' AND tag > '2027-01-12' ORDER BY nr"), 'nr');
$vorher = $nr(); $runden(4); check($nr() === $vorher, 'das Angebot bleibt ruhig stehen');
check($platz('akut', '2027-01-14', '10:05')['bei'] === [$neuP] && !isset(Online::warum($k, ['2027-01-14'], $paket)['2027-01-14']['akut'][uhr('2027-01-14', '10:05')]), 'die zweite Person bleibt fürs Team, ohne „Warum nicht online?“');
check(str_contains($klar(anfrage('/?tag=2027-01-14')['html']), '10:05 frei bei Dr. Neu auch online angeboten'), 'Tagesliste');
$vergeben('akut', '10:05'); Online::schritt($k); $runden(2); check(in_array('10:05', angebot('2027-01-14'), true), 'das Team vergibt bei der anderen, das Angebot bleibt');
bucht('10:15', [], '2027-01-14'); Online::schritt($k); $runden(3);
check(in_array('10:15', angebot('2027-01-14'), true) && Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand IN ('angeboten', 'gebucht') AND beginn = " . uhr('2027-01-14', '10:15')) === 2, 'nach der Buchung kommt die zweite Person dazu');
$t = (int)Speicher::zeile("SELECT id FROM termine WHERE quelle = 'homepage' ORDER BY id DESC")['id']; check($bei($t) === 'Dr. Beispiel', 'Online-Termin bei ' . $bei($t));
Termine::absagen($k, $t, 'Carla'); 
// Fehlt die Person hinter dem Angebot, geht es zurück; die andere rückt nach
$melden(['beispiel' => ['2027-01-19' => 'ganz']]); Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1', 'login' => 'beispiel'], ['beispiel']);
Online::schritt($k); $runden(4);
$zellen = array_unique(array_merge(...array_map(static fn(array $z): array => array_column(json_decode((string)$z['zellen'], true), 0), Speicher::zeilen("SELECT zellen FROM online WHERE stand = 'angeboten' AND tag = '2027-01-19'"))));
check(angebot('2027-01-19') === $halb && $zellen === [$neuP], 'andere Person: ' . implode(' ', angebot('2027-01-19')) . json_encode($zellen));
check(!preg_match('/Beispiel|Neu|MFA|Ultraschall|person/i', nach_aussen()), 'nach außen steht nie eine Person');
// ==== Lungenfunktion am Arzttermin: eigene, längere Terminart mit Gerät „dazu“; das Gerät ist den ganzen Termin belegt ========================
foreach (Speicher::zeilen("SELECT id FROM termine WHERE stand IN ('gebucht', 'vorgemerkt')") as $z) Termine::absagen($k, (int)$z['id'], 'x');
Speicher::tun("DELETE FROM ressourcen WHERE name LIKE 'Raum %'"); Speicher::tun('DELETE FROM zellen');
$geraet = Ressourcen::speichern(0, ['name' => 'Lungenfunktion', 'art' => 'geraet', 'spuren' => '1']); $am = '2027-02-02'; $lufu = [];
foreach ([['Kontrolle mit Lungenfunktion', 30, 1], ['Lungenfunktion', 10, $neuP]] as [$name, $dauer, $wer]) { $lufu[] = $a = Terminarten::speichern($k, '', ['name' => $name, 'dauer' => $dauer]); Ressourcen::bedarfSpeichern($k, $a, [$wer], [$geraet]); Terminarten::zeitenSpeichern($k, $a, ['di' => '10-12']); }
$vergeben($lufu[0], '10:30', [], $am);
check($platz($lufu[1], $am, '10:20')['frei'] && !$platz($lufu[1], $am, '10:30')['frei'] && !$platz($lufu[1], $am, '10:50')['frei'] && $platz($lufu[1], $am, '11:00')['frei'], 'das Gerät ist während des ganzen Arzttermins belegt, danach wieder frei');
echo "Kalender: Personen und Geräte in Ordnung.\n";
