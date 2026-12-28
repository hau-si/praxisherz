<?php
declare(strict_types=1);
// Erfundene Patienten für Tests und Vorschau: Lieferung „hinweise“ (lib/hinweise.schema.json), verpackt wie vom Agent, und die Einträge fürs Patientenverzeichnis.
use PraxisherzAuswertung\{Huelle, HinweisEmpfang, Quartal, Sicherung, Patienten};

/** Nummer → [Vorname, Nachname, Geburtsdatum, Geschlecht] */
function aw_leute(): array {
    return ['61204' => ['Hanna', 'Muster', '1951-02-14', 'female'], '61377' => ['Karl', 'Beispiel', '1948-06-03', 'male'], '61410' => ['Ilse', 'Probst', '1944-11-21', 'female'], '61522' => ['Georg', 'Testmann', '1957-09-08', 'male'], '61688' => ['Uwe', 'Platzhalter', '1969-01-30', 'male'],
        '61703' => ['Renate', 'Vorlage', '1955-04-17', 'female'], '61815' => ['Otto', 'Entwurf', '1939-12-05', 'male'], '61926' => ['Petra', 'Schablone', '1962-07-25', 'female'], '61931' => ['Kurt', 'Musterfeld', '1950-03-09', 'male']];
}
/** @return list<array<string,mixed>> Patienten im Format der Lieferung; Tage im laufenden Quartal bis $tag */
function aw_patienten(string $tag): array {
    $q = Quartal::vom($tag); $vor = static fn(int $n): string => Quartal::minus($q, $n); $frueh = Quartal::beginn($q);
    $fall = static fn(string $b, string $q, array $l, string $v = '', array $d = []): array => ['q' => $q, 'b' => $b, 'v' => $v, 'l' => $l, 'd' => $d, 'gesichert' => $d !== []] + ($b === 'ebm' ? ['schein' => 'eigen'] : []);
    $e = static fn(string $t, string $z, int $nr = 1): array => [$t, $nr, explode(' ', $z), 'persoenlich'];
    $kv = static fn(string $z, int $n): array => $fall('ebm', $vor($n), [$e(Quartal::beginn($vor($n)), $z)]); $G = [['I10.90', 'G']]; $aok = 'AOK_BY_HZV'; $ek = 'EK_BY_HZV';
    $letzte = ['01732' => [substr(Quartal::beginn($vor(4)), 0, 7)], '01745' => [substr(Quartal::beginn($vor(4)), 0, 7)], '01747' => ['2021-05'], '01740' => ['2019-03'], '01734' => ['2022-05'], '01737' => [substr(Quartal::beginn($vor(4)), 0, 7)], '01731' => [substr(Quartal::beginn($vor(2)), 0, 7)], '89137' => ['2025-10']];
    $h = static fn(string $z, int $n, string $v) => $fall('hzv', $vor($n), [$e(Quartal::beginn($vor($n)), $z)], $v);
    return [
        ['nr' => '61204', 'faelle' => [$fall('ebm', $q, [$e($tag, '03003 03220 01630')], '', $G), $kv('03003 03220', 1), $kv('03003 03220', 2), $kv('03003 03220 03230', 3), $kv('03003', 4)], 'dauer' => $G, 'letzte' => $letzte, 'hzv' => []],
        ['nr' => '61377', 'faelle' => [$fall('ebm', $q, [$e($tag, '03003 35100 35110')], '', $G), $kv('03003 03220', 1), $kv('03003 03220', 2)], 'dauer' => $G, 'letzte' => $letzte, 'hzv' => []],
        // Alter und gesicherte Demenz: Wurde ein geriatrisches Assessment gemacht?
        ['nr' => '61410', 'faelle' => [$fall('ebm', $q, [$e($tag, '03004 03220 03230')], '', [['F01.1', 'G'], ['I10.90', 'G']]), $kv('03004 03220', 1), $kv('03004 03220', 2), $kv('03004 03220', 3), $kv('03004 03220', 4)], 'dauer' => [['F01.1', 'G']], 'letzte' => $letzte, 'hzv' => []],
        // AOK mit gesicherter Z51.5 und Chronikerpauschale
        ['nr' => '61522', 'faelle' => [$fall('hzv', $q, [$e($frueh, '0000 0003'), $e($tag, '0000')], $aok, [['Z51.5', 'G'], ['C79.5', 'G']]), $h('0000 0003', 1, $aok), $h('0000 0003', 2, $aok)], 'dauer' => [['Z51.5', 'G'], ['C79.5', 'G']], 'letzte' => $letzte, 'hzv' => [[$aok, 'aktiv', $vor(8)]]],
        ['nr' => '61688', 'faelle' => [$fall('goae', $q, [$e($tag, '1 5 410')])], 'dauer' => [], 'letzte' => new stdClass(), 'hzv' => []],
        ['nr' => '61703', 'faelle' => [$fall('ebm', $q, [$e($tag, '03003 03230')]), $kv('03003 03220', 1), $kv('03003 03220', 2), $kv('03003 03220', 3)], 'dauer' => $G, 'letzte' => $letzte, 'hzv' => [], 'kasse_hzv' => true],
        // Eingeschrieben, in diesem Quartal noch nicht da
        ['nr' => '61815', 'faelle' => [$h('0000 0003', 1, $aok), $h('0000 0003', 2, $aok)], 'dauer' => $G, 'letzte' => $letzte, 'hzv' => [[$aok, 'aktiv', $vor(9)]], 'dmp' => [['dm2', $vor(3)]]],
        ['nr' => '61926', 'faelle' => [$kv('03003 03220', 1), $kv('03003 03220', 2), $kv('03003 03220', 3)], 'dauer' => $G, 'letzte' => $letzte, 'hzv' => [], 'dmp' => [['khk', $vor(1)]]],
        ['nr' => '61931', 'faelle' => [$fall('hzv', $q, [$e($frueh, '0000')], $ek, $G), $h('0000 0003', 1, $ek), $h('0000 0003', 2, $ek)], 'dauer' => $G, 'letzte' => $letzte, 'hzv' => [[$ek, 'aktiv', $vor(6)]]],
    ];
}
/** Lieferung in $von Teilen. @return list<string> JSON je Teil */
function aw_lieferung(array $patienten, string $stand, int $von = 1, string $zuordnung = 'aaaaaaaaaaaaaaaa', array $kopf = [], array $kann = []): array {
    $q = Quartal::laufend(); $aus = [];
    foreach (array_chunk($patienten, max(1, (int)ceil(count($patienten) / $von))) as $i => $l) $aus[] = json_encode($kopf + ['format' => 1, 'art' => 'praxisherz-auswertung-hinweise', 'stand' => $stand, 'zuordnung' => $zuordnung, 'vorgaben' => Sicherung::pruefwert(HinweisEmpfang::vorgaben($kann)), 'nr' => $i + 1, 'von' => $von, 'ab' => Quartal::minus($q, 4), 'seit' => '2016-01', 'patienten' => $l], JSON_THROW_ON_ERROR);
    return $aus;
}
/** Verpacken wie der Agent. @param array<string,mixed> $a Antwort auf „bereit“ */
function aw_packen(string $klar, array $a, int $nr, int $von, string $lieferung = 'hinweise'): array {
    $b64 = static fn(string $t): string => rtrim(strtr(base64_encode($t), '+/', '-_'), '='); $pk = (string)base64_decode(strtr($a['schluessel'], '-_', '+/'), true); $e = random_bytes(32); $epk = sodium_crypto_scalarmult_base($e); $iv = random_bytes(12); $marke = '';
    $ct = openssl_encrypt((string)gzencode($klar), 'aes-256-gcm', hash_hkdf('sha256', sodium_crypto_scalarmult($e, $pk), 32, Huelle::INFO, $epk . $pk), OPENSSL_RAW_DATA, $iv, $marke, Huelle::INFO . "|{$a['platz']}|{$a['lauf']}|$lieferung|$nr|$von");
    return ['epk' => $b64($epk), 'iv' => $b64($iv), 'ct' => $b64($ct . $marke)];
}
/** Patientenverzeichnis mit den erfundenen Leuten ergänzen */
function aw_verzeichnis(string $ordner): void {
    if (!is_dir($ordner)) mkdir($ordner, 0700, true);
    PraxisherzPatienten::$ordner = $ordner; PraxisherzPatienten::verzeichnis(); $v = 'Praxisherz\\Core\\Verzeichnis'; $v::$ordner = $ordner; $v::$nurLesen = false; $v::zuruecksetzen();
    foreach (aw_leute() as $nr => [$vor, $nach, $geb, $g]) if ($v::nachPatientennummer((string)$nr) === null) $v::speichern(0, ['vorname' => $vor, 'nachname' => $nach, 'geburt' => implode('.', array_reverse(explode('-', $geb))), 'nummer' => (string)$nr, 'geschlecht' => $g], 'patient', 'Vorschau');
    $v::zuruecksetzen(); $v::$nurLesen = true; PraxisherzPatienten::$ordner = null;
}
