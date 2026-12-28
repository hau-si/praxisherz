<?php
declare(strict_types=1);
// Fenster „Offene Ziffern“: Inhalt, Rechte, fremder PC, Wiederholung, falscher Patient, nie eine Diagnose. T2med und Basis sind nachgestellt, alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, fenster');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Einst, Empfang, Fenster, Pakete, Patienten, Pruefliste, Speicher, Regelwerk, Patientenhinweise};

const SERVER = '0123456789abcdef'; const PC = 'aaaaaaaaaaaaaaaa'; const PERSON = 'bbbbbbbbbbbbbbbb';
$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32)));
$zugang = static fn(bool $gdt, bool $fhir) => file_put_contents("$dir/verb/auswertung.json", json_encode(['t2med_zugang' => ['gdt' => $gdt, 'aufruf' => $fhir]]));
$k = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); $zugang(true, false);
praxis(); heute('2026-12-20'); aw_verzeichnis("$dir/patienten");
$agent = static fn(array $in): array => Empfang::antwort($k, SERVER, ['marke' => '', 'hinweise' => SERVER], $in + ['lieferung' => 'hinweise']);
$gdt = static function (string $nr, string $geb = '', string $nach = 'Muster', string $vor = 'Hanna'): string {
    $z = static fn(string $f, string $w): string => sprintf('%03d', strlen($w) + 9) . "$f$w\r\n";
    return base64_encode($z('8000', '6302') . $z('9206', '3') . $z('3000', $nr) . $z('3101', $nach) . $z('3102', $vor) . ($geb !== '' ? $z('3103', $geb) : ''));
};
$kopf = static fn(array $f = []): array => ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => PC, 'fenster' => $f + ['person' => PERSON, 'darf' => true, 'aufgaben' => true, 'hinweise' => SERVER, 'angebot' => null]]))];
$ruf = static fn(string $nr, string $geb = '', array $f = [], array $in = []): ?array => Fenster::antwort($k, PC, $kopf($f), $in + ['art' => 'gdt', 'aktion' => 'auswertung-offen', 'gdt' => $gdt($nr, $geb)])['fenster'];
$leer = static fn(?array $f): bool => $f !== null && !$f['patient'] && $f['abschnitte'] === [] && $f['person'] === '' && $f['stand'] === '' && !preg_match('/Muster|Hanna|61204|1951/', (string)json_encode($f));

// ---- Vor der ersten Lieferung
check($leer($f = $ruf('61204')) && $f['titel'] === 'Noch keine Hinweise', 'noch keine Lieferung');
$a = $agent(['action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('a', 64), 'stand' => '2026-12-20T01:10:00Z', 'marke' => '']);
$agent(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung(aw_patienten('2026-12-18'), '2026-12-20T01:10:00Z')[0], $a, 1, 1)]);

// ---- Inhalt
$f = $ruf('0061204', '14021951'); $n = (string)Patienten::zurNummer($k, '61204');
check($f['patient'] && $f['titel'] === 'Muster, Hanna' && $f['unter'] === 'geb. 14.02.1951' && $f['person'] === PERSON, 'Patient aus dem Verzeichnis: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
check($f['stand'] === 'Stand der T2med-Sicherung: heute, 02:10 Uhr. Heutiges ist noch nicht dabei.', $f['stand']);
check($f['oeffnen'] === "/auswertung/patienten?q=2026-4&p=$n#aw-patient" && $f['aufgabe'] === "/auswertung/patienten?q=2026-4&p=$n&aufgabe=1#aw-patient" && !str_contains((string)json_encode($f), '61204'), 'Wege ohne Patientennummer');
check($ruf('61204', '', ['aufgaben' => false])['aufgabe'] === '', 'ohne Modul Aufgaben kein Knopf');
$f = $ruf('61410', '21111944'); check($f['abschnitte'][0]['titel'] === 'Heute ansprechen' && $f['abschnitte'][0]['zeilen'][0]['marke'] === 'Potenzial', 'erst ansprechen: ' . json_encode($f['abschnitte'], JSON_UNESCAPED_UNICODE));
$alle = [];
foreach (array_keys(aw_leute()) as $nr) {
    $f = $ruf((string)$nr); check($f['patient'], "Patient $nr"); $alle[] = $text = (string)json_encode($f, JSON_UNESCAPED_UNICODE);
    foreach ($f['abschnitte'] as $t) { check(count($t['zeilen']) <= 4, 'höchstens vier je Teil'); foreach ($t['zeilen'] as $z) check(str_ends_with($z['text'], '?') && mb_strlen($z['text']) <= 60, 'kurze Frage: ' . $z['text']); }
}
check(!preg_match('/Z51|F01|I10|C79|[Dd]emenz|[Pp]alliativ|[Kk]rebspat|[Kk]rankheit|Diabet|Heim\b/', implode($alle)), 'nie eine Diagnose');
// Die Sätze gehören zu Regeln, die es gibt, und jede gezeigte Art hat ihren Platz
$regeln = Regelwerk::einzeln(Patienten::paket('2026-4')['regeln']); $r = new ReflectionClass(Fenster::class);
check(count(array_filter($regeln, static fn(array $x): bool => isset($x['kurz']))) >= 30 && count(array_unique(array_column(array_filter($regeln, static fn(array $x): bool => isset($x['nur_arzt'])), 'kennung'))) === 4, 'kurze Sätze und Fragen nur für den Arzt stehen im Paket');
check(array_diff(array_column(array_filter($regeln, static fn(array $x): bool => Pruefliste::gruppe($x) !== ''), 'art'), array_keys($r->getConstant('ART'))) === [], 'jede gezeigte Art hat ihren Abschnitt');
foreach (['Kein Fragezeichen.', 'Palliativ betreut?', str_repeat('x', 60) . '?'] as $t) { $p = Patienten::paket('2026-4'); $p['regeln'][0]['kurz'] = $t; check(str_contains(implode(Patientenhinweise::pruefen($p)), '„kurz“'), $t); }

// ---- Wer nichts sehen darf
$nie = static function (array $f, string $titel) use ($ruf, $leer): void { $x = $ruf('61204', '14021951', $f); check($leer($x) && $x['titel'] === $titel, $titel . ': ' . json_encode($x, JSON_UNESCAPED_UNICODE)); };
$nie(['person' => ''], 'Bitte in Praxisherz anmelden'); $nie(['person' => 'x', 'darf' => true], 'Bitte in Praxisherz anmelden'); $nie(['darf' => false], 'Kein Zugriff'); $nie(['darf' => 1], 'Kein Zugriff');
check($leer(Fenster::antwort($k, PC, [], ['art' => 'gdt', 'aktion' => 'auswertung-offen', 'gdt' => $gdt('61204')])['fenster']) && !Patienten::da(), 'ohne Kopfzeile der Basis: ausgeschaltet, Hinweise gelöscht');
$a = $agent(['action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('b', 64), 'stand' => '2026-12-19T20:00:00Z', 'marke' => '']);
$agent(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung(aw_patienten('2026-12-18'), '2026-12-19T20:00:00Z')[0], $a, 1, 1)]);
check(str_contains($ruf('61204')['stand'], 'gestern, 21:00 Uhr'), 'Stand von gestern');

// ---- Falscher oder unbekannter Patient
check($leer($f = $ruf('61204', '15021951')) && $f['titel'] === 'Patient nicht eindeutig', 'Geburtsdatum passt nicht zur Nummer: nichts');
$f = $ruf('77777', '01011990', [], ['gdt' => $gdt('77777', '01011990', 'Neu', 'Nora')]);
check($f['titel'] === 'Neu, Nora' && $f['abschnitte'] === [] && $f['aufgabe'] === '' && $f['oeffnen'] === '' && str_contains($f['hinweis'], 'noch nichts'), 'nicht in der Sicherung');
foreach ([['gdt' => ''], ['gdt' => 'kein base64!'], ['gdt' => base64_encode("0138000630\r\n")], ['gdt' => $gdt('0')], ['gdt' => [1]]] as $i => $in) check($leer($ruf('', '', [], $in)), "kaputte Datei $i");
foreach ([['aktion' => 'telefon-patient'], ['art' => 'x'], ['art' => null]] as $i => $in) scheitert(static fn() => $ruf('61204', '', [], $in), "falsche Anfrage $i");
scheitert(static fn() => Fenster::antwort($k, '', $kopf(), ['art' => 'noch']), 'ohne Rechner');

// ---- Noch dieselbe Person?
$noch = static fn(array $f, string $p = PERSON): bool => Fenster::antwort($k, PC, $kopf($f), ['art' => 'noch', 'person' => $p])['noch'];
check($noch([]) && !$noch([], 'cccccccccccccccc') && !$noch(['person' => '']) && !$noch(['person' => ''], '') && !$noch(['darf' => false]) && !$noch(['hinweise' => '']), 'andere Person, abgemeldet, Recht weg, ausgeschaltet');

// ---- Ohne Klick: nur das Angebot der Basis für diesen PC, still, wenn es nichts gibt
$angebot = static fn(string $kennung, ?array $a, array $f = []): ?array => Fenster::antwort($k, PC, $kopf(['angebot' => $a] + $f), ['art' => 'angebot', 'kennung' => $kennung])['fenster'];
$da = ['kennung' => 'dddddddddddddddd', 'nummer' => '61204'];
check($angebot($da['kennung'], $da)['titel'] === 'Muster, Hanna' && $angebot('eeeeeeeeeeeeeeee', $da) === null && $angebot($da['kennung'], null) === null && $angebot('', ['kennung' => '', 'nummer' => '61204']) === null, 'nur mit der Kennung der Basis');
foreach ([['person' => ''], ['darf' => false], ['hinweise' => '']] as $f) if ($f !== ['hinweise' => '']) check($angebot($da['kennung'], $da, $f) === null, 'ohne Klick keine Meldung');
check($angebot($da['kennung'], ['nummer' => '77777'] + $da) === null, 'ohne Fragen kein Fenster');

// ---- Zugang je Modul: GDT aus, FHIR an
$zugang(false, false); check($leer($f = $ruf('61204')) && str_contains($f['hinweis'], 'ausgeschaltet'), 'GDT ausgeschaltet');
$GLOBALS['aw_test_fhir'] = new class extends PraxisherzFhir {
    public array $gefragt = [];
    public function __construct() { parent::__construct(['base_url' => 'https://t2med.example.org:16567/aps/fhir/api/r4', 'api_key' => 'erfunden']); }
    public function patient(string $kontext, string $token): array { $this->gefragt[] = $kontext; return ['id' => 'x', 'nummer' => '61204', 'name' => 'Hanna Muster', 'vorname' => 'Hanna', 'nachname' => 'Muster', 'geburtsdatum' => '1951-02-14']; }
};
$fhir = ['art' => 'fhir', 'context_id' => 'k-1', 'fhir_base_url' => 'https://t2med.example.org:16567/aps/fhir/api/r4', 'oauth_token' => 'erfunden'];
check($leer($ruf('', '', [], $fhir)), 'FHIR ab Werk aus'); $zugang(false, true);
check($ruf('', '', [], $fhir)['titel'] === 'Muster, Hanna' && $GLOBALS['aw_test_fhir']->gefragt === ['k-1'], 'FHIR nach dem Umschalten');
check($leer($ruf('', '', [], ['fhir_base_url' => 'https://fremd.example.org/r4'] + $fhir)) && $leer($ruf('', '', ['darf' => false], $fhir)) && count($GLOBALS['aw_test_fhir']->gefragt) === 1, 'fremde Adresse und fehlendes Recht: T2med wird nicht gefragt');

// ---- Durchprobieren
$zugang(true, false); $o = PraxisherzModul::fluechtig(Speicher::$data) . '/fenster-' . PC; check(!str_contains((string)file_get_contents($o), '61204'), 'gezählt wird ohne Nummer');
for ($i = 0; $i < Fenster::AUFRUFE; $i++) $f = $ruf('61204');
check($leer($f) && $f['titel'] === 'Zu viele Aufrufe' && Fenster::antwort($k, 'cccccccccccccccc', $kopf(), ['art' => 'gdt', 'aktion' => 'auswertung-offen', 'gdt' => $gdt('61204')])['fenster']['patient'], 'Grenze je PC');
check(array_keys(Fenster::starter()) === ['error'], 'gemeinsamer Schlüssel: nur ein Satz');

// ---- Aus: Die Hinweise sind mit dem nächsten Aufruf weg
check($ruf('61204', '', ['hinweise' => ''])['titel'] === 'Offene Ziffern ist ausgeschaltet' && !Patienten::da(), 'ausgeschaltet');
echo "fenster.php: alles in Ordnung\n";
