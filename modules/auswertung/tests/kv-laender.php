<?php
declare(strict_types=1);
// Mitgelieferte KV-Pakete aller Länder: eigene Ziffern und Beträge, nichts aus einer anderen KV, jede Angabe mit Quelle. Dazu die Wahl der KV in Nordrhein-Westfalen.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Angaben, Ansicht, EinstAnsicht, Einst, Gruppen, Pakete, Patienten, Patientenhinweise as H, Preisliste, Regelwerk, Speicher, Zuschlaege};

heute('2026-12-20'); Ansicht::$r = array_fill_keys(['ansehen', 'einlesen', 'patienten', 'dmp', 'betraege', 'aerzte', 'admin'], true); $_SERVER['PRAXISHERZ_BASIS'] = '/auswertung';
// Nur was im Repository liegt: Ohne Zusatzinhalte muss alles gehen
Pakete::$bestand = ''; Pakete::$geladen = ''; $fehler = null; $alle = Pakete::alle($fehler); check($fehler === [], 'alle mitgelieferten Pakete gelten: ' . json_encode($fehler, JSON_UNESCAPED_UNICODE));
$kvs = []; foreach ($alle as $r => $l) if (preg_match('~^kv/([A-Z-]+)/hausarzt$~D', $r, $m)) $kvs[$m[1]] = $l[0];
check(array_keys($kvs) === ['BB', 'BE', 'BW', 'HB', 'HE', 'HH', 'MV', 'NI', 'NW-NO', 'NW-WL', 'RP', 'SH', 'SL', 'SN', 'ST', 'TH'], 'alle Länder außer Bayern (Zusatzinhalt): ' . implode(' ', array_keys($kvs)));

$pat = static fn(string $z, string $art = 'besuch', array $mehr = []): array => $mehr + ['nr' => '1', 'faelle' => [['q' => '2026-4', 'b' => 'ebm', 'v' => '', 'd' => [], 'gesichert' => false, 'schein' => 'eigen', 'l' => [['2026-11-10', 1, explode(' ', $z), $art]]]], 'hzv' => [], 'letzte' => [], 'geburt' => '1970-05-10', 'geschlecht' => 'w'];
$fragen = static function (array $p) : array { $x = Patienten::paket('2026-4'); foreach ($x['regeln'] as &$r) $r['an'] = true; unset($r); return array_column((new H($x, ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => H::diagnoseAnfaenge($x)], '2026-4', '2026-12-20'))->fuer($p), null, 'kennung'); };
$setzen = static function (string $l): void { praxis(substr($l, 0, 2), "Land $l"); Einst::setzen('kv_bezirk', strlen($l) > 2 ? $l : ''); };
$weg = [];
foreach ($kvs as $l => $d) {
    $setzen($l); check(Einst::kvLand() === $l && !Einst::kvOffen(), "$l ist gewählt");
    $text = (string)json_encode(array_diff_key($d, ['quellen' => 1]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($l !== 'BW') check(!preg_match('/KVBW|KVB\b|Baden|Bayern/u', $text), "$l nennt keine andere KV");
    foreach ($d['regeln'] as $r) { check($r['quelle'] !== '' && $r['sicher'] !== '', "$l {$r['kennung']}: Quelle"); if (str_starts_with($r['kennung'], 'ebm-') && $l !== 'BW') check(str_contains($r['quelle'], substr($d['name'], 0, (int)strpos($d['name'], ','))), "$l {$r['kennung']}: Quelle der eigenen KV: {$r['quelle']}"); }
    foreach ($d['preise'] ?? [] as $z => $x) foreach ($x as $y) check($y['betrag'] > 0 && $y['betrag'] < 50 && isset($d['quellen'][$y['quelle']]) && $y['stelle'] !== '', "$l $z: Betrag mit Quelle und Seite");
    foreach ($d['quellen'] as $n => $q) check(str_starts_with($q['url'], 'https://'), "$l $n: Adresse");
    // Besuch ohne Wegepauschale: Frage. Mit jeder eigenen Ziffer der KV: still
    $regel = array_column($d['regeln'], null, 'kennung')['ebm-besuch-weg'] ?? null;
    check(isset($fragen($pat('01410'))['ebm-besuch-weg']) === ($regel !== null), "$l: Besuch ohne Wegepauschale");
    if ($regel !== null) { check($regel['an'] === !in_array($l, ['BW', 'SH', 'SN'], true), "$l: aus nur, wo die KV die Pauschale selbst dazusetzt"); foreach ($regel['wenn']['hat_nicht'] as $z) check(!isset($fragen($pat("01410 $z"))['ebm-besuch-weg']), "$l: $z ist eine Wegepauschale"); $weg[$l] = $regel['wenn']['hat_nicht']; }
    // Nur Video: Kennzeichen, wo die KV es nennt
    $v = isset(array_column($d['regeln'], null, 'kennung')['ebm-video-kennzeichen']); check(isset($fragen($pat('01450', 'video'))['ebm-video-kennzeichen']) === $v && !isset($fragen($pat('01450 88220', 'video'))['ebm-video-kennzeichen']), "$l: Kennzeichen für Video");
    if ($l !== 'BW') { check(Regelwerk::ab('kv') === [] && Regelwerk::kv('2026-4') === null, "$l: ohne Zuschläge rechnet nichts"); check(str_contains(Zuschlaege::ohneKv(), 'noch keine Zuschläge') && str_contains(Zuschlaege::ohneKv(), (string)strstr($d['name'], ',', true)), "$l: " . Zuschlaege::ohneKv()); }
    check(Regelwerk::ab('hzv') === [], "$l: ohne Zusatzinhalte keine HZV");
}
// Dieselbe Ziffer, je KV ein anderer Betrag; eine Nummer kann anderswo etwas anderes heißen
$preis = static function (string $l, string $z) use ($kvs): ?float { return $kvs[$l]['preise'][$z][0]['betrag'] ?? null; };
check($preis('RP', '40220') !== $preis('HE', '40220') && $preis('NI', '40220') !== $preis('BE', '40220') && $preis('HH', '40220') === null && !in_array('40220', $weg['HH'], true) && !in_array('97234', $weg['RP'], true), 'Wegepauschalen je KV');
foreach (['NW-WL', 'MV', 'SL'] as $l) check(!isset($weg[$l]) && in_array('Wegepauschalen', array_column($kvs[$l]['nicht'], 0), true), "$l: Lücke steht im Paket");
// Heimbesuch: in Thüringen mit H, in Baden-Württemberg mit P oder H
$setzen('BW'); foreach (['01410' => true, '01410P' => false, '01410H' => false] as $z => $soll) check(isset($fragen($pat((string)$z, 'besuch', ['heim' => true]))['ebm-heim-kennzeichen']) === $soll, "Baden-Württemberg, Heimbesuch $z");
$setzen('TH'); $heim = ['heim' => true]; check(isset($fragen($pat('01410 97301', 'besuch', $heim))['ebm-heim-kennzeichen']) && !isset($fragen($pat('01410H 97301', 'besuch', $heim))['ebm-heim-kennzeichen']), 'Thüringen: H beim Heimbesuch');

// ---- Zwei KVen in Nordrhein-Westfalen: ohne Wahl gilt keine, und das steht da
praxis('NW', 'Nordrhein-Westfalen'); Einst::weg('kv_bezirk');
check(Pakete::bezirke('NW', 'hausarzt') === ['NW-NO' => 'KV Nordrhein', 'NW-WL' => 'KV Westfalen-Lippe'] && Pakete::bezirke('HE', 'hausarzt') === [] && Pakete::bezirke('', 'hausarzt') === [], 'zur Wahl stehen beide');
check(Einst::kvOffen() && Einst::kvLand() === 'NW' && !isset($fragen($pat('01410'))['ebm-besuch-weg']) && str_contains(Zuschlaege::ohneKv(), 'noch keine KV gewählt'), 'ohne Wahl gilt keine');
check(str_contains(Ansicht::zusatz('/'), 'noch keine KV gewählt') && str_contains(Ansicht::zusatz('/'), '/auswertung/einstellungen'), 'Hinweis auf der Übersicht');
$m = new ReflectionMethod(EinstAnsicht::class, 'pakete'); $seite = static fn(): string => $m->invoke(null, $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', ['PRAXISHERZ_CSRF' => str_repeat('c', 64)], sys_get_temp_dir(), sys_get_temp_dir()), new Gruppen());
check(substr_count($seite(), '<option value="NW-') === 2 && str_contains($seite(), '2 KVen mit eigenen Ziffern') && !str_contains($seite(), 'KV Nordrhein, Hausarzt'), 'Auswahl in den Einstellungen');
Einst::kvSetzen('NW-NO'); check(Einst::kvLand() === 'NW-NO' && isset($fragen($pat('01410'))['ebm-besuch-weg']) && str_contains($seite(), '<option value="NW-NO" selected>') && str_contains($seite(), 'KV Nordrhein, Hausarzt') && !str_contains(Ansicht::zusatz('/'), 'keine KV gewählt'), 'Nordrhein gewählt');
Einst::kvSetzen('NW-WL'); check(!isset($fragen($pat('01410'))['ebm-besuch-weg']) && isset(Regelwerk::ziffern()['88230']), 'Westfalen-Lippe gewählt');
scheitert(static fn() => Einst::kvSetzen('NW-XX'), 'unbekannte KV'); praxis('HE', 'Hessen'); check(Einst::kvLand() === 'HE' && !str_contains($seite(), 'name="kv"'), 'nach dem Umzug zählt die alte Wahl nicht');
scheitert(static fn() => Einst::kvSetzen('NW-NO'), 'KV eines anderen Landes');
echo "Auswertung, kv-laender: ok\n";
