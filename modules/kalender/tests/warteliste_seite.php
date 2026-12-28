<?php
declare(strict_types=1);
// Seite „Warteliste“: Reihenfolge, Blasen, wie lange jemand wartet, „Frühestens ab“, „Noch aktuell?“, online angebotene Zeiten, Regeln der Terminart, 300 Wartende. Es wird nichts verschickt.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Ansicht, Belegt, Hinweise, Speicher, Terminarten, Termine, VergebenAnsicht, Warteliste, WartelisteAnsicht, WartelisteFrist, WartelisteTabelle, Zeit};

$dir = einrichten(); mkdir("$dir/patienten"); mkdir("$dir/meldungen"); verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 1234567']]]);
Speicher::$data = "$dir/daten"; $k = $GLOBALS['kal_test_modul'] = modul($dir);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$heute = Zeit::$jetzt;
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$erst = Terminarten::speichern($k, '', ['name' => 'Erstvorstellung', 'dauer' => '30', 'symbol' => 'person', 'farbe' => '3', 'aktiv' => '1']);
Speicher::tun('UPDATE terminarten SET neu = 1 WHERE kennung = ?', [$erst]);
Terminarten::zeitenSpeichern($k, $erst, ['do' => '9-10']);
Warteliste::einstellen('vorschlagen', '60');
$p = static fn(string $v, string $n, string $geb = '1980-05-04'): array => ['nummer' => '', 'vorname' => $v, 'nachname' => $n, 'geburtsdatum' => $geb];
/** Vor so vielen Tagen vorgemerkt */
$vor = static function (int $tage, array $pat, array $mehr = []) use ($tun, $erst, $heute): int {
    Zeit::$jetzt = $heute - $tage * 86400;
    $tun($mehr + ['aktion' => 'warte-neu', 'terminart' => $erst, 'patient' => $pat, 'handy' => '0171 2345679', 'warte_bis' => '0']);
    Zeit::$jetzt = $heute;
    return Speicher::zahl('SELECT MAX(id) FROM warteliste');
};
$eins = static fn(int $id): array => (array)Speicher::zeile('SELECT * FROM warteliste WHERE id = ?', [$id]);
/** Zeile eines Wartenden */
$zeile = static function (string $name) use ($k): string { preg_match_all('~<tr data-kal-was=.*?</tr>~s', WartelisteTabelle::seite($k), $m); return array_values(array_filter($m[0], static fn(string $z): bool => str_contains($z, $name)))[0] ?? ''; };

// ---- Vormerken: Wartezeit und „Frühestens ab“
$form = WartelisteAnsicht::vormerken((array)Terminarten::eine($erst));
check(str_contains($form, 'name="warte_bis" value="0" checked') && substr_count($form, 'name="warte_bis"') === 6 && str_contains($form, 'name="warte_ab"') && str_contains($form, 'Auf die Warteliste: Erstvorstellung'), 'Erstvorstellung: bis auf Weiteres vorgewählt');
check(str_contains(WartelisteAnsicht::vormerken((array)Terminarten::eine('akut')), 'name="warte_bis" value="28" checked'), 'sonst vier Wochen');
$nora = $vor(133, $p('Nora', 'Beispiel'), ['warte_haelfte' => 'vm']);
check($eins($nora)['bis'] === WartelisteFrist::OFFEN && $eins($nora)['von'] === '2026-09-01', 'bis auf Weiteres');
foreach ([['28', '2027-02-09'], ['56', '2027-03-09'], ['92', '2027-04-14'], ['183', '2027-07-14'], ['365', '2028-01-12'], ['', '2027-02-09'], ['abc', '2027-02-09'], ['14', '2027-02-09']] as [$b, $bis]) check(WartelisteFrist::lesen(['warte_bis' => $b])['bis'] === $bis, "höchstens: $b");
check(WartelisteFrist::lesen(['warte_bis' => '28', 'warte_ab' => '2027-03-01']) === ['von' => '2027-03-01', 'bis' => '2027-03-29', 'dauer' => 28] && WartelisteFrist::lesen(['warte_ab' => '2027-01-01'])['von'] === '2027-01-12', 'gezählt ab dem ersten Tag');
foreach (['2029-01-01', 'morgen'] as $ab) scheitert(fn() => WartelisteFrist::lesen(['warte_ab' => $ab]), InvalidArgumentException::class, "frühestens ab $ab");

// ---- Tabelle: wer am längsten wartet, oben; auch ein laufendes Angebot steht an seinem Platz
$ute = $vor(4, $p('Ute', 'Muster', '1975-02-01'), ['terminart' => 'akut', 'warte_bis' => '28']);
$paul = $vor(100, $p('Paul', 'Probe', '1958-11-20'), ['handy' => '']);
$spaet = $vor(63, $p('Lena', 'Musterfrau', '1991-03-06'), ['warte_ab' => '2027-01-20', 'warte_tage' => ['2', '4'], 'warte_bis' => '183']);
$html = WartelisteTabelle::seite($k);
preg_match_all('~<strong data-kal-p>(.*?)</strong>~', $html, $m);
check($m[1] === ['Beispiel, Nora', 'Probe, Paul', 'Musterfrau, Lena', 'Muster, Ute'], 'Reihenfolge: ' . implode(' | ', $m[1]));
check(str_contains($html, '>Alle 4<') && str_contains($html, '>Erstvorstellung 3<') && str_contains($html, '>Akuttermin 1<') && str_contains($html, '>Zeit frei 4<') && !str_contains($html, 'Angebot läuft') && !str_contains($html, 'Noch aktuell?'), 'Blasen');
$z = $zeile('Nora');
check(str_contains($z, '19 Wochen') && str_contains($z, 'bis auf Weiteres') && str_contains($z, 'vormittags') && str_contains($z, 'Do 14.01. 09:00 anbieten"') && str_contains($z, 'Do 21.01. 09:00 anbieten"'), 'Zeile, freie Zeiten an zwei Tagen');
check(str_contains($zeile('Ute'), '4 Tage') && str_contains($zeile('Ute'), 'bis 05.02.'), 'Tage und Ende');
$z = $zeile('Lena'); check(str_contains($z, 'Di, Do') && str_contains($z, 'ab 20.01.') && !str_contains($z, '14.01.') && str_contains($z, 'Do 21.01. 09:00'), 'nichts vor „Frühestens ab“');
$z = $zeile('Paul'); check(str_contains($z, 'anrufen, keine Handynummer') && str_contains($z, '/vergeben?art=' . $erst . '&amp;beginn=') && str_contains($z, 'data-kal-wl-patient=') && !str_contains($z, 'warte-anbieten'), 'ohne Nummer: anrufen und vergeben');
check([WartelisteTabelle::dauer($heute), WartelisteTabelle::dauer($heute - 86400), WartelisteTabelle::dauer($heute - 21 * 86400), WartelisteTabelle::dauer($heute - 400 * 86400)] === ['heute', '1 Tag', '3 Wochen', '13 Monate'], 'Dauer in Worten');
$do = uhr('2027-01-14', '09:00');
$tun(['aktion' => 'warte-anbieten', 'id' => (string)$nora, 'beginn' => (string)$do]);
$html = WartelisteTabelle::seite($k); preg_match_all('~<strong data-kal-p>(.*?)</strong>~', $html, $m);
check($m[1][0] === 'Beispiel, Nora' && str_contains($html, '>Angebot läuft 1<') && str_contains($zeile('Nora'), 'Nimmt an') && str_contains($zeile('Nora'), 'Angebot bis 10:00 Uhr') && !str_contains($zeile('Paul'), 'Do 14.01. 09:00'), 'Angebot läuft: bleibt oben, die Zeit ist für andere weg');
$tun(['aktion' => 'warte-nein', 'id' => (string)$nora, 'weiter' => '1']);
check(!str_contains($zeile('Nora'), 'Do 14.01. 09:00') && str_contains($zeile('Nora'), 'schon 1 × angeboten') && Termine::eins($k, Speicher::zahl('SELECT MAX(id) FROM termine'))['stand'] === 'abgesagt', 'abgelehnt: diese Zeit nicht noch einmal');

// ---- Online angebotene Zeiten: erst holen, wie beim Vergeben; von selbst nie
$ab = intdiv(uhr('2027-01-21', '09:00'), 300); $rid = Speicher::zahl('SELECT ressource FROM bedarf WHERE terminart = ?', [$erst]);
for ($i = 0; $i < 12; $i++) Speicher::tun("INSERT INTO zellen(ressource, spur, zelle, art, termin) VALUES(?, 0, ?, 'homepage', NULL)", [$rid, $ab + $i]);
$z = $zeile('Lena');
check(preg_match('~<button type="button" data-kal-abschicken [^>]*aria-label="Do 21.01. 09:00 online angeboten, holen und anbieten"[^>]*data-kal-holen="/kalender/online/"~', $z) === 1, 'online angeboten: der Klick holt zuerst: ' . $z);
check(preg_match('~<button type="button" title="Gerade online[^>]*data-ziel="/kalender/vergeben\?art=~', $zeile('Paul')) === 1 || !str_contains($zeile('Paul'), 'Do 21.01.'), 'ohne SMS weiter zum Vergeben');
scheitert(fn() => $tun(['aktion' => 'warte-anbieten', 'id' => (string)$spaet, 'beginn' => (string)uhr('2027-01-21', '09:00')]), Belegt::class, 'nicht geholt: nichts vergeben');
$merk = []; $w = ['tage' => []] + (array)Warteliste::eine($k, $spaet);
check(array_column(Warteliste::passend($w, [], 9, $merk), 'tag') === ['2027-01-28', '2027-01-28', '2027-02-04', '2027-02-04'], 'von selbst nur, was dem Team gehört');
Speicher::tun("DELETE FROM zellen WHERE art = 'homepage'");
check($tun(['aktion' => 'warte-anbieten', 'id' => (string)$spaet, 'beginn' => (string)uhr('2027-01-21', '09:00')])[0] === 'Zeit angeboten.', 'geholt: angeboten'); $tun(['aktion' => 'warte-nein', 'id' => (string)$spaet, 'weiter' => '1']);

// ---- Regeln der Terminart stehen in der Zeile, wie beim Vergeben nur als Hinweis; Höchstzahl am Tag gilt
Speicher::tun("UPDATE terminarten SET fuer_wen = '{\"alter_bis\":17}', max_tag = 0 WHERE kennung = ?", [$erst]);
check(str_contains($zeile('Nora'), 'Alter passt nicht: 46 Jahre') && str_contains($zeile('Nora'), 'noch nichts frei') && !str_contains($zeile('Ute'), 'Alter'), 'Regeln: ' . $zeile('Nora'));
Speicher::tun("UPDATE terminarten SET fuer_wen = '{}', max_tag = NULL, aktiv = 0 WHERE kennung = ?", [$erst]);
check(str_contains($zeile('Nora'), 'Terminart ist ausgeschaltet'), 'ausgeschaltete Terminart steht da'); Speicher::tun('UPDATE terminarten SET aktiv = 1');

// ---- „Von selbst“: Nach drei Angeboten ohne Zusage kommt nichts mehr, das steht in der Zeile
$alt = $eins($nora)['abgelehnt']; Speicher::tun("UPDATE warteliste SET abgelehnt = '[1,2,3]' WHERE id = ?", [$nora]);
check(str_contains($zeile('Nora'), 'schon 3 × angeboten'), 'das Team bietet an: nur die Zahl'); Warteliste::einstellen('selbst', '60');
check(str_contains($zeile('Nora'), 'schon 3 × angeboten</small><span class="tag warn">bitte anrufen</span>') && !str_contains($zeile('Lena'), 'bitte anrufen</span>'), 'von selbst: bitte anrufen');
Warteliste::einstellen('vorschlagen', '60'); Speicher::tun('UPDATE warteliste SET abgelehnt = ? WHERE id = ?', [$alt, $nora]);

// ---- „Noch aktuell?“ einmal nach einem halben Jahr, nur für das Team; ist die Wartezeit vorbei, entscheidet auch das Team
$hinweis = static fn(): array => array_values(array_filter(Hinweise::liste($k, ['kalender' => true], '/kalender'), static fn(array $h): bool => $h['marke'] === 'Warteliste'));
check($hinweis() === [], 'noch nichts zu fragen');
$alt = $vor(183, $p('Udo', 'Neumann', '1949-08-12')); $vorbei = $vor(40, $p('Max', 'Beispielmann', '1960-01-02'), ['warte_bis' => '28']); $sms = count(glob("$dir/ausgang/*.json") ?: []);
$h = $hinweis(); check(count($h) === 1 && $h[0]['zahl'] === 2 && $h[0]['link'] === '/kalender/warteliste' && !preg_match('/Neumann|Beispielmann/', (string)json_encode($h)), 'Hinweis ohne Namen: ' . json_encode($h));
check(str_contains(WartelisteTabelle::seite($k), '>Noch aktuell? 2<') && str_contains($zeile('Neumann'), 'Ja, wartet weiter') && str_contains($zeile('Neumann'), 'anbieten"') && str_contains($zeile('Beispielmann'), 'Wartezeit vorbei') && str_contains($zeile('Beispielmann'), 'Weiter bis 09.02.') && !str_contains($zeile('Beispielmann'), 'anbieten"'), 'gefragt wird das Team');
check($tun(['aktion' => 'warte-weiter', 'id' => (string)$alt]) === ['Wartet weiter.', '/warteliste'] && $eins($alt)['bis'] === WartelisteFrist::OFFEN, 'wartet weiter');
$tun(['aktion' => 'warte-weiter', 'id' => (string)$vorbei]); check($eins($vorbei)['bis'] === '2027-02-09', 'noch einmal so lange');
$tun(['aktion' => 'warte-weiter', 'id' => (string)$vorbei]); check($eins($vorbei)['bis'] === '2027-02-09' && $hinweis() === [] && count(glob("$dir/ausgang/*.json") ?: []) === $sms, 'zweimal geklickt ist einmal; keine Nachricht an den Patienten');
// Von einer über Nacht offenen Seite: Ist die Wartezeit vorbei, bietet auch der Server nichts mehr an
Zeit::$jetzt = uhr('2027-02-10', '09:00'); check(WartelisteFrist::frage((array)Warteliste::eine($k, $vorbei)) === 'vorbei', 'vorbei');
scheitert(fn() => $tun(['aktion' => 'warte-anbieten', 'id' => (string)$vorbei, 'beginn' => (string)uhr('2027-02-18', '09:00')]), InvalidArgumentException::class, 'Wartezeit vorbei: nichts anbieten'); Zeit::$jetzt = $heute;
Zeit::$jetzt = $heute + 400 * 86400; check(WartelisteFrist::frage((array)Warteliste::eine($k, $alt)) === '' && WartelisteFrist::frage((array)Warteliste::eine($k, $vorbei)) === 'vorbei', 'nur einmal gefragt'); Zeit::$jetzt = $heute;
scheitert(fn() => $tun(['aktion' => 'warte-weiter', 'id' => '99999']), InvalidArgumentException::class, 'unbekannt');
// Neu vorgemerkt ist auch eine Antwort; Einträge von früher (ohne dauer und gefragt) gelten weiter
$alt2 = $vor(200, $p('Eva', 'Alt')); check(WartelisteFrist::offen() === 1, 'wieder eine Frage'); $vor(0, $p('Eva', 'Alt')); check(WartelisteFrist::offen() === 0 && Zeit::tagVon((int)$eins($alt2)['zeit']) === '2026-06-26', 'neue Wünsche, wartet aber schon so lange');
// Am selben Tag noch einmal vorgemerkt ist keine Antwort für immer; „Frühestens ab“: Das halbe Jahr beginnt erst dort
$doppelt = $vor(0, $p('Anna', 'Doppelt')); $vor(0, $p('Anna', 'Doppelt'), ['warte_haelfte' => 'vm']); $kuenftig = $vor(0, $p('Bert', 'Kuenftig'), ['warte_ab' => '2027-12-01']);
$fragt = static function (int $id, int $tage) use ($k, $heute): string { Zeit::$jetzt = $heute + $tage * 86400; $f = WartelisteFrist::frage((array)Warteliste::eine($k, $id)); Zeit::$jetzt = $heute; return $f; };
check([$fragt($doppelt, 182), $fragt($doppelt, 183)] === ['', 'aktuell'], 'am selben Tag geändert: nach 183 Tagen wird gefragt');
check([$fragt($kuenftig, 184), $fragt($kuenftig, 323 + 182), $fragt($kuenftig, 323 + 183)] === ['', '', 'aktuell'], 'gezählt ab „Frühestens ab“');
Speicher::tun('DELETE FROM warteliste WHERE id IN (?, ?)', [$doppelt, $kuenftig]);
Speicher::tun("UPDATE warteliste SET von = '2026-12-01', bis = '2027-01-10', zeiten = '{\"tage\":[4],\"haelfte\":\"vm\"}' WHERE id = ?", [$alt2]);
$w = (array)Warteliste::eine($k, $alt2); check($w['dauer'] === 40 && WartelisteFrist::frage($w) === 'vorbei' && WartelisteFrist::weiterBis($w) === '2027-02-21', 'Eintrag von früher');

// ---- 300 Wartende
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
for ($i = 0; $i < 300; $i++) Verzeichnis::speichern(0, ['nummer' => (string)(5000 + $i), 'vorname' => 'Kim', 'nachname' => "Muster$i", 'geburt' => '1980-05-04', 'handy' => '0171 ' . (3000000 + $i)], 'patient');
Verzeichnis::zuruecksetzen();
for ($i = 0; $i < 300; $i++) Warteliste::vormerken($k, ['terminart' => $i % 3 ? $erst : 'akut', 'patient' => ['nummer' => (string)(5000 + $i)] + $p('Kim', "Muster$i"), 'handy' => '', 'warte_bis' => '0', 'warte_tage' => $i % 2 ? ['4'] : []], 'x');
$start = hrtime(true); $html = WartelisteTabelle::seite($k); $ms = (hrtime(true) - $start) / 1e6;
check(substr_count($html, '<tr data-kal-was') === 307 && str_contains($html, 'data-filtert="#kal-wl"') && $ms < 3000, sprintf('300 Wartende: %d ms, %d KB', $ms, strlen($html) / 1024));
if (getenv('ZEIGEN')) printf("300 Wartende: %d ms, %d KB\n", $ms, strlen($html) / 1024);
echo "Warteliste, Seite: Reihenfolge, Wartezeit, „Noch aktuell?“, online Angebotenes und Regeln in Ordnung.\n";
