<?php
declare(strict_types=1);
// Warteliste: vormerken, passende Zeiten, Angebot per SMS mit Frist, einer nach dem anderen, Rückgängig, von selbst nur in der Sprechzeit. Es wird nichts verschickt.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Ansicht, EinstAnsicht, Erinnerung, Nachricht, Pflege, Speicher, TagAnsicht, Terminarten, Termine, VergebenAnsicht, Warteliste, WartelisteAnsicht, WartelisteTabelle, Zeit};

// Eigener Prozess: „Nimmt an“ oder der Dienst nach Ablauf der Frist, im selben Augenblick
if (($argv[1] ?? '') === 'lauf') {
    [, , $dir, $was, $id, $start, $jetzt] = $argv;
    Speicher::$data = "$dir/daten"; $k = modul($dir); Zeit::$jetzt = (int)$jetzt; Warteliste::eine($k, (int)$id); class_exists(Termine::class);
    while (microtime(true) < (float)$start) usleep(100);
    try { if ($was === 'ja') { Warteliste::annehmen((int)$id); echo 'ja'; } else echo Warteliste::abgleichen($k) ? 'frei' : ''; } catch (InvalidArgumentException) { }
    exit;
}

$dir = einrichten(); mkdir("$dir/patienten"); mkdir("$dir/meldungen"); verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 1234567']]]);
Speicher::$data = "$dir/daten"; $k = $GLOBALS['kal_test_modul'] = modul($dir);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$leute = [1 => ['Max', 'Mustermann', '0171 2345671'], 2 => ['Erika', 'Beispiel', '0171 2345672'], 3 => ['Jonas', 'Probe', '']];
foreach ($leute as $n => [$v, $na, $h]) Verzeichnis::speichern(0, ['nummer' => "471$n", 'vorname' => $v, 'nachname' => $na, 'geburt' => "197$n-04-01", 'handy' => $h], 'patient');
Verzeichnis::zuruecksetzen();
$p = static fn(int $n): array => ['nummer' => "471$n", 'vorname' => $leute[$n][0], 'nachname' => $leute[$n][1], 'geburtsdatum' => "197$n-04-01"];
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$sms = static fn(): array => array_values(array_filter(array_map(static fn(string $f): string => (string)(json_decode((string)file_get_contents($f), true)['text'] ?? ''), glob("$dir/ausgang/*.json") ?: [])));
$stand = static fn(int $id): string => (string)Speicher::zeile('SELECT stand FROM warteliste WHERE id = ?', [$id])['stand'];
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$neu = static fn(int $n, array $mehr = []): array => $mehr + ['aktion' => 'warte-neu', 'terminart' => 'akut', 'patient' => $p($n), 'handy' => $leute[$n][2], 'warte_bis' => '28'];

// ---- Ab Werk aus: nirgends ein Wort davon, nichts geht hinaus
check(!Warteliste::an() && !WartelisteAnsicht::zeigen() && !str_contains(Ansicht::kopfzeile('/'), 'Warteliste') && WartelisteAnsicht::vormerken((array)Terminarten::eine('akut')) === '' && !str_contains(VergebenAnsicht::vergeben($k, 'akut', 0, ''), 'Warteliste') && !str_contains(TagAnsicht::seite($k, '2027-01-12'), 'Warteliste'), 'Vorgabe aus');
scheitert(fn() => $tun($neu(1)), InvalidArgumentException::class, 'aus: nicht vormerken');
scheitert(fn() => $tun(['aktion' => 'warte-einstellen', 'modus' => 'x', 'frist' => '60']), InvalidArgumentException::class, 'unbekannte Einstellung');
$tun(['aktion' => 'warte-einstellen', 'modus' => 'vorschlagen', 'frist' => '60']);
check(Warteliste::frist() === 60 && str_contains(EinstAnsicht::seite($k, ''), 'id="warteliste"') && !is_file(Warteliste::marke()), 'eingestellt; ohne Wartende läuft kein Dienst');

// ---- Vormerken mit Wunschzeiten; zweimal ergibt einen Eintrag
$a = $tun($neu(1, ['warte_tage' => ['4'], 'warte_haelfte' => 'vm', 'warte_notiz' => 'kommt mit dem Bus']));
$eins = Speicher::zahl('SELECT id FROM warteliste');
check($a === ['Auf der Warteliste.', '/warteliste'] && str_contains($tun($neu(1, ['warte_tage' => ['4'], 'warte_notiz' => 'kommt mit dem Bus']))[0], 'Stand schon') && Speicher::zahl('SELECT COUNT(*) FROM warteliste') === 1, 'vormerken');
check(!str_contains(json_encode(Speicher::zeilen('SELECT * FROM warteliste')), 'Bus') && !str_contains(json_encode(Speicher::zeilen('SELECT * FROM warteliste')), '2345'), 'Notiz und Nummer nur verschlüsselt');
$merk = [];
check(array_column(Warteliste::passend(Warteliste::eine($k, $eins), [], 2, $merk), 'uhr') === ['10:00', '10:05'] && $merk['akut']['2027-01-14'] !== [], 'nur donnerstags');
check(Warteliste::passend(['haelfte' => 'nm'] + Warteliste::eine($k, $eins), [], 2, $merk) === [], 'nachmittags nichts');
$html = WartelisteTabelle::seite($k);
check(str_contains($html, '>Zeit frei 1<') && str_contains($html, 'Do 14.01. 10:00 anbieten"') && str_contains($html, 'Do 21.01. 10:00 anbieten"') && !str_contains($html, 'Do vormittags') && str_contains(Ansicht::kopfzeile('/'), 'Warteliste<span class="zaehler leise">1</span>'), 'Seite');

// ---- Anbieten: Zeit gehalten, eine SMS mit Frist, ohne Name und Terminart
$do = uhr('2027-01-14', '10:00');
$a = $tun(['aktion' => 'warte-anbieten', 'id' => (string)$eins, 'beginn' => (string)$do]);
$t = Speicher::zahl('SELECT angebot FROM warteliste WHERE id = ?', [$eins]);
check($a[0] === 'Zeit angeboten.' && $stand($eins) === 'angeboten' && Termine::eins($k, $t)['stand'] === 'gebucht' && is_file(Warteliste::marke()), 'angeboten');
$text = $sms()[0] ?? '';
check(count($sms()) === 1 && str_contains($text, 'Donnerstag, 14. Januar um 10:00 Uhr') && str_contains($text, 'bis heute 10:00 Uhr') && str_contains($text, '030 1234567') && !preg_match('/Muster|Akut|https/', $text) && mb_strlen($text) <= 160, "Wortlaut: $text");
check(str_contains(TagAnsicht::seite($k, '2027-01-14'), 'Angebot bis 10:00') && str_contains(WartelisteTabelle::seite($k), 'Nimmt an'), 'an der Tagesliste zu sehen');
scheitert(fn() => $tun(['aktion' => 'warte-anbieten', 'id' => (string)$eins, 'beginn' => (string)uhr('2027-01-14', '10:10')]), InvalidArgumentException::class, 'nur ein Angebot zugleich');
scheitert(fn() => $tun(['aktion' => 'warte-weg', 'id' => (string)$eins]), InvalidArgumentException::class, 'nicht streichen, solange das Angebot läuft');
// Rückgängig, solange die SMS wartet
check($tun(['aktion' => 'rueckgaengig', 'id' => (string)Speicher::zahl('SELECT MAX(id) FROM rueck')])[0] === 'Zurückgenommen. Die Zeit ist wieder frei.' && $stand($eins) === 'wartet' && $sms() === [] && Termine::eins($k, $t)['stand'] === 'abgesagt', 'Rückgängig');
check(array_column(Warteliste::passend(Warteliste::eine($k, $eins), [], 1, $merk), 'uhr') === ['10:00'], 'zurückgenommen zählt nicht als abgelehnt');

// ---- Frist um: frei, keine zweite SMS, dieselbe Zeit wird ihm nicht wieder angeboten
$tun(['aktion' => 'warte-anbieten', 'id' => (string)$eins, 'beginn' => (string)$do]);
Speicher::tun("UPDATE nachrichten SET stand = 'gesendet' WHERE stand = 'wartet'");                // sie ist hinaus
Zeit::$jetzt += 3601;
check(Warteliste::lauf($k) === 0 && $stand($eins) === 'wartet' && Warteliste::eine($k, $eins)['abgelehnt'] === [$do] && count($sms()) === 1 && !is_file(Warteliste::marke()), 'Frist um');
check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht'") === 0, 'Zeit wieder frei');
Zeit::$jetzt -= 3601;

// ---- Zusage: Der gehaltene Termin gilt, und nichts läuft mehr
$tun(['aktion' => 'warte-anbieten', 'id' => (string)$eins, 'beginn' => (string)uhr('2027-01-14', '10:05')]);
$a = $tun(['aktion' => 'warte-ja', 'id' => (string)$eins]);
check($a[0] === 'Der Termin steht.' && str_starts_with($a[1], '/?tag=2027-01-14') && $stand($eins) === 'fertig' && Warteliste::zahlen() === ['wartet' => 0, 'angeboten' => 0], 'Zusage');
check($tun(['aktion' => 'warte-ja', 'id' => (string)$eins])[0] === 'Der Termin steht.', 'zweimal zusagen');

// ---- Absagen meldet, dass jemand wartet; ohne Handynummer nur anrufen
$tun($neu(3)); $drei = Speicher::zahl('SELECT MAX(id) FROM warteliste');
check(str_contains($html = WartelisteTabelle::seite($k), 'anrufen, keine Handynummer') && !str_contains($html, 'anbieten"') && str_contains($html, '/vergeben?art=akut&amp;beginn='), 'ohne Nummer: anrufen');
scheitert(fn() => $tun(['aktion' => 'warte-anbieten', 'id' => (string)$drei, 'beginn' => (string)$do]), InvalidArgumentException::class, 'ohne Nummer keine SMS');
$t = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-15', '10:20'), 'patient' => $p(2)], 'Carla')['id'];
check(str_contains($tun(['aktion' => 'absagen', 'id' => (string)$t])[0], 'Die Zeit passt für einen Patienten auf der Warteliste.'), 'Absage meldet Wartende');
// Bekommt er auf dem gewohnten Weg einen Termin, steht er nicht mehr auf der Liste
check(str_contains($tun(['aktion' => 'vergeben', 'terminart' => 'akut', 'beginn' => (string)uhr('2027-01-15', '10:25'), 'patient' => $p(3)])[0], 'Von der Warteliste genommen.') && $stand($drei) === 'fertig', 'vergeben beendet das Warten');

// ---- Von selbst: der Reihe nach, nie dieselbe Zeit zweimal, nur wenn die Praxis bis zum Ende der Frist offen ist
$tun(['aktion' => 'warte-einstellen', 'modus' => 'selbst', 'frist' => '60']);
$tun($neu(1)); $x = Speicher::zahl('SELECT MAX(id) FROM warteliste'); Zeit::$jetzt += 60;
$tun($neu(2)); $y = Speicher::zahl('SELECT MAX(id) FROM warteliste');
check(is_file(Warteliste::marke()), 'Dienst läuft, solange jemand wartet');
foreach ([['07:30', 'vor der Sprechzeit'], ['11:30', 'Frist reicht über den Schluss'], ['20:00', 'abends']] as [$u, $was]) { Zeit::$jetzt = uhr('2027-01-12', $u); check(Warteliste::lauf($k) === 0, $was); }
Zeit::$jetzt = uhr('2027-01-12', '09:01'); $vor = count($sms());
touch($halt = PraxisherzKalender\Sicherungshalt::datei());
check(Warteliste::lauf($k) === 0 && count($sms()) === $vor && PraxisherzKalender\Sicherungshalt::was() === ['SMS der Warteliste'], 'Daten aus einer Sicherung: nichts von selbst');
scheitert(fn() => $tun(['aktion' => 'sicherung-geprueft']), InvalidArgumentException::class, 'nur ein Admin'); check(is_file($halt), 'steht weiter'); unlink($halt);
check(Warteliste::lauf($k) === 2 && count($sms()) === $vor + 2 && Warteliste::lauf($k) === 0, 'zwei Wartende, zwei Angebote, danach Ruhe');
$b = array_column(Speicher::zeilen('SELECT w.id, t.beginn FROM warteliste w JOIN termine t ON t.id = w.angebot WHERE w.stand = \'angeboten\''), 'beginn', 'id');
check(count(array_unique($b)) === 2 && $b[$x] < $b[$y], 'wer länger wartet, bekommt die frühere Zeit');
Speicher::setzen('erinnern_an', '1');
check(Erinnerung::lauf($k) === 0, 'an ein Angebot wird nicht erinnert');
$tun(['aktion' => 'warte-nein', 'id' => (string)$y]);
check($stand($y) === 'weg' && $tun(['aktion' => 'warte-nein', 'id' => (string)$x, 'weiter' => '1'])[0] === 'Die Zeit ist wieder frei. Der Patient wartet weiter.' && $stand($x) === 'wartet', 'Möchte nicht');
Speicher::tun("UPDATE warteliste SET abgelehnt = '[1,2,3]' WHERE id = ?", [$x]);
check(Warteliste::lauf($k) === 0, 'nach drei Angeboten fragt nichts mehr von selbst');

// ---- Wartezeit zu Ende: Er bleibt stehen, bis das Team entscheidet; der Dienst hat nichts mehr zu tun. Entfernt und eine Woche später gelöscht
Zeit::$jetzt = uhr('2027-02-10', '09:00');
check(Warteliste::lauf($k) === 0 && $stand($x) === 'wartet' && !is_file(Warteliste::marke()), 'Wartezeit vorbei');
Pflege::loeschen(); check($stand($x) === 'wartet', 'verschwindet nicht von selbst');
$tun(['aktion' => 'warte-weg', 'id' => (string)$x]);
Zeit::$jetzt = uhr('2027-02-19', '09:00'); Pflege::loeschen();
check(Speicher::zahl('SELECT COUNT(*) FROM warteliste') === 0, 'nach einer Woche gelöscht');

// ---- Zusage und Ende der Frist im selben Augenblick: Wem der Termin zugesagt ist, dem sagt der Dienst nicht mehr ab
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$frei = new ReflectionMethod(Warteliste::class, 'freigeben');
$bietet = static function () use ($k, $tun, $neu): array {
    $tun($neu(1)); $w = Speicher::zahl("SELECT id FROM warteliste WHERE stand = 'wartet'"); $merk = [];
    $t = Warteliste::anbieten($k, $w, Warteliste::passend(Warteliste::eine($k, $w), [], 1, $merk)[0]['beginn'], 'x');
    return [$w, $t];
};
[$w, $t] = $bietet();
check(Warteliste::annehmen($w) === $t && Warteliste::annehmen($w) === $t && $frei->invoke(null, $k, $w, $t, 'Praxisherz', true) === false && $stand($w) === 'fertig' && Termine::eins($k, $t)['stand'] === 'gebucht', 'zugesagt bleibt zugesagt, zweimal geklickt auch');
scheitert(fn() => Warteliste::ablehnen($k, $w, true, 'x'), InvalidArgumentException::class, 'schon zugesagt: nicht still absagen');
Termine::absagen($k, $t, 'x');
$wie = [];
for ($i = 0; $i < 6; $i++) {
    [$w, $t] = $bietet();
    $start = sprintf('%.3f', microtime(true) + 0.6); $p = [];
    foreach (['ja', 'frist', 'ja', 'frist'] as $was) $p[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'lauf', $dir, $was, (string)$w, $start, (string)(Zeit::$jetzt + 3601)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
    $aus = '';
    foreach ($p as [$h, $r]) { $aus .= stream_get_contents($r[1]); $f = (string)stream_get_contents($r[2]); proc_close($h); check($f === '', $f); }
    $ja = Termine::eins($k, $t)['stand'] === 'gebucht'; $wie[] = $aus;
    check($ja ? $stand($w) === 'fertig' && $aus === 'jaja' : $stand($w) === 'wartet' && $aus === 'frei', "halb zugesagt: $aus");
    if ($ja) Termine::absagen($k, $t, 'x'); else Warteliste::streichen($w);
}
echo "Warteliste: vormerken, anbieten, Frist, Zusage, von selbst nur in der Sprechzeit in Ordnung.\n";
