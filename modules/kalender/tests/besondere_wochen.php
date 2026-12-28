<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// „Besondere Wochen“: Zählen in offenen Wochen und Praxistagen, was als Praxisurlaub zählt, Gemerktes über beendete Schließungen, Tabelle mit Formular, Vorschau und Rechten; dieselbe Regel auf allen Wegen.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/seitenhilfe.php';
use PraxisherzKalender\{Absagelink, Frei, Kalendertage, MenueAngebot, Oeffnung, Online, OnlineAngebot, Ressourcen, Speicher, T2medSperre, Terminarten, Termine, Warteliste, Zeit, Zeitplaene, Zeitplan};

Speicher::$data = "$dir/daten";
$texte = ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]];
$basis = static function (array $e = [], array $f = [], array $sprech = []) use ($dir, $texte, &$k): array {
    verbinden($dir, $e, $f, $texte);
    if ($sprech) { $j = json_decode((string)file_get_contents("$dir/verb/kalender.json"), true); $j['zeiten']['woche']['sprech'] = $sprech + $j['zeiten']['woche']['sprech']; file_put_contents("$dir/verb/kalender.json", json_encode($j)); }
    $k = modul($dir);
    return Oeffnung::paket($k);
};
$zu = static fn(string $von, string $bis, string $art = 'urlaub', array $mehr = []): array => $mehr + ['id' => "$art$von", 'art' => $art, 'von' => $von, 'bis' => $bis, 'titel' => 'Geschlossen'];
$frei = static fn(string ...$t): array => array_map(static fn(string $x): array => ['datum' => $x, 'name' => 'Feiertag'], $t);
$um = static function (string $tag, string $uhr = '09:00'): void { Zeit::$jetzt = uhr($tag, $uhr); };
$s = static fn(?array $x): string => $x ? substr($x['von'], 5) . '..' . substr($x['bis'], 5) : '-';
$soll = static function (array $paket, string $regel, int $x, int $tage, string $soll, string $was) use ($s): void { $ist = $s(Kalendertage::naechstes($regel, $x, $paket, $tage)); check($ist === $soll, "$was ($regel, $x/$tage): $ist statt $soll"); };
$text = $GLOBALS['text']; $um('2027-01-01');

// ==== 1. Quartal: nur Wochen und Tage, an denen offen ist =================================================================
$p = $basis([], $frei('2027-01-01', '2027-01-06', '2027-03-26', '2027-03-29'));
$soll($p, 'quartal_anfang', 1, 0, '01-01..01-10', 'beginnt am Freitag, Feiertag');
$soll($p, 'quartal_anfang', 1, 3, '01-04..01-07', 'drei Praxistage ohne den Feiertag am Mittwoch');
check(PraxisherzKalender\Zeitplaene::naechstes('quartal_anfang', 1, $p) === 'Gilt gerade: Mo 4. bis Fr 8. Januar.' && PraxisherzKalender\Zeitplaene::naechstes('quartal_ende', 1, $p) === 'Nächstes Mal: Mo 22. bis Mi 31. März.', 'genannt werden nur Praxistage, wie im Kopf der Tabelle: ' . PraxisherzKalender\Zeitplaene::naechstes('quartal_anfang', 1, $p));
$soll($p, 'quartal_ende', 1, 0, '03-22..03-31', 'letzte volle Woche'); $soll($p, 'quartal_ende', 1, 3, '03-25..03-31', 'Feiertage unter den letzten drei Tagen');
$p = $basis([$zu('2027-01-04', '2027-01-08')], $frei('2027-01-01'));
$soll($p, 'quartal_anfang', 1, 0, '01-01..01-17', 'erste Woche zu: die nächste zählt'); $soll($p, 'quartal_anfang', 1, 2, '01-11..01-12', 'erste Woche zu, zwei Tage'); $soll($p, 'quartal_anfang', 2, 0, '01-01..01-24', 'zwei offene Wochen');
$p = $basis([$zu('2027-03-22', '2027-03-31')]); $soll($p, 'quartal_ende', 1, 0, '03-15..03-31', 'letzte Woche zu'); $soll($p, 'quartal_ende', 1, 1, '03-19..03-19', 'ein Praxistag');
$p = $basis([$zu('2027-01-01', '2027-03-31')]); check(!array_filter(['2027-01-01', '2027-01-15', '2027-02-15', '2027-03-31'], static fn(string $t): bool => Kalendertage::am('quartal_anfang', $t, 1, $p) || Kalendertage::am('quartal_ende', $t, 1, $p, 5)), 'ganzes Quartal zu: keines');
$p = $basis([], [], ['mi' => []]); $soll($p, 'quartal_anfang', 1, 5, '01-01..01-08', 'Mittwoch immer geschlossen');
foreach (['2027-03-20' => ['2027-04-01', '04-01..04-11', '04-01..04-05'], '2027-09-28' => ['2027-10-01', '10-01..10-10', '10-01..10-05'], '2028-09-28' => ['2028-10-01', '10-01..10-08', '10-02..10-04'], '2029-09-28' => ['2029-10-01', '10-01..10-07', '10-01..10-03']] as $heute => [$t, $w, $d]) {
    $um($heute); $p = $basis();       // beginnt am Donnerstag, Freitag, Sonntag, Montag
    check($s(Kalendertage::am('quartal_anfang', $t, 1, $p)) === $w && $s(Kalendertage::alle('quartal_anfang', 1, $p, Zeit::plus($t, 10), 3)[0] ?? null) === $d, "Quartal ab $t");
}
// Beendete Schließungen stehen nicht mehr im Paket: Die erste Quartalswoche war trotzdem zu
$um('2027-01-08'); Kalendertage::merken($basis([$zu('2027-01-04', '2027-01-08')], $frei('2027-01-01')));
$um('2027-01-11'); $p = $basis([], $frei('2027-01-01')); $soll($p, 'quartal_anfang', 1, 0, '01-01..01-17', 'im Nachhinein'); $soll($p, 'quartal_anfang', 1, 2, '01-11..01-12', 'im Nachhinein, Tage');
Kalendertage::merken($p); $um('2027-01-13'); $soll($basis([], $frei('2027-01-01')), 'quartal_anfang', 1, 3, '01-11..01-13', 'auch nach dem nächsten Merken');
Speicher::tun('DELETE FROM praxisurlaube'); Speicher::tun("DELETE FROM einstellungen WHERE name = 'praxistage'"); Kalendertage::vergessen();

// ==== 2. Was zählt als Praxisurlaub? ======================================================================================
$um('2027-01-12');
$ur = static fn(array $e, array $f = [], array $sp = []): string => implode(' ', array_map($s, Kalendertage::urlaube($basis($e, $f, $sp))));
check($ur([$zu('2027-05-07', '2027-05-07')], $frei('2027-05-06')) === '' && $ur([$zu('2027-05-13', '2027-05-18')]) === '', 'Brückentag und langes Wochenende sind kein Urlaub');
check($ur([$zu('2027-02-08', '2027-02-12')]) === '02-08..02-12', 'Montag bis Freitag ist eine ganze Woche');
check($ur([$zu('2027-02-09', '2027-02-12')]) === '' && $ur([$zu('2027-02-09', '2027-02-12')], $frei('2027-02-08')) === '02-09..02-12' && $ur([$zu('2027-02-08', '2027-02-11')], [], ['fr' => []]) === '02-08..02-11', 'Feiertag und geschlossener Wochentag daneben zählen mit');
check($ur([$zu('2027-12-24', '2027-12-31')], $frei('2027-12-25', '2027-12-26', '2028-01-01')) === '12-24..12-31', 'über Weihnachten');
check($ur([$zu('2027-02-08', '2027-02-10'), $zu('2027-02-11', '2027-02-12', 'fortbildung')]) === '02-08..02-12' && $ur([$zu('2027-02-08', '2027-02-19', 'fortbildung')]) === '', 'zwei Schließungen am Stück sind ein Urlaub, Fortbildung allein ist keiner');
check($ur([$zu('2027-02-08', '2027-02-12'), $zu('2027-02-15', '2027-02-19'), $zu('2027-03-01', '2027-03-05')]) === '02-08..02-19 03-01..03-05', 'zwei Wochen einzeln eingetragen');
check($ur([$zu('2027-02-08', '2027-02-19', 'urlaub', ['stunden' => ['10:00-12:00']])]) === '', 'stundenweise geschlossen ist kein Urlaub');
check($ur([$zu('2027-02-08', '2027-02-19'), ['id' => 's', 'art' => 'sonder', 'von' => '2027-02-13', 'bis' => '2027-02-13', 'titel' => 'Offen', 'zeiten' => ['09:00-11:00']]]) === '02-08..02-19', 'Sonderöffnung an einem geschlossenen Tag gilt nicht, wie in den Öffnungszeiten');
check($ur([$zu('2027-02-08', '2027-02-12'), $zu('2027-02-15', '2027-02-19'), ['id' => 's', 'art' => 'sonder', 'von' => '2027-02-13', 'bis' => '2027-02-13', 'titel' => 'Offen', 'zeiten' => ['09:00-11:00']]]) === '02-08..02-12 02-15..02-19', 'Samstag dazwischen offen: zwei Urlaube');
// Vor und nach dem Urlaub, auch wenn dazwischen wenig offen ist
$p = $basis([$zu('2027-02-08', '2027-02-19')], $frei('2027-02-04'));
$soll($p, 'vor_urlaub', 1, 3, '02-02..02-05', 'drei Praxistage davor, einer ist Feiertag'); $soll($p, 'nach_urlaub', 1, 2, '02-22..02-23', 'zwei Praxistage danach');
$p = $basis([$zu('2027-02-08', '2027-02-19'), $zu('2027-02-26', '2027-03-05')]);
check(array_map($s, Kalendertage::alle('vor_urlaub', 1, $p, '2027-12-31', 3)) === ['02-03..02-05', '02-23..02-25'] && array_map($s, Kalendertage::alle('nach_urlaub', 1, $p, '2027-12-31', 5)) === ['02-22..03-08', '03-08..03-12'], 'vier Praxistage zwischen zwei Urlauben: ' . json_encode(Kalendertage::alle('nach_urlaub', 1, $p, '2027-12-31', 5)));
check($s(Kalendertage::am('nach_urlaub', '2027-03-08', 1, $p, 5)) === '03-08..03-12' && Kalendertage::am('vor_urlaub', '2027-02-25', 1, $p, 3) && !Kalendertage::am('vor_urlaub', '2027-02-22', 1, $p, 3), 'der spätere zählt');
// Heute mitten im Urlaub: Der erste Teil ist beendet und steht nicht mehr im Paket, auch wenn nur die Fortbildung übrig ist
$teile = [$zu('2027-02-08', '2027-02-10'), $zu('2027-02-11', '2027-02-12', 'fortbildung')];
foreach (['2027-02-07', '2027-02-10', '2027-02-11', '2027-02-12', '2027-02-14', '2027-02-15', '2027-02-17', '2027-02-21'] as $t) {
    $um($t); Kalendertage::merken($p = $basis(array_values(array_filter($teile, static fn(array $e): bool => $e['bis'] >= $t))));
    check($s(Kalendertage::am('nach_urlaub', '2027-02-17', 1, $p)) === '02-15..02-21' && $s(Kalendertage::am('nach_urlaub', '2027-02-16', 1, $p, 2)) === '02-15..02-16' && Speicher::zeilen('SELECT von, bis, nach FROM praxisurlaube') === [['von' => '2027-02-08', 'bis' => '2027-02-12', 'nach' => '2027-02-15']], "heute $t: " . json_encode(Speicher::zeilen('SELECT * FROM praxisurlaube')));
}
// Gemerktes aus der Zeit vor dieser Zählung: Fünf Tage Montag bis Freitag gelten weiter
Speicher::tun("DELETE FROM einstellungen WHERE name = 'praxistage'"); $um('2027-02-16'); check($s(Kalendertage::am('nach_urlaub', '2027-02-17', 1, $basis())) === '02-15..02-21', 'ohne gemerkte Praxistage');
Speicher::tun('DELETE FROM praxisurlaube'); Kalendertage::vergessen(); $um('2027-01-12');

// ==== 3. Speichern und Vorschau ===========================================================================================
$p = $basis([$zu('2027-02-08', '2027-02-19')], $frei('2027-02-04'));
$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']); $check = Terminarten::speichern($k, '', ['name' => 'Check-up', 'dauer' => '30']);
$fuenf = static fn(string $z): array => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], $z);
Terminarten::zeitenSpeichern($k, 'akut', $fuenf('10-11')); Terminarten::zeitenSpeichern($k, $blut, $fuenf('8-10'));
foreach (['2027-02-01' => '08:00', '2027-02-02' => '08:10', '2027-02-05' => '08:20'] as $t => $u) Termine::vergeben($k, ['terminart' => $blut, 'tag' => $t, 'uhr' => $u, 'patient' => MAX], 'Carla');
$pr = Zeitplaene::probe($blut, 'vor_urlaub', ['zahl' => '3', 'einheit' => 'tage'], $p);
check($pr['fehler'] === '' && $pr['satz'] === ['Alle Tage leer: Vor dem Praxisurlaub gibt es ', 'keine Termine „Blutabnahme“', '.'] && $pr['naechstes'] === 'Nächstes Mal: Di 2. bis Fr 5. Februar.' && $pr['zeilen'] === ['2 vergebene Termine liegen dann außerhalb und bleiben: Di 02.02., 08:10; Fr 05.02., 08:20.'], json_encode($pr, JSON_UNESCAPED_UNICODE));
check(Zeitplaene::probe($blut, 'vor_urlaub', ['zahl' => '3', 'einheit' => 'tage', 'zeit' => $fuenf('8-9')], $p)['satz'] === ['Gilt an ', '3 Praxistagen', '.'], 'an Tagen keine Rechnung je Woche');
foreach ([['0', 'tage', 'Bitte 1 bis 20 Praxistage wählen.'], ['21', 'tage', 'Bitte 1 bis 20 Praxistage wählen.'], ['5', 'wochen', 'Bitte 1 bis 4 Wochen wählen.'], ['x', 'tage', 'Bitte 1 bis 20 Praxistage wählen.'], [['1'], 'wochen', 'Bitte 1 bis 4 Wochen wählen.']] as [$z, $e, $m]) check(Zeitplaene::probe($blut, 'vor_urlaub', ['zahl' => $z, 'einheit' => $e], $p)['fehler'] === $m, $m);
$id = Zeitplaene::speichern($k, $blut, 'vor_urlaub', ['zahl' => '3', 'einheit' => 'tage'], 'Carla');
$z = Zeitplan::zeilen($blut, $p)[0]; check($z['tage'] === 3 && $z['wochen'] === 1 && $s($z['naechstes']) === '02-02..02-05' && Zeitplan::einer($id)['tage'] === 3, 'gespeichert');
Zeitplaene::speichern($k, $blut, 'vor_urlaub', ['zeit' => []], 'Carla', $id); check(Zeitplan::einer($id)['tage'] === 3, 'ohne Angabe bleibt die Dauer');
$offen = static fn(string $art, string $tag) => count(array_filter(Frei::tag($art, $tag, $p)['plaetze'], static fn(array $x): bool => $x['frei']));
check($offen($blut, '2027-02-01') > 0 && $offen($blut, '2027-02-02') === 0 && $offen($blut, '2027-02-03') === 0 && $offen($blut, '2027-02-05') === 0 && $offen($blut, '2027-02-22') > 0 && $offen('akut', '2027-02-03') > 0, 'keine Blutabnahme in den letzten drei Praxistagen, sonst alles wie immer');
check(count(Termine::klaeren($k)) === 0 && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht'") === 3, 'vergebene Termine bleiben, sie passen zur gewöhnlichen Woche');
// Umgekehrt: Wird aus „mehr Zeiten“ wieder „wie immer“, nennt die Vorschau die Termine
$mehr = Zeitplaene::speichern($k, 'akut', 'vor_urlaub', ['zahl' => '2', 'einheit' => 'tage', 'zeit' => $fuenf('8-11')], 'Carla');
$t = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-02-05', 'uhr' => '09:00', 'patient' => MAX], 'Carla')['id'];
check(Zeitplaene::probeLoeschen($mehr, $p) === '1 vergebener Termin liegt dann außerhalb und bleibt: Fr 05.02., 09:00.' && Zeitplaene::probeLoeschen($id, $p) === '' && Zeitplaene::probeLoeschen(99999, $p) === '', Zeitplaene::probeLoeschen($mehr, $p));
// In T2med sperren: nur an den Tagen, die es trifft
$um('2027-01-20'); $x = array_column(T2medSperre::offen($p, 'akut'), 'satz'); check(in_array('Akuttermin vor dem Praxisurlaub, Mi 3. bis Fr 5. Februar, 08:00–11:00', $x, true), json_encode($x, JSON_UNESCAPED_UNICODE)); $um('2027-01-12');
Termine::absagen($k, $t, 'x'); Zeitplaene::loeschen($k, $mehr);

// ==== 4. Dieselbe Regel auf allen Wegen ===================================================================================
mkdir("$dir/homepage", 0770); Online::$austausch = "$dir/homepage"; Absagelink::setzen(true); $um('2027-01-29');
Zeitplaene::speichern($k, 'akut', 'vor_urlaub', ['zahl' => '3', 'einheit' => 'tage'], 'Carla');
Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '14', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
Online::schritt($k); for ($i = 0; $i < 4; $i++) { Zeit::$jetzt += 601; bote(); Online::schritt($k); } bote();
check(angebot('2027-02-01') !== [] && angebot('2027-02-02') === [] && angebot('2027-02-03') === [] && angebot('2027-02-05') === [], 'Homepage: ' . implode(' ', angebot('2027-02-02')));
$tage = array_unique(array_column(MenueAngebot::frei(['telefon' => 1] + (array)Terminarten::eine('akut'), $p), 'tag')); check(in_array('2027-02-01', $tage, true) && !array_intersect($tage, ['2027-02-02', '2027-02-03', '2027-02-05']), 'Telefonmenü: ' . implode(' ', $tage));
T2medSperre::bestaetigen($blut, 'x', $p); $a = ['online' => 1, 'online_weg' => 'link', 'homepage_anteil' => 100, 'freigabe' => 'sofort'] + (array)Terminarten::eine($blut);
check(OnlineAngebot::waehlbar($a, '2027-02-01', $p) > 0 && OnlineAngebot::waehlbar($a, '2027-02-03', $p) === 0, 'Terminlink');
$merk = []; $w = ['terminart' => $blut, 'von' => '2027-02-02', 'bis' => '2027-02-23', 'tage' => [], 'haelfte' => '', 'person' => 0, 'abgelehnt' => [], 'angebot' => 0];
check((Warteliste::passend($w, $p, 1, $merk)[0]['tag'] ?? '') === '2027-02-22', 'Warteliste: erst nach dem Urlaub');
check(scheitert(static fn() => Termine::vergeben($k, ['terminart' => $blut, 'tag' => '2027-02-03', 'uhr' => '08:00', 'patient' => MAX], 'x'), PraxisherzKalender\Belegt::class, 'Vergeben') !== '', 'auch das Team bekommt die Zeit nicht ohne Einschieben');
$um('2027-01-12'); foreach (Speicher::zeilen("SELECT id FROM zeitplaene WHERE regel = 'vor_urlaub'") as $x) Zeitplaene::loeschen($k, (int)$x['id']);

// ==== 5. Seite, Formular, Rechte ==========================================================================================
$html = static fn(string $q, string $r = 'kalender,einstellen'): string => anfrage('/einstellungen' . $q, null, $r)['html'];
$klar = static fn(string $h): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('/<\/?(th|td|p|div|small|span|button|a|label|option|h[2-4])\b[^>]*>/', ' ', $h)), ENT_QUOTES)));
$teil = static fn(string $h): string => substr($h, $a = (int)strpos($h, 'id="wochen"'), (int)strpos($h, '</section>', $a) - $a);
$setzen = static fn(array $in, string $r = 'kalender,einstellen'): array => $GLOBALS['tun']($in + ['aktion' => 'woche-speichern', 'art' => $blut, 'regel' => 'vor_urlaub', 'zahl' => '1', 'einheit' => 'wochen'], $r);
$h = $teil($html(''));
check(str_contains($klar($h), 'Quartalsanfang nächste: ab Do 01.04. Quartalsende nächste: ab Mo 22.03. Vor dem Urlaub nächste: bis Fr 05.02. Nach dem Urlaub nächste: ab Mo 22.02.') && substr_count($h, 'kal-wochenfeld leer') === 8 && str_contains($klar($h), 'Check-up erst Terminzeiten eintragen'), 'Tabelle: ' . $klar($h));
check(!str_contains($h, 'woche-speichern') && str_contains($h, 'href="/kalender/einstellungen?wochen=' . $blut . '.vor_urlaub#woche"') && str_contains($h, 'aria-label="Blutabnahme vor dem Praxisurlaub: wie immer. Ändern"'), 'Felder sind Verweise');
$h = $teil($html('?wochen=' . $blut . '.vor_urlaub'));
check(preg_match('/<form method="post" action="\/kalender\/aktion"[^>]*data-kal-probe="\/kalender\/zeiten-probe"[^>]*>.*name="aktion" value="woche-speichern".*<button class="primary">Speichern<\/button>.*<\/form>/s', $h) === 1 && preg_match('/name="wie" value="immer" checked/', $h) && str_contains($h, 'name="zeit[mo]" value="08:00–10:00"') && str_contains($klar($h), 'Blutabnahme vor dem Praxisurlaub') && str_contains($klar($h), 'für die letzten Wochen Praxistage'), 'Formular: ' . $klar($h));
$a = $setzen(['wie' => 'keine', 'zahl' => '3', 'einheit' => 'tage', 'zeit' => $fuenf('8-10')]);
check($text($a) === '„Blutabnahme“ vor dem Praxisurlaub: keine Termine. Vergebene Termine bleiben.' && str_ends_with($a['ort'], '#wochen') && !array_filter(Zeitplan::zeiten($n = Speicher::zahl("SELECT id FROM zeitplaene WHERE regel = 'vor_urlaub'"))) && Zeitplan::einer($n)['tage'] === 3, $text($a));
$setzen(['wie' => 'andere', 'regel' => 'quartal_anfang', 'zeit' => $fuenf('8-11')]); $setzen(['wie' => 'andere', 'regel' => 'quartal_ende', 'zahl' => '2', 'zeit' => $fuenf('8-9')]); $setzen(['wie' => 'keine', 'regel' => 'nach_urlaub', 'einheit' => 'tage']);
$h = $teil($html('')); check(str_contains($klar($h), 'Blutabnahme Mehr Zeiten Weniger Zeiten 2 Wochen Keine, 3 Tage vorher Keine, 1 Tag') && str_contains($h, 'title="Nächstes Mal: Di 2. bis Fr 5. Februar."'), $klar($h));
check(str_contains($klar($html('?art=' . $blut)), 'Vor dem Praxisurlaub 3 Praxistage lang'), 'dieselbe Zeile an der Terminart');
$h = $teil($html('?wochen=' . $blut . '.vor_urlaub')); check(preg_match('/name="wie" value="keine" checked/', $h) && str_contains($h, 'name="zahl" min="1" max="20" value="3"') && str_contains($h, '<option value="tage" selected>') && str_contains($klar($h), '2 vergebene Termine liegen dann außerhalb und bleiben: Di 02.02., 08:10; Fr 05.02., 08:20.') && !str_contains($h, 'Mustermann') && str_contains($h, 'aria-current="true"'), 'Feld offen: ' . $klar($h));
// Fehler: Das Feld steht wieder offen da
$a = $setzen(['wie' => 'andere', 'zeit' => $fuenf(' ')]); check($text($a) === 'Bitte Zeiten eintragen oder „keine Termine“ wählen.' && str_contains($a['ort'], '?wochen=' . $blut . '.vor_urlaub') && str_ends_with($a['ort'], '#woche'), $a['ort']);
foreach ([[['wie' => 'nie'], 'Bitte „wie immer“'], [['wie' => 'keine', 'regel' => 'tag'], 'Bitte ein Feld'], [['wie' => 'keine', 'art' => 'gibtesnicht'], 'Diese Terminart'], [['wie' => 'andere', 'zeit' => 'x'], 'Bitte Zeiten eintragen'], [['wie' => 'andere', 'zeit' => ['mo' => 'früh']], 'Montag: '], [['wie' => 'keine', 'zahl' => '99', 'einheit' => 'tage'], 'Bitte 1 bis 20']] as [$in, $m]) check(str_starts_with($text($setzen($in)), $m), $m . ' ' . $text($setzen($in)));
$anzahl = Speicher::zahl('SELECT COUNT(*) FROM zeitplaene'); check($text($setzen(['wie' => 'immer'], 'kalender')) === 'Dafür fehlt das Recht.' && Speicher::zahl('SELECT COUNT(*) FROM zeitplaene') === $anzahl, 'nur mit „einstellen“');
// Vorschau beim Klicken: schreibt nie
$probe = static fn(array $in, string $r = 'einstellen'): array => anfrage('/zeiten-probe', $in + ['aktion' => 'woche-speichern', 'art' => $blut, 'regel' => 'vor_urlaub', 'zahl' => '1', 'einheit' => 'wochen'], $r, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF]);
$satz = static fn(array $in): string => $klar((string)(json_decode($probe($in)['html'], true)['texte']['wochen'] ?? 'nichts'));
check(str_contains($satz(['wie' => 'keine']), 'Nächstes Mal: Mo 1. bis Fr 5. Februar. 3 vergebene Termine liegen dann außerhalb und bleiben:') && $satz(['wie' => 'immer']) === 'Es gelten wieder die gewohnten Zeiten.' && $satz(['wie' => 'andere', 'zeit' => []]) === 'Bitte Zeiten eintragen oder „keine Termine“ wählen.' && $probe(['wie' => 'keine'], 'kalender')['code'] === 403 && Speicher::zahl('SELECT COUNT(*) FROM zeitplaene') === $anzahl, 'Vorschau: ' . $satz(['wie' => 'keine']));
check($text($setzen(['wie' => 'immer'])) === '„Blutabnahme“ vor dem Praxisurlaub: wie immer. Vergebene Termine bleiben.' && $text($setzen(['wie' => 'immer'])) === '„Blutabnahme“ vor dem Praxisurlaub: wie immer.' && Speicher::zahl('SELECT COUNT(*) FROM zeitplaene') === $anzahl - 1, 'wieder wie immer, auch zweimal');
// Je Person eigene Zeiten: „keine“ gilt für alle, „andere“ hat Felder je Person
$zwei = Ressourcen::speichern(0, ['name' => 'Dr. Muster', 'art' => 'person', 'spuren' => '1']); Ressourcen::bedarfSpeichern($k, $blut, [1, $zwei], [], true); $um('2027-01-12');
$h = $teil($html('?wochen=' . $blut . '.vor_urlaub')); check(str_contains($h, 'name="zeit[1][mo]"') && str_contains($h, "name=\"zeit[$zwei][mo]\"") && str_contains($klar($h), 'Dr. Muster'), 'Felder je Person');
$setzen(['wie' => 'keine']); check(array_keys($je = Zeitplan::je(Speicher::zahl("SELECT id FROM zeitplaene WHERE regel = 'vor_urlaub'"))) === [1, $zwei] && !array_filter(array_merge(...array_values($je))) && $offen($blut, '2027-02-03') === 0, 'keine: bei niemandem');
$setzen(['wie' => 'andere', 'zeit' => [1 => $fuenf(''), $zwei => $fuenf('8-9')]]); check(Zeitplan::text(Zeitplan::je(Speicher::zahl("SELECT id FROM zeitplaene WHERE regel = 'vor_urlaub'"))[$zwei], true) === 'Mo–Fr 08:00–09:00', 'nur bei einer Person');
check(!str_contains($html('?wochen=%22%3E%3Cb%3Exyz.x'), 'xyz') && !str_contains($teil($html('?wochen=' . $blut)), 'woche-speichern'), 'Unsinn in der Adresse');
Terminarten::speichern($k, $blut, ['aktiv' => 0]); check(!str_contains($teil($html('')), 'Blutabnahme'), 'ausgeschaltete Terminarten fehlen');
Terminarten::speichern($k, $blut, ['aktiv' => 1]);
// Nur eine Terminart, nichts eingestellt: Die Tabelle ist zugeklappt; mit offenem Feld oder einer Regel steht sie da
Speicher::tun("UPDATE terminarten SET aktiv = 0 WHERE kennung <> 'akut'"); Speicher::tun("DELETE FROM zeitplaene WHERE wochen > 0 AND terminart = 'akut'"); $h = $teil($html(''));
check(str_contains($h, '<details class="kal-andere"><summary>Besondere Wochen') && !str_contains($h, '<h3>') && substr_count($h, 'kal-wochenfeld leer') === 4, 'eine Terminart: zugeklappt'); $h = $teil($html('?wochen=akut.vor_urlaub')); check(!str_contains($h, '<details class="kal-andere">') && str_contains($h, '<h3>') && str_contains($h, 'woche-speichern'), 'Feld offen');
$setzen(['wie' => 'keine', 'art' => 'akut']); $h = $teil($html('')); check(!str_contains($h, '<details class="kal-andere">') && str_contains($h, 'Keine, 1 Woche'), 'mit einer Regel offen');

// ==== 6. Schnell: 366 Tage fragen Urlaub und Praxistage nur einmal ab =====================================================
Kalendertage::vergessen(); $p = $basis([$zu('2027-02-08', '2027-02-19'), $zu('2027-08-02', '2027-08-20')], $frei('2027-05-06', '2027-05-17')); $plaene = Zeitplan::plaene($blut);
$t0 = hrtime(true); for ($i = 0, $t = '2027-01-12'; $i < 366; $i++, $t = Zeit::plus($t, 1)) Zeitplan::waehlen($plaene, $t, $p); $ms = (hrtime(true) - $t0) / 1e6;
check($ms < 400, "ein Jahr dauert $ms ms");
echo "Kalender: „Besondere Wochen“ in Ordnung.\n";
