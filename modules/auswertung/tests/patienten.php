<?php
declare(strict_types=1);
// Hinweise je Patient: Empfang in Teilen, verschlüsselte Ablage, Fristen, Ausschalten, Geprüft und Ausblenden, Suche und Listen. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, patienten');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Einst, Empfang, HinweisEmpfang, Hinweise, Patienten, PatientenAnsicht, Personen, Lieferstand, Quartal, RegelEinst, Speicher, Voraussetzungen, Ziffernsuche, ChronikerListe, Pruefliste};

const PLATZ = '0123456789abcdef';
$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten");
praxis(); heute('2026-12-20'); aw_verzeichnis("$dir/patienten");
$agent = static fn(array $in, string $platz = PLATZ, string $an = PLATZ): array => Empfang::antwort($k, $platz, ['marke' => '', 'hinweise' => $an, 'hinweise_marke' => ''], $in + ['lieferung' => 'hinweise']);
$bereit = static fn(string $s = 'a'): array => ['action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat($s, 64), 'stand' => '2026-12-19T20:00:00Z', 'marke' => ''];
$teil = static fn(array $a, string $klar, int $nr, int $von): array => ['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => $nr, 'von' => $von, 'paket' => aw_packen($klar, $a, $nr, $von)];
$senden = static function (string $s, array $leute, string $stand) use ($agent, $bereit, $teil): array { $a = $agent($bereit($s)); check($a['weiter'], "bereit $s"); return $agent($teil($a, aw_lieferung($leute, $stand)[0], 1, 1)); };
$bytes = static fn(): string => (string)file_get_contents("$dir/daten/patient/patient.db");
$l = aw_patienten('2026-12-18');

// ---- Schalter und Empfang
check($agent($bereit(), PLATZ, '') === ['weiter' => false] && $agent($bereit(), PLATZ, 'ffffffffffffffff') === ['weiter' => false] && !Patienten::da(), 'ausgeschaltet oder anderer Rechner: nichts');
scheitert(static fn() => $agent(['action' => 'quatsch']), 'unbekannte Aktion'); scheitert(static fn() => $agent(['lieferung' => 'verzeichnis'] + $bereit()), 'unbekannte Lieferung');
$a = $agent($bereit()); $t = aw_lieferung($l, '2026-12-19T20:00:00Z', 3); $zwischen = PraxisherzModul::fluechtig("$dir/daten") . '/lauf';
check($a['weiter'] && strlen($a['lauf']) === 32 && $agent($bereit())['lauf'] === $a['lauf'] && json_decode($a['vorgaben'], true) !== null, 'bereit, derselbe Lauf bleibt');
check($agent($teil($a, $t[2], 3, 3)) === ['ok' => true, 'fertig' => false] && $agent($teil($a, $t[0], 1, 3)) === ['ok' => true, 'fertig' => false] && $agent($teil($a, $t[0], 1, 3)) === ['ok' => true, 'fertig' => false] && !Patienten::da(), 'Teile in beliebiger Reihenfolge und doppelt');
$f = glob("$zwischen/*.teil"); check(count($f) === 2 && (fileperms($f[0]) & 0777) === 0600 && !str_contains((string)file_get_contents($f[0]), '61204'), 'Zwischenpakete bleiben verschlüsselt');
$x = $teil($a, $t[1], 2, 3); check($agent($x) === ['ok' => true, 'fertig' => true] && glob("$zwischen/*.teil") === [] && $agent($x) === ['ok' => true, 'fertig' => true], 'fertig, Zwischenpakete weg, Wiederholung schadet nicht');
check($agent($bereit()) === ['weiter' => false] && Patienten::stand()['patienten'] === 9 && Patienten::gefunden() === [9, 9], 'dieselbe Sicherung nicht noch einmal');
check($agent(['action' => 'teil', 'lauf' => str_repeat('0', 32), 'nr' => 1, 'von' => 1, 'paket' => []]) === ['ok' => false], 'fremder Lauf'); scheitert(static fn() => $agent(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => 2, 'von' => 1, 'paket' => []]), 'Teil 2 von 1');

// ---- Ablage: eigene Datei, nichts im Klartext
check((fileperms("$dir/daten/patient/patient.db") & 0777) === 0600 && is_file(Patienten::marke()), 'nur für das Modul lesbar, Pflege an');
foreach (['61204', 'Muster', '01630', 'Z51.5', 'F01.1', 'Demenz', 'I10.90'] as $w) check(!str_contains((string)preg_replace('/[0-9a-f]{20,}/', '#', $bytes()), $w), "nicht im Klartext: $w");      // ohne Kennungen und Prüfwerte: Darin steht so eine Ziffernfolge auch einmal zufällig
check(!str_contains((string)file_get_contents("$dir/daten/auswertung.db"), '61204'), 'nichts davon in der Datenbank der Summen');
$q = '2026-4'; $n = static fn(string $nr): string => (string)Patienten::zurNummer($k, $nr); $regeln = static fn(string $nr, string $was = 'offen'): array => array_column(Patienten::treffer($k, '2026-4')[$n($nr)][$was] ?? [], 'kennung');
check(preg_match('/^[0-9a-f]{20}$/', $n('61204')) === 1 && $n('061204') === $n('61204') && Patienten::zurNummer($k, '999') === null, 'Kennung statt Nummer');

// ---- Fragen: Geriatrie aus Alter und Diagnose, Palliativ statt Chronikerpauschale
check(array_filter($regeln('61410'), static fn(string $r): bool => str_starts_with($r, 'ebm-geri')) !== [], 'Alter und gesicherte Demenz: Frage nach der Geriatrie');
$p = array_values(array_filter(Patienten::treffer($k, $q)[$n('61522')]['offen'], static fn(array $h): bool => $h['kennung'] === 'hzv-aok-palliativ-fehlt'))[0] ?? null;
check($p !== null && in_array('0001', $p['ziffern'], true) && str_contains($p['grund'], 'Z51.5'), 'AOK mit Z51.5 und 0003: Frage nach 0001');
check(in_array('chroniker-nicht-da', $regeln('61815'), true) && in_array('chroniker-kontakt-drei', $regeln('61926'), true) && !in_array('chroniker-nicht-da', $regeln('61926'), true), 'Listen');
// Unbekanntes Alter macht still
$ohne = static function () use ($dir, $k): void { putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/leer"); Patienten::rechnen($k); };
$ohne(); check(array_filter($regeln('61410'), static fn(string $r): bool => str_starts_with($r, 'ebm-geri')) === [] && Patienten::gefunden() === [0, 9], 'ohne Alter keine Frage'); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); Patienten::rechnen($k);

// ---- Sparsam: gleicher Stand schreibt nichts
$vor = $bytes(); check(Patienten::rechnen($k) === 0 && $bytes() === $vor, 'neu gerechnet, nichts geändert, nichts geschrieben');
Patienten::treffer($k, $q); Ziffernsuche::liste($k, $q, 'hzv'); check($bytes() === $vor, 'Ansehen schreibt nichts');

// ---- Geprüft, ausblenden, wieder öffnen
$o = $regeln('61204'); check($o !== [], 'Fragen da'); $in = ['q' => $q, 'b' => 'quartal', 'p' => $n('61204')];
Patienten::erledigen($k, $n('61204'), $o[0], $q, 'geprueft', 'Dr. Erika Beispiel'); check(!in_array($o[0], $regeln('61204'), true) && $regeln('61204', 'fertig') === [$o[0]], 'geprüft');
scheitert(static fn() => Patienten::erledigen($k, $n('61204'), $o[0], $q, 'geprueft', 'x'), 'zweimal geht nicht');
$art = array_column(Patienten::treffer($k, $q)[$n('61377')]['offen'], 'art', 'kennung'); $hart = array_search('gestrichen', $art, true);
check($hart !== false, 'wird gestrichen'); scheitert(static fn() => Patienten::erledigen($k, $n('61377'), $hart, $q, 'immer', 'x'), '„für immer“ nur bei Möglichem und Listen');
Patienten::wieder($n('61204'), $o[0], $q); check(in_array($o[0], $regeln('61204'), true), 'wieder offen');
foreach ($o as $r) if (!in_array($r, ['chroniker-nicht-da', 'hzv-kandidat', 'hzv-nicht-da'], true)) { check(str_contains(PatientenAnsicht::danach($k, $in), $n('61204')), 'bleibt, solange etwas offen ist'); $danach = PatientenAnsicht::naechster($k, $in); Patienten::erledigen($k, $n('61204'), $r, $q, 'geprueft', 'x'); }
check($danach !== '' && str_contains(PatientenAnsicht::danach($k, $in + ['naechster' => $danach]), 'p=' . $danach) && $danach !== $n('61204'), 'dann von selbst der nächste');
// Neue Lieferung mit einem weiteren Eintrag: „geprüft“ galt nur für den alten Stand
$neu = $l; $neu[0]['faelle'][0]['l'][] = ['2026-12-19', 1, ['01630'], 'persoenlich']; $offen = count($regeln('61204'));
check($senden('b', $neu, '2026-12-20T03:00:00Z') === ['ok' => true, 'fertig' => true] && count($regeln('61204')) > $offen, 'mit neuem Stand steht die Frage wieder da');

// ---- „Nein, nicht palliativ“: zwölf Monate weg, bei einer neuen Dauerdiagnose oder nach einem Jahr wieder da
$pal = $neu; foreach ($pal as &$x) if ($x['nr'] === '61815') $x['dauer'][] = ['F03', 'G']; unset($x); $m = 'hzv-aok-palliativ-moeglich'; $senden('7', $pal, '2026-12-20T03:10:00Z');
check(in_array($m, $regeln('61815'), true), 'schwere Dauerdiagnose, nicht palliativ geführt: ' . json_encode($regeln('61815'))); scheitert(static fn() => Patienten::erledigen($k, $n('61815'), $m, $q, 'immer', 'Dr. Erika Beispiel'), 'nur geprüft oder zwölf Monate');
check(array_column(Ziffernsuche::liste($k, $q, 'palliativ'), 'nr') === ['61815'] && array_column(Ziffernsuche::palliativ($k, $q), 'nr') === ['61522'], 'Listen: noch nicht palliativ | palliativ geführt');
Patienten::erledigen($k, $n('61815'), $m, $q, 'jahr', 'Dr. Erika Beispiel'); check(!in_array($m, $regeln('61815'), true), 'ausgeblendet');
foreach ($pal as &$x) if ($x['nr'] === '61815') $x['dauer'][] = ['J44.80', 'G']; unset($x); $senden('8', $pal, '2026-12-20T03:20:00Z'); check(in_array($m, $regeln('61815'), true), 'neue Dauerdiagnose: wieder da');
Patienten::erledigen($k, $n('61815'), $m, $q, 'jahr', 'Dr. Erika Beispiel'); $db = new PDO("sqlite:$dir/daten/patient/patient.db"); $db->exec("UPDATE erledigt SET zeit = zeit - 366 * 86400 WHERE art = 'jahr'"); $db = null; Patienten::zuruecksetzen(); check(in_array($m, $regeln('61815'), true), 'nach zwölf Monaten wieder da');
Patienten::erledigen($k, $n('61815'), $m, $q, 'jahr', 'Dr. Erika Beispiel'); Patienten::wieder($n('61815'), $m, $q); check(in_array($m, $regeln('61815'), true), 'wieder geöffnet'); $senden('9', $neu, '2026-12-20T03:30:00Z');

// ---- AOK: 0002 und 0003 schließen sich aus. Die Frage nach der 0003 wartet, bis die nach der 0002 beantwortet ist
$um = static function (string $v, array $d, array $tage, string $davor, string $s, string $stand) use ($neu, $senden, $q): void {
    $z = static fn(string $quartal, array $tage, array $d = []): array => ['q' => $quartal, 'b' => 'hzv', 'v' => $v, 'l' => array_map(static fn(string $t, string $x): array => [$t, 1, explode(' ', $x), 'persoenlich'], array_keys($tage), $tage), 'd' => $d, 'gesichert' => $d !== []];
    $l = $neu; foreach ($l as &$x) if ($x['nr'] === '61931') $x = ['faelle' => [$z($q, $tage, $d), ...array_map(static fn(int $i): array => $z(Quartal::minus($q, $i), [Quartal::beginn(Quartal::minus($q, $i)) => $davor]), [1, 2, 3, 4])], 'dauer' => [], 'hzv' => [[$v, 'aktiv', Quartal::minus($q, 6)]]] + $x; unset($x);
    check($senden($s, $l, $stand)['ok'], "Lieferung $s");
};
$um('AOK_BY_HZV', [['C18.7', 'G'], ['I10.90', 'G']], ['2026-10-05' => '0000', '2026-11-10' => '35110'], '0000 0003', 'e', '2026-12-20T03:31:00Z'); $r = $regeln('61931');
check(in_array('hzv-onkologie', $r, true) && !in_array('hzv-chroniker-aok', $r, true), 'erst die 0002: ' . json_encode($r)); Patienten::erledigen($k, $n('61931'), 'hzv-onkologie', $q, 'geprueft', 'Dr. Erika Beispiel');
check(in_array('hzv-chroniker-aok', $regeln('61931'), true), 'danach die 0003: ' . json_encode($regeln('61931'))); Patienten::wieder($n('61931'), 'hzv-onkologie', $q); check(!in_array('hzv-chroniker-aok', $regeln('61931'), true), 'wieder geöffnet: die 0003 wartet');
$weg = static function (string $w) use ($dir): void { $db = new PDO("sqlite:$dir/patienten/patienten.sqlite"); $db->exec("UPDATE patienten SET weg = '$w' WHERE nummer = '61931'"); $db = null; PraxisherzAuswertung\Auslassen::zuruecksetzen(); Patienten::zuruecksetzen(); };
$weg('hand'); check(!in_array('hzv-onkologie', $regeln('61931'), true) && in_array('hzv-chroniker-aok', $regeln('61931'), true), 'nicht mehr bei uns: auf eine ausgelassene Frage wartet nichts'); $weg('');
// ---- Mehrere Leistungen in einer Frage: „geprüft“ bleibt, wenn eine davon eingetragen wird; kommt eine dazu, steht die Frage wieder da
$tk = static fn(string $z, string $s, string $stand) => $um('TK_HZV', [['E11.90', 'G']], ['2026-10-05' => $z], '0000', $s, $stand); $f = 'hzv-diabetes-frueh';
$offen = static fn(): array => array_column(Patienten::treffer($k, $q)[$n('61931')]['offen'] ?? [], 'ziffern', 'kennung')[$f] ?? [];
$tk('0000', 'f', '2026-12-20T03:32:00Z'); check($offen() === ['3001', '3002', '3004'], 'offen: ' . json_encode($offen())); Patienten::erledigen($k, $n('61931'), $f, $q, 'geprueft', 'Dr. Erika Beispiel');
$tk('0000 3001', '1', '2026-12-20T03:33:00Z'); check($offen() === [] && in_array($f, $regeln('61931', 'fertig'), true), 'geprüft bleibt geprüft');
Patienten::wieder($n('61931'), $f, $q); check($offen() === ['3002', '3004'], 'zwei übrig'); Patienten::erledigen($k, $n('61931'), $f, $q, 'geprueft', 'Dr. Erika Beispiel'); $tk('0000', '2', '2026-12-20T03:34:00Z'); check($offen() === ['3001', '3002', '3004'], 'eine Leistung mehr offen: wieder da');
// ---- „Noch nie abgerechnet“: Die Patienten passen zu dem, was in ihrem Vertrag noch nie dabei war
$passt = static function (array $z) use ($k, $q, $n): bool {
    Speicher::tun("UPDATE einlesungen SET aktiv = 0 WHERE bereich = 'hzv'"); Speicher::tun("INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv, quelle, inhalt, zuordnung, offen) VALUES('2026-3','hzv',?,'2026-12-19',1,'x',?,1,0,'',1,'datei','','',0)", [time(), bin2hex(random_bytes(8))]); $id = (int)Speicher::pdo()->lastInsertId();
    foreach ($z as [$v, $x]) Speicher::tun("INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?,?,?,'','',1,0,0,0)", [$id, $v, $x]);
    PraxisherzAuswertung\NochNie::lesen($q); return isset(Patienten::neu($k, $q, 'neu-hzv-diabetes-folgen')[$n('61931')]);
};
$alle = static fn(string $v): array => array_map(static fn(string $x): array => [$v, $x], ['0000', '3001', '3002', '3004']);
check($passt([['TK_HZV', '0000']]) && $passt([['TK_HZV', '0000'], ['TK_HZV', '3001']]) && $passt([['TK_HZV', '0000'], ...$alle('EK_BY_HZV')]), 'passt, auch wenn ein anderer Vertrag die Ziffern schon hat'); check(!$passt([...$alle('TK_HZV'), ['TK_HZV', '3003'], ['TK_HZV', '2901'], ['EK_BY_HZV', '0000']]), 'nur im anderen Vertrag noch nie dabei: gehört nicht dazu');
$tk('0000 3003', '4', '2026-12-20T03:34:30Z'); check($passt([['TK_HZV', '0000']]) && !$passt([...$alle('TK_HZV'), ['TK_HZV', '2901']]), 'übrig ist nur, was er dieses Jahr schon hatte');
Speicher::tun("UPDATE einlesungen SET aktiv = 0 WHERE bereich = 'hzv'"); $senden('3', $neu, '2026-12-20T03:35:00Z');

// ---- Suche und Listen
$s = static fn(string $g, string $z = '', string $art = '', bool $da = false): array => array_column(Ziffernsuche::finden($k, $q, compact('g', 'z', 'art', 'da')), 'nr');
check(in_array('61410', $s('geriatrie', '', 'moeglich'), true) && $s('geriatrie', '', 'frueher') === [], 'Geriatrie: möglich, nie abgerechnet');
$c = $s('', '03220'); check(in_array('61703', $c, true) && in_array('61926', $c, true) && !in_array('61204', $c, true) && !in_array('61926', $s('', '3220, 03220', '', true), true), 'eigene Ziffern, nur wer schon da war');
scheitert(static fn() => $s('', '<b>'), 'nur Ziffern');
check(array_column(Ziffernsuche::liste($k, $q, 'hzv'), 'nr') === ['61815'] && in_array('61703', array_column(Ziffernsuche::liste($k, $q, 'kandidat'), 'nr'), true), 'HZV ohne Kontakt, HZV möglich');
// Blick auf das vorige Quartal: Spätere Leistungen und Verträge gab es da noch nicht. Kontaktart „termin“ steht immer an Ziffern: Der Patient war da
$vq = Quartal::minus($q, 1); $l2 = $l; foreach ($l2 as &$x) {
    if ($x['nr'] === '61926') { $x['letzte'] = ['01740' => ['2026-11', '2024-02'], '01734' => ['2026-10']] + (array)$x['letzte']; $x['hzv'] = [['AOK_BY_HZV', 'aktiv', $q]]; $x['faelle'][] = ['q' => $q, 'b' => 'hzv', 'v' => 'AOK_BY_HZV', 'l' => [['2026-12-01', 1, ['0000'], 'termin']], 'd' => [], 'gesichert' => false]; }
} unset($x); check($senden('c', $l2, '2026-12-20T03:40:00Z')['ok'], 'Lieferung');
$frueher = static fn(string $quartal, string $z): array => array_column(Ziffernsuche::finden($k, $quartal, ['g' => '', 'z' => $z, 'art' => 'frueher', 'da' => false]), 'zuletzt', 'nr');
check(($frueher($vq, '01740')['61926'] ?? '') === '2024-02' && ($frueher($q, '01740')['61926'] ?? '') === '2024-02' && !isset($frueher($vq, '01734')['61926']), 'früher heißt vor dem Quartal: ' . json_encode([$frueher($vq, '01740'), $frueher($q, '01740')]));
check(array_column(Ziffernsuche::liste($k, $q, 'hzv'), 'nr') === ['61815'] && !in_array('61926', array_column(Ziffernsuche::liste($k, $vq, 'hzv'), 'nr'), true), 'HZV ohne Kontakt: Termin mit Ziffern war einer, vor dem Einschreiben fehlt keiner');
check(in_array('61931', $s('', '003', 'moeglich'), true) && $s('', '003', 'moeglich') === $s('', '0003', 'moeglich') && in_array('61931', $s('chroniker', '', 'moeglich'), true), 'HZV-Ziffern mit und ohne führende Nullen, 0003 auch unter „Chroniker“');
$senden('d', $neu, '2026-12-20T03:50:00Z');
// Voraussetzungen der Vorhaltepauschale: genau deren Ziffern, Zahl = Liste, HZV zählt nicht
$v = Voraussetzungen::fuer($q); check($v->nummern('03360') === [2] && $v->nummern('03372') === [2] && $v->nummern('89128A') === [4] && $v->nummern('88349B') === [4] && $v->nummern('02312') === [5] && $v->nummern('03000') === [] && array_keys($v->liste) === range(1, 8), 'Ziffern aus dem Regelstand, 9 und 10 ohne Liste');
$zahl = Patienten::vorhalte($q); foreach (range(1, 8) as $i) check(count($v->finden($k, $i)) === ($zahl[$i] ?? 0), "Voraussetzung $i: Zahl wie die Liste"); check(array_column($v->finden($k, 2), 'nr') === ['61410'] && $v->finden($k, 2)[0]['moeglich'] && $v->finden($k, 2)[0]['da'] && Voraussetzungen::fuer('2024-1') === null, 'Geriatrie laut Regel möglich');
$e = static fn(string $n, string $z, string $b = 'ebm', array $mehr = []): array => ['faelle' => [['q' => $n, 'b' => $b, 'v' => '', 'l' => [[Quartal::beginn($n), 1, [$z]]]] + $mehr], 'hzv' => []];
$x = $v->patient(['faelle' => [...$e('2026-3', '01410')['faelle'], ...$e('2026-1', '01413')['faelle'], ...$e('2026-4', '03000')['faelle']], 'hzv' => []], []); check($x === [1 => ['da' => true, 'zuletzt' => '2026-07-01', 'oft' => 2, 'moeglich' => false]], 'früherer Besuch: ' . json_encode($x));
check($v->patient($e('2026-4', '01410'), []) === [] && $v->patient($e('2025-3', '01410'), []) === [] && $v->patient(['hzv' => [['AOK_BY_HZV', 'aktiv', '2024-1']]] + $e('2026-3', '01410'), []) === [] && $v->patient($e('2026-3', '01410', 'ebm', ['raus' => true]), []) === [] && $v->patient($e('2026-3', '50', 'goae'), []) === [], 'schon abgerechnet, zu lange her, HZV, nicht abgerechnet, privat: nicht auf der Liste');
// Impfungen: Alter, jemals und Saison; die Grundnummer meint jede Dosis
$i = static fn(string $was, bool $da = false): array => array_column(Ziffernsuche::impfung($k, $q, $was, $da), 'nr'); check(!in_array('61688', $i('zoster'), true) && count($i('zoster')) === 8 && !in_array('61815', $i('zoster', true), true) && $i('hpv') === [] && $i('grippe') === [] && $i('gibtsnicht') === [], 'Impfungen nach Alter: ' . json_encode($i('zoster')));
check($i('rsv') === [] && count($s('', '89137')) === 8 && $s('', '89') === [], 'RSV schon geimpft');
// Chroniker: vier Gruppen, „nicht da“ enthält auch, wem noch ein Kontakt fehlt
$c = array_map(static fn(array $l): array => array_column($l, 'nr'), ChronikerListe::gruppen($k, $q)); check($c['kontakt'] === ['61926'] && count($c['weg']) === 2 && in_array('61703', $c['fehlt'], true) && in_array('61377', $c['fehlt'], true) && in_array('61931', $c['fehlt'], true), 'Gruppen: ' . json_encode($c));
// Sortieren nach letztem Kontakt, auch in der Tabelle; Unbekanntes in der Adresse gilt wie „zuletzt zuerst“
foreach (['fehlt'] as $g) { $vor = array_column(ChronikerListe::gruppen($k, $q)[$g], 'zuletzt'); $alt = array_column(ChronikerListe::gruppen($k, $q, true)[$g], 'zuletzt'); $soll = $vor; sort($soll); check($alt === $soll && $vor === array_reverse($soll) && count(array_unique($vor)) > 1, "$g nach letztem Kontakt: " . json_encode([$vor, $alt])); }
$nrn = static function (array $in) use ($k, $q): array { preg_match_all('/"(\d{5})"/', ChronikerListe::csv($k, $in + ['q' => $q, 'g' => 'fehlt'])[0], $m); return $m[1]; };
check($nrn(['sort' => 'alt']) === array_column(ChronikerListe::gruppen($k, $q, true)['fehlt'], 'nr') && $nrn(['sort' => 'x']) === $nrn([]) && $nrn([]) !== $nrn(['sort' => 'alt']) && str_contains(ChronikerListe::zeigen($k, $q, ['g' => 'fehlt', 'sort' => 'alt']), 'aria-sort="ascending"'), 'Tabelle und Seite sortiert');
[$csv, $name] = ChronikerListe::csv($k, ['q' => $q, 'g' => 'weg']); check(str_starts_with($csv, "\u{FEFF}\"Nachname\";") && substr_count($csv, "\r\n") === 4 && str_ends_with($csv, '"' . PraxisherzAuswertung\Ansicht::HAFTUNG . "\"\r\n") && str_contains($csv, '"Schablone";"Petra";"61926";"25.07.1962"') && $name === 'chroniker-weg-2026-4.csv', 'CSV');
// Je Regel und je Gruppe
$rl = Pruefliste::regeln($k, $q); $sum = Pruefliste::summen($k, $q); check(array_column($rl, 'patienten', 'kennung')['ebm-chroniker-fehlt'] === 2 && $rl[0]['gruppe'] === 'gestrichen' && !array_filter($rl, static fn(array $x): bool => str_contains($x['kennung'], 'nicht-da')) && $sum['nachtrag']['']['patienten'] === 5 && $sum['nachtrag']['kv']['patienten'] === 2 && $sum['nachtrag']['privat']['patienten'] === 1 && $sum['nachtrag']['']['betrag'] === null, 'je Regel und je Gruppe');
check(Pruefliste::gruppe(['art' => 'privat', 'um' => ['250']]) === 'nachtrag' && Pruefliste::gruppe(['art' => 'privat', 'um' => null]) === 'pruefen' && Pruefliste::gruppe(['art' => 'chroniker']) === '' && Pruefliste::wo('kasse', '') === 'kv' && Pruefliste::wo('kasse', 'TK_HZV') === 'hzv', 'Gruppe und Weg');
check(PatientenAnsicht::suchen($k, ['q' => $q, 'b' => 'quartal', 'r' => 'ebm-chroniker-fehlt'])['zahl'] === 2 && PatientenAnsicht::suchen($k, ['q' => $q, 'b' => 'quartal', 'wo' => 'privat'])['zahl'] === 1 && PatientenAnsicht::suchen($k, ['q' => $q, 'b' => 'quartal', 'art' => 'gestrichen', 'wo' => 'hzv'])['zahl'] === 0, 'Filter nach Regel und Versorgung');
preg_match('/>Quartal<span class="n">(\d+)</', PatientenAnsicht::seite($k, ['q' => $q, 'b' => 'quartal', 'wo' => 'privat']), $m); check(($m[1] ?? '') === '1', 'Zahl am Reiter gilt für die Auswahl: ' . ($m[1] ?? 'fehlt'));
// Tritt die gefragte Ziffer an die Stelle einer, die schon dasteht, zählt beim Betrag nur der Unterschied; ohne deren Preis gibt es keinen
PraxisherzAuswertung\Preise::ziffer('hzv', '1'); $preis = new class { public function setValue(mixed $_, ?array $l): void { $m = new ReflectionProperty('PraxisherzAuswertung\Merken', 'm'); $m->setValue(null, array_filter(['durchschnitt' => $l] + $m->getValue(), static fn(mixed $x): bool => $x !== null)); } }; $betrag = new ReflectionMethod(Pruefliste::class, 'betrag'); $euro = static fn(int $n): int => $n * 1_000_000_000;
$preis->setValue(null, ['hzv|AOK_BY_HZV|1' => $euro(120), 'hzv|AOK_BY_HZV|0' => $euro(45), 'hzv|AOK_BY_HZV|3' => $euro(30)]); $f = ['gruppe' => 'nachtrag', 'wo' => 'hzv', 'ziffern' => ['0001'], 'daten' => []];
foreach ([[[], 120], [['0000', '0003'], 45], [['0000', '0002'], null]] as [$statt, $soll]) check($betrag->invoke(null, $f + ['statt' => $statt], 'AOK_BY_HZV') === ($soll === null ? null : ['0001', $euro($soll)]), 'Betrag statt ' . implode(' und ', $statt)); $preis->setValue(null, null);
RegelEinst::merken('Geriatrie offen', ['g' => 'geriatrie', 'z' => '', 'art' => '', 'da' => true]); check(count(RegelEinst::suchen()) === 1, 'gemerkt'); RegelEinst::vergessen(RegelEinst::suchen()[0]['id']); check(RegelEinst::suchen() === [], 'vergessen');

// ---- Regeln und Angaben der Praxis
$r = $regeln('61410')[0]; RegelEinst::schalten($r, false); Patienten::rechnen($k); check(!in_array($r, $regeln('61410'), true) && Patienten::lage($q)[$r] === 'ausgeschaltet', 'Regel aus'); RegelEinst::schalten($r, true); Patienten::rechnen($k); check(in_array($r, $regeln('61410'), true), 'Regel an');
scheitert(static fn() => RegelEinst::schalten('gibtsnicht', false), 'unbekannte Regel'); scheitert(static fn() => RegelEinst::angaben(['dmp' => 'Müller']), 'nur Ziffern');
RegelEinst::angaben(['dmp' => '99100, 99101']); check( RegelEinst::alle()['gruppen'] === ['dmp' => ['99100', '99101']], 'Angaben'); RegelEinst::angaben([]);

// ---- Verzeichnis: verstorben, doppelte Nummer, andere Person hinter der Nummer
$db = new PDO("sqlite:$dir/patienten/patienten.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $verz = static function (string $sql) use ($db, $k): void { $db->exec($sql); Patienten::rechnen($k); };
check(isset(Personen::namen(['61815'])['61815']) && $regeln('61815') !== [], 'vorher'); $verz("UPDATE patienten SET gestorben = '2026-11-02' WHERE nummer = '61815'");
check($regeln('61815') === [] && Ziffernsuche::liste($k, $q, 'hzv') === [] && !in_array('61815', $s('', '03220'), true), 'verstorben laut Praxisherz: keine Frage, auf keiner Liste');
$verz("UPDATE patienten SET gestorben = '' WHERE nummer = '61815'"); check($regeln('61815') !== [], 'wieder da');
$vorher = $regeln('61204'); $verz("UPDATE patienten SET gestorben = '2026-11-02' WHERE nummer = '61204'"); Patienten::rechnen($k); Patienten::zuruecksetzen(); check($vorher !== [] && $regeln('61204') === $vorher, 'verstorben: schon Erbrachtes bleibt, auch nach dem nächtlichen Rechnen');
$verz("UPDATE patienten SET gestorben = '' WHERE nummer = '61204'"); Patienten::rechnen($k); Patienten::zuruecksetzen();
$verz("UPDATE patienten SET nummer = '061410' WHERE nummer = '61204'"); check(Personen::namen(['61410', '61377']) === Personen::namen(['61377']) && !isset(Personen::alle()['61410']) && array_filter($regeln('61410'), static fn(string $r): bool => str_starts_with($r, 'ebm-geri')) === [], 'Nummer zweimal: kein Name, kein Alter'); $verz("UPDATE patienten SET nummer = '61204' WHERE nummer = '061410'");
Patienten::erledigen($k, $n('61703'), 'hzv-kandidat', $q, 'immer', 'x'); check($regeln('61703', 'fertig') === ['hzv-kandidat'], 'für immer aus');
$verz("UPDATE patienten SET geburt = '1960-04-17' WHERE nummer = '61703'"); check(in_array('hzv-kandidat', $regeln('61703'), true), 'andere Person hinter der Nummer: die Frage steht wieder da');
$verz("UPDATE patienten SET geburt = '1955-04-17' WHERE nummer = '61703'"); check($regeln('61703', 'fertig') === ['hzv-kandidat'], 'Vermerk gehört zur Person'); Patienten::wieder($n('61703'), 'hzv-kandidat', $q); $db = null;

// ---- Hinweis an die Basis: nur eine Zahl
$GLOBALS['aw_test_modul'] = $k; $h = Hinweise::liste(['ansehen' => false, 'einlesen' => false, 'patienten' => true, 'admin' => false], '/auswertung', ['an' => false, 'hinweise' => PLATZ]);
check(array_column($h, 'titel') === ['Patienten prüfen'] && $h[0]['zahl'] > 0 && preg_match('/Muster|61204|01630|F01/', json_encode($h)) === 0 && Hinweise::liste(['ansehen' => true, 'einlesen' => false, 'patienten' => false, 'admin' => false], '/auswertung', ['an' => false, 'hinweise' => PLATZ]) === [], 'Zahl ohne Namen und nur mit Recht');

// ---- Lieferung zu alten Vorgaben: „noch nie bei uns“ lässt sich dann nicht sagen, solche Regeln warten auf die nächste Lieferung
$db = new PDO("sqlite:$dir/daten/patient/patient.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $st = json_decode($db->query("SELECT wert FROM stand WHERE name = 'lieferung'")->fetchColumn(), true); check($st['letzte'] === Patienten::paket()['letzte'], 'Vorgaben gemerkt');
$db->prepare("UPDATE stand SET wert = ? WHERE name = 'lieferung'")->execute([json_encode(array_diff_key($st, ['letzte' => 1]))]); $db = null; check(Patienten::lage($q)['ebm-aorta'] !== '' && Patienten::lage($q)['impf-mit-60-zoster'] !== '' && Patienten::lage($q)['ebm-chroniker-fehlt'] === '', 'ohne passende Vorgaben still: ' . json_encode(array_intersect_key(Patienten::lage($q), ['ebm-aorta' => 1, 'impf-mit-60-zoster' => 1, 'ebm-chroniker-fehlt' => 1])));

// ---- Deutlich weniger Patienten: nachfragen. Kaputtes: nichts übernehmen.
check($senden('c', array_slice($l, 0, 3), '2026-12-20T04:00:00Z') === ['ok' => false] && Patienten::stand()['patienten'] === 9 && Einst::lesen('hinweise.fehler')['grund'] === 'wenig' && $agent($bereit('c')) === ['weiter' => false], 'weniger Patienten: bleibt');
Einst::setzen('hinweise.wenig', true); Einst::weg('hinweise.fehler'); check($senden('c', array_slice($l, 0, 3), '2026-12-20T04:00:00Z')['ok'] && Patienten::stand()['patienten'] === 3 && Einst::lesen('hinweise.wenig') === null && Patienten::zurNummer($k, '61926') === null, 'nach der Freigabe übernommen, die anderen sind weg');
$a = $agent($bereit('d')); $x = $teil($a, aw_lieferung($l, '2026-12-20T05:00:00Z')[0], 1, 1); $x['paket']['ct'] = strrev($x['paket']['ct']); check($agent($x) === ['ok' => false] && Einst::lesen('hinweise.fehler')['grund'] === 'format' && Patienten::stand()['patienten'] === 3, 'verändertes Paket');
$a = $agent($bereit('e')); $x = ['nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung($l, '2026-12-20T05:00:00Z')[0], $a, 1, 2)] + $teil($a, '{}', 1, 1); check($agent($x) === ['ok' => false], 'Teil an falscher Stelle');
$g = $l; $g[0]['faelle'][0]['d'][] = ['F10.2', 'G']; check($senden('f', $g, '2026-12-20T06:00:00Z') === ['ok' => false], 'gesperrte Diagnose');
check(($f = Einst::lesen('hinweise.fehler'))['grund'] === 'format' && str_contains($f['stelle'], 'gesperrte Diagnose') && !str_contains(json_encode($f), 'F10'), 'die Stelle steht dabei, ohne Wert');
$g = $l; $g[0]['faelle'][0]['l'][0][2][0] = 'Mustermann'; $g[1]['letzte']['01732'] = ['1998-02'];
check($senden('2', $g, '2026-12-20T05:30:00Z')['ok'] && Patienten::stand()['patienten'] === count($l) - 1 && Patienten::stand()['ausgelassen'] === 1 && Patienten::zurNummer($k, (string)$l[0]['nr']) === null, 'ein unpassender Patient bleibt weg, die anderen kommen an');
check($senden('1', $l, '2026-12-20T06:00:00Z')['ok'] && Patienten::stand()['ausgelassen'] === 0, 'danach geht es wieder');

// ---- Übersicht: Prüfzeit je Tag nur KV, Alter erst ab fünf Patienten je Gruppe
$min = Patienten::pruefminuten(); $soll = []; foreach ($l as $p) foreach ($p['faelle'] as $f) if ($f['b'] === 'ebm' && !isset($f['raus']) && ($f['schein'] ?? '') !== 'notfall') foreach ($f['l'] as $x) foreach ($x[2] as $z) $soll[$x[0]] = ($soll[$x[0]] ?? 0) + PraxisherzAuswertung\Pruefzeit::amTag((string)$z, $f['q']);
$soll = array_filter($soll); ksort($soll); check($min === $soll && $min !== [], 'Minuten je Tag ' . json_encode([$min, $soll]));
$alt = Patienten::alter(); check($alt !== [] && !array_filter($alt, static fn(array $x): bool => array_filter([...$x['w'], ...$x['m']], static fn(?int $n): bool => $n !== null && $n > 0 && $n < Patienten::KLEIN) !== []) && in_array(null, $alt['2026-4']['w'], true), 'unter fünf Patienten steht keine Zahl da');

// ---- Fristen, Pflege, Ausschalten
heute('2026-12-30'); check(Patienten::pflege($k) === '' && Patienten::gilt(PLATZ) && Patienten::tage(Patienten::stand()) === 10, 'zehn Tage');
heute('2027-01-05'); check(Patienten::quartale() === ['2027-1', '2026-4'] && Patienten::pflege($k) === '' && Patienten::treffer($k, '2026-4') !== [], 'kurz nach dem Quartalsende zählt das vorige mit');
$alt = aw_modul(); heute('2027-01-20'); check(str_contains(Patienten::pflege($k), 'gelöscht') && !Patienten::da() && !is_dir("$dir/daten/patient") && !is_file(Patienten::marke()), 'nach 30 Tagen weg');
heute('2026-12-20'); foreach (['', 'ffffffffffffffff'] as $i => $platz) { check($senden((string)(2 + $i), $l, '2026-12-20T07:00:00Z')['ok'] && Patienten::gilt(PLATZ) && !Patienten::gilt($platz) && !Patienten::da(), 'ausgeschaltet oder anderer Rechner: sofort weg'); HinweisEmpfang::weg(); }
// Noch nichts da: Die Seite sagt mit den Worten der Basis (T2medLieferstand), ob gerade gelesen wird oder woran es liegt, und erneuert sich von selbst
$ohne = static fn(array $stand, string $platz = PLATZ): string => html_entity_decode(PatientenAnsicht::ohne(['hinweise' => $platz, 'hinweise_stand' => $stand])); $satz = ['tag' => 'liest gerade', 'klasse' => 'warn', 'text' => 'Der T2med-Server liest seit 08:30 Uhr.', 'schritt' => '', 'link' => '', 'laeuft' => true, 'sofort' => false];
check(str_contains($ohne([], ''), 'ausgeschaltet') && str_contains($ohne([]), 'Nach der nächsten Sicherung'), 'noch nichts gekommen');
$h = $ohne($satz); check(str_contains($h, 'liest seit 08:30') && str_contains($h, 'erneuert sich von selbst') && str_contains($h, 'data-t2-holen="/arbeitsplatz/auswertung-stand?seite=patienten') && str_contains($h, 'data-abfrage="/patienten/stand"') && str_contains($h, 'aus der T2med-Sicherung') && !str_contains($h, 'class="error"'), 'liest gerade');
$x = ['tag' => 'nicht geklappt', 'klasse' => 'err', 'text' => 'Die Zuordnungsdatei erlaubt es nicht.', 'schritt' => 'Neue Fassung laden', 'laeuft' => false] + $satz; $h = $ohne($x); check(str_contains($h, 'class="error"') && substr_count($h, 'Nächster Schritt') === 1 && str_contains($h, 'Neue Fassung laden.'), 'gescheitert: ein Schritt');
$kn = static fn(array $s): string => PatientenAnsicht::kennung(['hinweise' => PLATZ, 'hinweise_stand' => $s]); check($kn($satz) === $kn($satz) && $kn($satz) !== $kn($x) && $kn($x) !== $kn([]), 'Kennung ändert sich mit dem Stand');
// Stand für die Karte der Basis: Zeiten, Zahlen, Kennwörter; „verboten“ kennt das Modul, ohne Paket sagt es „regeln“
HinweisEmpfang::weg(); check($agent(['action' => 'abbruch', 'lieferung' => 'hinweise', 'grund' => 'verboten'])['ok'] && Lieferstand::daten()['hinweise']['fehler']['grund'] === 'verboten' && Lieferstand::daten()['hinweise']['zuletzt'] === null, 'verboten');
HinweisEmpfang::weg(); check($agent($bereit('e'))['weiter'] === true && Lieferstand::daten()['hinweise']['lauf']['zeit'] === Quartal::jetzt() && !str_contains((string)json_encode(Lieferstand::daten()), PLATZ), 'Lauf im Stand'); HinweisEmpfang::weg();
check(Personen::alter('1956-12-21') === 69 && Personen::alter('1956-12-20') === 70 && Personen::alter('') === null, 'Alter');
$toml = (string)file_get_contents(dirname(__DIR__) . '/module.toml'); check(str_contains($toml, 'exclude = ["/var/lib/praxisherz/auswertung/patient"'), 'nicht in der Datensicherung');

// ---- Viele Patienten
$viele = []; for ($i = 1; $i <= 6000; $i++) $viele[] = ['nr' => (string)(70000 + $i)] + $l[$i % 9]; $t0 = microtime(true); $a = $agent($bereit('9')); $t = aw_lieferung($viele, '2026-12-20T08:00:00Z', 15); foreach ($t as $i => $x) $e = $agent($teil($a, $x, $i + 1, 15)); $zeit = microtime(true) - $t0;
check($e === ['ok' => true, 'fertig' => true] && $zeit < 30, 'viele Patienten ' . json_encode($e) . sprintf(' %.1f s ', $zeit) . json_encode(Einst::lesen('hinweise.fehler'))); $t0 = microtime(true); $m = count(Patienten::treffer($k, '2026-4')); $z2 = microtime(true) - $t0;
printf("Auswertung, Patienten: ok (6000 Patienten übernommen in %.1f s, %d mit Fragen gelesen in %.2f s, %.1f MB)\n", $zeit, $m, $z2, filesize("$dir/daten/patient/patient.db") / 1e6);
