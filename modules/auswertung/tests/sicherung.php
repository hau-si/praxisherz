<?php
declare(strict_types=1);
// Zahlen aus der T2med-Sicherung: Eingang vom Agent, Speichern nur bei Änderung, Datei und Sicherung nebeneinander, Vergleich, Angaben für Zuschläge, Seite. Alles erfunden.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, sicherung');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Abgleich, Angaben, CsvQuelle, Einlesen, Einst, Empfang, Gruppen, Hinweise, Huelle, Lieferung, Quartal, Sicherung, SicherungAnsicht, Speicher, Vergleich, Zuschlaege, Regelstand};

$dir = einrichten(); $wurzel = dirname(__DIR__, 3);
file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel");
praxis();
$geschrieben = static fn(): int => Speicher::zahl('SELECT total_changes()');
/** Lieferung aus denselben Zahlen wie die erfundenen Statistik-Dateien; freie Kürzel zusammengezählt wie beim Agent */
$bau = static function (array $quartale, string $stand = '2026-10-04T20:00:00Z', ?callable $tun = null, string $zuordnung = 'aaaaaaaaaaaaaaaa'): string {
    $liste = [];
    foreach ($quartale as $q => $csv) {
        $z = [];
        foreach ($csv as $c) {
            $s = (new CsvQuelle($c))->statistik(); $b = $s->bereich;
            foreach ($s->zeilen as $key => $x) {
                $n = Sicherung::ziffer($x['ziffer']); $id = "$b|{$x['vertrag']}|$n|{$x['abr']}";
                $z[$id] ??= ['b' => $b, 'v' => $x['vertrag'], 'z' => $n, 'a' => $x['abr'], 'n' => 0, 's' => 0, 'o' => 0, 'p' => 0, 'arzt' => []];
                $z[$id]['n'] += $x['anzahl']; $z[$id]['s'] += $x['summe']; $z[$id]['p'] += $b === 'ebm' ? $x['punkte'] : 0;
                foreach ($s->anteile['arzt'] as $a => $l) if (($l[$key] ?? 0) > 0) $z[$id]['arzt'][$a] = ($z[$id]['arzt'][$a] ?? 0) + $l[$key];
            }
        }
        $liste[] = ['q' => (string)$q, 'zeilen' => array_values($z), 'faelle' => [], 'kasse' => ['nur_kv' => 0, 'nur_hzv' => 0, 'beide' => 0], 'gruppen' => [], 'offen' => 0];
    }
    $d = ['format' => 1, 'art' => 'praxisherz-auswertung-summen', 'stufe' => 'a', 'stand' => $stand, 'zuordnung' => $zuordnung, 'vorgaben' => Sicherung::pruefwert(Sicherung::vorgaben()), 'quartale' => $liste];
    if ($tun !== null) $tun($d);
    foreach ($d['quartale'] as &$q) foreach ($q['zeilen'] as &$x) $x['arzt'] = (object)$x['arzt'];
    return (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
};
$b64 = static fn(string $t): string => rtrim(strtr(base64_encode($t), '+/', '-_'), '=');
$packen = static function (string $klar, array $a) use ($b64): array {
    $pk = (string)base64_decode(strtr($a['schluessel'], '-_', '+/'), true); $e = random_bytes(32); $epk = sodium_crypto_scalarmult_base($e); $iv = random_bytes(12); $marke = '';
    $ct = openssl_encrypt((string)gzencode($klar), 'aes-256-gcm', hash_hkdf('sha256', sodium_crypto_scalarmult($e, $pk), 32, Huelle::INFO, $epk . $pk), OPENSSL_RAW_DATA, $iv, $marke, Huelle::INFO . "|{$a['platz']}|{$a['lauf']}");
    return ['epk' => $b64($epk), 'iv' => $b64($iv), 'ct' => $b64($ct . $marke)];
};
$agent = static fn(array $in, string $platz = '0123456789abcdef', string $marke = ''): array => Empfang::antwort($k, $platz, ['an' => true, 'marke' => $marke, 'hinweise' => ''], $in);
$bereit = static fn(string $sicherung = 'a', string $marke = '', string $zuordnung = 'aaaaaaaaaaaaaaaa'): array => ['action' => 'bereit', 'zuordnung' => $zuordnung, 'sicherung' => str_repeat($sicherung, 64), 'stand' => '2026-10-04T20:00:00Z', 'marke' => $marke];

// ---- Vorgaben: neun Quartale, passen zum gemeinsamen Format, bleiben im Quartal gleich
$v = json_decode($t = Sicherung::vorgaben(), false);
PraxisherzAuswertung\Schema::pruefen(dirname(__DIR__) . '/lib/vorgaben.schema.json', $v);
check(count($v->quartale) === 9 && $v->quartale[0] === '2024-4' && $v->quartale[8] === '2026-4' && $t === Sicherung::vorgaben(), 'Vorgaben: laufendes Quartal und acht davor');
check(array_column($v->gruppen, 'id') === ['chronisch_kv', 'impfung', 'kontakt', 'grund', 'chronisch_hzv', 'kontakt_1', 'kontakt_2', 'kontakt_3'] && $v->gruppen[5]->alter === [0, 5] && $v->gruppen[7]->alter === [60, 150], 'Altersstufen aus den Regeln der HZV');

// ---- Gespräch mit dem Agent
$csv = [aw_beispiel('ebm'), aw_beispiel('hzv'), aw_beispiel('goae')]; $liefer = $bau(['2026-3' => $csv]);
$a = $agent($bereit()); check($a['weiter'] === true && $a['platz'] === '0123456789abcdef' && preg_match('/^[0-9a-f]{32}$/', $a['lauf']) === 1 && $a['vorgaben'] === $t, 'weiter');
$vor = $geschrieben(); check($agent($bereit()) === $a && $geschrieben() === $vor, 'dieselbe Frage: derselbe Lauf, nichts geschrieben');
check($agent(['action' => 'summen', 'lauf' => $a['lauf'], 'paket' => $packen($liefer, $a)], 'fedcba9876543210') === ['ok' => false], 'anderer Rechner');
check($agent(['action' => 'summen', 'lauf' => str_repeat('0', 32), 'paket' => $packen($liefer, $a)]) === ['ok' => false] && Einst::lesen('sicherung.fehler') === null, 'anderer Lauf');
check($agent(['action' => 'summen', 'lauf' => $a['lauf'], 'paket' => $paket = $packen($liefer, $a)]) === ['ok' => true], 'angenommen');
check(Speicher::zahl("SELECT COUNT(*) FROM einlesungen WHERE quelle = 'sicherung' AND aktiv = 1") === 3, 'drei Bereiche');
$vor = $geschrieben();
check($agent(['action' => 'summen', 'lauf' => $a['lauf'], 'paket' => $paket]) === ['ok' => true] && $agent($bereit()) === ['weiter' => false] && $geschrieben() === $vor, 'Wiederholung und Leerlauf schreiben nichts');
check(($a2 = $agent($bereit('a', '12345678')))['weiter'] === true && $a2['lauf'] !== $a['lauf'], '„Jetzt lesen“ liest dieselbe Sicherung noch einmal');
check($agent($bereit('a', '', 'bbbbbbbbbbbbbbbb'))['weiter'] === true, 'neue Zuordnung');
check($agent(['action' => 'summen', 'lauf' => $a2['lauf'], 'paket' => $packen($liefer, $a2)]) === ['ok' => false], 'nur der jüngste Lauf gilt');
foreach ([['action' => 'x'], [], ['zuordnung' => 'x'] + $bereit(), ['sicherung' => 'Name'] + $bereit(), ['marke' => []] + $bereit(), ['action' => 'abbruch', 'grund' => 'Mustermann'], ['action' => 'summen', 'lauf' => 5]] as $in) scheitert(static fn() => $agent($in), 'ungültige Anfrage');
scheitert(static fn() => $agent($bereit(), ''), 'ohne Rechner');

// Kennnummern haben nie einen Betrag: kein „Beträge unvollständig“; bei anderen Ziffern schon
$offenVon = static fn(): int => Speicher::zahl("SELECT offen FROM einlesungen WHERE quartal = '2026-3' AND bereich = 'ebm' AND quelle = 'sicherung'"); $da = false;
$kenn = $bau(['2026-3' => $csv], '2026-10-04T20:00:00Z', static function (array &$d) use (&$da): void { foreach ($d['quartale'][0]['zeilen'] as &$x) if ($x['b'] === 'ebm' && $x['s'] === 0 && $x['z'] === '88192') { $x['o'] = $x['n']; $da = true; } });
$a = $agent($bereit('d')); check($da && $agent(['action' => 'summen', 'lauf' => $a['lauf'], 'paket' => $packen($kenn, $a)]) === ['ok' => true] && $offenVon() === 0, 'Kennnummer ohne Betrag fehlt nicht');
$a = $agent($bereit('a')); check($agent(['action' => 'summen', 'lauf' => $a['lauf'], 'paket' => $packen($liefer, $a)]) === ['ok' => true], 'zurück zum Ausgang');

// Unlesbare Lieferung: nichts übernommen, Grund gemerkt, dieselbe Sicherung nicht noch einmal
$a = $agent($bereit('c')); $vor = Speicher::zeilen('SELECT * FROM einlesungen');
check($agent(['action' => 'summen', 'lauf' => $a['lauf'], 'paket' => $packen($bau(['2026-3' => $csv], '2026-10-04T20:00:00Z', static function (array &$d): void { $d['quartale'][0]['zeilen'][3]['n']++; }), $a)]) === ['ok' => false], 'passt nicht zusammen');
check(Einst::lesen('sicherung.fehler')['grund'] === 'format' && Speicher::zeilen('SELECT * FROM einlesungen') === $vor && $agent($bereit('c')) === ['weiter' => false], 'alles oder nichts, keine Schleife');
check($agent($bereit('a')) === ['weiter' => false] && Einst::lesen('sicherung.fehler') === null, 'gute Sicherung: Fehler ist weg');

// Abbruch: Grund einmal gemerkt
$agent(['action' => 'abbruch', 'grund' => 'alt']); $vor = $geschrieben(); $agent(['action' => 'abbruch', 'grund' => 'alt']);
check(Einst::lesen('sicherung.fehler')['grund'] === 'alt' && $geschrieben() === $vor, 'derselbe Grund schreibt nichts');
$s = ['an' => true, 'pc' => 'Server', 'da' => true, 'online' => true, 'alt' => false, 'marke' => '', 'lesen' => 0, 'version' => '', 'neu' => ''];
$rechte = ['ansehen' => true, 'einlesen' => true, 'admin' => false];
$texte = static fn(array $s): string => implode(' ', array_column(Hinweise::liste($rechte, '/auswertung', $s), 'text'));
check(SicherungAnsicht::lage($s) === 'fehler' && str_contains($texte($s), 'über 7 Tage alt') && $texte(['an' => false] + $s) === '', 'Hinweis nur eingeschaltet');
Einst::weg('sicherung.fehler'); check($texte($s) === '' && SicherungAnsicht::lage($s) === 'offen', 'noch nicht geprüft');
heute('2026-10-12'); check(str_contains($texte($s), 'kam nichts Neues'), 'lange nichts Neues'); heute('2026-10-05');
check(SicherungAnsicht::lage(['marke' => 'aaaaaaaa', 'lesen' => Quartal::jetzt() - 60] + $s) === 'wartet' && SicherungAnsicht::lage(['marke' => 'aaaaaaaa', 'lesen' => Quartal::jetzt() - 7200] + $s) === 'stumm' && SicherungAnsicht::lage(['da' => false] + $s) === 'weg' && SicherungAnsicht::lage(['an' => false] + $s) === 'offen', 'Zustände');

// ---- Speichern nur bei Änderung, Stand läuft trotzdem mit
$lies = static fn(string $t): array => Sicherung::uebernehmen(Lieferung::lesen($t));
$ids = static fn(): array => array_column(Speicher::zeilen("SELECT id FROM einlesungen WHERE quelle = 'sicherung' ORDER BY id"), 'id');
foreach (['03230' => '03230', 'IGEL9' => 'IGEL9', 'A5855' => 'A5855', '2.5' => '2.5', 'Meier1' => 'EIGENE', '1.1.80' => 'EIGENE', '123456' => 'EIGENE', 'F32.1' => 'EIGENE', '1961-07-04' => 'EIGENE', '' => 'EIGENE'] as $z => $soll) check(Sicherung::ziffer((string)$z) === $soll, 'Form einer Ziffer wie im Agent');
$vorIds = $ids(); check($lies($bau(['2026-3' => $csv], '2026-10-05T02:00:00Z'))['neu'] === 0 && $ids() === $vorIds && Einlesen::aktiv('2026-3', 'ebm')['stand'] === '2026-10-05', 'gleiche Zahlen: keine Zeile neu, Stand aktuell');
$vor = $geschrieben(); $lies($bau(['2026-3' => $csv], '2026-10-05T02:00:01Z')); check($geschrieben() - $vor <= 2, 'höchstens der Stand geschrieben');
check($lies($liefer)['alt'] === true && Einlesen::aktiv('2026-3', 'ebm')['stand'] === '2026-10-05', 'ältere Summen ändern nichts');
check(str_contains(scheitert(static fn() => $lies($bau(['2026-3' => $csv], '2026-10-09T02:00:00Z')), 'Zukunft'), 'Zukunft'), 'Stand in der Zukunft');
$lies($bau(['2026-3' => [$csv[0], $csv[1]]], '2026-10-05T02:10:00Z')); check(Einlesen::aktiv('2026-3', 'goae') === null, 'Bereich fällt weg');
$lies($bau(['2026-3' => [], '2025-1' => []], '2026-10-05T02:20:00Z')); check(!str_contains((new ReflectionMethod(SicherungAnsicht::class, 'quartale'))->invoke(null), '1. Quartal 2025'), 'leere Quartale stehen nicht in der Liste'); check(Einlesen::aktiv('2026-3', 'ebm') !== null, 'plötzlich leeres Quartal löscht nichts');
$lies($bau(['2026-3' => $csv], '2026-10-05T02:30:00Z'));

// ---- Datei und Sicherung: nie doppelt, Datei geht vor
$anzahl = static fn(string $q, string $b): int => Speicher::zahl('SELECT COALESCE(SUM(z.anzahl), 0) FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND e.quartal = ? AND e.bereich = ?', [$q, $b]);
$summe = $anzahl('2026-3', 'ebm'); $e = Einlesen::pruefen(new CsvQuelle($csv[0]), 'erika', 0);
check(str_contains(implode(' ', $e['lagen']['2026-3']['texte']), 'vergleicht beide') && $e['lagen']['2026-3']['ersetzt'] === false, 'Vorschau nennt die Sicherung, ersetzt nichts');
check(Abgleich::stand('ebm') === 'offen', 'ohne Datei ungeprüft');
foreach ($csv as $c) lies($c, '2026-3');
check($anzahl('2026-3', 'ebm') === $summe && Einlesen::aktiv('2026-3', 'ebm')['quelle'] === 'datei' && Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE aktiv = 1') === 3, 'nichts doppelt, die Datei gilt');
check(Speicher::zahl("SELECT COUNT(*) FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.quelle = 'sicherung' AND z.text = ''") === 0, 'Leistungstexte aus der Datei nachgetragen');
check(count(Abgleich::alle()) === 3 && array_map(Abgleich::stand(...), Abgleich::bereiche()) === ['gleich', 'gleich', 'gleich'] && SicherungAnsicht::lage($s) === 'gut', 'Vergleich stimmt, auch mit freien Kürzeln');
$lies($bau(['2026-3' => $csv], '2026-10-05T03:00:00Z')); check(Einlesen::aktiv('2026-3', 'ebm')['quelle'] === 'datei', 'eine neue Sicherung verdrängt die Datei nicht');

// Abweichung: jede Ziffer mit beiden Zahlen
$lies($bau(['2026-3' => $csv], '2026-10-05T03:10:00Z', static function (array &$d): void {
    foreach ($d['quartale'][0]['zeilen'] as $i => &$z) {
        if ($z['b'] === 'ebm' && $z['z'] === '03230') { $z['n'] -= 2; $z['arzt']['EB'] -= 2; }
        elseif ($z['b'] === 'ebm' && $z['z'] === '33012') unset($d['quartale'][0]['zeilen'][$i]);
        elseif ($z['b'] === 'ebm' && $z['z'] === '01410') $z['s'] += 4_000_000;                                     // unter einem halben Cent
        elseif ($z['b'] === 'goae' && $z['z'] === '1' && $z['a'] === 'GOÄ') { $z['o'] = 3; $z['s'] -= 32_000_000_000; }  // Betrag fehlt bei drei: nur die Anzahl zählt
    }
    unset($z); $d['quartale'][0]['zeilen'] = array_values($d['quartale'][0]['zeilen']);
}));
$x = Abgleich::vergleiche('2026-3', 'ebm');
check(array_column($x['anders'], 'z') === ['03230', '33012'] && $x['anders'][0]['datei'][0] === 398 && $x['anders'][0]['sicherung'][0] === 396 && $x['anders'][1]['sicherung'] === null, 'beide Zahlen');
check(Abgleich::stand('ebm') === 'anders' && Abgleich::stand('goae') === 'gleich' && Abgleich::vergleiche('2026-3', 'goae')['offen'] === 3 && SicherungAnsicht::lage($s) === 'anders', 'Stand je Bereich');
// Abrechnungsarten, die in keinem Verzeichnis stehen, kommen ohne Namen: in der Datei heißen sie anders, sind aber dieselben
$lies($bau(['2026-3' => $csv], '2026-10-05T03:15:00Z', static function (array &$d): void { foreach ($d['quartale'][0]['zeilen'] as &$z) if ($z['b'] === 'goae' && in_array($z['a'], ['KVB I-III', 'POST - B'], true)) $z['a'] = 'andere'; }));
check(Abgleich::vergleiche('2026-3', 'goae')['anders'] === [], 'Abrechnungsart ohne Namen');
$lies($bau(['2026-3' => $csv], '2026-10-05T03:20:00Z', null, 'bbbbbbbbbbbbbbbb')); check(Abgleich::stand('ebm') === 'gleich', 'neue Zuordnung, dieselben Zahlen');

// Es zählt das neueste Quartal, auch wenn danach noch eine ältere Datei eingelesen wurde
$paar = ['2026-3' => $csv, '2026-2' => [aw_beispiel('ebm', true)]]; $lies($bau($paar, '2026-10-05T03:21:00Z', static function (array &$d): void { $d['quartale'][0]['zeilen'][0]['s'] += 10_000_000; }, 'bbbbbbbbbbbbbbbb')); lies($paar['2026-2'][0], '2026-2');
check(Abgleich::vergleiche('2026-2', 'ebm')['anders'] === [] && Abgleich::stand('ebm') === 'anders' && SicherungAnsicht::lage($s) === 'anders', 'ein passendes altes Quartal verdeckt keine Abweichung');
$lies($bau($paar, '2026-10-05T03:22:00Z', null, 'bbbbbbbbbbbbbbbb'));

// Entfernen und Rückgängig: Datei davor, dann Sicherung
$l = lies(aw_beispiel('ebm', false, 50), '2026-3', true); check($anzahl('2026-3', 'ebm') < $summe && Einlesen::zuruecknehmen($l['lauf']) === 1 && $anzahl('2026-3', 'ebm') === $summe, 'Rückgängig: die Datei davor gilt');
check(Einlesen::entfernen((int)Einlesen::datei('2026-3', 'ebm')['id']) === 'sicherung' && Einlesen::aktiv('2026-3', 'ebm')['quelle'] === 'sicherung' && $anzahl('2026-3', 'ebm') === $summe, 'ohne Datei gilt die Sicherung');
scheitert(static fn() => Einlesen::entfernen((int)Einlesen::aktiv('2026-3', 'ebm')['id']), 'Sicherung nicht einzeln entfernbar');
check(!isset(Einlesen::dateien()['2026-3']['ebm']) && isset(Einlesen::bestand()['2026-3']['ebm']), 'Listen getrennt');

// Zwischenstand aus einer Datei weicht der jüngeren Sicherung
lies(aw_beispiel('ebm', false, 5), '2026-4', false, 'Erika', tag('2026-10-04', '18:00')); check(Einlesen::aktiv('2026-4', 'ebm')['quelle'] === 'datei', 'erst die Datei');
$lies($bau(['2026-3' => $csv, '2026-4' => [aw_beispiel('ebm', false, 6)]], '2026-10-05T03:30:00Z', null, 'bbbbbbbbbbbbbbbb'));
check(Einlesen::aktiv('2026-4', 'ebm')['quelle'] === 'sicherung' && (int)Einlesen::aktiv('2026-4', 'ebm')['voll'] === 0 && Abgleich::vergleiche('2026-4', 'ebm') === null, 'jüngere Sicherung gilt, Zwischenstände werden nicht verglichen');

// Vergleich zweier Quartale aus verschiedenen Quellen: freie Kürzel sind kein „neu“ oder „weg“
lies(aw_beispiel('goae', true), '2025-3'); Einlesen::entfernen((int)Einlesen::datei('2026-3', 'goae')['id']);
$w = new Vergleich('2026-3', new Gruppen()); $frei = array_filter($w->zeilen, static fn(array $z): bool => $z['b'] === 'goae' && in_array($z['z'], ['Amp VitC', 'EIGENE'], true));
check($w->bereiche['goae']['jetzt']['quelle'] === 'sicherung' && array_values(array_unique(array_column($frei, 'z'))) === ['EIGENE'], 'eigene Kürzel zusammen verglichen');

// ---- Fallzahlen für die Zuschläge: eigene Eingabe geht vor, was fehlt, fehlt
$beispiel = json_decode((string)file_get_contents(__DIR__ . '/beispiele/sicherung/summen.json'), true); $extra = $beispiel['quartale'][0];
$mit = static fn(string $zeit, bool $passt = true): string => $bau(['2026-3' => $csv, '2026-4' => [aw_beispiel('ebm', false, 6), aw_beispiel('hzv', false, 6)]], $zeit, static function (array &$d) use ($extra, $passt): void { foreach (['faelle', 'kasse', 'hzv', 'gruppen', 'offen'] as $f) $d['quartale'][1][$f] = $extra[$f]; if (!$passt) $d['vorgaben'] = 'cccccccccccccccc'; }, 'bbbbbbbbbbbbbbbb');
$lies($mit('2026-10-05T04:00:00Z')); $g = Sicherung::angaben('2026-4');
check($g['e.AOK_BY_HZV'] === 58 && $g['k.AOK_BY_HZV'] === 33 && $g['k1.BKK_BY_HZV'] === 1 && $g['k3.BKK_BY_HZV'] === 2 && !isset($g['k.BKK_BY_HZV']) && $g['c.AOK_BY_HZV'] === 14 && $g['g.AOK_BY_HZV'] === 1 && $g['impf_hzv'] === 2 && $g['e.BKK_BY_HZV'] === 12, 'Angaben: ' . json_encode($g));
check(!isset($g['e.TK_HZV']) && !isset($g['faelle_kv']) && Sicherung::angaben('2025-3') === [], 'nichts erfunden');
Angaben::quartalSpeichern('2026-4', ['e.AOK_BY_HZV' => '60'], PraxisherzAuswertung\Regelstand::hzv('2026-4'));
$z = new Zuschlaege('2026-4'); check($z->ergebnis['hzv'] !== null && !in_array('e.BKK_BY_HZV', array_column($z->ergebnis['hzv']['vertraege']['BKK_BY_HZV']['fehlt'], 'feld'), true) && in_array('e.TK_HZV', array_column($z->ergebnis['hzv']['vertraege']['TK_HZV']['fehlt'], 'feld'), true), 'Zuschläge rechnen damit, Fehlendes bleibt offen');
$lies($mit('2026-10-05T04:10:00Z', false)); check(!isset(Sicherung::angaben('2026-4')['k1.BKK_BY_HZV']) && Sicherung::angaben('2026-4')['e.AOK_BY_HZV'] === 58, 'andere Altersstufen: lieber keine Zahl');
$lies($mit('2026-10-05T04:20:00Z'));

// ---- Über den Router
const CSRF = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';
/** @return array{code:int, ort:string, html:string} */
function anfrage(string $pfad, array $server = [], ?array $post = null, ?string $koerper = null, string $rechte = 'admin', array $zahlen = ['an' => false]): array {
    global $dir, $wurzel;
    parse_str((string)parse_url($pfad, PHP_URL_QUERY), $get);
    $a = ['server' => $server + ['REQUEST_METHOD' => $post === null && $koerper === null ? 'GET' : 'POST', 'REQUEST_URI' => (str_starts_with($pfad, '/agent') ? '' : '/auswertung') . $pfad, 'PRAXISHERZ_PFAD' => '/auswertung', 'PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_NAME' => 'Erika', 'PRAXISHERZ_ROLLE' => $rechte === 'admin' ? 'admin' : 'mitarbeiter', 'PRAXISHERZ_RECHTE' => $rechte === 'admin' ? '' : $rechte, 'PRAXISHERZ_CSRF' => CSRF,
        'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/auswertung/' => 'Auswertung'], 'ids' => ['/auswertung/' => 'auswertung'], 'admin' => $rechte === 'admin'])), 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => '0123456789abcdef', 'name' => 'Server', 't2med_zahlen' => $zahlen])), 'HTTP_X_PRAXISHERZ_CSRF' => CSRF], 'get' => $get, 'post' => $post ?? []];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', "open_basedir=$dir:$wurzel", __DIR__ . '/seiten.php', 'anfrage', $dir, base64_encode((string)json_encode($a))], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null, ['PRAXISHERZ_FRISTEN_DATEI' => "$dir/fristen.json", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_REGELPAKETE_BESTAND' => (string)getenv('PRAXISHERZ_REGELPAKETE_BESTAND'), 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PRAXISHERZ_AUSWERTUNG_JETZT' => (string)getenv('PRAXISHERZ_AUSWERTUNG_JETZT')]);
    fwrite($r[0], (string)$koerper); fclose($r[0]);
    $aus = (string)stream_get_contents($r[1]); $fehler = (string)stream_get_contents($r[2]); proc_close($p); PraxisherzAuswertung\Merken::verwerfen();      // ein anderer Prozess hat geschrieben
    check($fehler === '', "$pfad: $fehler");
    [$html, $rest] = explode("\n@@", $aus . "\n@@{}");
    return ['html' => glatt($html)] + (array)json_decode($rest, true) + ['code' => 0, 'ort' => ''];
}
$von = ['PRAXISHERZ_OEFFENTLICH' => 'agent']; $an = $s;
check(anfrage('/agent/auswertung', $von, null, (string)json_encode($bereit('d')), zahlen: ['an' => true])['code'] === 200, 'Eingang des Agents');
check(anfrage('/agent/auswertung', $von)['code'] === 403 && anfrage('/agent/auswertung', $von, null, '{', zahlen: ['an' => true])['code'] === 422 && anfrage('/', $von)['code'] === 403 && anfrage('/einlesen/summen', $von, null, $liefer)['code'] === 403, 'ohne Anmeldung nur dieser eine Eingang');
check(anfrage('/agent/auswertung', [], null, (string)json_encode($bereit('d')))['code'] !== 200, 'mit Anmeldung ist es keiner');
foreach (['ansehen', 'einlesen', 'admin'] as $r) check(anfrage('/sicherung', [], null, null, $r, $an)['code'] === 200, "Seite mit $r");
check(anfrage('/sicherung', [], null, null, '')['code'] === 403 && anfrage('/sicherung/stand', [], null, null, 'ansehen')['code'] === 200, 'Rechte');
$h = anfrage('/sicherung', [], null, null, 'ansehen', $an)['html']; check(!str_contains($h, 'lesen</button>') && !str_contains($h, 'Zahlen aus der Sicherung löschen') && str_contains($h, 'Vergleich mit den Dateien'), 'nur ansehen: keine Knöpfe');
$h = anfrage('/sicherung', [], null, null, 'einlesen', $an)['html']; check(str_contains($h, 'data-t2-holen="/arbeitsplatz/auswertung-stand?seite=sicherung') && str_contains($h, 'data-loeschen="Zahlen löschen?"'), 'Knöpfe mit Recht');
check(substr_count($h, 'button primary') + substr_count($h, 'class="primary') === 2, 'ein Hauptknopf auf der Seite, dazu der gewählte Punkt oben: ' . (substr_count($h, 'button primary') . '/' . substr_count($h, 'class="primary')));
$h = anfrage('/sicherung', [], null, null, 'admin', ['alt' => true, 'version' => '2.0.0', 'neu' => '2.1.0'] + $an)['html']; check(str_contains($h, 'Agent auf dem T2med-Server ist älter') && str_contains($h, '#agent-neu'), 'älterer Agent');
$h = anfrage('/?q=2026-3', [], null, null, 'ansehen', $an)['html']; check(str_contains($h, 'der Sicherung vom') && str_contains($h, '/auswertung/sicherung#vergleich'), 'Stand der Zahlen auf der Startseite');
$h = anfrage('/zuschlaege?ansicht=zahlen&q=2026-4')['html']; check(str_contains($h, 'Aus der Sicherung: <strong>58</strong>. Ihre Angabe geht vor.') && str_contains($h, 'Aus der Sicherung: <strong>12</strong>, wird benutzt'), 'Zahlen im Formular');
lies(aw_beispiel('ebm', false, 90), '2026-3'); $h = anfrage('/sicherung', [], null, null, 'einlesen', $an)['html'];
check(str_contains($h, 'weichen ab') && str_contains($h, '<strong>358</strong>') && str_contains($h, '<strong>398</strong>'), 'Abweichung mit beiden Zahlen');
$b = anfrage('/einlesen/summen', [], null, $mit('2026-10-05T05:00:00Z'), 'einlesen'); check($b['code'] === 200 && str_contains($b['html'], '/auswertung/sicherung?ok='), 'Summen-Datei von Hand: ' . $b['html']);
check(anfrage('/einlesen/summen', [], null, $liefer, 'einlesen')['code'] === 422 && anfrage('/einlesen/summen', [], null, '{}', 'einlesen')['code'] === 422 && anfrage('/einlesen/summen', [], null, $liefer, 'ansehen')['code'] === 403 && anfrage('/einlesen/summen', ['HTTP_X_PRAXISHERZ_CSRF' => ''], null, $liefer, 'einlesen')['code'] === 403, 'älter, fremd, ohne Recht, ohne Schutz');
check(anfrage('/aktion', [], ['aktion' => 'sicherung-weg', 'praxisherz-csrf' => CSRF], null, 'ansehen')['code'] === 403, 'Löschen nur mit Recht');
check(anfrage('/aktion', [], ['aktion' => 'sicherung-weg', 'praxisherz-csrf' => CSRF], null, 'einlesen')['code'] === 303 && Sicherung::letzte() === null && Speicher::zahl("SELECT COUNT(*) FROM einlesungen WHERE quelle = 'sicherung'") === 0 && Einlesen::aktiv('2026-3', 'ebm')['quelle'] === 'datei' && Einlesen::aktiv('2026-4', 'ebm')['quelle'] === 'datei', 'gelöscht, die Dateien gelten wieder');
$h = anfrage('/sicherung')['html']; check(str_contains($h, 'Noch nicht eingeschaltet') && str_contains($h, '/verwaltung/t2med?reiter=auswertung'), 'aus: Admin schaltet ein');
check(str_contains(anfrage('/sicherung', [], null, null, 'einlesen')['html'], 'nur der Admin'), 'aus: andere sehen, wer es kann');
$h = anfrage('/sicherung', [], null, null, 'admin', $an)['html']; check(str_contains($h, 'noch nichts gelesen') && str_contains($h, 'data-aw-wartet'), 'bereit zum ersten Lesen');

// ---- Behandlungsprogramme: nur an einen Agent, der sie kennt; je Quartal gespeichert, ohne das Feld bleibt alles wie bisher
$dv = json_decode($mitDmp = Sicherung::vorgaben(['dmp', 'x']), true); check(!isset(json_decode(Sicherung::vorgaben(), true)['dmp']) && array_diff_key($dv, ['dmp' => 1]) === json_decode(Sicherung::vorgaben(), true), 'älterer Agent: gleiche Vorgaben wie bisher');
PraxisherzAuswertung\Schema::pruefen(dirname(__DIR__) . '/lib/vorgaben.schema.json', json_decode($mitDmp));
check($dv['dmp']['fristen'] === [['id' => 'mehraufwand', 'monat' => 2, 'tag' => 20], ['id' => 'puenktlich', 'tage' => 10], ['id' => 'korrektur', 'tage' => 52], ['id' => 'korrektur_erst', 'tage' => 144]], 'Fristen aus dem KV-Paket: ' . json_encode($dv['dmp'])); check($dv['dmp']['zaehlt'] === ['erst' => 'korrektur_erst', 'folge' => 'korrektur'], 'ab wann eine Dokumentation sicher fehlt');
$dz = ['p' => 'khk', 'erst' => 2, 'folge' => 5, 'unklar' => 1, 'abstand' => ['1' => 3, '2' => 1, '3' => 0, '4' => 0, 'mehr' => 0, 'keine' => 1], 'beide_davor' => 2, 'abstand_versandt' => ['1' => 2, '2' => 1, '3' => 1, '4' => 0, 'mehr' => 0, 'keine' => 1], 'nicht_versandt' => 2, 'nicht_versandt_erst' => 1, 'versand_unklar' => 1, 'fristen' => [['id' => 'puenktlich', 'erst' => 1, 'folge' => 2], ['id' => 'korrektur', 'erst' => 1, 'folge' => 3]]];
$programme = static fn(?array $l, string $zeit): string => $bau(['2026-3' => $csv], $zeit, static function (array &$d) use ($l, $mitDmp): void { $d['vorgaben'] = Sicherung::pruefwert($mitDmp); if ($l !== null) $d['quartale'][0]['dmp'] = $l; });
$a = $agent(['kann' => ['dmp']] + $bereit('e')); check($a['weiter'] && $a['vorgaben'] === $mitDmp && $agent($bereit('e'))['vorgaben'] === Sicherung::vorgaben(), 'nur wer „dmp“ kann, bekommt es');
$a = $agent(['kann' => ['dmp']] + $bereit('e')); check($agent(['action' => 'summen', 'lauf' => $a['lauf'], 'paket' => $packen($programme([$dz], '2026-10-05T01:00:00Z'), $a)]) === ['ok' => true], 'angenommen');
check(Sicherung::quartal('2026-3')['dmp'] === [$dz] && Sicherung::quartal('2026-3')['stufen'] !== [], 'je Quartal gespeichert, die Altersstufen gelten weiter');
$vor = $geschrieben(); $lies($programme([$dz], '2026-10-05T01:00:01Z')); check($geschrieben() - $vor <= 2, 'unverändert: nichts neu geschrieben');
$lies($programme([], '2026-10-05T01:00:02Z')); check(Sicherung::quartal('2026-3')['dmp'] === [], 'keine Dokumentation ist nicht dasselbe wie nicht bekannt');
$lies($programme(null, '2026-10-05T01:00:03Z')); check(!array_key_exists('dmp', Sicherung::quartal('2026-3')), 'ohne das Feld: nicht bekannt');
// Der Tag, für den die Zahlen gelten: rückt bei gleichen Zahlen erst weiter, wenn eine Frist abgelaufen ist (10 Tage nach Quartalsende, 52 Tage danach)
$lies($programme([$dz], '2026-10-05T01:00:04Z')); $tag = static fn(): string => Sicherung::quartal('2026-3')['dmp_stand']; $war = $tag();
foreach (['2026-10-10' => $war, '2026-10-11' => '2026-10-11', '2026-11-21' => '2026-10-11', '2026-11-22' => '2026-11-22', '2026-12-24' => '2026-11-22'] as $am => $soll) { heute($am); $lies($programme([$dz], $am . 'T01:00:00Z')); check($tag() === $soll, "Stand der Dokumentationen am $am: " . $tag()); }
$lies($programme([['nicht_versandt' => 1, 'versand_unklar' => 2] + $dz], '2026-12-24T01:00:01Z')); check($tag() === '2026-12-24', 'andere Zahlen: neuer Stand');
$ohneV = array_diff_key($dz, ['nicht_versandt' => 1, 'nicht_versandt_erst' => 1, 'versand_unklar' => 1, 'fristen' => 1]); Lieferung::lesen($programme([$ohneV], '2026-10-05T01:00:04Z'));
foreach (['doppelt' => [$dz, $dz], 'Programm' => [['p' => 'x'] + $dz], 'Abstand' => [['folge' => 4] + $dz], 'beide' => [['beide_davor' => 4] + $dz], 'Pause nach dem Export' => [['abstand_versandt' => ['3' => 0] + $dz['abstand_versandt']] + $dz], 'näher als dokumentiert' => [['abstand_versandt' => ['1' => 4, '3' => 0, '2' => 0] + $dz['abstand_versandt']] + $dz], 'Versand halb' => [array_diff_key($dz, ['versand_unklar' => 1])], 'Frist ohne Versand' => [$ohneV + ['fristen' => $dz['fristen']]], 'zu viele Erst' => [['nicht_versandt_erst' => 3] + $dz],
    'Frist zu groß' => [['fristen' => [['id' => 'a', 'erst' => 1, 'folge' => 4]]] + $dz], 'Frist doppelt' => [['fristen' => [$dz['fristen'][0], $dz['fristen'][0]]] + $dz], 'Name' => [['patient' => 'Max Mustermann'] + $dz]] as $was => $x) scheitert(static fn() => Lieferung::lesen($programme($x, '2026-10-05T01:00:05Z')), $was);

// Vorhandene Datenbank der ersten Fassung: Zahlen bleiben
Speicher::zuruecksetzen(); $pfad = glob("$dir/daten/*.sqlite")[0] ?? glob("$dir/daten/*.db")[0]; $p = new PDO("sqlite:$pfad"); $n = (int)$p->query('SELECT COUNT(*) FROM zeilen')->fetchColumn();
$p->exec('DROP TABLE sicherung; DROP TABLE pruefstatistik; ALTER TABLE zeilen DROP COLUMN offen;'); foreach (['quelle', 'inhalt', 'zuordnung', 'offen'] as $sp) $p->exec("ALTER TABLE einlesungen DROP COLUMN $sp"); $p->exec('PRAGMA user_version = 1'); $p = null;
check(Speicher::zahl('SELECT COUNT(*) FROM zeilen') === $n && $n > 0 && Einlesen::aktiv('2026-3', 'ebm')['quelle'] === 'datei' && Speicher::zahl('SELECT COUNT(*) FROM pruefstatistik') === 0, 'Fassung 1 → 3');
echo "Auswertung, Sicherung: ok\n";
