<?php
declare(strict_types=1);
// Listen → „DMP ohne Termin“: wer dran ist, jedes 2. Quartal, Termine, Vermerke, Übergabe an die Basis. Alles erfunden. Heute ist Mittwoch, 18.11.2026.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
require_once dirname(__DIR__, 3) . '/core/php/Zustaendigkeiten.php';
use PraxisherzAuswertung\{Ansicht, Auslassen, ChronikerListe, Dmp, DmpListe, Einst, Empfang, Listenzahlen, Patienten, Termine};

const PLATZ = '0123456789abcdef';
$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); mkdir("$dir/ap"); mkdir("$dir/kal"); Termine::$austausch = "$dir/kal";
file_put_contents("$dir/verb/auswertung.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/ap"]]));
$modul = static fn(array $basis): PraxisherzModul => new PraxisherzModul('auswertung', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_RECHTE' => 'patienten', 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => $basis]))], "$dir/verb", "$dir/schluessel");
$k = $modul(['recall']); $GLOBALS['aw_test_modul'] = $k; putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); praxis(); heute('2026-11-18'); aw_verzeichnis("$dir/patienten");
Ansicht::$r = ['admin' => false, 'patienten' => true, 'ansehen' => false, 'einlesen' => false]; Ansicht::$patienten = true; Ansicht::$csrf = 'x';

$p = static function (string $nr, array $dmp, array $kontakt = [], array $mehr = []): array {      // Kontakt: Tag → [Ziffern, Kontaktart]
    $f = []; foreach ($kontakt as $tag => [$z, $art]) $f[] = ['q' => PraxisherzAuswertung\Quartal::vom((string)$tag), 'b' => 'ebm', 'v' => '', 'l' => [array_merge([(string)$tag, 1, explode(' ', $z)], $art === '' ? [] : [$art])], 'd' => [], 'gesichert' => false, 'schein' => 'eigen'];
    return $mehr + ['nr' => $nr, 'faelle' => $f ?: [['q' => '2026-2', 'b' => 'ebm', 'v' => '', 'l' => [['2026-04-10', 1, ['03003'], 'persoenlich']], 'd' => [], 'gesichert' => false, 'schein' => 'eigen']], 'dauer' => [], 'letzte' => new stdClass(), 'hzv' => []] + ($dmp ? ['dmp' => $dmp] : []);
};
$leute = [
    $p('61204', [['khk', '2026-3']]),                                                            // jedes Quartal: dran
    $p('61377', [['asthma', '2026-3'], ['dm2', '2026-2']]),                                      // zwei Programme, eine Zeile; dm2 fehlt schon seit 3/2026
    $p('61410', [['khk', '2026-4']]),                                                            // dokumentiert
    $p('61522', [['copd', '2026-3']], ['2026-11-12' => ['03003', 'persoenlich']]),               // war da
    $p('61688', [['khk', '2025-3']]),                                                            // älter als vier Quartale: nicht mehr im DMP
    $p('61703', [['asthma', '2026-3']], ['2026-11-10' => ['03003', '']], ['naechster_termin' => '2027-01-11']),   // Termin erst nach dem Quartal, Kontakt unklar
    $p('61815', [['dm2', '2026-3']], [], ['naechster_termin' => '2026-12-31']),                  // Termin am letzten Tag
    $p('61926', [['osteo', '2025-4']]),                                                          // vier Quartale her: gerade noch
    $p('61931', []),
];
$frisch = static function (): void { Auslassen::zuruecksetzen(); Termine::zuruecksetzen(); Patienten::zuruecksetzen(); };
$lauf = 0;
$senden = static function (array $leute, string $stand = '2026-11-17T20:00:00Z', bool $termine = true) use ($k, $frisch, &$lauf): void {
    $lauf++; $kann = $termine ? ['termine'] : []; $basis = ['marke' => '', 'hinweise' => PLATZ, 'rechnungen' => ''];
    $a = Empfang::antwort($k, PLATZ, $basis, ['action' => 'bereit', 'lieferung' => 'hinweise', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => hash('sha256', (string)$lauf), 'stand' => $stand, 'marke' => ''] + ($kann ? ['kann' => $kann] : [])); check($a['weiter'] ?? false, 'bereit');
    $t = aw_lieferung($leute, $stand, 1, 'aaaaaaaaaaaaaaaa', $termine ? ['termine' => true, 'terminarten' => []] : [], $kann)[0];
    $b = Empfang::antwort($k, PLATZ, $basis, ['action' => 'teil', 'lieferung' => 'hinweise', 'lauf' => $a['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen($t, $a, 1, 1)]); check($b['ok'] ?? false, 'Lieferung vom ' . $stand . ': ' . json_encode($b)); $frisch();
};
$nr = static fn(string $g = 'offen'): array => array_column(Dmp::rechnen($GLOBALS['aw_test_modul'])[$g], 'nr');
$kennung = static fn(string $n): string => (string)Patienten::zurNummer($k, $n);
$zeile = static fn(string $n): array => array_column(Dmp::rechnen($k)['offen'], null, 'nr')[$n];

// ---- Wer ist dran, in welcher Reihenfolge
Termine::speichern($k, true, []); $senden($leute);
check(Patienten::stand()['patienten'] === 9, 'alle geliefert: ' . json_encode(Patienten::stand()));
check($nr() === ['61926', '61377', '61204', '61522', '61703'], 'Reihenfolge: ' . implode(',', $nr())); $r = Dmp::rechnen($k); check($r['dmp'] === 7 && $r['naechstes'] === [] && $r['weiter'] === [] && $r['weg'] === [], 'sonst nichts');
$z = $zeile('61377'); check($z['dringend'] && $z['seit'] === '2026-3' && count($z['prog']) === 2 && $z['tag'] === '', 'zwei Programme, eine Zeile'); check(!$zeile('61204')['dringend'] && $zeile('61926')['seit'] === '2026-1', 'dringend erst, wenn schon ein Quartal fehlt');
check($zeile('61522')['da'] === '2026-11-12' && $zeile('61703')['da'] === '' && $zeile('61703')['tag'] === '2026-11-10' && $zeile('61703')['termin'] === '2027-01-11', 'war da, Kontakt unklar, späterer Termin');
$h = DmpListe::zeigen($k); foreach (['5 Patienten sind in diesem Quartal noch dran, 2 davon schon seit einem früheren Quartal', 'War am 12.11.2026 da. Bitte die Dokumentation nachsehen.', 'Nächster Termin erst am 11.01.2027.', 'Schon für das 3. Quartal 2026 fehlt eine Dokumentation.', 'Gut eingestellt? Jedes 2. Quartal genügt dann.', 'KHK: jedes 2. Quartal'] as $t) check(str_contains($h, $t), $t);
check(!str_contains($h, 'überfällig') && !str_contains($h, 'Termine sind nicht bekannt') && substr_count($h, 'Gut eingestellt?') === 2 && !str_contains($h, 'Erst nächstes Quartal'), 'nichts behauptet, Frage nur bei Asthma');
check(!str_contains($h, 'name="ziel"') && !str_contains($h, 'name="p[]"') && str_contains($h, 'Einladen und auf die Anrufliste setzen kann'), 'ohne Anlass der Basis keine Knöpfe');
[$csv, $name] = DmpListe::csv($k); check($name === 'ohne-termin-2026-4.csv' && str_contains($csv, '"Beispiel";"Karl"') && str_contains($csv, 'Asthma: 3. Quartal 2026, Diabetes Typ 2: 2. Quartal 2026') && substr_count($csv, "\r\n") === 7, 'CSV: ' . $csv);
// Ziffer statt Programm: zählt für alle Programme, wenn sonst keines so weit reicht
check(Dmp::kurz($p('1', [['khk', '2026-2'], ['dm2', '2026-1']], ['2026-10-05' => ['DOK1', '']]), ['ebm' => ['DOK1' => true]])['prog'] === ['dm2' => '2026-4', 'khk' => '2026-4'] && Dmp::kurz($p('1', [['khk', '2026-4'], ['dm2', '2026-1']], ['2026-10-05' => ['DOK1', '']]), ['ebm' => ['DOK1' => true]])['prog'] === ['dm2' => '2026-1', 'khk' => '2026-4']
    && Dmp::kurz($p('1', [], ['2026-08-05' => ['DOK1', '']]), ['ebm' => ['DOK1' => true]])['prog'] === [Dmp::OHNE => '2026-3'] && Dmp::kurz($p('1', []), []) === null, 'Dokumentation aus der Ziffer');

// ---- Jedes 2. Quartal: nur auf Klick, je Programm; das früher fällige zählt
check(str_contains(Dmp::merken($k, $kennung('61204'), 'zwei', 'khk', 'Carla'), 'jedes 2. Quartal') && $nr('naechstes') === ['61204'] && !in_array('61204', $nr(), true), 'erst nächstes Quartal dran');
$h = DmpListe::zeigen($k); check(str_contains($h, 'Erst nächstes Quartal dran (1)') && str_contains($h, 'Dran im 1. Quartal 2027.') && str_contains($h, 'KHK: wieder jedes Quartal') && str_contains($h, '4 Patienten sind'), 'eigener Abschnitt, zählt nicht');
Dmp::merken($k, $kennung('61377'), 'zwei', 'asthma', 'Carla'); check($zeile('61377')['dringend'], 'das andere Programm bleibt fällig'); Dmp::merken($k, $kennung('61377'), 'zwei', 'dm2', 'Carla'); $z = $zeile('61377'); check(!$z['dringend'] && $z['prog']['dm2'] === ['2026-2', true, '2026-4'] && $z['prog']['asthma'] === ['2026-3', true, '2027-1'], 'beide auf jedes 2. Quartal: das früher fällige zählt');
Dmp::merken($k, $kennung('61926'), 'zwei', 'osteo', 'Carla'); check($zeile('61926')['dringend'] && $zeile('61926')['seit'] === '2026-2', 'das fällige Quartal ist schon vorbei'); Dmp::merken($k, $kennung('61926'), 'eins', 'osteo', 'Carla'); check($zeile('61926')['seit'] === '2026-1', 'zurück');
scheitert(static fn() => Dmp::merken($k, $kennung('61204'), 'zwei', 'copd', 'Carla'), 'fremdes Programm'); scheitert(static fn() => Dmp::merken($k, str_repeat('0', 20), 'fertig', '', 'Carla'), 'unbekannt'); scheitert(static fn() => Dmp::merken($k, $kennung('61204'), 'quatsch', '', 'Carla'), 'Unsinn');
$senden($leute); check($nr('naechstes') === ['61204'], 'gilt nach der nächsten Sicherung weiter');
heute('2027-01-04'); check(in_array('61204', $nr(), true) && !$zeile('61204')['dringend'], 'im zweiten Quartal danach dran'); heute('2027-04-05'); check(!$zeile('61204')['dringend'], 'mit einer Sicherung aus dem alten Quartal ist nichts behauptet'); $senden(array_map(static fn(array $l): array => array_diff_key($l, ['naechster_termin' => 1]), $leute), '2027-04-01T20:00:00Z'); check($zeile('61204')['dringend'] && $zeile('61204')['seit'] === '2027-1', 'danach dringend'); heute('2026-11-18'); $senden($leute);
Dmp::merken($k, $kennung('61204'), 'eins', 'khk', 'Carla'); check($nr('naechstes') === [], 'wieder jedes Quartal');

// ---- Von Hand erledigt, nicht mehr im Programm, rückgängig
Dmp::merken($k, $kennung('61204'), 'fertig', '', 'Carla'); Dmp::merken($k, $kennung('61522'), 'raus', 'copd', 'Carla'); check($nr('weg') === ['61204', '61522'] && str_contains(DmpListe::zeigen($k), 'Ausgeblendet (2)'), 'ausgeblendet: ' . implode(',', $nr('weg')));
heute('2027-01-04'); check(in_array('61204', $nr(), true) && $nr('weg') === ['61522'], 'erledigt gilt nur für das Quartal'); heute('2026-11-18');
$neu = $leute; $neu[3] = $p('61522', [['copd', '2026-4']]); $senden($neu); heute('2027-01-04'); check(in_array('61522', $nr(), true) && $nr('weg') === [], 'neue Dokumentation: wieder im Programm'); heute('2026-11-18'); $senden($leute);
Dmp::merken($k, $kennung('61204'), 'wieder', '', 'Carla'); Dmp::merken($k, $kennung('61522'), 'wieder', '', 'Carla'); check($nr('weg') === [] && count($nr()) === 5, 'rückgängig');
// Mehrere Programme: Es endet nur das eine
foreach (['asthma', 'dm2'] as $x) Dmp::merken($k, $kennung('61377'), 'eins', $x, 'Carla');
Dmp::merken($k, $kennung('61377'), 'raus', 'dm2', 'Carla'); Patienten::pflege($k); $frisch(); $z = $zeile('61377'); check(!$z['dringend'] && array_keys($z['prog']) === ['asthma'] && array_keys($z['aus']) === ['dm2'] && $nr('weg') === [], 'Asthma läuft weiter, auch nach der Pflege');
$h = DmpListe::zeigen($k); check(str_contains($h, 'Diabetes Typ 2 beendet (Carla, 18.11.2026)') && str_contains($h, 'Diabetes Typ 2: wieder im Programm') && str_contains($h, 'Asthma: nicht mehr im Programm'), 'Zeile nennt das beendete Programm');
$neu = $leute; $neu[1] = $p('61377', [['asthma', '2026-4'], ['dm2', '2026-2']]); $senden($neu); check($nr('weg') === ['61377'] && !in_array('61377', $nr(), true), 'neue Dokumentation bei Asthma holt Diabetes nicht zurück'); heute('2027-01-04'); check(array_keys($zeile('61377')['prog']) === ['asthma'], 'und Asthma ist im nächsten Quartal dran'); heute('2026-11-18');
Dmp::merken($k, $kennung('61377'), 'wieder', '', 'Carla'); check($zeile('61377')['dringend'], 'zurückgeholt'); Dmp::merken($k, $kennung('61377'), 'raus', 'dm2', 'Carla'); check(!in_array('61377', $nr(), true), 'nur Diabetes war offen'); $senden($leute); Dmp::merken($k, $kennung('61377'), 'drin', 'dm2', 'Carla');
check($zeile('61377')['aus'] === [], 'einzeln zurück');
$zif = ['prog' => ['asthma' => '2026-4', 'dm2' => '2026-4'], 'ziffer' => '2026-4']; $b = new ReflectionMethod(Dmp::class, 'beendet'); check($b->invoke(null, 'dm2', '2026-4', $zif, ['dm2' => ['q' => '2026-2']]) && !$b->invoke(null, 'dm2', '2026-4', $zif, ['dm2' => ['q' => '2026-2'], 'asthma' => ['q' => '2026-3']]), 'eine Ziffer gehört zum laufenden Programm');

// ---- Dauerhaft: übersteht 30 Tage ohne Lieferung, einen anderen Rechner und das Zurückspielen (auswertung.db ist in der Sicherung, patient.db nicht)
Dmp::merken($k, $kennung('61204'), 'zwei', 'khk', 'Carla'); Dmp::merken($k, $kennung('61522'), 'raus', 'copd', 'Carla'); Patienten::loeschen(); check(!Patienten::da() && is_file(Patienten::marke()), 'patient.db weg, die Pflege läuft weiter'); $frisch(); $senden($leute); check($nr('naechstes') === ['61204'] && $nr('weg') === ['61522'], 'Abstand und Programmende sind noch da');
$roh = (string)json_encode(Einst::lesen('dmp.merk')); check(str_contains($roh, 'v1:') && preg_match('/khk|copd|61204|61522/', $roh) === 0, 'verschlüsselt'); $ein = new PDO("sqlite:$dir/patienten/patienten.sqlite"); $alt = $ein->query("SELECT geburt FROM patienten WHERE nummer = '61204'")->fetchColumn(); $ein->exec("UPDATE patienten SET geburt = '1901-01-01' WHERE nummer = '61204'"); $frisch(); check($nr('naechstes') === [], 'andere Person hinter der Nummer'); $ein->prepare("UPDATE patienten SET geburt = ? WHERE nummer = '61204'")->execute([$alt]); $frisch();
heute('2028-01-05'); Patienten::pflege($k); check(Einst::lesen('dmp.merk') !== null, 'erster Lauf löscht nur die Hinweise'); Patienten::pflege($k); check(!Patienten::da() && Einst::lesen('dmp.merk') === null && !is_file(Patienten::marke()), 'vier Quartale nicht mehr im DMP: weg'); heute('2026-11-18'); $frisch(); $senden($leute); check($nr('naechstes') === [] && $nr('weg') === [], 'Vermerke gelöscht');
// ---- Die Seite war älter als die Sicherung
$neu = $leute; $neu[0] = $p('61204', [['khk', '2026-4']]); $senden($neu); foreach (['fertig', 'raus'] as $was) scheitert(static fn() => Dmp::merken($k, $kennung('61204'), $was, 'khk', 'Carla'), 'inzwischen dokumentiert'); $senden($leute);
// ---- Der bekannte Termin ist vorbei: Spätere sind nicht bekannt
$neu = $leute; $neu[0]['naechster_termin'] = '2026-11-18'; $senden($neu); check(!in_array('61204', $nr(), true), 'heute ein Termin'); heute('2026-11-19'); $frisch(); check($zeile('61204')['war'] === '2026-11-18' && str_contains(DmpListe::zeigen($k), 'Hatte am 18.11.2026 einen Termin. Ob es weitere gibt, zeigt erst die nächste Sicherung.'), 'Termin gestern'); heute('2026-11-18'); $senden($leute);
// ---- Quartalsanfang mit alter Sicherung
heute('2026-12-29'); $senden($leute, '2026-12-28T20:00:00Z'); heute('2027-01-02'); $h = DmpListe::zeigen($k); check(!$zeile('61204')['dringend'] && $zeile('61377')['dringend'] && str_contains($h, 'Die Sicherung ist noch vom 28.12.2026.') && str_contains($h, 'Ob seit dem 28.12.2026 dokumentiert wurde, ist nicht bekannt.') && !str_contains($h, 'noch kein Kontakt'), 'nichts behauptet, was die Sicherung nicht weiß');
check($zeile('61377')['seit'] === '2026-3' && str_contains(DmpListe::csv($k)[0], 'Die Sicherung ist noch vom 28.12.2026.'), 'früheres Quartal bleibt dringend, CSV nennt den Stand'); heute('2026-11-18'); $senden($leute);
$db = (string)file_get_contents("$dir/daten/patient/patient.db"); check(preg_match('/asthma|khk|dm2|copd|osteo|61377/', $db) === 0, 'nichts Medizinisches und keine Nummer im Klartext in der Datenbank');

// ---- Verstorben, nicht mehr bei uns
$pdo = new PDO("sqlite:$dir/patienten/patienten.sqlite"); $pdo->exec("UPDATE patienten SET weg = 'hand' WHERE nummer = '61204'"); $frisch();
$h = DmpListe::zeigen($k); check(!str_contains($h, 'Muster, Hanna') && str_contains($h, 'nicht mehr bei Ihnen ist') && Dmp::zaehler($k) === 0, 'ausgelassen, mit Satz'); $pdo->exec("UPDATE patienten SET weg = '' WHERE nummer = '61204'"); $frisch();
$pdo->exec("UPDATE patienten SET gestorben = '2026-10-01' WHERE nummer = '61926'"); $frisch(); check(!in_array('61926', $nr(), true) && Dmp::rechnen($k)['dmp'] === 6, 'verstorben: nirgends'); $pdo->exec("UPDATE patienten SET gestorben = '' WHERE nummer = '61926'"); $frisch();

// ---- Weitergeben: nur Nummern und Anlass, nie Programm
$anl = static fn(array $l) => file_put_contents("$dir/ap/erinnerung-anlaesse.json", json_encode(['format' => 1, 'anlaesse' => $l]));
$anl([['id' => 7, 'name' => 'Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal']]); check(str_contains(DmpListe::zeigen($k), 'zuerst Praxisherz aktualisieren') && !str_contains(DmpListe::zeigen($k), 'name="p[]"'), 'ältere Basis'); scheitert(static fn() => Dmp::weiter($k, [$kennung('61204')], 'beide', 'Carla'), 'ältere Basis');
$anl([['id' => 7, 'name' => 'Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal'], ['id' => -1, 'name' => 'DMP-Kontrolle', 'vorlauf' => 0, 'wann' => 'einmal', 'fuer' => 'dmp']]); $h = DmpListe::zeigen($k);
check(substr_count($h, 'name="p[]"') === 4 && str_contains($h, 'Einladen oder anrufen</button>') && str_contains($h, 'Trotzdem einladen') && !str_contains($h, 'value="' . $kennung('61522') . '" aria-label'), 'Haken bei allen außer dem, der da war'); $GLOBALS['aw_test_modul'] = $modul([]); check(!str_contains(DmpListe::zeigen($modul([])), 'name="ziel"'), 'ohne Recht für den Recall'); $GLOBALS['aw_test_modul'] = $k;
preg_match_all('/(?:href|action)="([^"]*)"/', $h, $x); check(preg_match('/dmp|khk|asthma|copd|dm2|Muster|6\d{4}\b/i', (string)preg_replace('/[0-9a-f]{20}/', '', implode(' ', $x[1]))) === 0, 'nichts Medizinisches in Adressen');
$t = Dmp::weiter($k, [$kennung('61204'), $kennung('61703'), $kennung('61204'), $kennung('61815'), 'x'], 'beide', 'Carla Beispiel'); $f = glob("$dir/ap/recall-auswahl-*.json");
check(count($f) === 1 && str_contains($t, '2 Patienten gehen in den Recall oder auf die Anrufliste') && str_contains($t, '2 waren nicht mehr offen.') && preg_match('/dmp/i', $t) === 0, $t); $roh = (string)file_get_contents($f[0]); $d = json_decode($roh, true);
check($d['nummern'] === ['61204', '61703'] && $d['ziel'] === 'beide' && $d['anlass'] === -1 && array_keys($d) === ['format', 'kennung', 'ziel', 'anlass', 'wer', 'zeit', 'nummern'] && preg_match('/dmp|khk|asthma|kontroll/i', $roh) === 0, 'Datei: ' . $roh);
check($nr('weiter') === ['61204', '61703'] && $nr() === ['61926', '61377', '61522'], 'weitergegeben, nicht mehr offen'); $h = DmpListe::zeigen($k); check(str_contains($h, 'Schon weitergegeben (2)') && str_contains($h, '2 werden gerade übernommen') && str_contains($h, 'Am 18.11.2026 an den Recall gegeben (Carla Beispiel)') && !str_contains($h, 'eingeladen'), 'Stand');
unlink($f[0]); Dmp::weiter($k, [$kennung('61377')], 'anruf', 'Carla'); $g = json_decode((string)file_get_contents(glob("$dir/ap/recall-auswahl-*.json")[0]), true);
file_put_contents("$dir/ap/recall-ergebnis.json", json_encode(['format' => 1, 'ergebnisse' => [['kennung' => $d['kennung'], 'zeit' => 1, 'ziel' => 'beide', 'zahlen' => ['neu' => 2, 'anruf' => 1]], ['kennung' => $g['kennung'], 'zeit' => 1, 'ziel' => 'anruf', 'zahlen' => ['schon' => 1], 'nicht' => []], ['kennung' => 'fremd', 'zeit' => 1, 'ziel' => 'recall', 'zahlen' => ['neu' => 50]]]]));
check(str_contains(DmpListe::zeigen($k), '</strong> 1 zum Einladen vorgemerkt, 1 auf der Anrufliste, 1 schon vorgemerkt.'), 'Rückmeldung mit Zahlen'); Dmp::merken($k, $kennung('61204'), 'wieder', '', 'Carla'); check(in_array('61204', $nr(), true), 'zurückgeholt');
$mit = $leute; $mit[5]['naechster_termin'] = '2026-12-01'; $senden($mit); check($nr('weiter') === ['61377'], 'mit einem Termin von selbst weg');
// Wen die Basis nicht übernommen hat, steht wieder in der Liste, auch wenn ihr Ergebnis nicht mehr da ist
$senden($leute); array_map(unlink(...), glob("$dir/ap/recall-auswahl-*.json")); Dmp::weiter($k, [$kennung('61204'), $kennung('61926')], 'beide', 'Carla'); $g = json_decode((string)file_get_contents(glob("$dir/ap/recall-auswahl-*.json")[0]), true); $platz = array_search('61926', $g['nummern'], true);
check(!in_array('61926', $nr(), true), 'bis zur Rückmeldung weitergegeben'); file_put_contents("$dir/ap/recall-ergebnis.json", json_encode(['format' => 1, 'ergebnisse' => [['kennung' => $g['kennung'], 'zeit' => 1, 'ziel' => 'beide', 'zahlen' => ['neu' => 1, 'nein' => 1], 'nicht' => [$platz]]]])); $h = DmpListe::zeigen($k);
check(in_array('61926', $nr(), true) && in_array('61204', $nr('weiter'), true) && str_contains($h, '1 möchten keine Erinnerungen') && str_contains($h, 'Einer kam nicht dazu und steht weiter in der Liste.') && str_contains($h, 'Kam weder in den Recall noch auf die Anrufliste.'), 'nicht übernommen: ' . implode(',', $nr())); file_put_contents("$dir/ap/recall-ergebnis.json", json_encode(['format' => 1, 'ergebnisse' => []])); check($zeile('61926')['nicht'], 'bleibt gemerkt');
Dmp::merken($k, $kennung('61204'), 'wieder', '', 'Carla'); Dmp::merken($k, $kennung('61926'), 'wieder', '', 'Carla'); scheitert(static fn() => Dmp::weiter($k, [$kennung('61410')], 'beide', 'Carla'), 'schon dokumentiert'); $senden($mit);
scheitert(static fn() => Dmp::weiter($k, [$kennung('61204')], 'recall', 'Carla'), 'nur Einladen gibt es nicht: Ohne Ja bekäme niemand Bescheid'); scheitert(static fn() => Dmp::weiter($k, [], 'beide', 'Carla'), 'niemand angehakt'); scheitert(static fn() => Dmp::weiter($k, [$kennung('61204')], 'quatsch', 'Carla'), 'Unsinn als Ziel');

// ---- Zähler und Hinweis: ab sechs Wochen vor dem Quartalsende, abschaltbar
heute('2026-11-18'); check(Dmp::zaehler($k) === 0, 'vorher still'); heute('2026-11-19'); check(Dmp::zaehler($k) === 3, 'ab 19.11.: ' . Dmp::zaehler($k));
$hin = static fn(array $r = ['patienten' => true]): array => array_values(array_filter(PraxisherzAuswertung\Hinweise::liste($r + ['ansehen' => false, 'einlesen' => false, 'admin' => false, 'patienten' => false], '/auswertung', ['an' => false, 'hinweise' => PLATZ]), static fn(array $h): bool => str_contains($h['link'], 'ohne-termin')));
check(count($hin()) === 1 && $hin()[0]['zahl'] === 3 && $hin()[0]['text'] === '3 Patienten sind in diesem Quartal noch dran.' && $hin([]) === [], 'Hinweis nur als Zahl und nur mit dem Recht'); Einst::setzen('dmp.zaehler', false); check(Dmp::zaehler($k) === 0 && $hin() === [], 'ausgeschaltet'); Einst::setzen('dmp.zaehler', true);

// ---- Zahlen je Liste für die Zuständigen (Basis): das ganze Quartal, gezählt wie auf der Liste, nie wer
heute('2026-11-18'); $lz = "$dir/ap/" . Listenzahlen::DATEI; @unlink($lz); Listenzahlen::melden($k); $roh = (string)file_get_contents($lz); $d = json_decode($roh, true);
check($d['format'] === 1 && $d['zeit'] === PraxisherzAuswertung\Quartal::jetzt() && $d['zahlen']['dmp-ohne-termin'] === 3 && in_array('nachmelden', $d['listen'], true), 'Zahlen auch vor den letzten sechs Wochen: ' . $roh);
check(preg_match('/61[0-9]{3}|Muster|asthma|khk/i', $roh) === 0 && array_filter($d['zahlen'], static fn(mixed $n): bool => !is_int($n)) === [] && array_diff(array_keys($d['zahlen']), [...array_keys(Praxisherz\Core\Zustaendigkeiten::LISTEN), 'vorsorge-haut']) === [], 'nur feste Kennungen und Zahlen');
check(array_diff($d['listen'], array_keys(Praxisherz\Core\Zustaendigkeiten::LISTEN)) === [] && (fileperms($lz) & 0777) === 0660 && glob("$dir/ap/.zust*") === [], 'die Basis kennt jede Liste');
check($d['zahlen']['chroniker-kontakt'] === count(array_filter(ChronikerListe::gruppen($k, '2026-4')['kontakt'], static fn(array $x): bool => !$x['raus'])), 'Chroniker wie auf der Liste');
file_put_contents($lz, str_replace('"dmp-ohne-termin":3', '"dmp-ohne-termin":4', $roh)); Listenzahlen::melden($k); check(json_decode((string)file_get_contents($lz), true)['zahlen']['dmp-ohne-termin'] === 4, 'ohne Änderung höchstens einmal je Stunde');
Listenzahlen::melden($k, true); check(file_get_contents($lz) === $roh, 'nach einer Aktion sofort'); heute('2026-11-19'); Listenzahlen::melden($k); check(json_decode((string)file_get_contents($lz), true)['zeit'] > $d['zeit'], 'neuer Tag');
$zeigt = array_filter(PraxisherzAuswertung\Hinweise::liste(['patienten' => true, 'ansehen' => false, 'einlesen' => false, 'admin' => false], '/auswertung', ['an' => false, 'hinweise' => PLATZ], ['dmp-ohne-termin']), static fn(array $h): bool => str_contains($h['link'], 'ohne-termin'));
check(count($hin()) === 1 && $zeigt === [], 'wer die Zahl über seine Zuständigkeit sieht, bekommt keinen zweiten Hinweis');
check(str_contains((string)file_get_contents(dirname(__DIR__) . '/lib/haken.php'), 'Listenzahlen::melden(aw_modul(), true);'), 'auch aus dem Pflege-Dienst');

// ---- Termine nicht bekannt: zu alt, ausgeschaltet
heute('2026-11-24'); check(Dmp::ohneTermine() === '', 'sieben Tage alt geht noch'); heute('2026-11-25'); check(Dmp::ohneTermine() === 'alt' && str_contains(DmpListe::zeigen($k), 'Termine sind nicht bekannt.') && str_contains(DmpListe::csv($k)[0], 'Termine sind nicht bekannt'), 'Sicherung zu alt'); heute('2026-11-18');
Termine::speichern($k, false, []); $frisch(); $h = DmpListe::zeigen($k); check(Dmp::ohneTermine() === 'aus' && str_contains($h, 'Praxisherz liest sie nicht mit') && in_array('61815', $nr(), true) && !str_contains($h, 'Termine einschalten'), 'aus: gelieferte Tage sind weg, der Rest steht da'); Ansicht::$r['admin'] = true; check(str_contains(DmpListe::zeigen($k), 'Termine einschalten'), 'Admin: Weg dorthin');
Termine::speichern($k, true, []); check(Dmp::ohneTermine() === 'neu', 'eingeschaltet, noch keine Lieferung');
$senden([$p('61204', []), $p('61688', [['khk', '2025-3']]), ...array_map(static fn(array $l): array => array_diff_key($l, ['dmp' => 1]), array_slice($leute, 1, 3)), ...array_map(static fn(array $l): array => array_diff_key($l, ['dmp' => 1]), array_slice($leute, 5))]); check(str_contains(DmpListe::zeigen($k), 'bisher niemand mit einer DMP-Dokumentation') && Dmp::zaehler($k) === 0, 'kein DMP in der Sicherung');
echo "dmp-termin ok\n";
