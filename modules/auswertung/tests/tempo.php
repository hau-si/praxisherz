<?php
declare(strict_types=1);
// Tempo: Was sich nicht geändert hat, wird nicht noch einmal gerechnet – und nie eine alte Zahl gezeigt. Jede Seite muss mit und ohne Zwischenspeicher genau gleich sein; jeder Zwischenspeicher muss mit jeder Änderung verfallen. Alles erfunden.
if (($argv[1] ?? '') === 'seite') {      // ein Aufruf in einem eigenen Prozess wie im Betrieb
    [, , $dir, $pfad, $aus, $post] = $argv; $t0 = hrtime(true); date_default_timezone_set('Europe/Berlin');
    parse_str((string)parse_url($pfad, PHP_URL_QUERY), $_GET); parse_str($post, $_POST);
    $_SERVER = ['REQUEST_METHOD' => $post === '' ? 'GET' : 'POST', 'REQUEST_URI' => '/auswertung' . $pfad, 'PRAXISHERZ_PFAD' => '/auswertung', 'PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_NAME' => 'Erika', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_RECHTE' => '', 'PRAXISHERZ_CSRF' => str_repeat('c', 64),
        'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['t2med_zahlen' => ['an' => true, 'da' => true, 'marke' => '', 'hinweise' => 'platz-t2med-vorschau', 'rechnungen' => 'platz-t2med-vorschau']])), 'PRAXISHERZ_MENUE' => rawurlencode('{"apps":{"/auswertung/":"Auswertung"},"ids":{"/auswertung/":"auswertung"}}')] + $_SERVER;
    require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php'; require_once dirname(__DIR__) . '/src/bootstrap.php';
    PraxisherzAuswertung\Bogenangaben::$austausch = "$dir/bogen"; PraxisherzAuswertung\Termine::$austausch = "$dir/kalender"; PraxisherzAuswertung\Merken::$aus = $aus === '1';
    $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', $_SERVER, "$dir/verb", "$dir/schluessel");
    register_shutdown_function(static function () use ($t0): void { echo "\n@@" . json_encode(['code' => http_response_code() ?: 200, 'ort' => $GLOBALS['aw_ort'] ?? '', 'ms' => (hrtime(true) - $t0) / 1e6]); });
    require dirname(__DIR__) . '/public/index.php';
    exit;
}
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, tempo');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-erfahrung.php';
require __DIR__ . '/beispiel-gross.php';
use PraxisherzAuswertung\{Angaben, Ansicht, Auslassen, Bogenangaben, Einst, Listenzahlen, Marken, Merken, Pakete, Patienten, Pruefliste, Qualifikationen, Quartal, RegelEinst, Regelstand, Regelwerk, Speicher, Termine, ZifferAus, Zuschlaege};

heute('2026-12-18'); $dir = einrichten(); $wurzel = dirname(__DIR__, 3); foreach (['patienten', 'bogen', 'kalender', 'fluechtig', 'fluechtig/daten', 'ap'] as $o) mkdir("$dir/$o", 0700);
file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); putenv("PRAXISHERZ_FLUECHTIG=$dir/fluechtig");
file_put_contents("$dir/verb/auswertung.json", (string)json_encode(['arbeitsplatz' => ['ordner' => "$dir/ap"], 'zeiten' => ['feiertage' => ['land' => 'BY', 'land_name' => 'Bayern', 'tage' => []]]]));
Bogenangaben::$austausch = "$dir/bogen"; Termine::$austausch = "$dir/kalender"; $k = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); $GLOBALS['aw_test_modul'] = $k;
const LEUTE = 420;
$leute = aw_gross($k, $dir, LEUTE, 6, 60); $q = Quartal::laufend(); $bild = "$dir/fluechtig/daten";
/** @return array{html:string, code:int, ort:string, ms:float} */
$los = static function (string $pfad, bool $aus = false, string $post = '') use ($dir, $wurzel): array {
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', "open_basedir=$dir:$wurzel", __FILE__, 'seite', $dir, $pfad, $aus ? '1' : '0', $post], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null, ['PRAXISHERZ_FRISTEN_DATEI' => "$dir/fristen.json", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_REGELPAKETE_BESTAND' => (string)getenv('PRAXISHERZ_REGELPAKETE_BESTAND'), 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PRAXISHERZ_AUSWERTUNG_JETZT' => (string)getenv('PRAXISHERZ_AUSWERTUNG_JETZT'), 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_FLUECHTIG' => "$dir/fluechtig"]);
    return [$p, $r, $pfad];
};
$fertig = static function (array $x): array {
    [$p, $r, $pfad] = $x; $a = (string)stream_get_contents($r[1]); $f = (string)stream_get_contents($r[2]); proc_close($p); Merken::verwerfen(); check($f === '', "$pfad: $f");
    [$html, $rest] = explode("\n@@", $a . "\n@@{}"); return ['html' => $html] + (array)json_decode($rest, true) + ['code' => 0, 'ort' => '', 'ms' => 0.0];
};
$seite = static fn(string $pfad, bool $aus = false, string $post = ''): array => $fertig($los($pfad, $aus, $post));
/** Mit und ohne Zwischenspeicher, nebeneinander */
$selbe = static function (string $u, string $was = '') use ($los, $fertig): array { [$x, $y] = [$los($u), $los($u, true)]; [$a, $b] = [$fertig($x), $fertig($y)]; check($a['code'] === 200 && strlen($a['html']) > 20 && $a['html'] === $b['html'], "$was$u: mit ($a[code], " . strlen($a['html']) . ") und ohne Zwischenspeicher ($b[code], " . strlen($b['html']) . ') gleich'); return $a; };
$drin = static function () use ($dir): PDO { return new PDO("sqlite:$dir/daten/patient/patient.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); };
$pakete = static fn(): array => $drin()->query('SELECT name, pruef FROM paket ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
/** Dasselbe einmal mit und einmal ganz ohne Zwischenspeicher, von vorn */
$beides = static function (callable $f): array { $aus = []; foreach ([false, true] as $x) { Patienten::zuruecksetzen(); Merken::$aus = $x; $aus[] = json_encode($f(), JSON_THROW_ON_ERROR); } Merken::$aus = false; Patienten::zuruecksetzen(); return $aus; };
$gleich = static function (string $was) use ($beides, $k, $q): string { [$a, $b] = $beides(static fn(): array => [Patienten::treffer($k, $q), Patienten::treffer($k, Quartal::minus($q, 1)), Patienten::neu($k, $q, 'neu-x'), array_map(static fn(array $p): array => $p, iterator_to_array(Patienten::jeder($k))), Patienten::termine($k), Listenzahlen::daten($k), Pruefliste::summen($k, $q)]); check($a === $b, "$was: mit und ohne Pakete gleich"); return $a; };

// ---- Ablage: Patienten nur verschlüsselt in ihrer Datei, im flüchtigen Ordner nur die mitgelieferten Regeln
$p = $pakete(); check(isset($p["fragen:$q"], $p['alle:0000'], $p['termine']) && count(array_filter(array_keys($p), static fn(string $x): bool => str_starts_with($x, "alle:"))) === 4, 'Pakete liegen da: ' . implode(' ', array_keys($p)));
$seite('/'); $f = glob("$bild/pakete-*.dat"); check(count($f) === 1 && (fileperms($f[0]) & 0777) === 0600, 'Regeln aufbereitet, nur für das Modul lesbar');
$worte = ['Beispiel 0', 'Musterfrau', 'Mustermann', aw_gross_nr(3), aw_gross_nr(17), (string)Patienten::zurNummer($k, aw_gross_nr(3))];
foreach ($worte as $w) check(!str_contains((string)file_get_contents($f[0]), $w), 'im flüchtigen Ordner nichts über Patienten: ' . $w);
foreach ([...array_slice($worte, 0, 5), 'I10.90', '"faelle"', 'ebm-chroniker'] as $w) check(!str_contains((string)file_get_contents("$dir/daten/patient/patient.db"), $w), "nicht im Klartext: $w");
check(!glob("$dir/daten/pakete-*") && !glob("$dir/daten/patient/*.dat"), 'nichts davon im Datenordner'); $toml = (string)file_get_contents(dirname(__DIR__) . '/module.toml'); check(str_contains($toml, 'exclude = ["/var/lib/praxisherz/auswertung/patient"'), 'Patienten und ihre Pakete nicht in der Datensicherung');

// ---- Alle Seiten: mit und ohne Zwischenspeicher gleich
$n = (string)array_key_first(Patienten::treffer($k, $q)); $alt = Quartal::minus($q, 1);
$alle = ["/uebersicht?q=$q&ansicht=umsatz", "/uebersicht?q=$q&ansicht=grenzen", "/uebersicht?q=$q&ansicht=veraenderungen", "/uebersicht?q=$q&ansicht=praxis", '/', "/patienten?q=$q&b=quartal", "/patienten?q=$q&b=quartal&p=$n", "/patienten?q=$q&b=fertig", '/patienten/uebersicht', '/patienten/suche', '/patienten/suche?g=besuch', '/patienten/suche?g=besuch&art=frueher&da=1', '/patienten/listen?l=hzv', '/patienten/listen?l=hzv&aus=1', '/patienten/listen?l=chroniker', '/patienten/listen?l=chroniker&ot=1', '/dmp', '/dmp?r=ab', '/dmp?r=kandidaten', '/dmp?s=alle', '/dmp.csv', '/patienten/listen?l=vorsorge',
    '/patienten/nachmelden', '/patienten/regeln', '/uebersicht', "/uebersicht?q=$alt", '/uebersicht.pdf', '/ziffern', "/ziffern?q=$alt&ansicht=grenzen", "/ziffern?q=$alt&ansicht=vergleich&z=03230", '/zuschlaege', "/zuschlaege?q=$alt", '/zuschlaege?ansicht=fragen', '/zuschlaege?ansicht=zahlen', '/bescheide', '/einlesen', '/einstellungen', '/hinweise', '/patienten/chroniker.csv'];
foreach ($alle as $u) $selbe($u);

// ---- Klicks: danach steht überall dasselbe wie ganz neu gerechnet, und nur der eine Patient ist anders
$vor = $gleich('Anfang'); $t = Patienten::treffer($k, $q); $offen = array_filter($t, static fn(array $x): bool => count($x['offen']) > 1); $n = (string)array_key_first($offen); $regel = $offen[$n]['offen'][0]['kennung']; $marken = $pakete();
Patienten::erledigen($k, $n, $regel, $q, 'geprueft', 'Erika'); $nach = Patienten::treffer($k, $q); check(array_diff_key($nach, [$n => 1]) === array_diff_key($t, [$n => 1]) && array_column($nach[$n]['fertig'], 'kennung') === [$regel] && !in_array($regel, array_column($nach[$n]['offen'], 'kennung'), true), '„Geprüft“ ändert nur diesen Patienten');
Patienten::zuruecksetzen(); check(Patienten::treffer($k, $q) === $nach && $pakete() === $marken, 'und steht so auch bei der nächsten Anfrage, die Pakete bleiben'); $gleich('Geprüft');
Patienten::treffer($k, $q); Patienten::wieder($n, $regel, $q); check(Patienten::treffer($k, $q) === $t, 'wieder geöffnet wie vorher'); check($gleich('Wieder') === $vor, 'auch bei der nächsten Anfrage');
// Alles eines Patienten erledigt und wieder geöffnet: Er verschwindet bzw. kommt an dieselbe Stelle zurück
foreach (array_column($t[$n]['offen'], 'kennung') as $x) try { Patienten::erledigen($k, $n, $x, $q, 'geprueft', 'Erika'); } catch (InvalidArgumentException) { /* wartete auf eine andere */ }
$mitten = Patienten::treffer($k, $q); Patienten::zuruecksetzen(); check($mitten === Patienten::treffer($k, $q), 'mehrere nacheinander wie neu gelesen'); foreach (array_column($t[$n]['offen'], 'kennung') as $x) Patienten::wieder($n, $x, $q); check(Patienten::treffer($k, $q) === $t, 'Reihenfolge wie vorher');
foreach (['hinweis-geprueft', 'hinweis-wieder'] as $x) { $a = $seite('/aktion', false, http_build_query(['aktion' => $x, 'q' => $q, 'b' => 'quartal', 'p' => $n, 'regel' => $regel, 'praxisherz-csrf' => str_repeat('c', 64)])); check($a['code'] === 303 && !str_contains($a['ort'], 'fehler='), "$x über die Seite: $a[code] $a[ort]"); }
check(!glob("$bild/listenzahlen.neu"), 'gezählt, kein Wunsch offen');
// „Laut Patient“ rechnet nur diesen einen: dasselbe Ergebnis wie alle neu
$stand = static function () use ($drin): array { $d = $drin(); return [$d->query('SELECT kennung, tpruef FROM patient ORDER BY kennung')->fetchAll(PDO::FETCH_KEY_PAIR), json_decode((string)$d->query("SELECT wert FROM stand WHERE name = 'vorhalte'")->fetchColumn(), true)]; };
$anders = 0; foreach (array_slice(array_keys($t), 0, 40) as $i => $x) {
    $nr = (string)Patienten::eins($k, (string)$x)['nr']; $da = $stand();
    if (!Bogenangaben::eintragen($k, $nr, ['haut' => $i % 2 ? '10/2026' : 'nie', 'checkup' => '09/2026', 'vorarzt' => $i % 3 ? 'nein' : 'quartale'], 'Erika')) continue;
    Patienten::aufholen($k); $ein = $stand(); if ($ein[0] !== $da[0]) { $anders++; check(array_keys(array_diff_assoc($ein[0], $da[0])) === [$x], 'nur dieser Patient'); check(isset($pakete()["fragen:$q"]), 'Paket nachgeführt'); }
    if ($i % 8 === 0) { $a = $gleich("Laut Patient $i"); Patienten::rechnen($k); $voll = $stand(); foreach ($voll[1] as &$y) ksort($y); unset($y); foreach ($ein[1] as &$y) ksort($y); unset($y); check($voll[0] === $ein[0] && $voll[1] == $ein[1], "einer ($i) wie alle neu gerechnet"); check($gleich("danach alle $i") === $a, 'dieselben Listen'); }
}
check($anders > 5, "Angaben ändern etwas: $anders");

// Neue Bögen: mit der nächsten Seite schon mitgerechnet, wenige einzeln, viele zusammen nach der Antwort. „gefunden“ schreibt nur, wer alle rechnet
$setz = static function (string $n, ?string $w) use ($drin): void { $drin()->prepare($w === null ? 'DELETE FROM stand WHERE name = ?' : 'UPDATE stand SET wert = ? WHERE name = ?')->execute($w === null ? [$n] : [$w, $n]); };
$allein = static fn(): bool => $drin()->query("SELECT wert FROM stand WHERE name = 'gefunden'")->fetchColumn() === 'x'; $ordne = static function (array $x): array { foreach ($x[1] as &$y) ksort($y); return $x; };
$richtig = static function (string $was) use ($stand, $ordne, $gleich, $k): void { $ist = $ordne($stand()); $a = $gleich($was); Patienten::rechnen($k); check($ordne($stand()) == $ist && $gleich("$was, alle") === $a, "$was: wie alle neu gerechnet"); };
$haut = static fn(): array => array_keys(array_filter(Patienten::treffer($k, $q), static fn(array $x): bool => in_array('ebm-haut', array_column($x['offen'], 'kennung'), true) && !isset(Patienten::eins($k, Patienten::zurNummer($k, $x['nr']))['bogen'])));
$bogenNr = 0; $bogen = static function (string $n) use ($k, $dir, &$bogenNr): void { file_put_contents(sprintf('%s/bogen/%016x.json', $dir, 0xabc000 + $bogenNr++), json_encode(['format' => 1, 'nummer' => (string)Patienten::eins($k, $n)['nr'], 'tag' => Quartal::heute(), 'checkup' => '2026-11', 'haut' => '2026-11'])); };
$fragt = static function (string $n) use ($k, $q): bool { Patienten::zuruecksetzen(); return in_array('ebm-haut', array_column(Patienten::treffer($k, $q)[$n]['offen'] ?? [], 'kennung'), true); };
Patienten::rechnen($k); $l = $haut(); check(count($l) > 40, 'genug offene Fragen: ' . count($l)); [$x, $y] = [(string)$l[0], (string)$l[1]];
$setz('gefunden', 'x'); $bogen($x); $seite('/'); check(!$fragt($x) && $fragt($y) && $allein(), 'neuer Bogen: mit der nächsten Seite erledigt, nur dieser gerechnet'); $richtig('neuer Bogen');
$setz('gefunden', 'x'); $pdo = new PDO("sqlite:$dir/patienten/patienten.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $pdo->exec("UPDATE patienten SET nummer = '999999999' WHERE nummer = '" . aw_gross_nr(LEUTE + 1) . "'");
$laut = static fn(string $n, string $w): array => $seite('/aktion', false, http_build_query(['aktion' => 'laut-patient', 'q' => $q, 'b' => 'quartal', 'p' => $n, 'haut' => $w, 'praxisherz-csrf' => str_repeat('c', 64)]));
check(str_contains($laut($y, '11/2026')['ort'], 'Gespeichert') && !$fragt($y) && $allein(), '„Laut Patient“ über die Seite rechnet nur diesen');
// Liegen geblieben (Übernahme des Bogens brach vor dem Rechnen ab): die nächste Anfrage holt es nach, ebenso „Laut Patient“ bei jemand anderem
foreach (['/', ''] as $wie) { $l = $haut(); $x = (string)$l[0]; $bogen($x); check(Bogenangaben::holen($k, true) === 1 && $fragt($x), 'übernommen, noch nicht gerechnet'); if ($wie !== '') $seite($wie); else { Bogenangaben::$schritt = null; Bogenangaben::eintragen($k, (string)Patienten::eins($k, (string)$l[1])['nr'], ['haut' => '10/2026'], 'Erika'); Patienten::aufholen($k); } check(!$fragt($x) && !$allein(), "nachgeholt über „{$wie}“"); $richtig('liegen geblieben'); }
foreach (array_slice($l = $haut(), 0, 30) as $x) $bogen((string)$x); $seite('/hinweise'); check(array_filter(array_slice($l, 0, 30), static fn($x): bool => $fragt((string)$x)) === [], 'dreißig Bögen auf einmal, auch über den Hintergrund'); $richtig('viele Bögen'); $setz('gefunden', 'x'); $seite('/'); check($allein(), 'ohne neuen Bogen rechnet niemand');
// „Laut Patient“, wenn für die anderen inzwischen etwas anderes gilt: alle, nicht nur dieser
$fall = static function (string $was, callable $vor, callable $zurueck) use ($k, $setz, $allein, $richtig, $haut): void {
    Patienten::rechnen($k); $setz('gefunden', 'x'); $vor(); $n = (string)array_key_first(Patienten::treffer($k, Quartal::laufend()) ?: Patienten::treffer($k, '2026-4')); Bogenangaben::eintragen($k, (string)Patienten::eins($k, $n)['nr'], ['haut' => (Quartal::jetzt() % 2 ? '0' : '') . random_int(1, 9) . '/' . random_int(1990, 2023)], 'Erika');
    Patienten::aufholen($k); check(!$allein(), "$was: alle gerechnet"); $richtig($was); $zurueck(); Patienten::rechnen($k);
};
$fall('anderer Tag', static fn() => heute('2026-12-19'), static fn() => heute('2026-12-18')); $fall('neues Quartal vor der Pflege', static fn() => heute('2027-01-04'), static fn() => heute('2026-12-18'));
$fall('Regel aus, Rechnen fehlt noch', static fn() => RegelEinst::schalten('ebm-haut', false), static fn() => RegelEinst::schalten('ebm-haut', true)); $fall('altes Merkmal (nach einem Update)', static fn() => $setz('voll', null), static fn() => null);
$nr = (string)Patienten::eins($k, (string)$l[35])['nr']; $geb = $pdo->query("SELECT geburt FROM patienten WHERE nummer = '$nr'")->fetchColumn(); $fall('anderes Geburtsdatum', static fn() => $pdo->exec("UPDATE patienten SET geburt = '2015-05-05' WHERE nummer = '$nr'"), static fn() => $pdo->exec("UPDATE patienten SET geburt = '$geb' WHERE nummer = '$nr'"));

// ---- Zwei Klicks nebeneinander: Diese Anfrage hat die Einstellungen schon gelesen, dann schreibt eine andere. Beides muss bleiben
$fremd = new PDO("sqlite:$dir/daten/auswertung.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$neben = static function (string $name, callable $ich, callable $andere, string $was) use ($fremd): void {
    $da = Einst::lesen($name); $andere(); $mit = $fremd->query("SELECT wert FROM einstellungen WHERE name = '$name'")->fetchColumn(); if ($da === null) Einst::weg($name); else Einst::setzen($name, $da);      // so sieht es aus, wenn die andere fertig ist
    Einst::lesen($name); $fremd->prepare('INSERT INTO einstellungen(name, wert) VALUES(?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert')->execute([$name, $mit]); check(Einst::lesen($name) === $da, "$was: von vorhin gemerkt");
    $ich(); $ist = $fremd->query("SELECT wert FROM einstellungen WHERE name = '$name'")->fetchColumn(); $andere(); check(Einst::lesen($name) == json_decode((string)$ist, true) && $ist !== $mit, "$was: beide Klicks gelten"); if ($da === null) Einst::weg($name); else Einst::setzen($name, $da);
};
$neben('regeln.aus', static fn() => RegelEinst::schalten('ebm-haut', false), static fn() => RegelEinst::schalten('ebm-gu-35', false), 'Regeln');
$neben(ZifferAus::NAME, static fn() => ZifferAus::schalten([['ebm', '', '03220']], false, 'Erika'), static fn() => ZifferAus::schalten([['ebm', '', '01732']], false, 'Bernd'), 'nicht benutzte Ziffern');
foreach (['Dr. Anna Beispiel', 'Dr. Bernd Beispiel'] as $w) $aerzte[] = Qualifikationen::speichern('', ['name' => $w]); $neben('qualifikationen', static fn() => Qualifikationen::speichern($aerzte[0], ['name' => 'Dr. Anna Muster']), static fn() => Qualifikationen::speichern($aerzte[1], ['name' => 'Dr. Bernd Muster']), 'zwei Ärzte');
$neben('qualifikationen', static fn() => Qualifikationen::fertig(true), static fn() => Qualifikationen::speichern($aerzte[1], ['name' => 'Dr. Bernd Muster']), 'Liste vollständig'); foreach ($aerzte as $w) Qualifikationen::entfernen($w);
Marken::speichern('', $q, 'eins'); Marken::speichern('', $q, 'zwei'); $m = array_column(Marken::alle(), 'id'); $neben('marken', static fn() => Marken::loeschen($m[0]), static fn() => Marken::loeschen($m[1]), 'Marken'); foreach ($m as $w) Marken::loeschen($w);
foreach (['eins', 'zwei'] as $w) RegelEinst::merken($w, ['g' => '', 'z' => '03230', 'art' => '', 'da' => false]); $m = array_column(RegelEinst::suchen(), 'id'); $neben('regeln.suchen', static fn() => RegelEinst::vergessen($m[0]), static fn() => RegelEinst::vergessen($m[1]), 'gemerkte Suchen'); foreach ($m as $w) RegelEinst::vergessen($w);
$st = Regelstand::fuer('kv', $q)->daten; $m = array_slice(array_map(strval(...), array_keys(array_filter(Regelstand::betraege($st), static fn(array $x): bool => $x['einheit'] !== '%'))), 0, 2); $neben('betraege', static fn() => Angaben::betraegeSpeichern($st, [$m[0] => '7,77'], $q), static fn() => Angaben::betraegeSpeichern($st, [$m[1] => '8,88'], $q), 'eigene Beträge');
unset($fremd);
Patienten::rechnen($k);

// ---- Neue Lieferung, weniger Patienten, Termine
$w = $gleich('vor der Lieferung'); aw_gross_lieferung($k, array_slice($leute, 0, LEUTE - 50), marke: 'zwei'); check($gleich('neue Lieferung') !== $w && count(iterator_to_array(Patienten::jeder($k))) < LEUTE - 40, 'neue Lieferung gilt sofort');
$id = Patienten::zurNummer($k, aw_gross_nr(5)); $drin()->prepare('UPDATE patient SET daten = daten WHERE kennung = ?')->execute([$id]); check(!array_filter(array_keys($pakete()), static fn(string $x): bool => str_starts_with($x, 'alle:')), 'ändert sich eine Zeile auf irgendeinem Weg, sind die Pakete weg'); $gleich('ohne Pakete'); $selbe('/', 'über die Zeilen ');
Patienten::packen($k); check(isset($pakete()['alle:0000']), 'nach einem Update neu geschnürt'); $gleich('neu geschnürt');
// Eine Fassung der Datei von vor den Paketen: beim ersten Öffnen ergänzt
$d = $drin(); foreach ($d->query("SELECT name FROM sqlite_master WHERE type = 'trigger'")->fetchAll(PDO::FETCH_COLUMN) as $x) $d->exec("DROP TRIGGER $x"); $d->exec('DROP TABLE paket; PRAGMA user_version = 1'); unset($d); Patienten::zuruecksetzen(); check(Patienten::treffer($k, $q) !== [] && $pakete() === [], 'ältere Datei'); $gleich('ältere Datei'); Patienten::packen($k);

// ---- Einstellungen, Statistik, Verzeichnis, anderer Tag
$h = $seite('/patienten/regeln')['html']; $r = array_key_first(array_filter(array_count_values(array_merge(...array_map(static fn(array $x): array => array_column($x['offen'], 'kennung'), array_values(Patienten::treffer($k, $q)))))));
RegelEinst::schalten($r, false); Patienten::rechnen($k); check(!str_contains($gleich('Regel aus'), "\"$r\"") && $seite('/patienten/regeln')['html'] !== $h, 'ausgeschaltete Regel fragt nicht mehr'); RegelEinst::schalten($r, true); Patienten::rechnen($k); check(str_contains($vorher = $gleich('Regel an'), "\"$r\"") && $seite('/patienten/regeln')['html'] === $h, 'und wieder');
ZifferAus::schalten([['ebm', '', '01745'], ['ebm', '', '01732'], ['hzv', 'AOK_BY_HZV', '1732']], false, 'Erika'); Patienten::rechnen($k); check($gleich('Ziffern aus') !== $vorher, 'nicht benutzte Ziffern ändern etwas'); foreach (['/', '/patienten/uebersicht', '/patienten/suche', '/patienten/listen?l=vorsorge', '/zuschlaege', '/einstellungen', "/ziffern?q=$alt&b=ebm&z=01732"] as $u) $selbe($u, 'Ziffern aus '); ZifferAus::schalten([['ebm', '', '01745'], ['ebm', '', '01732'], ['hzv', 'AOK_BY_HZV', '1732']], true, 'Erika'); Patienten::rechnen($k); check($gleich('Ziffern an') === $vorher, 'und wieder wie vorher');
$h = $seite("/uebersicht?q=$alt")['html']; $z = (int)Speicher::zeile("SELECT id FROM einlesungen WHERE quartal = ? AND bereich = 'ebm' AND aktiv = 1", [$alt])['id']; $ergebnis = Zuschlaege::zu($alt); check($ergebnis === Zuschlaege::zu($alt), 'in einer Anfrage nur einmal gerechnet');
Speicher::tun('UPDATE zeilen SET anzahl = anzahl * 2, summe = summe * 2 WHERE einlesung = ?', [$z]); check($ergebnis !== Zuschlaege::zu($alt), 'nach dem Schreiben neu'); check($selbe("/uebersicht?q=$alt")['html'] !== $h, 'andere Statistik, andere Übersicht');
Einst::setzen('probe', 1); check(Einst::lesen('probe') === 1, 'Einstellung gelesen'); try { Speicher::schreiben(static function (): void { Einst::setzen('probe', 2); check(Einst::lesen('probe') === 2, 'in der Transaktion schon da'); throw new LogicException('zurück'); }); } catch (LogicException) { /* gewollt */ } check(Einst::lesen('probe') === 1, 'zurückgerollt: wieder der alte Wert'); Einst::weg('probe'); check(Einst::lesen('probe') === null, 'gelöscht');
// Ein Dienst läuft neben den Klicks: Er rechnet mit den Einstellungen von jetzt, nicht mit denen vom Anfang
Regelwerk::regeln($q); RegelEinst::alle($q); $fremd = new PDO("sqlite:$dir/daten/auswertung.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $fremd->prepare("UPDATE einstellungen SET wert = ? WHERE name = 'regeln.aus'")->execute([(string)json_encode([$r])]);
Patienten::rechnen($k); check(!str_contains($gleich('Regel in einem anderen Prozess ausgeschaltet'), "\"$r\""), 'der Dienst nimmt die neue Einstellung'); $fremd->prepare("UPDATE einstellungen SET wert = '[]' WHERE name = 'regeln.aus'")->execute(); Patienten::rechnen($k);
$t = Patienten::treffer($k, $q); $nr = (string)($t[$n] ?? reset($t))['nr']; $pdo = new PDO("sqlite:$dir/patienten/patienten.sqlite"); $pdo->prepare('UPDATE patienten SET gestorben = 1 WHERE nummer = ?')->execute([$nr]); check(!in_array($nr, array_column(array_filter(json_decode($gleich('verstorben'), true)[3]), 'nr'), false), 'Verstorbene fehlen sofort, ohne neu zu rechnen'); $pdo->prepare('UPDATE patienten SET gestorben = 0 WHERE nummer = ?')->execute([$nr]);
$voll = $drin()->query("SELECT wert FROM stand WHERE name = 'voll'")->fetchColumn(); foreach (['2026-12-19', '2027-01-04'] as $tag) { heute($tag); $a = $gleich($tag); $seite('/hinweise'); check($drin()->query("SELECT wert FROM stand WHERE name = 'voll'")->fetchColumn() !== $voll && $gleich("$tag, nach dem ersten Aufruf") !== '', "$tag: der erste Aufruf des Tages rechnet nach der Antwort"); $voll = $drin()->query("SELECT wert FROM stand WHERE name = 'voll'")->fetchColumn(); foreach (['/', '/patienten/listen?l=vorsorge', '/uebersicht', '/hinweise'] as $u) $selbe($u, "$tag "); $a = $gleich($tag); Patienten::rechnen($k); $gleich("$tag gerechnet"); $selbe('/', "$tag gerechnet "); }
$x = 0; $f = static function () use (&$x): int { return ++$x; }; check(Merken::je('probe', $f) === 1 && Merken::je('probe', $f) === 1, 'gemerkt'); heute('2027-01-05'); check(Merken::je('probe', $f) === 2, 'anderer Tag'); $da = Speicher::$data; Merken::verwerfen(); check(Merken::je('probe', $f) === 3, 'verworfen');
check(Merken::je('schreibt', static function () use (&$x): int { Einst::setzen('probe', ++$x); return $x; }) === 4 && Merken::je('schreibt', static fn(): int => 9) === 9, 'wer dabei schreibt, wird nicht gemerkt'); Einst::weg('probe');

// ---- Regelpakete: andere Datei, andere Fassung des Moduls, beschädigte Ablage, nichts Falsches aufheben
$dat = static fn(): array => array_map(basename(...), glob("$bild/pakete-*.dat") ?: []); $seite('/ziffern'); $eins = $dat(); $h = $seite('/ziffern')['html']; check(count($eins) === 1 && $dat() === $eins, 'die Datei wird wieder benutzt');
file_put_contents("$bild/$eins[0]", substr((string)file_get_contents("$bild/$eins[0]"), 0, 5000)); check($seite('/ziffern')['html'] === $h && filesize("$bild/$eins[0]") > 5000, 'halbe Datei gilt nicht und wird ersetzt');
$t = (string)file_get_contents("$bild/$eins[0]"); file_put_contents("$bild/$eins[0]", substr($t, 0, 32) . str_replace('hausarzt', 'hausarzx', substr($t, 32))); check($seite('/ziffern')['html'] === $h && (string)file_get_contents("$bild/$eins[0]") === $t, 'veränderte Datei gilt nicht');
mkdir("$dir/daten/pakete/bund/hausarzt", 0700, true); file_put_contents("$dir/daten/pakete/bund/hausarzt/2027-1.json", '{}'); $seite('/ziffern'); check(is_file("$bild/$eins[0]") && count($dat()) === 1, 'mit einer Beanstandung wird nichts aufgehoben'); unlink("$dir/daten/pakete/bund/hausarzt/2027-1.json");
$fassung = new ReflectionMethod(Pakete::class, 'fassung'); $a = $fassung->invoke(null); check(str_contains($a, 'Patientenhinweise.php:') && str_contains($a, '.json:') && str_contains($a, PHP_VERSION) && $a === $fassung->invoke(null), 'die Fassung nennt Programm, Pakete und PHP');
$ordner = Pakete::$ordner; $l = glob("$ordner/bund/*/*.json"); $kopie = "$dir/daten/kopie"; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ordner, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $x) { $ziel = $kopie . substr($x->getPathname(), strlen($ordner)); if ($x->isDir()) mkdir($ziel, 0700, true); else copy($x->getPathname(), $ziel); }
Pakete::$ordner = $kopie; $a = $fassung->invoke(null); touch($kopie . substr($l[0], strlen($ordner)), time() - 100); clearstatcache(); check($a !== ($b = $fassung->invoke(null)), 'andere Zeit, andere Fassung'); file_put_contents($kopie . substr($l[0], strlen($ordner)), "\n", FILE_APPEND); clearstatcache(); check($b !== $fassung->invoke(null), 'andere Größe, andere Fassung'); Pakete::$ordner = $ordner;
putenv("PRAXISHERZ_FLUECHTIG=$dir/gibtsnicht"); $x = 0; $bau = static function () use (&$x): array { return [++$x]; }; check(Merken::datei('a', $bau, static fn(array $y): bool => true) === [1] && Merken::datei('a', $bau, static fn(array $y): bool => true) === [2] && !glob("$dir/daten/pakete-*"), 'ohne flüchtigen Ordner nichts in den Datenordner'); putenv("PRAXISHERZ_FLUECHTIG=$dir/fluechtig");
check(Merken::datei('a', $bau, static fn(array $y): bool => true) === [3] && Merken::datei('a', $bau, static fn(array $y): bool => true) === [3] && Merken::datei('b', $bau, static fn(array $y): bool => true) === [4] && count($dat()) === 1, 'anderer Schlüssel, neue Datei, alte weg');

// ---- Zählen für die Zuständigen: kein Klick wartet darauf, keiner geht verloren
heute('2027-01-04'); $h = fopen("$bild/listenzahlen.sperre", 'c'); flock($h, LOCK_EX); @unlink("$dir/ap/" . Listenzahlen::DATEI); $s = hrtime(true); Listenzahlen::sofort($k); check(is_file("$bild/listenzahlen.neu") && !is_file("$dir/ap/" . Listenzahlen::DATEI) && (hrtime(true) - $s) / 1e6 < 200, 'zählt schon einer: nur vormerken'); flock($h, LOCK_UN); fclose($h); Listenzahlen::sofort($k); check(!is_file("$bild/listenzahlen.neu") && is_file("$dir/ap/" . Listenzahlen::DATEI), 'dann gezählt');
$g = Patienten::jeder($k); $g->current(); $d = $drin(); $d->exec('PRAGMA busy_timeout = 0'); $d->exec('BEGIN IMMEDIATE'); $d->exec("INSERT INTO erledigt(kennung, regel, quartal, art, inhalt, wer, zeit) VALUES('x', 'x', '2026-4', 'geprueft', '', '', 0)"); $d->exec('COMMIT'); check($g->valid(), 'während alle gelesen werden, kann „Geprüft“ schreiben'); $d->exec("DELETE FROM erledigt WHERE kennung = 'x'"); unset($g, $d);

// ---- Zeitgrenze mit viel Luft: der schnellste von drei Anläufen, ganzer Prozess ohne Opcache. Vorher brauchte allein die Übersicht mehrere Sekunden
$zeit = [];
foreach (['/', "/patienten?q=2026-4&b=quartal&p=$n", '/patienten/uebersicht', '/patienten/suche?g=besuch', '/patienten/listen?l=hzv', '/uebersicht', '/zuschlaege', '/bescheide', '/hinweise'] as $u) { $l = []; for ($i = 0; $i < 3; $i++) { $l[] = $seite($u)['ms']; if (min($l) < 700) break; } $zeit[$u] = min($l); check(min($l) < 1500, "$u: " . round(min($l)) . ' ms'); }
echo 'Auswertung, Tempo: ok (', count($alle), ' Seiten mit und ohne Zwischenspeicher gleich; langsamste ', round(max($zeit)), " ms je Prozess ohne Opcache)\n";
