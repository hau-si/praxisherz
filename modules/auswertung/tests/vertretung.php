<?php
declare(strict_types=1);
// Vertretungspatient: kein DMP, keine Einladung, kein H zur Chronikerziffer, keine Frage nach der HZV-Teilnahme, kein Vorschlag zu Vorsorge oder Impfung. Alles andere bleibt. Setzen und Zurücknehmen auf der Seite des Patienten. Alles erfunden. Heute ist Dienstag, 12.01.2027.
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, vertretung');
require __DIR__ . '/beispiel-dmp.php';
use PraxisherzAuswertung\{Auslassen, ChronikerListe, Dmp, DmpAnsicht, DmpDaten, Hinweise, Listenzahlen, Patienten, PatientenAnsicht, Personen, Qualifikationen, Regelwerk, Uebergabe};

// ---- Welche Fragen gehören der eigenen Praxis? In allen mitgelieferten Paketen nachgesehen
$sache = []; $bleibt = []; $anbieten = [];
foreach (array_merge(...array_map(static fn(string $o): array => [...glob("$o/*/hausarzt/*.json"), ...glob("$o/*/*/hausarzt/*.json"), ...glob("$o/*/*/*/hausarzt/*.json")], [dirname(__DIR__) . '/pakete', AW_ZUSATZ])) as $f) foreach (json_decode((string)file_get_contents($f), true)['regeln'] ?? [] as $r) {
    if (!isset($r['art'])) continue; if ($r['art'] === 'moeglich' && preg_match('/Ansprechen|Früherkennung|[Vv]orsorge|gewünscht/u', $r['frage']) === 1) $anbieten[$r['kennung']] = true;
    $h = ['kennung' => $r['kennung'], 'art' => $r['art'], 'ziffern' => $r['um'] ?? []]; if (Auslassen::sacheDerPraxis($h)) $sache[$r['kennung']] = true; else $bleibt[$r['kennung']] = [$r['bereich'], $r['um'] ?? []];
}
$sache = array_keys($sache); sort($sache);
$vorsorge = array_values(array_filter($sache, static fn(string $x): bool => preg_match('/(-gu|haut|darm|mann-|aorta|lunge|jugend|-frueh|copd|^impf)/', $x) === 1));
check(array_values(array_diff($sache, $vorsorge)) === ['chroniker-kontakt-aok', 'chroniker-kontakt-drei', 'chroniker-kontakt-h', 'chroniker-kontakt-persoenlich', 'chroniker-nicht-da', 'dmp-frage', 'ebm-chroniker-h-fehlt', 'ebm-chroniker-h-weiter', 'ebm-chroniker-wechsel', 'ebm-chroniker-zwei-h', 'hzv-kandidat'], 'entfällt: ' . json_encode($sache));
foreach (['hzv-chroniker-fehlt', 'ebm-chroniker-fehlt', 'hzv-nicht-da'] as $x) check(isset($bleibt[$x]), "bleibt auch zur Vertretung: $x");
foreach ($bleibt as $n => [$bereich, $um]) check($bereich !== 'DMP' && !array_intersect($um, ['03220H', '03221H']), "Kommt eine neue Frage nach DMP oder H dazu, muss Auslassen::sacheDerPraxis sie kennen: $n");

check(!array_diff(['ebm-darm-beratung', 'ebm-darm-test', 'ebm-gu-35', 'ebm-gu-18', 'ebm-haut', 'ebm-mann-45', 'ebm-aorta', 'ebm-aorta-ultraschall', 'ebm-lunge', 'hzv-gu', 'hzv-haut', 'hzv-aok-haut', 'hzv-ek-haut', 'hzv-darm-beratung', 'hzv-jugend', 'impf-mit-60-zoster', 'impf-grippe-wieder'], $vorsorge), 'Vorsorge entfällt: ' . json_encode($vorsorge));
foreach ($anbieten as $n => $_) check(in_array($n, $vorsorge, true), "Kommt ein neuer Vorschlag zu Vorsorge oder Impfung dazu, muss Auslassen::sacheDerPraxis ihn kennen: $n");
foreach (['ebm-gu-frueh', 'ebm-gu-haut', 'ebm-hepatitis', 'hzv-gu-oft', 'hzv-gu-zuschlag', 'ebm-alter-vorsorge', 'impf-zoster-zweite', 'impf-hpv-weiter', 'impf-kind-grund', 'impf-fsme-dritte', 'ebm-plan-moeglich'] as $x) check(isset($bleibt[$x]), "schon Erbrachtes und hier Begonnenes bleibt: $x");

// ---- Dieselbe Praxis, einmal eigen, einmal zur Vertretung
[$k, $dir, $senden] = aw_dmp('2027-01-12'); mkdir("$dir/eingang"); PraxisherzPatienten::$meldungen = "$dir/eingang";
$arzt = Qualifikationen::speichern('', ['name' => 'Dr. Erika Beispiel']); Qualifikationen::speichern($arzt, ['name' => 'Dr. Erika Beispiel', 'mit_liste' => '1', 'q' => ['dmp_lunge' => ['kv' => '1'], 'dmp_khk' => ['kv' => '1'], 'dmp_dm2' => ['kv' => '1']]]);
$da = ['2026-05-05', '2026-08-04', '2026-11-10']; $dx = static fn(string $c): array => ['2026-2' => [$c], '2026-3' => [$c], '2026-4' => [$c], '2027-1' => [$c]];
$stamm = aw_pat('61703', [], $dx('E11.90'), [], $da); foreach ($stamm['faelle'] as &$x) $x['l'][0][2] = ['03003', '03220']; unset($x);      // sonst regelmäßig da, jetzt noch nicht
$oft = aw_pat('61815', [], $dx('I10.90'), ['I10.90'], [...$da, '2027-01-07'], ['kasse_hzv' => true]); foreach ([0, 1, 2] as $i) $oft['faelle'][$i]['l'][0][2] = ['03003', '03220'];      // oft da, aber nicht in der HZV; 03220 fehlt noch
$senden([
    aw_pat('61204', [], $dx('J45.0'), [], [...$da, '2027-01-07']),                                   // Kandidat
    aw_pat('61377', [], ['2027-1' => ['E11.90']], [], ['2027-01-07']),                              // neu hier: Frage nach dem H
    aw_pat('61410', [aw_doku('khk', '2026-4')], $dx('I25.10'), [], [...$da, '2027-01-07']),          // im DMP, dran
    aw_pat('61522', [aw_doku('dm2', '2026-4'), aw_doku('dm2', '2027-1', ['stand' => 'fertig', 'quittung' => null])], $dx('E11.90'), [], [...$da, '2027-01-07']),    // schon dokumentiert, noch nicht verschickt
    $stamm,
    $oft,
], '2027-01-11'); $q = '2027-1'; $n = static fn(string $nr): string => (string)Patienten::zurNummerDmp($k, $nr);
$regeln = static fn(string $nr, string $teil = 'offen'): array => array_column(Patienten::treffer($k, $q)[$n($nr)][$teil] ?? [], 'kennung');
$setze = static function (string $nr, bool $an) use ($dir): void { (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec('UPDATE patienten SET vertretung = ' . (int)$an . " WHERE nummer = '$nr'"); aw_frisch(); };
$vor = ['f' => array_map($regeln, ['61204', '61377', '61410', '61703']), 'z' => DmpDaten::zahlen($k), 'ab' => aw_zeile($k, '61522')['kacheln'], 'pruef' => Auslassen::pruefwert(), 'chr' => count(ChronikerListe::gruppen($k, $q)['weg'])];
check(in_array('dmp-frage', $vor['f'][0], true) && in_array('ebm-chroniker-wechsel', $vor['f'][1], true) && $vor['f'][3] === ['chroniker-kontakt-drei'] && $vor['ab'] === ['ab'] && $vor['z']['dmp-kandidaten'] >= 1 && aw_zeile($k, '61410') !== null && Dmp::merkmal($k, '61410') !== null, 'vorher: ' . json_encode($vor));
check(array_intersect($vorsorge, $vor['f'][0]) !== [], 'vorher fragt sie nach der Vorsorge: ' . json_encode($vor['f'][0]));
$hzv = $regeln('61815'); check(in_array('hzv-kandidat', $hzv, true) && in_array('ebm-chroniker-fehlt', $hzv, true) && in_array('ebm-gu-35', $hzv, true), 'oft da, nicht in der HZV: ' . json_encode($hzv));
foreach (['61204', '61377', '61410', '61522', '61703', '61815'] as $nr) $setze($nr, true);
check($regeln('61815') === array_values(array_diff($hzv, $sache)) && in_array('ebm-chroniker-fehlt', $regeln('61815'), true), 'zur Vertretung: keine Frage nach der HZV-Teilnahme, keine Vorsorge; die Chronikerziffer ohne H bleibt: ' . json_encode($regeln('61815')));
check(array_filter([...$regeln('61204'), ...$regeln('61377'), ...$regeln('61703')], static fn(string $x): bool => in_array($x, $sache, true)) === [] && !array_intersect(['ebm-chroniker-neu', 'ebm-chroniker-neu-zwei'], $regeln('61377')), 'keine davon mehr');
check(array_values(array_diff($vor['f'][0], $sache)) === $regeln('61204') && array_values(array_diff($vor['f'][2], $sache)) === $regeln('61410'), 'alle anderen Fragen bleiben');
$z = DmpDaten::zahlen($k); $x = DmpDaten::alle($k); check($z['dmp-kandidaten'] === 0 && $z['dmp-ohne-termin'] === 0 && $x['kandidaten'] === [] && $x['offen'] === 0, 'DMP ist leer: ' . json_encode($z));
check(aw_zeile($k, '61410') === null && Dmp::merkmal($k, '61410') === null && Dmp::merkmal($k, '61204') === null && DmpAnsicht::karte($k, $n('61204')) === '' && DmpAnsicht::karte($k, $n('61522')) === '', 'weder Zeile noch Merkmal noch Karte');
$y = aw_zeile($k, '61522'); check($z['dmp-versand'] === $vor['z']['dmp-versand'] && $y['kacheln'] === ['ab'] && !$y['dokumentieren'] && $y['naechstes'] === null && DmpDaten::filtern([$y], ['weg' => true, 's' => 'alle']) === [] && DmpDaten::filtern([$y], ['r' => 'ab']) === [$y], 'schon Dokumentiertes wird noch abgeschickt');
check(count(ChronikerListe::gruppen($k, $q)['weg']) < $vor['chr'], 'nicht mehr auf der Chronikerliste'); check(Auslassen::pruefwert() !== $vor['pruef'], 'gemerkte Zahlen gelten nicht mehr');
Auslassen::$auch = true; Patienten::zuruecksetzen(); Auslassen::$auch = true; check(!array_intersect($regeln('61204'), $sache), 'auch „Ansehen“ holt sie nicht zurück'); aw_frisch();
file_put_contents("$dir/ap/erinnerung-anlaesse.json", json_encode(['format' => 1, 'anlaesse' => [['id' => 7, 'name' => 'Kontrolle']]]));
check(str_contains(scheitert(static fn() => Uebergabe::schicken($k, [$n('61204')], 'recall', 7, 'Carla'), 'nicht in den Recall'), '1 zur Vertretung hier'), 'Übergabe an den Recall nennt den Grund');
foreach (['61204', '61377', '61410', '61522', '61703', '61815'] as $nr) $setze($nr, false);
check($regeln('61815') === $hzv, 'zurückgenommen: Die Frage nach der HZV steht wieder da');
check(array_map($regeln, ['61204', '61377', '61410', '61703']) === $vor['f'] && DmpDaten::zahlen($k) === $vor['z'] && Auslassen::pruefwert() === $vor['pruef'], 'zurückgenommen: alles wie vorher');

// ---- Klick auf der Seite des Patienten: melden, nie selbst schreiben; veraltete Seite und fremde Kennung ohne Wirkung
PraxisherzAuswertung\Ansicht::$r = ['patienten' => true, 'dmp' => true, 'admin' => false, 'ansehen' => true, 'betraege' => false, 'einlesen' => false]; PraxisherzAuswertung\Ansicht::$patienten = true; $p = $n('61204');
$seite = static fn(): string => PatientenAnsicht::seite($k, ['q' => $q, 'b' => 'quartal', 'p' => $p]);
$form = static function (string $h): array { preg_match('~name="aktion" value="vertretung">.*?</form>~s', $h, $m); preg_match_all('~name="([a-z]+)" value="([^"]*)"~', $m[0] ?? '', $x); return array_combine($x[1], $x[2]) + ['html' => $m[0] ?? '']; };
$h = $seite(); $f = $form($h); check(($f['an'] ?? '') === '1' && $f['p'] === $p && str_contains($f['html'], 'data-frage="Als Vertretung markieren?"') && !str_contains($f['html'], '61204'), 'Knopf mit Rückfrage: ' . json_encode($f));
$tun = static fn(array $in): string => PatientenAnsicht::vertretungSetzen($k, $in, 'Carla'); $eingang = static fn(): array => glob("$dir/eingang/*.json") ?: [];
foreach ([['p' => str_repeat('0', 20)], ['p' => 'x'], ['an' => '2'], ['wer' => str_repeat('0', 16)], ['wer' => '']] as $falsch) scheitert(static fn() => $tun($falsch + $f), 'abgelehnt: ' . json_encode($falsch)); check($eingang() === [], 'nichts gemeldet');
check($tun($f) === 'Als Vertretungspatient markiert.', 'gesetzt'); $m = json_decode((string)file_get_contents($eingang()[0]), true);
check(count($eingang()) === 1 && $m['vertretung'] === true && $m['nur_nummer'] === true && $m['patient']['nummer'] === '61204' && $m['wer'] === 'Carla' && !isset($m['anlegen']), 'Meldung an die Basis: ' . json_encode($m));
// Die Basis hat sie noch nicht übernommen: Die Seite stimmt trotzdem schon
aw_frisch(); $h = $seite(); $f = $form($h); check(Auslassen::vertretung('61204') && ($f['an'] ?? '') === '0' && !str_contains($f['html'], 'data-frage') && str_contains($h, '<strong>Vertretungspatient.</strong>') && !str_contains($h, 'id="dmp"'), 'Hinweis und Zurücknehmen mit einem Klick');
check($tun($f) === 'Zurückgenommen: kein Vertretungspatient mehr.' && !Auslassen::vertretung('61204') && $tun($f) === 'War schon zurückgenommen.' && count($eingang()) === 2, 'zurückgenommen, die letzte Meldung gilt');
// Die Basis nimmt eine Meldung nicht an (andere Nummer, Fehler): Dann steht hier nicht, es sei gesetzt. Beide Richtungen
$weg = static function () use ($dir): void { exec('(sleep 0.4; rm -f ' . escapeshellarg("$dir/eingang") . '/zz*.json $(ls -t ' . escapeshellarg("$dir/eingang") . '/*.json | head -1)) >/dev/null 2>&1 &'); };
$da = array_map(static fn(string $x): array => [$x, (string)file_get_contents($x)], $eingang()); array_map(unlink(...), $eingang()); aw_frisch();
foreach ([true, false] as $an) { $setze('61204', !$an); $f = $form($seite()); $weg(); check(str_contains(scheitert(static fn() => $tun($f), 'abgelehnt'), 'nicht geklappt') && Auslassen::vertretung('61204') === !$an && $eingang() === [], 'abgelehnt: ' . json_encode($an)); }
$setze('61204', false); foreach ($da as [$x, $t]) file_put_contents($x, $t); aw_frisch();
// Der Dienst der Basis übernimmt beide der Reihe nach
$v = Praxisherz\Core\Verzeichnis::class; $v::$nurLesen = false; $v::$besitzerVon = static fn(): string => 'auswertung'; $v::meldungen(['auswertung']); $rid = (int)$v::nachPatientennummer('61204')['rid'];
check($eingang() === [] && array_column(array_slice($v::verlauf($rid), 0, 2), 'text') === ['Vertretungspatient zurückgenommen', 'Als Vertretungspatient markiert'], 'Verlauf im Verzeichnis: ' . json_encode($v::verlauf($rid))); $v::$nurLesen = true;
// ---- HZV bei einer anderen Praxis: Die Warnung braucht keine Marke, die Angabe von Hand geht vor dem Stand aus T2med
$v::$nurLesen = false; $v::$quartal = '2027-1'; $db = static fn(string $s) => (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec($s); $aok = 'AOK_BY_HZV'; $jetzt = ['2027-01-07'];
$tausch = static fn(array $p, string $b, array $z, string $w = '', string $schein = 'eigen'): array => ['faelle' => [['q' => '2027-1', 'b' => $b, 'v' => $w, 'l' => [['2027-01-07', 1, $z, 'persoenlich']], 'd' => [], 'gesichert' => false] + ($b === 'ebm' ? ['schein' => $schein] : [])]] + $p;
$hz = static fn(string $nr, string $stand = 'vertretung', string $w = '2027-1'): array => aw_pat($nr, [], [], [], $jetzt, ['hzv' => [['AOK_BY_HZV', $stand, $w]]]);
$leute = [$tausch($hz('61204'), 'ebm', ['03003', '03230']), $tausch($hz('61377'), 'ebm', ['03003'], '', 'notfall'), $tausch($hz('61410'), 'hzv', ['0000'], $aok), $tausch($hz('61522'), 'ebm', ['01648']), aw_pat('61703', [], [], [], $jetzt)];
$senden($leute, '2027-01-11'); aw_frisch(); $f = static fn(string $nr, string $w = '2027-1'): array => array_values(array_filter(array_column(Patienten::treffer($k, $w)[$n($nr)]['offen'] ?? [], null, 'kennung'), static fn(array $h): bool => str_starts_with($h['kennung'], 'hzv-vertretung-') || $h['kennung'] === 'hzv-kranz-kv'));
$arten = static fn(string $nr, string $w = '2027-1'): array => array_column($f($nr, $w), 'kennung');
check($arten('61204') === ['hzv-vertretung-vergessen'] && !Auslassen::vertretung('61204') && $f('61204')[0]['ziffern'] === ['03003', '03230'] && $f('61204')[0]['fuer'] === $aok && $f('61204')[0]['wichtigkeit'] === 0, 'eine Warnung mit Ziffern und Vertrag, ohne Marke: ' . json_encode($f('61204')));
check($arten('61377') === [] && $arten('61522') === [] && $arten('61703') === [], 'Notfallschein, Ziffer außerhalb des Kranzes, nichts bekannt: still'); check($arten('61410') === ['hzv-vertretung-fehlt'], 'aktiviert: nur noch die Vertreterpauschale');
check(PatientenAnsicht::warnungen($k, '2027-1') === 1, 'gezählt: ' . PatientenAnsicht::warnungen($k, '2027-1')); $x = array_column(Hinweise::liste(["patienten" => true, "einlesen" => false, "admin" => false, "dmp" => false], "/auswertung", ["an" => false, "hinweise" => "x"]), null, 'titel'); check(($x['HZV-Vertretung vergessen?']['stufe'] ?? '') === 'err' && $x['HZV-Vertretung vergessen?']['zahl'] === 1 && array_key_first($x) === 'HZV-Vertretung vergessen?', 'Hinweis des Moduls rot und zuerst: ' . json_encode($x));
$p = $n('61204'); $h = $seite(); check(str_contains($h, 'aw-warnt') && str_contains($h, 'In T2med beim Patienten die HZV-Vertretung aktivieren, falls noch nicht geschehen. Dort eintragen, was zur Vertretung gehört (0000') && str_contains($h, 'AOK Bayern') && str_contains($h, 'Als Vertretungspatient markieren') && str_contains($h, 'müssen Sie trotzdem selbst aktivieren') && !str_contains($h, 'style="') && strpos($h, 'aw-warnt') === strpos($h, 'aw-punkt') + 9, 'rot, zuerst, mit dem, was zu tun ist, und einem Klick zum Markieren');
$l = PatientenAnsicht::seite($k, ['q' => $q, 'b' => 'tag']); check(str_contains($l, 'Warnung · HZV-Vertretung vergessen?'), 'auch unter „Letzter Tag“');
[$x] = (new ReflectionMethod(PraxisherzAuswertung\Fenster::class, 'abschnitte'))->invoke(null, Patienten::treffer($k, $q)[$p]['offen']); check($x[0]['titel'] === 'Warnung' && $x[0]['zeilen'] === [['art' => $x[0]['zeilen'][0]['art'], 'marke' => 'Warnung', 'ziffer' => '', 'text' => 'HZV-Vertretung vergessen? KV-Ziffern gehören in die HZV?']], 'Fenster am PC: zuerst: ' . json_encode($x));
// Markieren, dann die Angabe von Hand
$setze('61204', true); $h = $seite(); check(str_contains($h, 'HZV bei anderem Arzt') && str_contains($h, '(laut T2med)') && preg_match_all('~name="hzv" value="~', $h) >= 8 && $arten('61204') === ['hzv-vertretung-vergessen'], 'vorbelegt mit Herkunft');
$f0 = $form($h); $wen = '61204'; $hand = static function (string $w) use ($k, &$f0): string { return PatientenAnsicht::vertretungSetzen($k, ['an' => 'hzv', 'hzv' => $w, 'war' => Auslassen::hzv($GLOBALS['wen'])[0]] + $f0, 'Carla'); }; scheitert(static fn() => $hand('GIBTS_NICHT'), 'Vertrag unbekannt');
$gleich = static function (string $w) use ($hand, $v, $eingang): void { $hand($w); $v::$nurLesen = false; $v::meldungen(['auswertung']); check($eingang() === [], 'übernommen'); aw_frisch(); };
$gleich('nein'); check($arten('61204') === [] && Auslassen::hzv('61204') === ['nein', '2027-1'], '„nein“ geht vor T2med'); check($hand('nein') === 'Steht schon so da.', 'noch einmal: nichts');
$senden($leute, '2027-01-12', AW_KANN, true, false); aw_frisch(); check(Auslassen::hzv('61204') === ['nein', '2027-1'] && $arten('61204') === [], 'eine neue Lieferung überschreibt die Angabe nicht');
$gleich('TK_HZV'); check($arten('61204') === ['hzv-vertretung-vergessen'] && $f('61204')[0]['fuer'] === 'TK_HZV' && str_contains($seite(), 'Techniker (TK)'), 'anderer Vertrag von Hand');
$gleich(''); check($f('61204')[0]['fuer'] === $aok, 'zurückgenommen: wieder laut T2med');
$wen = '61703'; $setze('61703', true); $p = $n('61703'); $f0 = $form(PatientenAnsicht::seite($k, ['q' => $q, 'b' => 'quartal', 'p' => $p])); check($arten('61703') === [], 'nur markiert: wie bisher'); $gleich($aok); check($arten('61703') === ['hzv-vertretung-vergessen'], 'nur von Hand bekannt: Warnung');
$f0 = $form(PatientenAnsicht::seite($k, ['q' => $q, 'b' => 'quartal', 'p' => $p])); PatientenAnsicht::vertretungSetzen($k, $f0, 'Carla'); $v::$nurLesen = false; $v::meldungen(['auswertung']); aw_frisch(); check(Auslassen::hzv('61703') === ['', ''] && $arten('61703') === [], 'Marke zurück: die Angabe auch');
scheitert(static fn() => $hand($aok), 'ohne Marke keine Angabe');
// Richtig geliefert: Die Warnung ist von selbst weg. Im nächsten Quartal bleibt gemerkt, was im alten galt
$leute[0] = $tausch($hz('61204'), 'hzv', ['0000', '0004'], $aok); $senden($leute, '2027-01-12', AW_KANN, true, false); aw_frisch(); check($arten('61204') === [] && PatientenAnsicht::warnungen($k, '2027-1') === 0, 'richtige Lieferung: weg');
$leute[0] = $tausch($hz('61204'), 'ebm', ['03003']); $senden($leute, '2027-01-12'); heute('2027-04-06'); $leute[0]['hzv'] = []; $senden($leute, '2027-04-05'); aw_frisch();
check($arten('61204') === ['hzv-vertretung-vergessen'] && $arten('61204', '2027-2') === [], 'nach dem Quartalswechsel: die Sicherung nennt nur den neuen Stand, gemerkt ist der alte: ' . json_encode([$arten('61204'), $arten('61204', '2027-2')]));
heute('2027-01-12'); $wen = '61204'; $p = $n('61204'); $lief = static function (array $p) use (&$leute, $senden): void { $leute[0] = $p; $senden($leute, '2027-01-12', AW_KANN, true, false); aw_frisch(); }; $kv = $tausch($hz('61204'), 'ebm', ['03003']);
// In T2med ist die Vertretung eingetragen, die Ziffern stehen trotzdem bei der KV: genauso rot, aber eine andere Frage. Nur ein neuer Agent sagt das, und nur auf Nachfrage
$lief($kv + ['vertretung' => [[$aok, '2027-1']]]); $setze('61204', true); check($arten('61204') === ['hzv-vertretung-kv'] && $f('61204')[0]['wichtigkeit'] === 0 && PatientenAnsicht::warnungen($k, '2027-1') === 1, 'eingetragen: ' . json_encode($f('61204')));
$h = $seite(); check(str_contains($h, 'aw-warnt') && str_contains($h, 'HZV-Vertretung ist eingetragen.') && str_contains($h, 'In die HZV eintragen, was zur Vertretung gehört') && !str_contains($h, 'die HZV-Vertretung aktivieren, falls'), 'sagt nicht noch einmal „aktivieren“'); check(str_contains(PatientenAnsicht::seite($k, ['q' => $q, 'b' => 'tag']), 'Warnung · HZV-Vertretung: Ziffern bei der KV?'), 'auch in der Liste');
$x = PraxisherzAuswertung\HinweisEmpfang::vorgaben(['termine']); $y = PraxisherzAuswertung\HinweisEmpfang::vorgaben(['termine', 'vertretung']); check(!isset(json_decode($x, true)['vertretung']) && json_decode($y, true)['vertretung'] === true, 'gefragt wird nur, wer es kann');
$lief($kv); check($arten('61204') === ['hzv-vertretung-vergessen'], 'nicht eingetragen');
// Der Stand lässt sich heute nicht deuten: Der gemerkte gilt weiter. Sagt T2med ausdrücklich „keine Teilnahme“, ist er weg
$lief(array_diff_key($kv, ['hzv' => 1])); check($arten('61204') === ['hzv-vertretung-vergessen'] && str_contains($seite(), 'AOK Bayern</strong> (laut T2med)'), 'Stand unbekannt'); $lief(array_diff_key($kv, ['hzv' => 1])); check($arten('61204') === ['hzv-vertretung-vergessen'], 'auch beim zweiten Mal'); $lief(['hzv' => []] + $kv); check($arten('61204') === [], 'keine Teilnahme');
// Von Hand, danach hier eingeschrieben: T2med geht vor, und die Seite fragt nach
$lief($kv); $f0 = $form($seite()); $gleich('TK_HZV'); $h = $seite(); check(str_contains($h, 'Techniker (TK)</strong> (von Hand ab 1/2027; laut T2med: AOK Bayern)'), 'Abweichung steht da'); check(str_contains($h, 'AOK Bayern (laut T2med)</button>'), 'auch an der Auswahl');
preg_match_all('~name="hzv" value="([A-Z_]+)"~', $h, $x); check($x[1] === array_values(array_intersect(array_keys($v::HZV_VERTRAEGE['BY']), $x[1])) && count($x[1]) === 8, 'Reihenfolge wie im Verzeichnis: ' . implode(' ', $x[1]));
$lief(['hzv' => [[$aok, 'aktiv', '2026-2']]] + $kv); $h = $seite(); check($arten('61204') === ['hzv-kranz-kv'] && Auslassen::hzv('61204') === ['TK_HZV', '2027-1'] && str_contains($h, 'Laut T2med ist er aber bei Ihnen in der HZV (AOK Bayern)') && str_contains($h, 'gilt hier nicht'), 'eingeschrieben seit einem früheren Quartal: ' . json_encode($arten('61204')));
// Zwei Arbeitsplätze, fehlendes Feld: nichts überschreiben
foreach ([['war' => ''], ['war' => 'nein'], ['hzv' => null], ['war' => null]] as $x) check(str_contains(scheitert(static fn() => PatientenAnsicht::vertretungSetzen($k, $x + ['an' => 'hzv', 'hzv' => '', 'war' => 'TK_HZV'] + $f0, 'Carla'), 'veraltet: ' . json_encode($x)), 'neu laden') && Auslassen::hzv('61204')[0] === 'TK_HZV' && $eingang() === [], 'nichts geändert');
// Das nächste Quartal: Was von Hand für das vorige galt, überdeckt nicht, was T2med jetzt sagt
$alt = ['q' => '2026-4', 'b' => 'ebm', 'v' => '', 'l' => [['2026-11-10', 1, ['03003'], 'persoenlich']], 'd' => [], 'gesichert' => false, 'schein' => 'eigen']; $vorher = ['faelle' => [$alt], 'hzv' => [[$aok, 'vertretung', '2026-4']]] + $kv;
$gleich(''); heute('2026-12-21'); $v::$quartal = '2026-4'; $leute = [$vorher, ...array_map(static fn(array $p): array => ['faelle' => [], 'hzv' => []] + $p, array_slice($leute, 1))]; $senden($leute, '2026-12-20', AW_KANN, true, true); $q = '2026-4'; check($arten('61204', $q) === ['hzv-vertretung-vergessen'], 'viertes Quartal: ' . json_encode($arten('61204', $q))); $f0 = $form($seite()); $gleich('nein'); check(Auslassen::hzv('61204') === ['nein', '2026-4'] && $arten('61204', $q) === [], 'von Hand nein');
heute('2027-01-20'); $v::$quartal = '2027-1'; $leute[0] = ['faelle' => [...$kv['faelle'], $alt]] + $kv; $senden($leute, '2027-01-19', AW_KANN, true, true); $q = '2027-1'; check($arten('61204') === ['hzv-vertretung-vergessen'] && $arten('61204', '2026-4') === [], 'neues Quartal: T2med gilt, im alten weiter die Angabe von Hand: ' . json_encode([$arten('61204'), $arten('61204', '2026-4')]));
$h = $seite(); check(str_contains($h, 'AOK Bayern</strong> (laut T2med; von Hand 4/2026: nein)'), 'beides steht da'); $f0 = $form($h); $gleich('nein'); check(Auslassen::hzv('61204') === ['nein', '2027-1'] && $arten('61204') === [], 'noch einmal „nein“ gilt ab jetzt'); $gleich('');
// Das vorige Quartal zählt mit, bis seine Abrechnung abgeschickt ist
$rot = static fn(): array => array_values(array_filter(Hinweise::liste(['patienten' => true, 'einlesen' => false, 'admin' => false, 'dmp' => false], '/auswertung', ['an' => false, 'hinweise' => 'x']), static fn(array $h): bool => $h['titel'] === 'HZV-Vertretung vergessen?')); $x = $rot();
check(count($x) === 2 && str_contains($x[0]['text'], '(1. Quartal 2027)') && str_contains($x[1]['text'], '(4. Quartal 2026)') && str_contains($x[1]['link'], 'q=2026-4') && $x[1]['stufe'] === 'err', 'beide Quartale: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
PraxisherzAuswertung\Abgabe::setzen('2026-4', true, 'Carla'); aw_frisch(); $x = $rot(); check(count($x) === 1 && !str_contains($x[0]['text'], 'Quartal 20'), 'abgeschickt: nur noch das laufende: ' . json_encode($x, JSON_UNESCAPED_UNICODE)); PraxisherzAuswertung\Abgabe::setzen('2026-4', false, 'Carla'); aw_frisch();
heute('2027-01-12'); $q = '2027-1'; $v::$quartal = '2027-1'; $setze('61204', false); $p = $n('61204'); $v::$nurLesen = true;
// Ohne Geburtsdatum im Verzeichnis ist nicht sicher, wer das ist: kein Knopf. Und nichts, solange der Ordner fehlt
rmdir("$dir/eingang"); $f = $form($seite()); check(str_contains(scheitert(static fn() => $tun($f), 'ohne Ordner'), 'nicht erreichbar'), 'ohne Verbindung eine klare Meldung');
(new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET geburt = '' WHERE nummer = '61204'"); aw_frisch(); check($form($seite())['html'] === '', 'ohne Geburtsdatum kein Knopf');
echo "vertretung ok\n";
