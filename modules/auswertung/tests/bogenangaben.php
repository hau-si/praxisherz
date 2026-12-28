<?php
declare(strict_types=1);
// Angaben aus dem Aufnahmebogen (Modul Fragebogen → src/Bogenangaben.php): übernehmen und löschen, Hausarztwechsel, Check-up anderswo, Beratung zur Darmkrebs-Früherkennung. Schreibt die echte Klasse des Fragebogens. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, bogenangaben');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/fragebogen/src/bootstrap.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Abstand, Ansicht, PatientenAnsicht, Auslassen, Bogenangaben, Einst, Empfang, Patienten, Patientenhinweise as H, Quartal, Speicher, Termine, VorsorgeListe};
use PraxisherzFragebogen\{Boegen, Muster, Speicher as FbSpeicher, Vorsorge};

$wirft = static function (callable $x): bool { try { $x(); } catch (InvalidArgumentException) { return true; } return false; };
const PLATZ = '0123456789abcdef'; const AOK = 'AOK_BY_HZV'; const BKK = 'BKK_BY_HZV';
$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); mkdir("$dir/fb"); FbSpeicher::$data = "$dir/fbdaten"; mkdir("$dir/fbdaten");
Termine::$austausch = "$dir/kal"; Bogenangaben::$austausch = Vorsorge::$austausch = "$dir/fb";
$k = new PraxisherzModul('auswertung', ['PRAXISHERZ_RECHTE' => 'patienten'], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); praxis(); heute('2026-12-20'); aw_verzeichnis("$dir/patienten");
$paket = Patienten::paket('2026-4');

// ---- Regeln (reine Rechnung)
const WERK = ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => ['*']];
$pat = static fn(array $je, ?array $bogen = null, array $mehr = [], string $geb = '1960-05-10'): array => $mehr + ['nr' => '1', 'letzte' => [], 'hzv' => [], 'geburt' => $geb, 'geschlecht' => 'm', 'faelle' => array_map(static fn(string $q, string $z): array => ['q' => $q, 'b' => 'ebm', 'v' => '', 'schein' => 'eigen', 'gesichert' => true, 'd' => [['E11.90', 'G']], 'l' => [[Quartal::beginn($q), 1, explode(' ', $z), 'persoenlich']]], array_keys($je), $je)] + ($bogen === null ? [] : ['bogen' => $bogen + ['geb' => $geb, 'tag' => '2026-10-01', 'aus' => array_map(static fn(): array => ['tag' => $bogen['tag'] ?? '2026-10-01', 'wer' => ''], $bogen)]]);
$h = static fn(array $p): array => array_column((new H($paket, WERK, '2026-4', '2026-12-20'))->fuer($p), null, 'kennung');
$v = static fn(string $w, string $tag = '2026-10-01'): array => ['vorarzt' => $w, 'tag' => $tag];
foreach (['ebm-chroniker-wechsel' => '03000', 'ebm-chroniker-h-fehlt' => '03000 03220'] as $r => $z) {
    check(isset($h($pat(['2026-4' => $z]))[$r]) && !str_contains($h($pat(['2026-4' => $z]))[$r]['grund'], 'laut Patient'), "$r: ohne Bogen wie bisher");
    check(str_contains($g = $h($pat(['2026-4' => $z], $v('quartale')))[$r]['grund'], 'laut Patient (01.10.2026) in einer anderen Hausarztpraxis, etwa alle drei Monate'), "$r: Antwort steht dabei: $g");
    check(str_contains($h($pat(['2026-4' => $z], $v('seltener')))[$r]['grund'], 'aber seltener'), "$r: seltener");
    check(!isset($h($pat(['2026-4' => $z], $v('nein')))[$r]) && isset($h($pat(['2026-4' => $z], $v('nein', '2025-12-30')))[$r]), "$r: bei „nein“ keine Frage, ein alter Bogen zählt nicht");
}
check(isset($h($pat(['2026-4' => '03000 03220'], $v('nein')))['ebm-chroniker-kontakte']), 'ohne Vorarzt bleibt die Frage nach den Kontakten');
check($h($pat(['2026-4' => '03000'], ['checkup' => '2020', 'tag' => '2026-10-01']))['ebm-chroniker-wechsel']['kennung'] === 'ebm-chroniker-wechsel', 'ein Check-up anderswo heißt nicht „schon länger hier“');
// Check-up: Kalenderjahre wie in den Regeln
$gu = static fn(string $c, string $geb = '1960-05-10', string $r = 'ebm-gu-35'): bool => isset($h($pat(['2026-4' => '03000'], $c === '' ? null : ['checkup' => $c], [], $geb))[$r]);
check($gu('') && !$gu('2024-01') && !$gu('2024') && !$gu('2026') && $gu('nie') && $gu('-2023') && !$gu('-2024') && $gu('2023-12') && $gu('2023'), 'Untersuchung anderswo zählt zwei Kalenderjahre lang');
check($gu('', '1996-05-10', 'ebm-gu-18') && !$gu('2022', '1996-05-10', 'ebm-gu-18'), 'zwischen 18 und 34 einmal');
$x = $h($pat(['2026-4' => '03000 01732'], ['checkup' => '2025-03']))['ebm-gu-frueh'] ?? null; check($x !== null && str_contains($x['grund'], 'laut Patient, in einer anderen Praxis') && in_array(['2025-03', '01732'], $x['daten'], true), 'zu früh, weil sie anderswo war: ' . json_encode($x));
check(!isset($h($pat(['2026-4' => '03000 01732'], ['checkup' => '2023-03']))['ebm-gu-frueh']) && !isset($h($pat(['2026-4' => '03000 01732'], ['checkup' => '2026-10']))['ebm-gu-frueh']), 'lange her, oder die von heute selbst: keine Frage');
$da = static fn(?array $b, string $geb = '1960-05-10'): bool => isset($h($pat(['2026-4' => '03000'], $b, [], $geb))['ebm-darm-beratung']);
check($da(null) && $da(['darm' => 'nein']) && !$da(['darm' => 'ja']) && !$da(null, '1980-05-10'), 'schon beraten: keine Frage');
// Haut und Bauchschlagader
$mit = static fn(?array $b, array $je = ['2026-4' => '03000'], array $mehr = [], string $geb = '1955-05-10'): array => $h($pat($je, $b, $mehr, $geb));
check(isset($mit(null)['ebm-haut']) && !isset($mit(['haut' => '2025'])['ebm-haut']) && !isset($mit(['haut' => '2025-01'])['ebm-haut']) && isset($mit(['haut' => '2024-11'])['ebm-haut']) && isset($mit(['haut' => 'nie'])['ebm-haut']) && isset($mit(['checkup' => '2026'])['ebm-haut']), 'Hautkrebs-Screening anderswo zählt mit seinem Abstand');
check(isset($mit(null)['ebm-aorta']) && !isset($mit(['aorta' => 'ja'])['ebm-aorta']) && isset($mit(['aorta' => 'nein'])['ebm-aorta']), 'Bauchschlagader: einmal, also bei „ja“ keine Frage');
$hzv = static fn(?array $b, string $z = '0000', string $geb = '1955-05-10'): array => array_column((new H(Patienten::paket('2026-4'), WERK + ['qualifikationen' => ['haut']], '2026-4', '2026-12-20'))->fuer(['hzv' => [[AOK, 'aktiv', '2024-1']], 'faelle' => [['q' => '2026-4', 'b' => 'hzv', 'v' => AOK, 'gesichert' => true, 'd' => [], 'l' => [['2026-10-05', 1, explode(' ', $z), 'persoenlich']]]]] + $pat([], $b, [], $geb)), null, 'kennung');
check(isset($hzv(null)['hzv-aok-aorta']) && !isset($hzv(['aorta' => 'ja'])['hzv-aok-aorta']), 'auch in der HZV');
check(!isset($hzv(null)['hzv-aok-haut']) && in_array('01746', $hzv(null)['hzv-gu']['ziffern'], true), 'HZV: Haut steht bei der Gesundheitsuntersuchung dabei');
check(!in_array('01746', $hzv(['haut' => '2025'])['hzv-gu']['ziffern'], true) && in_array('01732', $hzv(['haut' => '2025'])['hzv-gu']['ziffern'], true), 'Haut laut Patient schon gewesen: nur noch die Gesundheitsuntersuchung');
check(isset($hzv(['checkup' => '2026'])['hzv-aok-haut']) && !isset($hzv(['checkup' => '2026', 'haut' => '2025'])['hzv-aok-haut']), 'HZV: ein Check-up anderswo in diesem Quartal ist keine eigene Abrechnung');
check(str_contains($mit(['spiegelung' => '10jahre'])['ebm-darm-test']['grund'], 'Darmspiegelung in den letzten 10 Jahren') && !str_contains($mit(['spiegelung' => 'nein'])['ebm-darm-test']['grund'], 'laut Patient'), 'Darmspiegelung steht nur dabei');
$bkk = $pat([], ['checkup' => '2026-02'], ['hzv' => [[BKK, 'aktiv', '2024-1']]]); $kv = $pat([], ['checkup' => '2025', 'haut' => '2024-03'], ['letzte' => ['01732' => ['2024-09']]]);
check(Abstand::fuer($paket, $bkk, 'gu', 66) === ['1j', '2026-02', 'hzv'] && Abstand::fuer($paket, $kv, 'gu', 66) === ['3j', '2025-12', 'kv'] && Abstand::fuer($paket, $kv, 'haut', 66) === ['2j', '2024-03', 'kv'], 'Abstand für den Recall rechnet mit den Angaben');
foreach (['2026-01' => '2026-01', '2025-02' => '2025-02', '2024-12' => '2025-12'] as $eigen => $soll) check(Abstand::fuer($paket, ['letzte' => ['01732' => [$eigen]]] + $kv, 'gu', 66)[1] === $soll, "eigene Abrechnung $eigen: im selben oder einem späteren Jahr geht sie vor");
check(Abstand::fuer($paket, $pat([], ['checkup' => 'nie']), 'gu', 66)[1] === '' && Abstand::fuer($paket, $pat([], ['checkup' => '-2023']), 'gu', 66)[1] === '2023-12', 'noch nie zählt nicht, „oder früher“ mit dem Jahr');

// ---- Übernehmen
$bogen = Boegen::pruefen(Muster::alle()['aufnahmelang']); $n = 0;
$fb = static function (string $nr, array $a, string $tag = '2026-12-10', string $id = '') use ($bogen, &$n): bool { return Vorsorge::melden(['id' => $id ?: str_pad((string)++$n, 22, 'a'), 'titel' => 'Aufnahmebogen', 'name' => 'Erika Muster', 'geburtsdatum' => '1960-01-01', 'nummer' => $nr, 'geb_ok' => 1, 'vertretung' => '', 'ausgefuellt' => tag($tag), 'bogen' => $bogen], ['antworten' => $a]); };
check(Bogenangaben::holen($k) === 0 && !is_file("$dir/fb/gewuenscht") && !$fb('61931', ['checkup' => 0]), 'ausgeschaltet: nichts verlangt und nichts geschrieben');
Bogenangaben::holen($k, true); check(is_file("$dir/fb/gewuenscht") && $fb('70001', ['checkup' => 0]) && Bogenangaben::holen($k) === 1 && isset(Bogenangaben::alle($k)['70001']) && is_file(Patienten::marke()), 'eingeschaltet, noch keine Lieferung: nichts geht verloren'); Bogenangaben::weg(); Bogenangaben::holen($k, true);
$s = 'a'; $senden = static function (array $leute) use ($k, &$s): void {
    $agent = static fn(array $in): array => Empfang::antwort($k, PLATZ, ['marke' => '', 'hinweise' => PLATZ, 'rechnungen' => ''], $in); $b = $agent(['action' => 'bereit', 'lieferung' => 'hinweise', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat($s++, 64), 'stand' => '2026-12-19T20:00:00Z', 'marke' => '']);
    $a = $agent(['action' => 'teil', 'lieferung' => 'hinweise', 'lauf' => $b['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung($leute, '2026-12-19T20:00:00Z', 1, 'aaaaaaaaaaaaaaaa', [])[0], $b, 1, 1)]); check($a['ok'], json_encode($a)); Patienten::zuruecksetzen(); };
$leute = aw_patienten('2026-12-18'); $wo = array_flip(array_column($leute, 'nr')); $leute[$wo['61931']]['hzv'] = [[BKK, 'aktiv', '2025-1']]; $leute[$wo['61931']]['letzte'] = ['01732' => ['2024-11']]; $senden($leute);
$liste = static fn(): array => array_column(Abstand::eingeschriebene($k, 'gu')['liste'], null, 'nr');
check($liste()['61931']['naechste'] === '2025-01-01', 'vor der Angabe');
check($fb('61931', ['chronkrank' => 'ja', 'vorarzt' => 0, 'vorarztname' => 'Praxis Geheim', 'checkup' => 0, 'hautkrebs' => 3, 'darmberat' => 0, 'aorta' => 0]) && !str_contains((string)file_get_contents(glob("$dir/fb/*.json")[0]), 'Geheim'), 'der Fragebogen meldet, ohne den Namen der Praxis');
file_put_contents("$dir/fb/0123456789abcdef.json", '{"format":1,"nummer":"1; DROP","tag":"2026-12-01","checkup":"2020"}'); file_put_contents("$dir/fb/1123456789abcdef.json", '{"format":1,"nummer":"61204","tag":"2026-12-01","checkup":"<b>","vorarzt":"Dr. X"}'); file_put_contents("$dir/fb/fremd.txt", 'x');
check(Bogenangaben::holen($k) === 1 && glob("$dir/fb/*.json") === [] && is_file("$dir/fb/fremd.txt") && array_map(strval(...), array_keys(Bogenangaben::alle($k))) === ['61931'], 'übernommen, Dateien weg, Ungültiges verworfen');
$x = Bogenangaben::alle($k)['61931']; check(['vorarzt' => $x['vorarzt'], 'checkup' => $x['checkup'], 'haut' => $x['haut'], 'darm' => $x['darm'], 'aorta' => $x['aorta'], 'tag' => $x['tag']] === ['vorarzt' => 'quartale', 'checkup' => '2026', 'haut' => '-2023', 'darm' => 'ja', 'aorta' => 'ja', 'tag' => '2026-12-10'] && $x['geb'] !== '', json_encode($x));
$roh = (string)file_get_contents("$dir/daten/auswertung.db") . (string)@file_get_contents("$dir/daten/auswertung.db-wal"); check(!str_contains($roh, '61931') && !str_contains($roh, 'quartale') && str_contains($roh, 'bogen.angaben'), 'nur verschlüsselt gespeichert');
$l = $liste()['61931']; check($l['naechste'] === '2027-01-01' && $l['abstand'][1] === '2026-12' && $l['bogen'] === '2026', 'Vorsorgeliste rechnet damit: ' . json_encode($l));
check(preg_match('#2026 <small class="muted">laut Patient</small>#', VorsorgeListe::zeigen($k, '2026-4', [])) === 1, 'und sagt es dazu');
// Der neuere Bogen gilt, auch wenn er berichtigt; ein älterer ändert nichts, was fehlt bleibt
$eins = static fn(string $nr = '61931'): array => Bogenangaben::alle($k)[$nr] ?? [];
$fb('61931', ['vorarzt' => 2, 'checkup' => 2, 'darmberat' => 1], '2026-12-15', $neuer = str_repeat('n', 22)); $fb('61931', ['vorarzt' => 1, 'checkup' => 4, 'aorta' => 1], '2026-11-01'); Bogenangaben::holen($k); $x = $eins();
check($x['vorarzt'] === 'nein' && $x['checkup'] === '2024' && $x['darm'] === 'nein' && $x['aorta'] === 'ja' && $x['aus']['checkup'] === ['tag' => '2026-12-15', 'wer' => ''], 'der neuere Bogen berichtigt: ' . json_encode($x));
$fb('61931', ['checkup' => 4], '2026-12-16', $nie = str_repeat('m', 22)); Bogenangaben::holen($k); check($eins()['checkup'] === 'nie' && $liste()['61931']['bogen'] === '' && $liste()['61931']['abstand'][1] === '2024-11', '„noch nie“ berichtigt auch');
// Derselbe Bogen gehört jetzt jemand anderem; verworfener Bogen
$fb('61926', ['vorarzt' => 2, 'checkup' => 2, 'darmberat' => 1], '2026-12-15', $neuer); Bogenangaben::holen($k); check($eins('61926')['checkup'] === '2024' && $eins()['darm'] === 'ja' && $eins()['vorarzt'] === 'quartale', 'andere Nummer: beim bisherigen Patienten entfernt');
Vorsorge::zuruecknehmen(['id' => $neuer, 'bogen' => $bogen]); Vorsorge::zuruecknehmen(['id' => $nie, 'bogen' => $bogen]); check(Bogenangaben::holen($k) === 0 && $eins('61926') === [] && $eins()['checkup'] === '2026', 'Bogen verworfen: seine Angaben sind weg, die früheren gelten wieder');
// Von Hand
$hand = static fn(array $f, string $nr = '61931'): bool => Bogenangaben::eintragen($k, $nr, $f, 'Anna Beispiel');
check(!$hand(['checkup' => '2026', 'haut' => '2023 oder früher', 'darm' => 'ja', 'fremd' => 'x']) && $eins()['aus']['checkup']['wer'] === '', 'unverändert gespeichert: nichts geändert');
check($hand(['checkup' => '3/2025', 'haut' => '', 'aorta' => 'nein']) && ($x = $eins())['checkup'] === '2025-03' && !isset($x['haut']) && $x['aorta'] === 'nein' && $x['aus']['checkup'] === ['tag' => '2026-12-20', 'wer' => 'Anna Beispiel'], 'ändern und löschen, mit Name und Tag');
check($liste()['61931']['abstand'][1] === '2025-03' && $liste()['61931']['naechste'] === '2026-01-01', 'die Vorsorgeliste rechnet damit');
$fb('61931', ['checkup' => 1, 'hautkrebs' => 0], '2026-12-19'); Bogenangaben::holen($k); check($eins()['checkup'] === '2025-03' && !isset($eins()['haut']) && Bogenangaben::imBogen($k, '61931') === ['checkup' => ['2025', '2026-12-19'], 'haut' => ['2026', '2026-12-19'], 'aorta' => ['ja', '2026-12-10']], 'ein neuer Bogen ändert nichts von Hand Eingetragenes: ' . json_encode(Bogenangaben::imBogen($k, '61931')));
check($hand(['checkup' => '2025', 'haut' => '2026', 'aorta' => 'ja']) && $eins()['aus']['checkup']['wer'] === '' && Bogenangaben::imBogen($k, '61931') === [], 'wieder wie im Bogen: der Bogen gilt');
check($hand(['checkup' => 'nie', 'darm' => 'ja'], '61703') && $eins('61703')['checkup'] === 'nie' && Bogenangaben::text('checkup', 'nie') === 'noch nie' && $hand(['checkup' => '', 'darm' => ''], '61703') && $eins('61703') === [], 'auch ohne Fragebogen, und wieder gelöscht');
foreach ([['checkup' => '03/2027'], ['checkup' => '2027'], ['checkup' => '13/2025'], ['haut' => 'bald'], ['darm' => 'vielleicht'], ['vorarzt' => '<b>']] as $f) check($wirft(static fn() => $hand($f)), 'abgelehnt: ' . json_encode($f));

// Im gespeicherten Ergebnis je Patient
$leute[$wo['61926']]['faelle'] = [['q' => '2026-4', 'b' => 'ebm', 'v' => '', 'schein' => 'eigen', 'gesichert' => true, 'd' => [['E11.90', 'G']], 'l' => [['2026-12-01', 1, ['03000'], 'persoenlich']]]]; $leute[$wo['61926']]['letzte'] = new stdClass(); unset($leute[$wo['61926']]['dmp']);
$senden($leute); $fragen = static fn(): array => array_column(array_column(Patienten::treffer($k, '2026-4'), null, 'nr')['61926']['alle'] ?? [], null, 'kennung');
check(isset($fragen()['ebm-chroniker-wechsel']), 'neuer Patient: Frage nach dem Vorarzt'); $fb('61926', ['vorarzt' => 0]); Patienten::rechnen($k); check(str_contains($fragen()['ebm-chroniker-wechsel']['grund'], 'laut Patient (10.12.2026)'), 'nach dem Rechnen steht die Antwort dabei');
$fb('61926', ['vorarzt' => 2], '2026-12-16'); Patienten::rechnen($k); check(!isset($fragen()['ebm-chroniker-wechsel']), 'bei „nein“ entfällt sie');
// Beim Patienten
Ansicht::$r = ['patienten' => true] + array_fill_keys(['ansehen', 'einlesen', 'betraege', 'aerzte', 'admin'], false); Ansicht::$patienten = true; $zeig = static fn(string $nr): string => PatientenAnsicht::seite($k, ['q' => '2026-4', 'b' => 'quartal', 'p' => Patienten::zurNummer($k, $nr)]);
$hand(['checkup' => '03/2025']); $o = $zeig('61931'); check(str_contains($o, 'Laut Patient') && preg_match('#Letzte Gesundheitsuntersuchung: <strong>03/2025</strong> <small class="muted">20\.12\.2026, eingetragen von Anna Beispiel#', $o) === 1 && str_contains($o, 'Im Bogen vom 19.12.2026: 2025') && str_contains($o, 'value="laut-patient"') && str_contains($o, 'name="aorta"'), 'Karte beim Patienten');
$o = $zeig('61926'); check(!str_contains($o, 'name="aorta"') && str_contains($o, 'Aufnahmebogen</small>'), 'Frauen: keine Frage nach der Bauchschlagader');
// Pflege, Lieferung weg, Ausschalten
heute('2037-01-05'); Bogenangaben::pflege($k); check(!Bogenangaben::da(), 'nach zehn Jahren weg'); heute('2026-12-20'); $fb('61931', ['checkup' => 0]); $fb('70001', ['checkup' => 0]); Bogenangaben::holen($k);
Patienten::loeschen(); check(Bogenangaben::da() && is_file("$dir/fb/gewuenscht") && is_file(Patienten::marke()), 'keine Lieferung mehr: das Gemerkte bleibt und wird weiter gepflegt'); $fb('61204', ['checkup' => 1]); Patienten::pflege($k); check($eins('61204')['checkup'] === '2025', 'und Neues kommt weiter an');
$db = new PDO("sqlite:$dir/patienten/patienten.sqlite"); $db->exec("DELETE FROM patienten WHERE nummer = '61204'"); Patienten::pflege($k); check(isset($eins('61204')['checkup']), 'gerade aus dem Verzeichnis gelöscht: noch da');
heute('2027-01-25'); Patienten::pflege($k); check($eins('61204') === [] && $eins('61931') !== [] && $eins('70001') !== [], 'nach 30 Tagen weg; wer nie im Verzeichnis stand, bleibt'); heute('2026-12-20');
Bogenangaben::weg(); check(!Bogenangaben::da() && Einst::lesen('bogen.angaben') === null && !is_file("$dir/fb/gewuenscht"), 'ausgeschaltet: alles weg');
exec('rm -r ' . escapeshellarg("$dir/fb")); clearstatcache(); check(Bogenangaben::holen($k) === 0 && !is_dir("$dir/fb"), 'ohne das Modul Fragebogen geschieht nichts');
echo "Auswertung/Angaben aus dem Aufnahmebogen: alle Tests bestanden\n";
