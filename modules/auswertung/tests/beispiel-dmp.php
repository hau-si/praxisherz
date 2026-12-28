<?php
declare(strict_types=1);
// Gemeinsames der Tests zur Seite „DMP“: eine erfundene Praxis, Patienten mit Dokumentationen und Diagnosen, Lieferung wie vom Agent. Nichts davon ist echt.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Auslassen, Bogenangaben, DmpDaten, Empfang, Merken, Patienten, Quartal, Termine};

const AW_KANN = ['abstand', 'arzt', 'fehler', 'pruefung', 'quittung', 'versand'];
const AW_FREI = ['2027-01-01', '2027-01-06', '2027-03-26', '2027-03-29', '2027-05-01', '2027-05-06', '2027-05-17', '2027-05-27', '2027-08-15'];
/** Sprechzeiten Montag bis Freitag und Feiertage, wie im Paket „zeiten“ der Basis */
function aw_zeiten(array $ereignisse = []): array { return ['format' => 1, 'woche' => ['sprech' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], ['08:00-12:00'])], 'ereignisse' => $ereignisse, 'feiertage' => ['land' => 'BY', 'land_name' => 'Bayern', 'von' => '2026-01-01', 'bis' => '2028-12-31', 'tage' => array_map(static fn(string $t): array => ['datum' => $t, 'name' => 'Feiertag'], AW_FREI)]]; }
/** @return array{0:PraxisherzModul, 1:string, 2:Closure} Modul, Ordner, Lieferung schicken(Patienten, Stand, Kopf dmp2 oder null, Termine) */
function aw_dmp(string $heute): array {
    $dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); foreach (['ap', 'kal', 'bogen'] as $o) mkdir("$dir/$o"); Termine::$austausch = "$dir/kal"; Bogenangaben::$austausch = "$dir/bogen";
    file_put_contents("$dir/verb/auswertung.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/ap"], 'zeiten' => aw_zeiten()]));
    $k = new PraxisherzModul('auswertung', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_RECHTE' => 'dmp', 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => ['recall']]))], "$dir/verb", "$dir/schluessel"); $GLOBALS['aw_test_modul'] = $k;
    putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); praxis(); heute($heute); aw_verzeichnis("$dir/patienten"); $lauf = 0;
    $senden = static function (array $leute, string $tag, ?array $dmp2 = AW_KANN, bool $termine = true, bool $neu = false) use ($k, &$lauf): array {
        $lauf++; $stand = $tag . 'T18:00:00Z'; $kann = [...($termine ? ['termine'] : []), ...($dmp2 !== null ? ['dmp2'] : []), ...(array_filter($leute, static fn(array $p): bool => isset($p['vertretung'])) ? ['vertretung'] : [])]; $basis = ['marke' => '', 'hinweise' => '0123456789abcdef', 'rechnungen' => '', 'hinweise_neu' => $neu]; if ($termine !== Termine::an()) Termine::speichern($k, $termine, []);
        $a = Empfang::antwort($k, $basis['hinweise'], $basis, ['action' => 'bereit', 'lieferung' => 'hinweise', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => hash('sha256', (string)$lauf), 'stand' => $stand, 'marke' => ''] + ($kann ? ['kann' => $kann] : [])); check($a['weiter'] ?? false, 'bereit');
        $von = (int)ceil(count($leute) / 400); $teile = aw_lieferung($leute, $stand, $von, 'aaaaaaaaaaaaaaaa', ($termine ? ['termine' => true, 'terminarten' => []] : []) + ($dmp2 !== null ? ['dmp2' => $dmp2] : []), $neu ? array_diff($kann, ['dmp2']) : $kann);
        foreach ($teile as $i => $t) { if ($i) { $x = json_decode($t); unset($x->terminarten, $x->zuschlag); $t = json_encode($x); } $b = Empfang::antwort($k, $basis['hinweise'], $basis, ['action' => 'teil', 'lieferung' => 'hinweise', 'lauf' => $a['lauf'], 'nr' => $i + 1, 'von' => $von, 'paket' => aw_packen($t, $a, $i + 1, $von)]); } check($b['ok'] ?? false, 'Lieferung vom ' . $tag . ': ' . json_encode([$b, PraxisherzAuswertung\Einst::lesen('hinweise.fehler')['stelle'] ?? ''])); aw_frisch(); return $a + ['teil' => $b];
    };
    return [$k, $dir, $senden];
}
function aw_frisch(): void { Merken::verwerfen(); Auslassen::zuruecksetzen(); Termine::zuruecksetzen(); Patienten::zuruecksetzen(); }
/** Dokumentation: angenommen, wenn nichts anderes dasteht. @return array<string,mixed> */
function aw_doku(string $p, string $q, array $x = []): array { $t = Quartal::minus($q, 0); $tag = substr(Quartal::beginn($q), 0, 8) . '07'; return array_filter($x + ['p' => $p, 'q' => $t, 'erst' => false, 'tag' => $tag, 'stand' => 'quittiert', 'stand_tag' => $tag, 'quittung' => 'ok', 'abstand' => 1, 'arzt' => 'EB'], static fn(mixed $y): bool => $y !== null); }
/** Patient der Lieferung. @param list<array<string,mixed>> $doku @param array<string, list<string>> $dx Quartal → Codes (gesichert) @param list<string> $dauer @param list<string> $kontakte Tage */
function aw_pat(string $nr, array $doku = [], array $dx = [], array $dauer = [], array $kontakte = [], array $mehr = []): array {
    $q = []; foreach ($kontakte as $t) $q[Quartal::vom($t)][] = [$t, 1, ['03003'], 'persoenlich']; $f = [];
    foreach ($q as $w => $l) $f[] = ['q' => $w, 'b' => 'ebm', 'v' => '', 'schein' => 'eigen', 'l' => $l, 'd' => array_map(static fn(string $c): array => str_contains($c, ' ') ? explode(' ', $c) : [$c, 'G'], $dx[$w] ?? []), 'gesichert' => ($dx[$w] ?? []) !== []];
    $dmp = []; foreach ($doku as $d) $dmp[$d['p']] = max($dmp[$d['p']] ?? '', $d['q']);
    return $mehr + ['nr' => $nr, 'faelle' => $f, 'dauer' => array_map(static fn(string $c): array => [$c, 'G'], $dauer), 'letzte' => new stdClass(), 'hzv' => []] + ($doku ? ['dmp' => array_map(static fn(string $p): array => [$p, $dmp[$p]], array_keys($dmp)), 'dmp2' => $doku] : ['dmp' => []]);
}
/** Ohne „dmp2“, wie von einem älteren Agent */
function aw_alt(array $leute): array { return array_map(static fn(array $p): array => array_diff_key($p, ['dmp2' => 1]), $leute); }
function aw_zeile(PraxisherzModul $k, string $nr): ?array { return array_column(DmpDaten::alle($k)['zeilen'], null, 'nr')[$nr] ?? null; }
function aw_kandidat(PraxisherzModul $k, string $nr): ?array { return array_column(DmpDaten::alle($k)['kandidaten'], null, 'nr')[$nr] ?? null; }
