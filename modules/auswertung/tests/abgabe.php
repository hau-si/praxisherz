<?php
declare(strict_types=1);
// Quartalswechsel: Bis zur Abgabefrist öffnet „Prüfen“ mit dem alten Quartal, „Abrechnung abgeschickt“ blendet es aus. Dazu die Liste „zwei Kontakte“. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, abgabe');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Abgabe, ChronikerListe, Einst, Empfang, Merken, Patienten, PatientenAnsicht, Quartal, Ziffernsuche};

const PLATZ = '0123456789abcdef';
$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); aw_verzeichnis("$dir/patienten");
praxis(); heute('2026-12-20'); $lauf = 0;
$senden = static function (array $leute, string $stand) use ($k, &$lauf): void {
    $an = static fn(array $in): array => Empfang::antwort($k, PLATZ, ['marke' => '', 'hinweise' => PLATZ, 'hinweise_marke' => ''], $in + ['lieferung' => 'hinweise']);
    $a = $an(['action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat((string)++$lauf, 64), 'stand' => $stand, 'marke' => '']);
    check($an(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung($leute, $stand)[0], $a, 1, 1)])['ok'], 'Lieferung');
};
$aok = 'AOK_BY_HZV'; $f = static fn(string $q, array $tage, string $v = 'AOK_BY_HZV'): array => ['q' => $q, 'b' => 'hzv', 'v' => $v, 'l' => array_map(static fn(array $x): array => [$x[0], 1, $x[1], 'persoenlich'], $tage), 'd' => [['I10.90', 'G']], 'gesichert' => true];
$p = static fn(string $nr, array $faelle, string $v = 'AOK_BY_HZV'): array => ['nr' => $nr, 'faelle' => [...$faelle, $f('2026-3', [['2026-08-10', ['0000', '0003']], ['2026-09-02', ['0000']]], $v), $f('2026-2', [['2026-05-11', ['0000', '0003']], ['2026-06-02', ['0000']]], $v)], 'dauer' => [['I10.90', 'G']], 'letzte' => new stdClass(), 'hzv' => [[$v, 'aktiv', '2024-4']]];
$leute = [$p('71001', [$f('2026-4', [['2026-11-03', ['0000']]])]), $p('71002', []), $p('71003', [$f('2026-4', [['2026-10-06', ['0000']], ['2026-12-01', ['0000']]])]), $p('71004', [$f('2026-4', [['2026-10-06', ['0000', '0003']], ['2026-12-02', ['0000']]])]),
    $p('71005', [$f('2026-4', [['2026-11-03', ['0000']]], 'EK_BY_HZV')], 'EK_BY_HZV')];
$senden($leute, '2026-12-19T20:00:00Z');

// ---- Liste „zwei Kontakte“: nur AOK, jeder in genau einer Gruppe, wer die 0003 hat, ist fertig
[$l, $fertig] = ChronikerListe::mehr($k, '2026-4'); $nr = array_map(static fn(array $x): array => array_column($x, 'nr'), $l);
check($nr === ['offen' => ['71001'], 'keiner' => ['71002'], 'eintragen' => ['71003']] && $fertig === 1, 'Gruppen: ' . json_encode([$nr, $fertig]));
check((Ziffernsuche::alleListen()['kontakte'][0] ?? '') === 'AOK: zwei Kontakte', 'Reiter: ' . json_encode(array_column(Ziffernsuche::alleListen(), 0)));
$s = glatt(Ziffernsuche::listen($k, ['l' => 'kontakte'])); check(str_contains($s, 'Kontakt fehlt noch (1)') && str_contains($s, 'Noch gar nicht da (1)') && str_contains($s, 'Ziffer fehlt (1)') && str_contains($s, '1 fertig') && str_contains($s, number_format((float)paket('hzv/BY/AOK_BY_HZV/hausarzt/2026-4')['ziffern']['0003']['betrag'], 2, ',', '.') . ' €') && str_contains($s, '71001') && !str_contains($s, '71005') && str_contains($s, 'l=kontakte'), 'Seite');
check(str_contains(ChronikerListe::csv($k, ['l' => 'kontakte', 'g' => 'eintragen'])[0], '71003') && ChronikerListe::csv($k, ['l' => 'kontakte', 'g' => 'eintragen'])[1] === 'chroniker-kontakte-eintragen-2026-4.csv', 'Tabelle');
check(str_contains(Ziffernsuche::listen($k, ['l' => 'chroniker']), 'Noch ein Kontakt nötig'), 'die allgemeine Liste bleibt');
praxis('MV', 'Mecklenburg-Vorpommern'); Merken::verwerfen(); check(!isset(Ziffernsuche::alleListen()['kontakte']), 'ohne solchen Vertrag keine Liste'); praxis(); Merken::verwerfen();

// ---- Frist: der 10., am Wochenende der Montag danach (KVB: 12.01.2026, 10.04.2026, 10.07.2026, 12.10.2026, 11.01.2027)
foreach (['2026-1' => '2026-04-10', '2026-2' => '2026-07-10', '2026-3' => '2026-10-12', '2026-4' => '2027-01-11'] as $q => $soll) check(Abgabe::bis($q) === $soll, "Frist $q: " . Abgabe::bis($q));
$auf = static function (string $in = '') use ($k): string { Merken::verwerfen(); parse_str($in, $x); preg_match('/class="vg-chip on" href="[^"]*q=(\d{4}-\d)"/', PatientenAnsicht::seite($k, $x), $m); return $m[1] ?? ''; };
check($auf() === '2026-4' && !str_contains(PatientenAnsicht::seite($k, []), 'Abrechnung abgeschickt'), 'im Dezember kein Knopf');
heute('2027-01-04'); $senden([...array_slice($leute, 1), $p('71001', [$f('2027-1', [['2027-01-04', ['0000']]]), $f('2026-4', [['2026-11-03', ['0000']]])])], '2027-01-04T04:00:00Z');
$s = PatientenAnsicht::seite($k, []); check($auf() === '2026-4' && str_contains($s, 'Abgabe bei der KV bis Montag, 11.01.2027.') && str_contains($s, 'Abrechnung abgeschickt') && preg_match('/b=quartal[^"]*" aria-current="page"/', $s) === 1, 'Anfang Januar steht das alte Quartal vorn, mit allen Fragen');
$s = PatientenAnsicht::seite($k, ['q' => '2027-1']); check($auf('q=2027-1') === '2027-1' && str_contains($s, '4. Quartal 2026') && !str_contains($s, 'Abrechnung abgeschickt'), 'das neue ist wählbar');
check(PatientenAnsicht::offene($k, (string)Patienten::zurNummer($k, '71001'))[0] === '2027-1', 'am Patienten zählt das laufende Quartal');
heute('2027-01-11'); check($auf() === '2026-4', 'am letzten Tag noch'); heute('2027-01-12'); check($auf() === '2027-1' && $auf('q=2026-4') === '2026-4', 'nach der Frist das neue, das alte bleibt wählbar');
Einst::setzen('abgabe.tag', 7); check(Abgabe::bis('2026-4') === '2027-01-07', 'eigener Tag'); Einst::setzen('abgabe.tag', 99); check(Abgabe::bis('2026-4') === '2027-01-11', 'Unsinn gilt nicht'); Einst::weg('abgabe.tag');

// ---- „Abrechnung abgeschickt“ und zurück
heute('2027-01-05'); scheitert(static fn() => Abgabe::setzen('2027-1', true, 'Erika'), 'das laufende geht nicht'); scheitert(static fn() => Abgabe::setzen('2026-3', true, 'Erika'), 'ältere auch nicht');
Abgabe::setzen('2026-4', true, 'Erika Beispiel'); Merken::verwerfen(); $s = PatientenAnsicht::seite($k, []);
check($auf() === '2027-1' && $auf('q=2026-4') === '2027-1' && Patienten::wahl() === ['2027-1'] && count(Patienten::quartale()) === 2 && str_contains($s, 'am 05.01.2027 als abgeschickt vermerkt von Erika Beispiel') && str_contains($s, 'Zurückholen'), 'abgeschickt: das alte ist weg');
Abgabe::setzen('2026-4', false, 'Erika'); check($auf() === '2026-4', 'zurückgeholt');
Abgabe::setzen('2026-4', true, 'Erika'); heute('2027-01-25'); check(!str_contains(PatientenAnsicht::seite($k, []), 'Zurückholen') && $auf() === '2027-1', 'nach drei Wochen ist nichts mehr zu sehen'); heute('2027-04-02'); check(Abgabe::offen('2027-1'), 'im nächsten Quartal beginnt es von vorn');
echo "Auswertung, Abgabe und zwei Kontakte: ok\n";
