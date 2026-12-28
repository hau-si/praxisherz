<?php
declare(strict_types=1);
// „Nicht mehr bei uns“ auslassen, nächster Termin, Übergabe an den Recall, Zahlungsstand der Rechnungen. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, lieferungen');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Auslassen, Einst, Empfang, Patienten, Rechnungen, Termine, Uebergabe, UebersichtAnsicht, Zahl, Ziffernsuche};

const PLATZ = '0123456789abcdef';
$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32)));
mkdir("$dir/ap"); mkdir("$dir/kal"); mkdir("$dir/kas"); Termine::$austausch = "$dir/kal"; Rechnungen::$austausch = "$dir/kas";
file_put_contents("$dir/verb/auswertung.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/ap"]]));
$modul = static fn(array $basis = ['recall'], string $rechte = 'patienten'): PraxisherzModul => new PraxisherzModul('auswertung', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => $basis]))], "$dir/verb", "$dir/schluessel");
$k = $modul(); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten");
praxis(); heute('2026-12-20'); aw_verzeichnis("$dir/patienten");
$agent = static fn(array $in): array => Empfang::antwort($k, PLATZ, ['marke' => '', 'hinweise' => PLATZ, 'rechnungen' => PLATZ], $in);
$bereit = static fn(string $s, string $was, array $mehr = []): array => $mehr + ['action' => 'bereit', 'lieferung' => $was, 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat($s, 64), 'stand' => '2026-12-19T20:00:00Z', 'marke' => ''];
$teil = static fn(array $a, string $klar, int $nr, int $von, string $was): array => $agent(['action' => 'teil', 'lieferung' => $was, 'lauf' => $a['lauf'], 'nr' => $nr, 'von' => $von, 'paket' => aw_packen($klar, $a, $nr, $von, $was)]);
$senden = static function (string $s, array $leute, array $kopf = [], array $kann = []) use ($agent, $bereit, $teil): array {
    $a = $agent($bereit($s, 'hinweise', $kann ? ['kann' => $kann] : [])); check($a['weiter'], "bereit $s"); return $teil($a, aw_lieferung($leute, '2026-12-19T20:00:00Z', 1, 'aaaaaaaaaaaaaaaa', $kopf, $kann)[0], 1, 1, 'hinweise');
};
$frisch = static function (): void { Auslassen::zuruecksetzen(); Termine::zuruecksetzen(); Patienten::zuruecksetzen(); };
$weg = static function (string $nr, string $wert) use ($dir, $frisch): void { (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET weg = '$wert' WHERE nummer = '$nr'"); $frisch(); };
$fragen = static fn(): array => array_column(Patienten::treffer($k, '2026-4'), null, 'nr');

// ---- Auslassen: nur, was noch zu tun wäre
$l = aw_patienten('2026-12-18'); check($senden('a', $l)['ok'], 'Lieferung');
$vor = $fragen(); $nr = '';
foreach ($vor as $n => $x) if (count(array_diff(array_column($x['alle'], 'art'), ['moeglich', 'chroniker', 'hzv'])) > 0 && array_intersect(array_column($x['alle'], 'art'), ['moeglich', 'chroniker', 'hzv'])) $nr = (string)$n;
check($nr !== '', 'ein Patient mit beidem: ' . json_encode(array_map(static fn(array $x): array => array_column($x['alle'], 'art'), $vor))); $arten = array_unique(array_column($vor[$nr]['alle'], 'art')); check($vor[$nr]['aus'] === [] && $vor[$nr]['alle'] !== [], 'vorher nichts ausgelassen');
$weg($nr, 'pin'); $nach = $fragen()[$nr]; $raus = array_column($nach['aus'], 'art');
check($raus !== [] && array_diff($raus, ['moeglich', 'chroniker', 'hzv']) === [] && count($nach['alle']) === count($vor[$nr]['alle']), 'nur offene Möglichkeiten: ' . json_encode([$arten, $raus]));
check(count($nach['offen'] ?? []) + count($nach['aus']) === count($nach['alle']) && array_intersect(array_column($nach['offen'], 'art'), ['moeglich', 'chroniker', 'hzv']) === [], 'schon Erbrachtes bleibt');
check(Auslassen::liste([['nr' => $nr], ['nr' => '1']]) === [[['nr' => '1']], 1] && str_contains(Auslassen::satz(1, 'x'), 'Ansehen'), 'Liste ohne sie, mit Satz');
Auslassen::$auch = true; check(Auslassen::liste([['nr' => $nr]]) === [[['nr' => $nr]], 1] && str_contains(Auslassen::marke($nr), 'nicht mehr bei uns'), 'Umschalter zeigt sie gekennzeichnet');
$weg($nr, ''); check($fragen()[$nr]['aus'] === [], 'Pin entfernt: wieder dabei');

// ---- Nächster Termin: ab Werk aus, dann nur mit einem Agent, der es kann
check(!Termine::an() && Termine::frage(['termine']) === null && !Termine::t2med(), 'ab Werk aus');
Termine::speichern($k, true, []); check(Termine::frage([]) === null && Termine::frage(['termine']) === ['aus' => []], 'erst eingeschaltet, älterer Agent wird nicht gefragt');
$mit = $l; $mit[0]['naechster_termin'] = '2027-01-11'; $art = str_repeat('1', 16);
$x = $mit; $x[1]['naechster_termin'] = '2026-12-19'; $a = $senden('b', $x, ['termine' => true, 'terminarten' => [['k' => $art, 'name' => 'Sprechstunde', 'n' => 12]]], ['termine']);
check($a['ok'] && Patienten::stand()['ausgelassen'] === 1 && Patienten::stand()['patienten'] === count($l) - 1, 'vergangener Tag: dieser Patient bleibt weg'); Termine::weg(); @unlink("$dir/kal/gewuenscht");
touch("$dir/kal/termine.json"); check(!is_file("$dir/kal/gewuenscht"), 'der Kalender schreibt noch nichts');
$a = $senden('c', $mit, ['termine' => true, 'terminarten' => [['k' => $art, 'name' => 'Sprechstunde', 'n' => 12]]], ['termine']); check($a['ok'], 'mit Terminen'); $frisch();
check(Termine::t2med() && Termine::arten()[0]['name'] === 'Sprechstunde', 'Terminarten für die Auswahl'); check(is_file("$dir/kal/gewuenscht"), 'ab jetzt schreibt der Kalender');
$p = static fn(string $n): array => ['nr' => $n] + array_filter(['naechster_termin' => $n === '61204' ? '2027-01-11' : '']);
check(Termine::tag($p('61204')) === '2027-01-11' && Termine::tag($p('61377')) === '', 'nur wer einen hat');
file_put_contents("$dir/kal/termine.json", json_encode(['format' => 1, 'zeit' => tag('2026-12-20'), 'termine' => ['61204' => '2027-01-04', '61377' => '2026-12-22', '61410' => '2026-12-01']])); $frisch();
check(Termine::tag($p('61204')) === '2027-01-04' && Termine::tag($p('61377')) === '2026-12-22' && Termine::tag($p('61410')) === '' && str_contains(Termine::satz(), 'Praxisherz-Kalender'), 'beide Kalender zusammen, Vergangenes zählt nie');
file_put_contents("$dir/kal/termine.json", json_encode(['format' => 1, 'zeit' => tag('2026-12-10'), 'termine' => ['61377' => '2026-12-22']])); $frisch(); check(Termine::tag($p('61377')) === '', 'alter Stand zählt nicht');
Termine::speichern($k, true, []); check(Termine::aus() === [$art] && Termine::frage(['termine']) === ['aus' => [$art]], 'abgewählt'); Termine::speichern($k, true, [$art]); check(Termine::aus() === [], 'wieder dabei');

// ---- Übergabe: nur Nummern und Anlass; wer weg ist oder einen Termin hat, geht nicht mit
$x = Patienten::treffer($k, '2026-4'); $kennung = array_combine(array_column($x, 'nr'), array_keys($x)); $drei = [$kennung['61204'], $kennung['61377'], $kennung['61410']];
check(!Uebergabe::darf($k), 'ohne Anlässe der Basis kein Knopf'); file_put_contents("$dir/ap/erinnerung-anlaesse.json", json_encode(['format' => 1, 'anlaesse' => [['id' => 7, 'name' => 'Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal']]]));
check(Uebergabe::darf($k) && !Uebergabe::darf($modul([])), 'nur mit dem Recht für den Recall');
$weg('61377', 'hand'); $t = Uebergabe::schicken($k, $drei, 'anruf', 7, 'Carla Beispiel'); $f = glob("$dir/ap/recall-auswahl-*.json");
check(count($f) === 1 && str_contains($t, 'Ein Patient geht auf die Anrufliste') && str_contains($t, '1 mit künftigem Termin') && str_contains($t, '1 nicht mehr bei Ihnen'), $t);
$d = json_decode((string)file_get_contents($f[0]), true); check($d['nummern'] === ['61410'] && $d['ziel'] === 'anruf' && $d['anlass'] === 7 && array_keys($d) === ['format', 'kennung', 'ziel', 'anlass', 'wer', 'zeit', 'nummern'] && (fileperms($f[0]) & 0777) === 0660, 'Datei');
foreach ([[[], 'recall', 7], [$drei, 'mail', 7], [$drei, 'recall', 8], [[$kennung['61377']], 'recall', 7]] as [$wer, $ziel, $anlass]) scheitert(static fn() => Uebergabe::schicken($k, $wer, $ziel, $anlass, 'x'), 'Übergabe'); scheitert(static fn() => Uebergabe::schicken($modul([]), $drei, 'recall', 7, 'x'), 'ohne Recht');
$weg('61377', '');
Termine::speichern($k, false, []); $frisch(); $a61 = Patienten::eins($k, Patienten::zurNummer($k, '61204'));
check(!Termine::t2med() && $a61['nr'] === '61204' && !isset($a61['naechster_termin']) && Termine::arten() === [] && glob("$dir/kal/*") === [] && !Patienten::stand()['termine'] && count($fragen()) > 0, 'ausgeschaltet: Tage, Namen und Datei des Kalenders weg, Hinweise bleiben');

// ---- Rechnungen: zwei Teile, Summen je Quartal, Datei nur für die Kasse
$roh = json_decode((string)file_get_contents(__DIR__ . '/beispiele/sicherung/rechnungen.json'), true); $roh['zuordnung'] = 'aaaaaaaaaaaaaaaa'; $roh['stand'] = '2026-12-19T20:00:00Z';
$eins = ['von' => 2, 'rechnungen' => array_slice($roh['rechnungen'], 0, 4)] + $roh; $zwei = ['nr' => 2, 'von' => 2, 'rechnungen' => array_slice($roh['rechnungen'], 4)] + $roh;
$a = $agent($bereit('d', 'rechnungen')); check($a['weiter'], 'Rechnungen gewünscht');
check($teil($a, (string)json_encode($zwei), 2, 2, 'rechnungen') === ['ok' => true, 'fertig' => false] && !is_file("$dir/kas/rechnungen.json") && $teil($a, (string)json_encode($eins), 1, 2, 'rechnungen') === ['ok' => true, 'fertig' => true], 'zwei Teile');
$d = json_decode((string)file_get_contents("$dir/kas/rechnungen.json"), true); check(count($d['rechnungen']) === 6 && $d['stand'] === tag('2026-12-19', '21:00') && (fileperms("$dir/kas/rechnungen.json") & 0777) === 0660, 'an die Kasse');
$s = Rechnungen::summen('2026-4'); unset($s['stand']);
check($s === ['n' => 5, 'gestellt' => 34004, 'bezahlt_n' => 2, 'bezahlt' => 19671, 'offen_n' => 3, 'offen' => 14333, 'teilweise_n' => 1, 'storniert_n' => 1] && $s['gestellt'] === $s['bezahlt'] + $s['offen'], 'Summen: ' . json_encode($s));
// Übersicht: gestellt, bezahlt, offen in der Zeile GOÄ; ohne Recht für Beträge oder ohne Lieferung nichts
$w = ['kv' => 100000, 'kv_fall' => 5000, 'faelle' => 20, 'hzv' => null, 'hzv_pat' => null, 'privat' => 34004]; $reihe = [];
foreach (['2026-1', '2026-2', '2026-3', '2026-4'] as $x) $reihe[$x] = ['w' => $w, 'art' => array_fill_keys(array_keys($w), ''), 'zahl' => ['kv' => 20, 'hzv' => null, 'privat' => 5], 'laufend' => $x === '2026-4'];
$zeile = static fn(): string => html_entity_decode(strip_tags(preg_match('/<small class="aw-rg".*?<\/small>/s', UebersichtAnsicht::bereiche($reihe, '2026-4'), $m) ? $m[0] : ''));
check(preg_match('/^In Rechnung gestellt 340\D+\(5\)bezahlt 197\D+\(2\)offen 143\D+\(3\)$/u', $zeile()) === 1, 'Rechnungen in der Übersicht: ' . $zeile());
Zahl::$geld = false; check($zeile() === '', 'ohne Beträge nichts'); Zahl::$geld = true;
check(Rechnungen::summen('2024-1') === null && $agent($bereit('d', 'rechnungen')) === ['weiter' => false] && !str_contains((string)file_get_contents("$dir/daten/auswertung.db"), 'RG-2026'), 'ältere Quartale unbekannt, nichts doppelt, keine Nummern im Modul');
foreach (['Name' => static function (array &$x): void { $x['rechnungen'][0]['name'] = 'x'; }, 'nur Buchstaben' => static function (array &$x): void { $x['rechnungen'][0]['nr'] = 'Muster'; }, 'Zukunft' => static function (array &$x): void { $x['rechnungen'][0]['datum'] = '2027-01-01'; },
    'Rest ohne Teilzahlung' => static function (array &$x): void { $x['rechnungen'][0]['rest'] = 5; }, 'Rest größer als Betrag' => static function (array &$x): void { $x['rechnungen'][1]['rest'] = 99999; }] as $was => $tun) { $x = $roh; $tun($x); scheitert(static fn() => Rechnungen::lesen((string)json_encode($x)), $was); }
$x = $roh; foreach ($x['rechnungen'] as $i => $y) unset($x['rechnungen'][$i]['bezahlt_am']); check(count(Rechnungen::lesen((string)json_encode($x))['rechnungen']) === 6, 'Zahlung ohne Tag hält die Lieferung nicht an');
check(Rechnungen::gilt(PLATZ) && !Rechnungen::gilt('') && !is_file("$dir/kas/rechnungen.json") && Rechnungen::summen('2026-4') === null && $zeile() === '', 'ausgeschaltet: Stand, Datei und Zeile weg');

// ---- Eine Frage, die nur gälte, wenn eine andere offene mit Nein beantwortet ist, wartet
$tag = '2026-12-18'; $fall = static fn(string $q, string $t, string $z): array => ['q' => $q, 'b' => 'hzv', 'v' => 'LKK_BY_HZV', 'l' => [[$t, 1, explode(' ', $z), 'persoenlich']], 'd' => [['Z51.5', 'G']], 'gesichert' => true];
PraxisherzAuswertung\Einst::vertraegeSetzen(['LKK_BY_HZV']);
$x = $senden('e', [...array_filter(aw_patienten('2026-12-18'), static fn(array $p): bool => $p['nr'] !== '61931'), ['nr' => '61931', 'faelle' => [$fall('2026-4', $tag, '0000'), $fall('2026-3', '2026-08-04', '0000 0003')], 'dauer' => [['Z51.5', 'G']], 'letzte' => new stdClass(), 'hzv' => [['LKK_BY_HZV', 'aktiv', '2025-1']]]]); check(($x['ok'] ?? false) === true, 'SVLFG geliefert: ' . json_encode($x) . json_encode(PraxisherzAuswertung\Einst::lesen('hinweise.fehler'))); $frisch();
$da = static fn(string $was): array => array_column($fragen()['61931'][$was] ?? [], 'kennung');
check(in_array('hzv-palliativ-fehlt', $da('offen'), true) && !in_array('hzv-chroniker-fehlt', $da('offen'), true) && !in_array('hzv-chroniker-fehlt', $da('alle'), true), 'erst die Palliativpauschale: ' . json_encode($da('offen')));
Patienten::erledigen($k, (string)Patienten::zurNummer($k, '61931'), 'hzv-palliativ-fehlt', '2026-4', 'geprueft', 'x'); $frisch();
check(in_array('hzv-chroniker-fehlt', $da('offen'), true) && in_array('hzv-palliativ-fehlt', $da('fertig'), true), 'danach die Chronikerpauschale: ' . json_encode($da('offen')));
echo "Auswertung, Lieferungen: ok\n";
