<?php
declare(strict_types=1);
// Abzug der HZV wegen Mengenbegrenzung schätzen: nur aus tatsächlichen Abzügen, Nachträge beim richtigen Quartal, unbekannt nie 0, von Hand und zurück, nichts doppelt mit der Pauschale. Alles erfunden und von Hand nachgerechnet.
require __DIR__ . '/hilfe.php'; require __DIR__ . '/beispiel-erfahrung.php'; require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Angaben, Ansicht, BescheidAnsicht, Einst, Erfahrung, GrenzeAnsicht, Kennzahlen, Kuerzung, KuerzungAnsicht, Regeln, Gruppen, Regelstand, Speicher, StartAnsicht, UebersichtAnsicht, Vergleich, Zahl, ZuschlagAnsicht, Zuschlaege};

$dir = einrichten(); praxis(); heute('2027-01-05'); $_SERVER['PRAXISHERZ_BASIS'] = '/auswertung'; $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/leer");
const E = Zahl::EURO; const AOK = 'AOK_BY_HZV'; const EK = 'EK_BY_HZV'; const BKK = 'BKK_BY_HZV'; const TK = 'TK_HZV'; const V = '2026-4';
Ansicht::$r = array_fill_keys(['ansehen', 'einlesen', 'patienten', 'betraege', 'aerzte', 'admin'], true); Einst::vertraegeSetzen([AOK, BKK, EK, TK]);
$glatt = static fn(string $h): string => glatt(html_entity_decode((string)preg_replace('/\s+/', ' ', strip_tags($h))));
/** Übernommene Zahlen eines Quartals in Euro */
$zahlen = static function (string $q, string $v, ?float $kz, ?float $kb): void { $a = array_diff_key(Angaben::quartal($q), ["kz.$v" => 1, "kb.$v" => 1]); if ($kz !== null) $a["kz.$v"] = $kz; if ($kb !== null) $a["kb.$v"] = $kb; Einst::setzen("quartal:$q", $a); };
$p = static fn(string $v = EK, string $q = V): ?float => ($k = Angaben::kuerzung($v, $q)) === null ? null : round($k['prozent'], 4);

// ---- Ohne Nachweis unbekannt, nicht 0
check(Angaben::kuerzung(EK, V) === null && !Kuerzung::liegtBereit(EK), 'unbekannt');
// ---- Ein bis vier Quartale: 8 %; Mitte aus 8 und 10; aus 8, 10 und 7; aus 8, 10, 7 und 9; das fünfte zählt nicht
$zahlen('2026-3', EK, 80, 1000); $k = Angaben::kuerzung(EK, V); check($p() === 8.0 && $k['quartale'] === ['2026-3'] && $k['art'] === 'schaetzung' && $k['betrag'] === null, 'ein Quartal');
$zahlen('2026-2', EK, 200, 2000); check($p() === 9.0, 'zwei'); $zahlen('2026-1', EK, 70, 1000); check($p() === 8.0, 'drei'); $zahlen('2025-4', EK, 90, 1000); $zahlen('2025-3', EK, 400, 1000); $k = Angaben::kuerzung(EK, V);
check($p() === 8.5 && [round($k['von'], 6), round($k['bis'], 6)] === [7.0, 10.0] && $k['quartale'] === ['2026-3', '2026-2', '2026-1', '2025-4'] && $k['offen'] === [] && $k['nachholung'] === 0.0, 'vier, Mitte und Spanne: ' . json_encode($k));
check($p(EK, '2026-3') === 8.0 && Angaben::kuerzung(EK, '2026-3')['betrag'] === 80.0 && Angaben::kuerzung(EK, '2026-3')['art'] === 'nachweis', 'mit Nachweis der Betrag selbst');
// Ohne Gesamtsumme lässt sich kein Anteil rechnen; älter als zwei Jahre zählt nicht; nur 0 heißt bisher kein Abzug
$zahlen('2026-3', EK, 80, null); check($p() === 9.5 && Angaben::kuerzung(EK, V)['quartale'][0] === '2026-2', 'ohne Gesamtsumme übergangen'); foreach (['2026-3', '2026-2', '2026-1', '2025-4', '2025-3'] as $q) $zahlen($q, EK, null, null);
$zahlen('2024-3', EK, 80, 1000); check(Angaben::kuerzung(EK, V) === null, 'neun Quartale alt'); $zahlen('2024-3', EK, null, null); $zahlen('2024-4', EK, 80, 1000); check($p() === 8.0, 'acht Quartale alt'); $zahlen('2024-4', EK, null, null);
$zahlen('2026-3', TK, 0, null); check($p(TK) === 0.0, 'kein Abzug');

// ---- Nachträge: Der Nachweis 3/2026 holt für 1/2025 60 € und für 3/2025 20 € nach, dazu die eigenen Nachweise
$nach = static function (string $q, int $kz, array $frueher = [], string $v = EK, int $sum = 100000): void { nachweis($q, $v, $sum, $kz, ['buchung' => ['leistung' => $sum, 'impfung' => 0, 'vk' => 0, 'satz' => 300, 'abschlag' => 0, 'kuerzung' => $kz, 'kuerzung_frueher' => $frueher, 'offen' => 0, 'schluss' => 0, 'gesamt' => $sum]]); };
foreach (['2025-3' => 5000, '2025-4' => 5000, '2026-1' => 5000, '2026-2' => 5000] as $q => $c) { $nach($q, $c); $zahlen($q, EK, 50, 1000); } $nach('2026-3', 5000, ['2025-3' => 3000]); $zahlen('2026-3', EK, 50, 1000);
// Ein Nachtrag, nach vier Quartalen, nicht übernommen: 4/2025 bis 3/2026 können noch steigen, angesetzt wird aus einem Beleg nichts
$k = Angaben::kuerzung(EK, V); check($p() === 5.0 && $k['offen'] === ['2026-3', '2026-2', '2026-1', '2025-4'] && $k['nachholung'] === 0.0, 'kann noch steigen: ' . json_encode($k)); $zahlen('2025-3', EK, 80, 1000);
$k = Angaben::kuerzung(EK, V); check($k['nachholung'] === 0.0, 'ein Beleg genügt nicht');
// Zweiter Nachtrag: 4/2025 + 10 €. Üblich sind (3 % + 1 %) / 2 = 2 % mehr. Offen: 3/2026, 2/2026, 1/2026 je 5 + 2 = 7; 4/2025 hat 6. Mitte aus 6, 7, 7, 7 = 7
$nach('2026-3', 5000, ['2025-3' => 3000, '2025-4' => 1000]); $zahlen('2025-4', EK, 60, 1000); $k = Angaben::kuerzung(EK, V);
check($p() === 7.0 && round($k['nachholung'], 6) === 2.0 && $k['offen'] === ['2026-3', '2026-2', '2026-1'] && round($k['von'], 6) === 6.0 && $k['je'][3]['nach'] === 1000, 'aus zwei Quartalen belegt: ' . json_encode($k));
// Noch nicht übernommene Nachträge zählen auch als Beleg nicht
$zahlen('2025-4', EK, 50, 1000); $k = Angaben::kuerzung(EK, V); check($k['nachholung'] === 0.0 && $p() === 5.0, 'nur Übernommenes: ' . json_encode($k)); $zahlen('2025-4', EK, 60, 1000);

// ---- Bezugsgröße der AOK: Die Strukturpauschale wird voll bezahlt. Nachweis 2.400 €, davon 400 € P1a, Abzug 160 € = 8 % von 2.000 €
foreach (['2026-3', V] as $q) { statistik($q, 'hzv', [['AOK_BY_HZV_S15', '89138', 10, 2000.0], ['EK_BY_HZV', '89138', 10, 1000.0], ['TK_HZV', '89138', 10, 500.0], ['BKK_BY_HZV', '89138', 10, 700.0]]); Angaben::quartalSpeichern($q, ['e.' . AOK => '100'], Regelstand::hzv($q)); }
$zahlen('2026-3', EK, 50, 1000); $zahlen('2026-3', TK, 0, null);       // das Formular eben hat sie geleert
$mit = static fn(string $q, int $kz): array => ['buchung' => ['leistung' => 240000, 'impfung' => 0, 'vk' => 0, 'satz' => 300, 'abschlag' => 0, 'kuerzung' => $kz, 'kuerzung_frueher' => [], 'offen' => 0, 'schluss' => 0, 'gesamt' => 240000], 'zeilen' => [['art' => 'leistung', 'q' => $q, 'id' => 'ziffer:89138', 'n' => 10, 'vers' => 10, 'einzel' => 20000, 'betrag' => 200000], ['art' => 'leistung', 'q' => $q, 'id' => 'p1a', 'n' => 100, 'vers' => 100, 'einzel' => 400, 'betrag' => 40000]]];
$zahlen('2026-3', AOK, 160, 2400); $k = Angaben::kuerzung(AOK, V); check(!$k['netto'] && $p(AOK) === 6.6667, 'nur eingetragen: Anteil an der Gesamtsumme'); $posten = static fn(string $q = V): array => array_column((new Zuschlaege($q))->ergebnis['hzv']['vertraege'][AOK]['posten'], null, 'id')['kuerzung'];
check($posten()['betrag'] === -160 * E, 'Gesamtsumme 2.400 € mal 6,67 %'); nachweis('2026-3', AOK, 240000, 16000, $mit('2026-3', 16000)); $k = Angaben::kuerzung(AOK, V); $x = $posten();
check($k['netto'] && $p(AOK) === 8.0 && $x['betrag'] === -160 * E && glatt($x['weg'][0]) === '8,0 % von 2.000,00 €, ohne Strukturpauschale (P1a)' && $x['name'] === 'Abzug Mengenbegrenzung, geschätzt', 'ohne die voll bezahlte Pauschale: ' . json_encode($x, JSON_UNESCAPED_UNICODE)); check($posten('2026-3')['betrag'] === -160 * E && $posten('2026-3')['weg'] === ['laut Abrechnungsnachweis'], 'mit Nachweis der Betrag');
// Reihenfolge: erst der Abzug, dann Verwaltungskosten auf den Rest: 3 % von 2.400 − 160
Angaben::speichern('hzv', ['verband' => '1']); $e = (new Zuschlaege(V))->ergebnis['hzv']['vertraege'][AOK]; check($e['satz'] === 3.0 && $e['mit_datei'] === (int)round(2240 * E * 0.03), 'Verwaltungskosten auf den Rest: ' . $e['mit_datei']);

// ---- Anzeige: geschätzt, kein Abzug, unbekannt; Vertrag ohne Mengenbegrenzung schweigt
$u = (new Zuschlaege(V))->umsatz(); $t = $glatt(KuerzungAnsicht::zeilen(V, $u)); check(str_contains($t, 'HZV AOK, Abzug Mengenbegrenzung, geschätzt: −160 € (8,0 %, aus 3/2026), schon abgezogen.') && preg_match('/HZV Ersatzkassen, Abzug Mengenbegrenzung, geschätzt: −70 € \(7,0 %, aus 4\/2025 bis 3\/2026\), schon abgezogen\. Kann noch steigen/u', $t) === 1 && str_contains($t, 'HZV TK: bisher kein Abzug') && !str_contains($t, 'BKK'), 'Zeilen: ' . $t);
$zahlen('2026-3', TK, null, null); $t = $glatt(KuerzungAnsicht::zeilen(V, (new Zuschlaege(V))->umsatz())); check(str_contains($t, 'HZV TK: Ob etwas wegen Mengenbegrenzung abgezogen wird, ist unbekannt. Nachweis einlesen'), 'unbekannt: ' . $t); check(!isset((new Zuschlaege(V))->umsatz()['hzv']['werte'][TK . '.kuerzung']), 'nichts geraten');
nachweis('2026-3', TK, 50000, 2500); $t = $glatt(KuerzungAnsicht::zeilen(V, (new Zuschlaege(V))->umsatz())); check(str_contains($t, 'HZV TK: Der Abzug wegen Mengenbegrenzung steht im Nachweis, ist aber noch nicht übernommen.') && Angaben::kuerzung(TK, V) === null, 'nie von selbst übernommen: ' . $t);
foreach ([StartAnsicht::seite($GLOBALS['aw_test_modul'], ['q' => V]), ZuschlagAnsicht::seite($GLOBALS['aw_test_modul'], ['q' => V])] as $i => $h) check(str_contains($glatt($h), 'Abzug Mengenbegrenzung, geschätzt: −160 €'), "Seite $i");
$l = array_values(array_filter(GrenzeAnsicht::alle(Kennzahlen::quartal(V)), static fn(array $y): bool => isset($y['schnitt']))); check(str_contains(glatt(strip_tags(implode(' ', array_column($l, 'ende')))), 'Abzug geschätzt: 8,0 %, aus 3/2026.'), 'Grenzen: ' . json_encode($l, JSON_UNESCAPED_UNICODE));
$t = $glatt($h = KuerzungAnsicht::karte()); foreach (['Geschätzt: 8,0 %', 'zuletzt 6,0 bis 7,0 %', 'Dafür sind 2,0 % eingerechnet', '3. Quartal 2026kann noch steigen', '+ 2,0 % erwartet', 'BKK: Im Vertrag steht keine Mengenbegrenzung', 'Anteil ohne Leistungen, die der Vertrag voll bezahlt.', 'noch nicht übernommen'] as $n) check(str_contains($t, $n), "Karte zeigt „{$n}“: $t"); check(!preg_match('/ style="|<script/', $h) && str_contains(BescheidAnsicht::seite([]), 'id="abzug"'), 'Karte auf der Seite');
Zahl::$geld = false; check(KuerzungAnsicht::karte() === '' && KuerzungAnsicht::zeilen(V, $u) === '', 'ohne das Recht auf Beträge nichts'); Zahl::$geld = true;

// ---- Mit der Pauschale: sie misst nach dem Abzug und zählt ihn nie mit
Speicher::tun("DELETE FROM bescheide WHERE vertrag = ?", [TK]); $x = Erfahrung::uebersicht()[AOK]; check((float)$x['quartale'][0]['prozent'] === 0.0 && $x['quartale'][0]['eigen'] === 2240 * E && $x['vorschlag']['art'] === 'passt', 'Pauschale nach dem Abzug: ' . json_encode($x['quartale'][0]));

// ---- Von Hand: gilt nur ohne Nachweis, geht der Schätzung vor, zurück auf automatisch
$vor = json_encode([Regeln::fuer(new Vergleich(V, new Gruppen())), (new Zuschlaege(V))->jeEingeschriebenem(AOK)]);
foreach (['x', '-3', '50,1', '8,12', '1e1'] as $w) scheitert(static fn() => Kuerzung::setzen(AOK, $w, 'x'), "Hand $w"); scheitert(static fn() => Kuerzung::setzen(BKK, '5', 'x'), 'Vertrag ohne Mengenbegrenzung');
check(Kuerzung::setzen(AOK, '10 %', 'Dr. Erika Beispiel') === 100 && $posten()['betrag'] === -200 * E && $posten('2026-3')['betrag'] === -160 * E, '10 % von 2.000 €, das Quartal mit Nachweis bleibt'); $t = $glatt($h = KuerzungAnsicht::karte()); check(str_contains($t, 'von Hand 10,0 %') && str_contains($t, 'Geschätzt: 8,0 %') && str_contains($h, 'bescheid-abzug-auto'), 'beides sichtbar: ' . $t);
check(json_encode([Regeln::fuer(new Vergleich(V, new Gruppen())), (new Zuschlaege(V))->jeEingeschriebenem(AOK)]) === $vor, 'Prüfregeln und Wert je Eingeschriebenem unberührt');
Kuerzung::setzen(TK, '0', 'x'); check($p(TK) === 0.0 && Angaben::kuerzung(TK, V)['art'] === 'hand', '0 von Hand'); check(Kuerzung::setzen(TK, '', 'x') === null && Angaben::kuerzung(TK, V) === null, 'automatisch: wieder unbekannt'); Kuerzung::setzen(AOK, '', 'x'); check($p(AOK) === 8.0 && Einst::lesen('kuerzung_hand') === null, 'automatisch');
echo "Abzug Mengenbegrenzung: ok\n";
