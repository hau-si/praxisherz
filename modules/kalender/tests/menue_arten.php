<?php
declare(strict_types=1);
// Weitere Terminarten im Telefonmenü: Schalter, arten.json, welche Zeiten, halten und buchen mit Terminart, gemeinsame Grenzen, Zustand. Der Akuttermin steht in menue.php.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/menue_hilfe.php';
use PraxisherzKalender\{Frei, Menue, MenueAngebot, MenueAuftrag, Oeffnung, Speicher, T2medSperre, Terminarten, Termine, Zeit};

Zeit::$jetzt = uhr('2027-01-12', '09:00');
$dir = einrichten(); verbinden($dir); Speicher::$data = "$dir/daten"; $k = modul($dir);
Terminarten::speichern($k, 'akut', ['dauer' => 10, 'takt' => 10]);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$art = static function (string $name, array $zeiten, int $dauer = 20) use ($k): string { $a = Terminarten::speichern($k, '', ['name' => $name, 'dauer' => $dauer]); Terminarten::zeitenSpeichern($k, $a, $zeiten); return $a; };
$blut = $art('Blutabnahme', ['mo' => '8-9', 'di' => '8-10', 'do' => '8-9']);
$erst = $art('Erstvorstellung', ['mi' => '14-17'], 30);
$nr = static fn(string $a): int => (int)Terminarten::eine($a)['nr'];
$eine = static fn(string $a): array => (array)Terminarten::eine($a);
$paket = Oeffnung::paket($k);
$arten = static fn(): ?array => is_file($f = Menue::ordner('arten.json')) ? json_decode((string)file_get_contents($f), true) : null;
$melden = static function () use ($k): void { Menue::lebenszeichen(Menue::bereit($k)); Menue::artenMelden(Menue::artenBereit($k)); };
$ein = ['telefon' => '1', 'gesperrt' => '1'];

// ---- Ab Werk aus; nur Akut: kein arten.json, das Telefon fragt wie bisher ----
check(!$eine($blut)['telefon'] && $eine($blut)['telefon_tage'] === 14 && $eine($blut)['telefon_min'] === 1440, 'Vorgaben');
menue_an($dir, $k); $melden();
check($arten() === null && Menue::artenBereit($k) === [] && Menue::name() === 'Akuttermin' && json_decode((string)file_get_contents(Menue::ordner('bereit.json')), true)['an'] === true, 'nur Akut: nichts Neues im Ordner');
check(str_contains(scheitert(fn() => Menue::speichern($k, ['telefon' => '1'], 'x', $blut), InvalidArgumentException::class, 'Haken'), 'in T2med gesperrt') && !Menue::eingeschaltet($blut), 'eine weitere braucht den Haken, solange dort etwas offen ist');
check(str_starts_with(Menue::speichern($k, $ein, 'Carla Muster', $blut), 'Blutabnahme ist in einigen Minuten') && Menue::eingeschaltet($blut) && !Menue::eingeschaltet($erst), 'einzeln eingeschaltet');
T2medSperre::bestaetigen($erst, 'Carla Muster', $paket);
Menue::speichern($k, ['telefon' => '1', 'telefon_name' => 'Erstvorstellung, für neue Patienten', 'telefon_tage' => '28'], 'x', $erst);
check(Menue::eingeschaltet($erst), 'schon bestätigt: ohne Haken, mit einem Klick');
foreach ([['telefon_tage' => '13'], ['telefon_min' => '5'], ['telefon_name' => str_repeat('x', 41)], ['telefon_tage' => ['14']]] as $in) scheitert(fn() => Menue::speichern($k, $ein + $in, 'x', $erst), InvalidArgumentException::class, json_encode($in));
$melden();
$d = $arten();
check($d['format'] === 1 && array_map(static fn(array $a): array => [$a['nr'], $a['name'], $a['akut'], $a['tage']], $d['arten']) === [[$nr('akut'), 'Akuttermin', true, 6], [$nr($blut), 'Blutabnahme', false, 14], [$nr($erst), 'Erstvorstellung, für neue Patienten', false, 28]], 'arten.json: Akut zuerst, dann nach Reihenfolge: ' . json_encode($d, JSON_UNESCAPED_UNICODE));
check($d['arten'][0]['uhren'] === [] && $d['arten'][1]['uhren'] === ['0480', '0500', '0520', '0540', '0560', '0580'] && $d['arten'][2]['uhren'][0] === '0840', 'nur Uhrzeiten, die es gibt: ' . json_encode($d['arten'][1]['uhren']));
check((fileperms(Menue::ordner('arten.json')) & 0777) === 0660 && !str_contains((string)json_encode($d), $blut), 'lesbar für das Telefon, ohne innere Kennung');
$vor = (string)file_get_contents(Menue::ordner('bereit.json'));
check(json_decode($vor, true)['an'] === true && !str_contains($vor, '1-0480'), 'bereit.json beschreibt weiter nur den Akuttermin');

// ---- Farbe, Reihenfolge, Umbenennen, höchstens vier ----
Terminarten::speichern($k, $blut, ['farbe' => 7]);
check(Menue::artenBereit($k) === $d['arten'], 'Farbe ändert am Telefon nichts');
$vier = $art('Impfung', ['fr' => '9-10'], 10); $fuenf = $art('Gespräch', ['fr' => '10-11']);
Menue::speichern($k, $ein, 'x', $vier);
check(scheitert(fn() => Menue::speichern($k, $ein, 'x', $fuenf), InvalidArgumentException::class, 'fünfte') === Menue::ZU_VIELE && !Menue::eingeschaltet($fuenf) && count(Menue::arten()) === 4 && Menue::name() === 'Termine', 'höchstens vier');
check(str_contains(Menue::speichern($k, ['telefon' => '0'], 'x', $vier), 'nicht mehr buchbar') && Menue::nimmtAn('akut') && !in_array($nr($vier), array_column($arten()['arten'], 'nr'), true), 'ausgeschaltet ist sie sofort weg, die anderen bleiben');

// ---- Welche Zeiten: früheste an drei Tagen, bis zum Vortag, zwei bleiben dem Team ----
$z = static fn(string $a): array => array_map(static fn(array $p): string => Zeit::kurz($p['tag']) . ' ' . $p['uhr'], MenueAngebot::fuerAnruf($eine($a), Oeffnung::paket($k)));
check($z($blut) === ['Do 14.01. 08:00', 'Mo 18.01. 08:00', 'Di 19.01. 08:00'], 'drei Tage, nie heute: ' . implode(', ', $z($blut)));
check(max(array_column(MenueAngebot::frei($eine($blut), $paket), 'tag')) === '2027-01-26' && max(array_column(MenueAngebot::frei($eine($erst), $paket), 'tag')) === '2027-02-03', 'so weit voraus wie eingestellt');
$jeTag = array_count_values(array_column(MenueAngebot::frei($eine($blut), $paket), 'tag'));
check($jeTag['2027-01-14'] === 1 && $jeTag['2027-01-19'] === 4, 'zwei am Tag behält das Team: ' . json_encode($jeTag));
Terminarten::zeitenSpeichern($k, $fuenf, ['do' => '10-14']); Menue::speichern($k, ['telefon_tage' => '7'] + $ein, 'x', $fuenf);
check($z($fuenf) === ['Do 14.01. 10:00', 'Do 14.01. 10:20', 'Do 14.01. 10:40'], 'gibt es nur einen Tag, dann dort: ' . implode(', ', $z($fuenf)));
Menue::speichern($k, ['telefon' => '0'], 'x', $fuenf);
$t = hrtime(true); MenueAngebot::fuerAnruf($eine($erst), $paket); $ms = (hrtime(true) - $t) / 1e6;
$t = hrtime(true); Menue::artenBereit($k); $ganz = (hrtime(true) - $t) / 1e6;
check($ms < 1000, "am anderen Ende wartet jemand: $ms ms");

// ---- Halten und buchen: dieselbe Terminart hin und zurück ----
$a = anruf(); $h = frage('halten', $a, ['terminart' => $nr($blut)]);
check($h['stand'] === 'frei' && $h['terminart'] === $nr($blut) && zeiten($h) === ['Do 14.01. 08:00', 'Mo 18.01. 08:00', 'Di 19.01. 08:00'], 'gehalten: ' . json_encode($h));
check(frage('halten', $a, ['terminart' => $nr($blut)]) === $h && frage('halten', $a, ['terminart' => $nr($erst)]) === ['stand' => 'voll'], 'derselbe Anruf: dieselben Zeiten, nie die einer anderen Terminart');
check(array_column(Frei::tag($blut, '2027-01-14', $paket)['plaetze'], null, 'uhr')['08:00']['frei'] === false, 'solange bekommt sie kein anderer');
$v = '20270112_090100_' . substr($a, 0, 8);
Menue::speichern($k, ['telefon' => '0'], 'x', $blut);
check(frage('buchen', $a, ['nr' => 2, 'vorgang' => $v])['stand'] === 'gebucht', 'mitten im Anruf ausgeschaltet: Gehaltenes darf noch gebucht werden');
$termin = Speicher::zeile("SELECT * FROM termine WHERE menue = 1 ORDER BY id DESC LIMIT 1");
check($termin['terminart'] === $blut && Zeit::uhrVon((int)$termin['beginn']) === '08:00' && $termin['tag'] === '2027-01-18' && Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten'") === 0, 'Termin mit der richtigen Terminart');
check(Termine::eins($k, (int)$termin['id'])['handy'] === NUMMER, 'die Bestätigung geht an die Nummer des Anrufers');
foreach (['ausgeschaltet' => $nr($blut), 'unbekannt' => 999, 'kaputt' => 'x', 'leer' => null] as $was => $n) check(frage('halten', anruf(), ['terminart' => $n]) === ['stand' => 'voll'], "$was: wie nichts frei");
Menue::speichern($k, $ein, 'x', $blut);
$x = frage('halten', $a = anruf());
check($x['stand'] === 'frei' && !isset($x['terminart']) && zeiten($x)[0] === '10:00', 'ohne Terminart: Akut, ohne neues Feld in der Antwort (älteres Telefon)');
frage('loslassen', $a);

// ---- Grenzen je Rufnummer gelten über alle Terminarten zusammen ----
bucht_am_telefon(['terminart' => $nr($erst)]); bucht_am_telefon();
check(Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gebucht'") === 3, 'drei Buchungen');
foreach ([$nr($blut), $nr($erst), $nr('akut')] as $n) check(frage('halten', anruf(), ['terminart' => $n]) === ['stand' => 'voll'], 'die vierte mit dieser Nummer gibt es bei keiner Terminart');
check(frage('halten', $a = anruf(), ['terminart' => $nr($blut), 'nummer' => FESTNETZ])['stand'] === 'frei', 'andere Nummer');
frage('loslassen', $a);

// ---- Was einer fehlt, hält die anderen nicht auf ----
$melden(); file_put_contents(Menue::ordner('telefon.json'), json_encode(['format' => 1, 'stand' => 'ok', 'arten' => [$nr($blut), $nr('akut')]]));
check(Menue::zustand($k)['art'] === 'gelb' && Menue::zustand($k)['text'] === 'Erstvorstellung: Die Ansagen entstehen gerade.', Menue::zustand($k)['text']);
file_put_contents(Menue::ordner('telefon.json'), json_encode(['format' => 1, 'stand' => 'ok', 'arten' => [$nr($blut), $nr($erst), $nr('akut')]]));
check(Menue::zustand($k)['art'] === 'an' && Menue::gesprochen($eine($erst)), Menue::zustand($k)['text']);
Terminarten::zeitenSpeichern($k, $erst, ['fr' => '14-17']);
check(!in_array($nr($erst), array_column(Menue::artenBereit($k), 'nr'), true) && count(Menue::artenBereit($k)) === 2, 'neue Zeiten sind in T2med noch nicht gesperrt: fehlt im Menü');
$s = Menue::zustand($k);
check($s['art'] === 'gelb' && str_starts_with($s['text'], 'Erstvorstellung: Zeiten noch nicht als in T2med gesperrt bestätigt: Fr 14:00–17:00'), $s['text']);
Terminarten::speichern($k, $erst, ['aktiv' => 0]);
check(!Menue::an($erst) && Menue::an($blut), 'ausgeschaltete Terminart');
// Nur eine weitere, ohne Akut: bereit.json sagt „aus“, ein älteres Telefon tut nichts
Menue::speichern($k, ['telefon' => '0'], 'x'); $melden();
check(json_decode((string)file_get_contents(Menue::ordner('bereit.json')), true)['an'] === false && array_column($arten()['arten'], 'nr') === [$nr($blut)] && Menue::nimmtAn() && !Menue::nimmtAn('akut') && Menue::lebt(), 'nur eine weitere');
check(frage('halten', anruf(), ['nummer' => FESTNETZ]) === ['stand' => 'voll'], 'Akut ist aus');
Menue::anhalten('Carla Muster');
check($arten() === null && Menue::artenBereit($k) === [] && frage('halten', anruf(), ['terminart' => $nr($blut), 'nummer' => FESTNETZ]) === ['stand' => 'voll'], 'Notschalter gilt für alle');
Menue::speichern($k, $ein, 'x');
check(Menue::halt() !== null, 'eine weitere einschalten hebt den Notschalter nicht auf');
Menue::weiter($k); $melden();
check(count($arten()['arten']) === 2, 'weiter');
Menue::speichern($k, ['telefon' => '0'], 'x'); Menue::speichern($k, ['telefon' => '0'], 'x', $blut); Terminarten::speichern($k, $erst, ['aktiv' => 1]); Menue::speichern($k, ['telefon' => '0'], 'x', $erst);
check(!Menue::eingeschaltet() && $arten() === null && Menue::zustand($k)['art'] === 'aus', 'alles aus');
// Dienst: schreibt arten.json von selbst
Menue::speichern($k, $ein, 'x', $blut); @unlink(Menue::ordner('arten.json')); Menue::dienst($k, 1);
check(($arten()['arten'][0]['nr'] ?? 0) === $nr($blut), 'der Dienst schreibt arten.json');
printf("Kalender: weitere Terminarten im Telefonmenü in Ordnung (Angebot %.0f ms, arten.json %.0f ms).\n", $ms, $ganz);
