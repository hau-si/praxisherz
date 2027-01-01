<?php
declare(strict_types=1);
// Gruppe „Vorarzt und Vorsorge“ (src/Vorsorge.php): Muster und Sprachen, Altersgrenzen, „Fragen ergänzen“, Akteneintrag, Kasten für die Abrechnung, Übergabe an das Modul Auswertung. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzFragebogen\{Ansicht, Boegen, Einladungen, Entwurf, Gliederung, Muster, Scores, Speicher, Vorsorge};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-vorsorge-' . bin2hex(random_bytes(4));
foreach (['daten', 'schl', 'verb'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten"; Scores::$musterOrdner = ''; PraxisherzPatienten::$ordner = "$dir/keine"; Vorsorge::$austausch = "$dir/austausch";
file_put_contents("$dir/schl/fragebogen.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('fragebogen', ['X' => '1'], "$dir/verb", "$dir/schl");
$wirft = static function (callable $x): string { try { $x(); } catch (InvalidArgumentException $e) { return $e->getMessage(); } return ''; };
$ids = static fn(array $daten): array => array_column($daten['bausteine'], 'id');
$unsere = static fn(array $daten): array => array_values(array_intersect($ids($daten), Vorsorge::IDS));

// ---- Muster ------------------------------------------------------------------------------------------------------------------------
$alle = Muster::alle();
foreach ($alle as $m => $b) check($unsere($b) === (in_array($m, ['aufnahme', 'aufnahmelang'], true) ? Vorsorge::IDS : []), "$m: Fragen nur in den beiden Aufnahmebögen");
check(array_column(Vorsorge::fragen(), 'id') === Vorsorge::IDS && in_array(Vorsorge::NAME, array_column(Muster::gruppen(), 'name'), true), 'fertige Gruppe im Editor');
foreach (Vorsorge::fragen() as $x) {
    check($x['pflicht'] === false && !isset($x['vorwahl']) && $x['nur']['versicherung'] === ['gesetzlich'], $x['id'] . ': freiwillig, nichts vorbelegt, nur gesetzlich');
    foreach (['en', 'uk'] as $c) check(count(Vorsorge::SPRACHEN[$c][$x['id']][2] ?? []) === count($x['optionen'] ?? []) && (Vorsorge::SPRACHEN[$c][$x['id']][1] !== '') === isset($x['hilfe']), "$c/{$x['id']}: vollständig übersetzt");
}
$lang = Boegen::pruefen($alle['aufnahmelang']);
foreach ($lang['bausteine'] as $x) if (in_array($x['id'], Vorsorge::IDS, true)) foreach (['en', 'uk'] as $c) check(($lang['sprachen'][$c]['bausteine'][$x['id']]['frage'] ?? '') === Vorsorge::SPRACHEN[$c][$x['id']][0], "Muster auf $c: {$x['id']}");
$soll = array_map(static fn(array $x): array => Boegen::pruefen(['bausteine' => [...array_map(static fn(array $y): array => $y, Vorsorge::fragen())]])['bausteine'][array_search($x['id'], Vorsorge::IDS, true)], Vorsorge::fragen());
$ist = array_map(static function (array $x): array { unset($x['abschnitt']); return $x; }, array_values(array_filter($lang['bausteine'], static fn(array $x): bool => in_array($x['id'], Vorsorge::IDS, true))));
check($ist == $soll, 'Musterdatei und Gruppe haben denselben Wortlaut');
foreach (['aufnahme', 'aufnahmelang'] as $m) {
    $q = Boegen::pruefen($alle[$m])['bausteine']; $i = array_search('chronkrank', array_column($q, 'id'), true);
    check($q[$i]['abschnitt'] === Vorsorge::NAME && $q[$i - 1]['id'] === 'bmi' && $q[$i + count(Vorsorge::IDS)]['abschnitt'] !== '', "$m: eigener Abschnitt nach Größe und Gewicht");
    check(isset(Gliederung::SPRACHEN['en'][Vorsorge::NAME], Gliederung::SPRACHEN['uk'][Vorsorge::NAME]), 'Name des Abschnitts übersetzt');
}

// ---- Alter und Versicherung --------------------------------------------------------------------------------------------------------
$fuer = static fn(?int $a, ?array $wahl = null, array $b = [], string $g = 'm'): array => $unsere(Boegen::fuerPatient(($b ?: []) + $lang, $g, $a, $wahl));
$vor = ['chronkrank', 'vorarzt', 'vorarztname'];
check($fuer(6) === $vor && $fuer(17) === $vor, 'Kind: nur nach dem Vorarzt');
check($fuer(18) === [...$vor, 'checkup'] && $fuer(34) === [...$vor, 'checkup'] && $fuer(35) === [...$vor, 'checkup', 'hautkrebs'] && $fuer(49) === $fuer(35), 'ab 18 Check-up, ab 35 Haut');
check($fuer(50) === array_values(array_diff(Vorsorge::IDS, ['aorta'])) && $fuer(64) === $fuer(50) && $fuer(65) === Vorsorge::IDS && $fuer(null) === Vorsorge::IDS, 'ab 50 Darm, ab 65 Bauchschlagader; Alter unbekannt: alle');
check(!in_array('aorta', $fuer(70, null, [], 'w'), true) && in_array('aorta', $fuer(70, null, [], ''), true), 'Bauchschlagader nur Männer; Geschlecht unbekannt: fragen');
check(count(array_filter(Vorsorge::fragen(), static fn(array $x): bool => !in_array($x['typ'], ['janein', 'auswahl'], true))) === 1, 'bis auf den Namen der Praxis alles zum Antippen');
$offen = ['versicherung' => ''] + $lang;
check($fuer(60, ['versicherung' => 'privat', 'vertretung' => false], $offen) === [] && $fuer(60, ['versicherung' => 'gesetzlich', 'vertretung' => false], $offen) === $fuer(60), 'ein Bogen für alle: privat ohne diese Fragen');
$gefragt = array_column(Boegen::fuerPatient($offen, 'w', 60, ['versicherung' => 'fragen', 'vertretung' => false])['bausteine'], null, 'id');
check($gefragt['chronkrank']['wenn'] === ['id' => 'versfrage', 'wert' => 0] && $gefragt['vorarzt']['und'] === ['id' => 'versfrage', 'wert' => 0], 'Patient wird nach der Versicherung gefragt: hängt an der Antwort');
$bk = (string)json_encode(Boegen::fuerBriefkasten(Boegen::fuerPatient($lang, 'w', 60)));
check(!str_contains($bk, 'alter_min') && !str_contains($bk, '03220') && !str_contains($bk, 'brechnung'), 'an den Briefkasten gehen weder Alter noch etwas zur Abrechnung');

// ---- „Fragen ergänzen“ -------------------------------------------------------------------------------------------------------------
Boegen::musterAnlegen();
$da = array_column(Boegen::alle(), null, 'muster');
foreach ($da as $m => $b) check(!Vorsorge::fehlt($b), "$m: kein Angebot (hat die Fragen oder braucht sie nicht)");
$ohne = static function (array $daten): array {
    $daten['bausteine'] = array_values(array_filter($daten['bausteine'], static fn(array $x): bool => !in_array($x['id'], Vorsorge::IDS, true)));
    foreach ($daten['sprachen'] ?? [] as $c => $s) $daten['sprachen'][$c]['bausteine'] = array_diff_key($s['bausteine'], array_flip(Vorsorge::IDS));
    return $daten;
};
$altLang = $ohne($da['aufnahmelang']['daten']); $id = Boegen::speichern(0, 'Aufnahmebogen (ausführlich)', 'k', true, $altLang, 'anna'); $b = Boegen::eins($id);
check($b['daten'] == $altLang && Vorsorge::fehlt($b), 'alter Bogen: unverändert gespeichert, Angebot');
check(Gliederung::muster($altLang['bausteine']) === 'aufnahmelang' && Gliederung::muster($ohne($da['aufnahme']['daten'])['bausteine']) === 'aufnahme' && Gliederung::muster($da['aufnahme']['daten']['bausteine']) === 'aufnahme', 'Muster auch ohne die neuen Fragen erkannt');
Vorsorge::speichern($id, 'Anna'); $n = Boegen::eins($id)['daten']; $q = $n['bausteine']; $i = array_search('chronkrank', $ids($n), true);
check($unsere($n) === Vorsorge::IDS && $ohne($n) == $altLang && $q[$i]['abschnitt'] === Vorsorge::NAME && $q[$i + count(Vorsorge::IDS)]['abschnitt'] === 'Notfallkontakt' && $q[$i - 1]['id'] === 'berufart', 'eingesetzt vor Notfallkontakt, Kontakt und Unterschrift; sonst nichts geändert');
check($n['sprachen']['en']['bausteine']['darmspieg']['frage'] === Vorsorge::SPRACHEN['en']['darmspieg'][0] && ($n['sprachen']['uk']['bausteine']['vorarzt']['optionen'][1] ?? '') === 'Так, але рідше' && !isset($n['sprachen']['tr']), 'Übersetzungen kommen mit, keine neue Sprache');
check(!Vorsorge::fehlt(Boegen::eins($id)) && str_contains($wirft(static fn() => Vorsorge::speichern($id, 'Anna')), 'schon') && Boegen::eins($id)['daten'] === $n && Vorsorge::ergaenzen($n) === $n, 'ein zweites Mal ändert nichts');
// Umformulierte Frage und selbst übersetzte bleiben, wie die Praxis sie geschrieben hat
$um = $n; $um['bausteine'][$i]['frage'] = 'Sind Sie dauerkrank?'; unset($um['sprachen']['en']['bausteine']['chronkrank']); $um['sprachen']['uk']['bausteine']['checkup']['frage'] = 'eigene';
$g = Vorsorge::uebersetzen($um); check(!isset($g['sprachen']['en']['bausteine']['chronkrank']) && $g['sprachen']['uk']['bausteine']['checkup']['frage'] === 'eigene', 'nur unveränderter Wortlaut, nichts überschreiben');
// Offener Entwurf: nicht daran vorbei speichern
$id2 = Boegen::speichern(0, 'Erstaufnahme', '', true, ['bausteine' => [['id' => 'a', 'typ' => 'janein', 'frage' => 'Husten?'], ['id' => 'b', 'typ' => 'text', 'frage' => 'Seit wann?', 'wenn' => ['id' => 'a', 'wert' => 'ja']], ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'Unterschrift']]], 'anna');
$b2 = Boegen::eins($id2); Entwurf::speichern(0, $id2, 0, $b2['version'], ['titel' => 'Erstaufnahme', 'kurz' => '', 'aktiv' => true, 'daten' => $b2['daten']], 'Carla');
check(str_contains($wirft(static fn() => Vorsorge::speichern($id2, 'Anna')), 'Entwurf') && $unsere(Boegen::eins($id2)['daten']) === [], 'offener Entwurf: Hinweis statt Speichern');
Entwurf::bogenWeg($id2); Vorsorge::speichern($id2, 'Anna'); $n = Boegen::eins($id2)['daten'];
check($ids($n) === ['a', 'b', ...Vorsorge::IDS, 'u'] && !isset($n['bausteine'][2]['abschnitt']), 'Bogen ohne Abschnitte: vor der Unterschrift, ohne eigenen Abschnitt');
// Wem es nicht angeboten wird
foreach (['Aufnahmebogen Privat' => '', 'Aufnahmebogen Vertretung' => '', 'Migräne' => ''] as $t => $v) check(!Vorsorge::fehlt(['titel' => $t, 'daten' => $altLang + ['versicherung' => $v]]), "$t: kein Angebot");
foreach (['Einwilligung Fotoaufnahmen', 'Tonaufnahme', 'Aufnahmebogen Reisemedizin', 'Aufnahme (Selbstzahler)', 'Anmeldung zum Ultraschall', 'Bestandsaufnahme Wunde'] as $t) check(!Vorsorge::fehlt(['titel' => $t, 'daten' => $altLang + ['versicherung' => '']]), "$t: kein Angebot");
foreach (['Aufnahmebogen', 'Neupatient', 'Neuer Patient', 'Anmeldung', 'Anmeldebogen' => '', 'Anamnese', 'Anamnesebogen Erwachsene', 'Patientenaufnahme', 'Erstanamnese'] as $t) if ($t !== '') check(Vorsorge::fehlt(['titel' => $t, 'daten' => $altLang + ['versicherung' => '']]), "$t: Angebot");
$idNein = Boegen::speichern(0, 'Neupatient', 'k', true, $altLang, 'anna'); check(Vorsorge::fehlt(Boegen::eins($idNein)), 'Angebot'); Vorsorge::ablehnen($idNein); Vorsorge::ablehnen($idNein); check(!Vorsorge::fehlt(Boegen::eins($idNein)) && $wirft(static fn() => Vorsorge::ablehnen(99999)) !== '', '„Nicht nötig“ gilt auf Dauer, nur für diesen Bogen');
check(!Vorsorge::fehlt(['titel' => 'Aufnahme', 'daten' => ['versicherung' => 'privat'] + $altLang]), 'nur für Privatpatienten: kein Angebot');
check($unsere($da['privat']['daten']) === [] && $da['privat']['daten'] == Boegen::pruefen(Muster::alle()['privat']), 'Privatbogen unverändert');
// Stelle: nie zwischen Frage und Folgefrage, nie in die Mitte eines Abschnitts
$x = static fn(string $id, array $dazu = []): array => ['id' => $id, 'typ' => 'text', 'frage' => $id] + $dazu;
$l = [$x('a', ['abschnitt' => 'Eins']), $x('b', ['abschnitt' => 'Zwei']), $x('c'), ['id' => 'm', 'typ' => 'email', 'frage' => 'Mail', 'wenn' => ['id' => 'c', 'op' => 'gefuellt']]];
[$st, $neu] = Vorsorge::einsatz($l); check($st === 1 && $neu[0]['abschnitt'] === Vorsorge::NAME, 'vor dem Abschnitt mit dem Kontakt');
[$st, $neu] = Vorsorge::einsatz([$x('a', ['abschnitt' => 'Eins']), ['id' => 'm', 'typ' => 'email', 'frage' => 'Mail']]); check($st === 1 && !isset($neu[0]['abschnitt']), 'nur ein Abschnitt: ohne eigenen, sonst rutschte der Kontakt hinein');
[$st, $neu] = Vorsorge::einsatz([$x('a', ['nur' => ['vertretung' => 'ja']])]); check($st === 1 && $neu[0]['nur']['vertretung'] === 'nein', 'Bogen mit Vertretung: dort nicht');
[$st] = Vorsorge::einsatz([['id' => 'm', 'typ' => 'email', 'frage' => 'Mail'], ['id' => 't', 'typ' => 'telefon', 'frage' => 'Handy'], $x('a'), $x('b'), ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'U']]); check($st === 4, 'Kontakt am Anfang: trotzdem vor den Schluss, nicht ganz nach vorn');

// ---- Akteneintrag und Kasten --------------------------------------------------------------------------------------------------------
$tag = strtotime('2026-12-20 10:00');
$e = static fn(array $f = [], ?array $bogen = null): array => $f + ['id' => 'aaaaaaaaaaaaaaaaaaaaaa', 'titel' => 'Aufnahmebogen', 'name' => 'Erwin Muster', 'geburtsdatum' => '1956-04-01', 'geschlecht' => 'm', 'nummer' => '4711', 'geb_ok' => 1, 'vertretung' => '', 'ausgefuellt' => $tag, 'bogen' => $bogen ?? $lang];
$a = ['chronkrank' => 'ja', 'vorarzt' => 0, 'vorarztname' => 'Praxis Beispiel, Musterstadt, im Herbst', 'checkup' => 1, 'hautkrebs' => 3, 'darmberat' => 1, 'darmspieg' => 0, 'aorta' => 1];
$in = static fn(array $x = []): array => ['antworten' => $x + $a];
$t = Boegen::akteText($lang, $in() + ['tag' => '2026-12-20'], 'Aufnahmebogen');
check(str_contains($t, "\nPat: Dauerkrank: Ja; Andere Hausarztpraxis in 12 Monaten: Ja, etwa alle drei Monate oder öfter; dort: Praxis Beispiel, Musterstadt, im Herbst\n") && str_contains($t, "Pat: Gesundheitsuntersuchung: 2025; Hautkrebs-Vorsorge: 2023 oder früher\n") && str_contains($t, 'Pat: Beratung Darmkrebs-Früherkennung: Nein; Darmspiegelung: Ja, in den letzten 10 Jahren; Ultraschall Bauchschlagader: Nein'), 'Akteneintrag knapp, mit Jahren statt „letztes Jahr“: ' . $t);
check(!str_contains($t, '03220') && !str_contains($t, 'brechnung') && str_contains(Boegen::akteText($lang, $in(['checkup' => 4]) + ['tag' => '2026-12-20'], 'A'), 'Gesundheitsuntersuchung: Noch nie'), 'keine Abrechnung in der Akte; noch nie');
$h = Vorsorge::hinweise($e(), $in());
check(count($h) === 5 && str_contains($h[0], 'Kontakte beim Vorarzt in der Akte festhalten. Dann kann die 03220H gelten (KV, nicht HZV).') && str_contains($h[1], 'zuletzt 2025. Sie steht ab 2028 wieder zu') && str_contains($h[2], 'zuletzt 2023 oder früher. Es steht ab 35 Jahren alle zwei Jahre zu') && $h[3] === 'Beratung zur Darmkrebs-Früherkennung steht einmal zu (01740).' && str_contains($h[4], 'Männern ab 65 Jahren einmal zu (01747 und 01748)'), 'Kasten: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
$satz = static fn(array $x, string $geb = '1970-04-01', string $g = 'm'): string => implode(' | ', Vorsorge::hinweise($e(['geburtsdatum' => $geb, 'geschlecht' => $g]), ['antworten' => $x]));
check(str_contains($satz(['checkup' => 3]), 'steht wieder zu') && str_contains($satz(['checkup' => 2]), 'ab 2027 wieder zu') && str_contains($satz(['checkup' => 0]), 'ab 2029') && str_contains($satz(['checkup' => 4]), 'laut Patient noch nie. Sie steht ab 35 Jahren in jedem dritten'), 'Kalenderjahre');
check(str_contains($satz(['checkup' => 3], '1996-01-01'), 'nur einmal') && str_contains($satz(['checkup' => 4], '1996-01-01'), 'zwischen 18 und 34 Jahren einmal') && $satz(['checkup' => 4], '2010-01-01') === '', 'unter 35 einmal, Kind nichts');
check(str_contains($satz(['vorarzt' => 1]), 'seltener') && $satz(['chronkrank' => 'nein']) === '' && $satz(['vorarzt' => 2]) === '' && $satz(['vorarzt' => 3, 'checkup' => 5, 'hautkrebs' => 5, 'darmberat' => 2, 'darmspieg' => 3, 'aorta' => 2], '1950-01-01') === '', 'seltener, nein, weiß nicht');
check($satz(['darmberat' => 0]) === '' && $satz(['darmberat' => 1], '1976-12-21') === '' && $satz(['darmberat' => 1], '1976-12-20') !== '', 'schon beraten; mit 49 nichts, am 50. Geburtstag ja');
check($satz(['aorta' => 1]) === '' && $satz(['aorta' => 1], '1950-01-01', 'w') === '' && $satz(['aorta' => 0], '1950-01-01') === '' && $satz(['hautkrebs' => 1]) === '' && $satz(['hautkrebs' => 4], '1995-01-01') === '' && str_contains($satz(['hautkrebs' => 4]), 'laut Patient noch nie'), 'Bauchschlagader nur Männer ab 65; Haut ab 35 und erst nach zwei Jahren');
check(Vorsorge::hinweise($e(['geb_ok' => 0]), $in()) === [] && Vorsorge::hinweise($e([], ['versicherung' => 'privat'] + $lang), $in()) === [], 'falsches Geburtsdatum, privat: kein Kasten');
$html = Vorsorge::kasten($e(), $in()); check(str_contains($html, 'Für die Abrechnung prüfen') && !str_contains($html, 'im Modul Auswertung') && !str_contains($html, 'Beispiel, Musterstadt') && Vorsorge::kasten($e(), ['antworten' => []]) === '', 'Kasten');
// Umformulierte und umgestellte Antworten
$aendern = static function (string $id, callable $tun) use ($lang): array { $l = $lang; foreach ($l['bausteine'] as $i => $x) if ($x['id'] === $id) $l['bausteine'][$i]['optionen'] = $tun($x['optionen']); return $l; };
$wert = static fn(array $bogen, string $id, int $w, string $feld): string => Vorsorge::werte($e([], $bogen), ['antworten' => [$id => $w]])[$feld] ?? '';
$dreh = $aendern('darmberat', array_reverse(...)); check($wert($dreh, 'darmberat', 2, 'darm') === 'ja' && $wert($dreh, 'darmberat', 1, 'darm') === 'nein', 'umgestellt: am Wortlaut erkannt');
$eine = $aendern('vorarzt', static function (array $o): array { $o[0]['text'] = 'Ja, regelmäßig'; return $o; }); check($wert($eine, 'vorarzt', 0, 'vorarzt') === 'quartale' && $wert($eine, 'vorarzt', 1, 'vorarzt') === 'seltener', 'nur eine Antwort umformuliert');
check($wert($aendern('darmspieg', static fn(array $o): array => [['text' => 'A'], ['text' => 'B'], ['text' => 'C'], ['text' => 'D']]), 'darmspieg', 2, 'spiegelung') === 'nein', 'alle umformuliert: an der Stelle');
check($wert($aendern('darmberat', static fn(array $o): array => [['text' => 'Unklar'], $o[0], $o[1]]), 'darmberat', 0, 'darm') === '' && $wert($aendern('darmberat', static fn(array $o): array => [...$o, ['text' => 'Neu']]), 'darmberat', 3, 'darm') === '', 'verschoben oder eigene Antwort dazu: nicht raten');

// ---- An die Auswertung ---------------------------------------------------------------------------------------------------------------
$dateien = static fn(): array => glob("$dir/austausch/*.json") ?: []; $offen = static fn(): array => (array)json_decode((string)Speicher::wert('vorsorge_offen', '[]'), true);
check(!Vorsorge::melden($e(), $in()) && !is_dir("$dir/austausch") && $offen() === [$e()['id']], 'ohne Modul Auswertung wird nichts geschrieben');
mkdir("$dir/austausch"); check(!Vorsorge::melden($e(), $in()) && $dateien() === [], 'Auswertung ohne Hinweise je Patient: nichts');
touch("$dir/austausch/gewuenscht");
check(Vorsorge::melden($e(), $in()) && Vorsorge::melden($e(), $in()) && count($dateien()) === 1, 'gemeldet, zweimal dieselbe Datei');
check(($d = json_decode((string)file_get_contents($dateien()[0]), true)) === ['format' => 1, 'nummer' => '4711', 'tag' => '2026-12-20', 'vorarzt' => 'quartale', 'checkup' => '2025', 'haut' => '-2023', 'darm' => 'nein', 'spiegelung' => '10jahre', 'aorta' => 'nein'] && (fileperms($dateien()[0]) & 0777) === 0660 && $offen() === [], 'genau diese Felder: ' . json_encode($d));
check(Vorsorge::melden($e(), ['antworten' => ['checkup' => 4]]) && json_decode((string)file_get_contents($dateien()[0]), true)['checkup'] === 'nie', '„noch nie“ geht mit, damit ein neuerer Bogen berichtigt');
unlink($dateien()[0]);
check(!Vorsorge::melden($e(['geb_ok' => 0]), $in()) && !Vorsorge::melden($e(['vertretung' => 'fest']), $in()) && !Vorsorge::melden($e(), ['antworten' => ['checkup' => 5]]) && $dateien() === [] && $offen() === [], 'falsches Geburtsdatum, ohne Zuordnung, ohne Angaben: nichts');
check(str_contains(Vorsorge::kasten($e(), $in()), 'im Modul Auswertung'), 'Kasten verweist auf die Auswertung');
// Ohne Nummer: gemerkt und später nachgeholt
$zeit = time(); $lege = static function (string $id, array $f = []) use ($k, $lang, $in, $zeit): array {
    $f += ['id' => $id, 'bogen_id' => 1, 'titel' => 'Aufnahmebogen', 'bogen' => json_encode($lang), 'name' => 'Erwin Muster', 'geburtsdatum' => '1956-04-01', 'nummer' => '', 'schluessel' => 'x', 'geheim' => 'x', 'status' => 'ausgefuellt', 'ausgefuellt' => $zeit, 'ablauf' => $zeit, 'erstellt' => $zeit, 'geaendert' => $zeit, 'geb_ok' => 1, 'antworten' => $k->verschluesseln((string)json_encode($in()), 'antworten')];
    Speicher::pdo()->prepare('INSERT INTO einladungen (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
    return Einladungen::eins($id);
};
$lies = static fn(string $id): array => (array)json_decode((string)@file_get_contents("$dir/austausch/" . substr(hash('sha256', $id), 0, 16) . '.json'), true);
$B = str_repeat('b', 22); $z = $lege($B); $melde = static fn(array $z): bool => Vorsorge::melden($z, Einladungen::antworten($k, $z));
check(!$melde($z) && !$melde($z) && $dateien() === [] && $offen() === [$B] && Vorsorge::lage($z, $in()) === 'wartet', 'ohne Nummer: nur die Kennung gemerkt, einmal');
check(Vorsorge::nachholen($k, $zeit) === 0 && $offen() === [$B], 'Nummer weiter unbekannt');
Speicher::pdo()->prepare('UPDATE einladungen SET nummer = ? WHERE id = ?')->execute(['0815', $B]);
check(Vorsorge::nachholen($k, $zeit + 60) === 0, 'höchstens einmal in der Stunde');
check(Vorsorge::nachholen($k, $zeit + 3700) === 1 && $offen() === [] && $lies($B)['nummer'] === '815' && $lies($B)['tag'] === date('Y-m-d', $zeit), 'mit Nummer nachgeholt, ohne führende Null, Tag des Ausfüllens');
// Auswertung ruht eine Zeit: nichts geht verloren
unlink("$dir/austausch/gewuenscht"); $C = str_repeat('c', 22); $z = $lege($C, ['nummer' => '816']); check(!$melde($z) && $offen() === [$C], 'Auswertung ruht: gemerkt');
Vorsorge::nachholen($k, $zeit + 7400); check($offen() === [$C], 'bleibt gemerkt, solange es den Bogen gibt'); touch("$dir/austausch/gewuenscht"); check(Vorsorge::nachholen($k, $zeit + 11100) === 1 && $lies($C)['nummer'] === '816', 'danach nachgeholt');
// Bogen gelöscht: das Gemerkte ist weg, vor der Ablage Verworfenes gilt auch in der Auswertung nicht mehr
$D = str_repeat('d', 22); $melde($lege($D)); check($offen() === [$D], 'wartet'); Einladungen::loeschen($D); check($offen() === [] && $lies($D) === ['format' => 1, 'weg' => true], 'gelöscht: wartet nicht mehr');
Einladungen::loeschen($C); check($lies($C) === ['format' => 1, 'weg' => true], 'verworfen: zurückgenommen');
$E = str_repeat('e', 22); $melde($lege($E, ['nummer' => '817', 'status' => 'abgelegt', 'abgelegt' => $zeit])); Einladungen::loeschen($E); check(($lies($E)['nummer'] ?? '') === '817', 'abgelegt und danach gelöscht: die Angaben gelten weiter');

// Verzeichnis: genau ein Treffer von selbst, bei zwei Gleichnamigen nur mit Wahl
mkdir("$dir/patienten"); PraxisherzPatienten::$ordner = "$dir/patienten"; require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
$V = 'Praxisherz\\Core\\Verzeichnis'; $V::$ordner = "$dir/patienten"; $V::$nurLesen = false; $V::zuruecksetzen();
$patient = static function (string $nr, string $vor, string $nach, string $geb) use ($V): void { $V::$nurLesen = false; $V::zuruecksetzen(); $V::speichern(0, ['vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'nummer' => $nr], 'patient', 'anna'); $V::$nurLesen = true; $V::zuruecksetzen(); };
$patient('900', 'Erwin', 'Muster', '1956-04-01'); $patient('902', 'Karl', 'Beispiel', '1948-06-03');
$F = str_repeat('f', 22); $z = $lege($F); check($melde($z) && $lies($F)['nummer'] === '900' && Vorsorge::lage($z, $in()) === '900', 'genau ein Patient mit Name und Geburtsdatum: von selbst');
$patient('901', 'Erwin', 'Muster', '1956-04-01');
$G = str_repeat('g', 22); $z = $lege($G); check(!$melde($z) && $lies($G) === [] && Vorsorge::lage($z, $in()) === 'mehrere' && $offen() === [$G], 'zwei Gleichnamige: nie von selbst');
check(str_contains($wirft(static fn() => Vorsorge::waehlen($k, $G, '902')), 'Geburtsdatum') && str_contains($wirft(static fn() => Vorsorge::waehlen($k, $G, '999')), 'Verzeichnis'), 'nur ein Patient aus dem Verzeichnis mit demselben Geburtsdatum');
Vorsorge::waehlen($k, $G, '901'); check($lies($G)['nummer'] === '901' && Einladungen::eins($G)['nummer'] === '901' && $offen() === [], 'gewählt und gemeldet');
Vorsorge::waehlen($k, $G, '900'); check($lies($G)['nummer'] === '900', 'wieder geändert: dieselbe Datei, neue Nummer');
Speicher::pdo()->prepare("UPDATE einladungen SET pid = 'x' WHERE id = ?")->execute([$G]); check($wirft(static fn() => Vorsorge::waehlen($k, $G, '901')) !== '', 'aus T2med geöffnet: dort steht der Patient fest');
// Vertretungspatient im Verzeichnis: keine Frage nach der Chronikerziffer mit H, die übrigen Sätze bleiben; nur bei derselben Person, nach dem Zurücknehmen wieder da
$marke = static function (string $nr, bool $an) use ($V): void { $V::$nurLesen = false; $V::zuruecksetzen(); $V::vertretungSetzen((int)$V::nachPatientennummer($nr)['rid'], $an, 'anna'); $V::$nurLesen = true; $V::zuruecksetzen(); };
foreach ([0, 1] as $w) { $x = $in(['vorarzt' => $w]); $vor = Vorsorge::hinweise($e(['nummer' => '900']), $x); check(str_contains($vor[0], '03220H'), 'eigener Patient: mit H');
    $marke('900', true); check(Vorsorge::hinweise($e(['nummer' => '900']), $x) === array_slice($vor, 1), 'zur Vertretung: ohne H, alles andere bleibt'); check(Vorsorge::hinweise($e(['nummer' => '900', 'geburtsdatum' => '1950-01-01']), $x)[0] === $vor[0], 'anderes Geburtsdatum: nicht dieser Patient');
    $marke('900', false); check(Vorsorge::hinweise($e(['nummer' => '900']), $x) === $vor, 'zurückgenommen'); }
$marke('902', true); check(!str_contains(Vorsorge::kasten($e(['nummer' => '', 'name' => 'Karl Beispiel', 'geburtsdatum' => '1948-06-03']), $in()), '03220H'), 'ohne Nummer im Bogen: über Name und Geburtsdatum');
echo "Fragebogen/Vorarzt und Vorsorge: alle Tests bestanden\n";
