<?php
declare(strict_types=1);
// Regelpakete: hochladen (nur der Kopf wird geprüft, nur Daten), verteilen, Unterschrift wie im Modul Auswertung, Abruf mit Freischaltung oder Lizenz. Gemeinsames in hilfe.php.
//   php lizenzserver/tests/regelpakete.php
namespace Praxisherz\Lizenzserver;

require __DIR__ . '/hilfe.php';

// Alle mitgelieferten Pakete bestehen die Prüfung und bekommen denselben Ort wie im Modul
$ordner = $repo . '/modules/auswertung/pakete';
$da = [];
foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($ordner, \FilesystemIterator::SKIP_DOTS)) as $f) if (substr_count($n = substr((string)$f, strlen($ordner) + 1, -5), '/') > 1) $da[$n] = (string)file_get_contents((string)$f);
$gut = 0;
foreach ($da as $n => $roh) try { if (Regelpakete::pruefen($roh)['pfad'] === $n) $gut++; else pruefe(false, "Ort von $n"); } catch (Fehler $e) { pruefe(false, "$n: " . $e->getMessage()); }
pruefe($gut > 0 && $gut === count($da) && array_sum(array_map(strlen(...), $da)) < Regelpakete::MAX_ALLE / 2 && max(array_map(strlen(...), $da)) < Regelpakete::MAX / 2, 'mitgelieferte Pakete passen (' . $gut . ')');

$kv = ['format' => 2, 'art' => 'kv', 'land' => 'XX', 'fach' => ['hausarzt'], 'name' => 'KV Beispiel', 'fassung' => 3, 'von' => '2027-1', 'geprueft_bis' => '2027-1', 'geprueft_am' => '2026-12-28', 'modul_ab' => '0.1.0-beta.15', 'braucht' => [], 'quellen' => ['x' => ['name' => 'Erfunden', 'url' => '']], 'nie' => []];
$j = static fn(array $x): string => json_encode($x, JSON_UNESCAPED_UNICODE);
pruefe(Regelpakete::pruefen($j($kv)) === ['pfad' => 'kv/XX/hausarzt/2027-1', 'fassung' => 3, 'modul_ab' => '0.1.0-beta.15', 'name' => 'KV Beispiel'], 'Kopf');
pruefe(Regelpakete::pruefen($j(['art' => 'kranz', 'vertrag' => 'BSP_HZV', 'fach' => null] + $kv))['pfad'] === 'kranz/XX/BSP_HZV/2027-1' && Regelpakete::pruefen($j(['art' => 'hzv', 'vertrag' => 'BSP_HZV'] + $kv))['pfad'] === 'hzv/XX/BSP_HZV/hausarzt/2027-1', 'Orte');
$tief = []; for ($i = 0; $i < 40; $i++) $tief = [$tief];
foreach (['format Text' => ['format' => '2'], 'anderes Format' => ['format' => 1], 'art' => ['art' => 'x'], 'land' => ['land' => '../..'], 'land fehlt' => ['land' => null], 'fach' => ['fach' => ['../x']], 'fach leer' => ['fach' => []], 'vertrag zu viel' => ['vertrag' => 'BSP'], 'von' => ['von' => '2027-5'],
    'von nach bis' => ['geprueft_bis' => '2026-4'], 'fassung' => ['fassung' => '3'], 'fassung 0' => ['fassung' => 0], 'modul_ab' => ['modul_ab' => 'neu'], 'name' => ['name' => "a\nb"], 'Zweck' => ['zweck' => 't2med-zahlen'], 'Inhalt' => ['inhalt' => 'x'], 'Großschreibung' => ['Format' => 'praxisherz-zuordnung-1'],
    'PHP' => ['nie' => ['<?php echo 1;']], 'Skript' => ['quellen' => ['x' => ['name' => '<script>', 'url' => '']]], 'zu tief' => ['nie' => $tief]] as $was => $x) try { Regelpakete::pruefen($j(array_replace($kv, $x))); pruefe(false, "abgelehnt: $was"); } catch (Fehler) {}
foreach (['', '[]', 'x', '2', str_repeat(' ', Regelpakete::MAX + 1)] as $roh) try { Regelpakete::pruefen($roh); pruefe(false, 'kein Paket'); } catch (Fehler) {}

// Verwaltung
$hoch = static function (array $dateien, string $pw = PASSWORT): string {
    $f = []; foreach (array_values($dateien) as $i => $roh) $f["dateien[$i]"] = new \CURLStringFile($roh, '2027-1.json', 'application/json');
    return aktion('/regelpakete', ['aktion' => 'regel-hochladen', 'passwort' => $pw] + $f);
};
$s1 = str_repeat('a', 32); $z1 = str_repeat('1a', 32);
$F = new Freischaltungen($d . '/daten/lizenzen.sqlite', $config['salz']);
$F->anfragen(Freischaltungen::zugang($z1), $s1, Freischaltungen::pruefen(['praxis' => 'Praxis Dr. Beispiel', 'anschrift' => 'Musterweg 1', 'name' => 'Dr. Erika Beispiel', 'aufgabe' => 'Inhaberin', 'email' => 'praxis@example.org', 'gehoert' => true, 'melden' => true]), str_repeat('a', 16));
$F->codeSchicken(1, Freischaltungen::merkmal($F->eine(1)), static function (array $z, string $c) use (&$code): void { $code = $c; });
$F->einloesen(Freischaltungen::zugang($z1), $s1, $code);
$key = $lizenzen->ausstellen('Praxis Probe', 'voll', 0);
$stand = static fn(): ?array => lesen(holen('/v1/regelpakete/stand', $s1, $z1)[1]);

pruefe(str_contains($hoch([$j($kv)]), 'Bitte anmelden'), 'ohne Anmeldung nichts');
aktion('/regelpakete', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
$x = $stand();
pruefe($x === ['format' => 'praxisherz-regelpakete-stand-1', 'zweck' => 'regelpakete', 'server' => $s1, 'zeit' => $x['zeit'], 'nummer' => 0, 'anzahl' => 0] && holen('/v1/regelpakete', $s1, $z1)[0] === 410 && str_contains($seite, 'Gerade wird nichts verteilt'), 'noch keine');
pruefe(str_contains($hoch([$j($kv)], 'falsch'), 'Passwort falsch') && $stand()['nummer'] === 0, 'nur mit Passwort');
pruefe(str_contains($hoch([]), 'mindestens eine Datei'), 'ohne Datei');
$bund = ['art' => 'bund', 'name' => 'Bund <b>Beispiel</b>'] + $kv; unset($bund['land']);
pruefe(str_contains($hoch([$j($bund), $j(['art' => 'x'] + $kv)]), 'Nichts wurde übernommen') && $stand()['nummer'] === 0, 'alle oder keine');
pruefe(str_contains($hoch([$j($bund), $j($bund)]), 'zweimal'), 'zweimal dasselbe');
pruefe(str_contains($hoch([$j($bund), $j($kv)]), '2 Dateien hochgeladen') && str_contains($seite, 'Bund &lt;b&gt;Beispiel') && $stand()['nummer'] === 1 && $stand()['anzahl'] === 2, 'zwei auf einmal, gleicher Dateiname');

// Bündel: Unterschrift je Datei über den rohen Inhalt, genau wie das Modul sie prüft
[$c, $a] = holen('/v1/regelpakete', $s1, $z1);
$x = lesen($a);
pruefe($c === 200 && array_keys($x) === ['format', 'zweck', 'nummer', 'pakete', 'zusatz'] && $x['zusatz'] === [] && $x['format'] === 'praxisherz-regelpakete-1' && array_column($x['pakete'], 'pfad') === ['bund/hausarzt/2027-1', 'kv/XX/hausarzt/2027-1'], 'Bündel');
require $repo . '/modules/auswertung/src/Pakete.php';
$modul = new \ReflectionMethod(\PraxisherzAuswertung\Pakete::class, 'signiert');
\PraxisherzAuswertung\Pakete::$schluessel = [base64_encode(sodium_crypto_sign_publickey_from_secretkey($geheim))];
foreach ($x['pakete'] as $p) {
    $roh = (string)base64_decode($p['inhalt']);
    file_put_contents($d . '/p.json.sig', $p['signatur']);
    pruefe(array_keys($p) === ['pfad', 'fassung', 'modul_ab', 'pruef', 'signatur', 'inhalt'] && hash('sha256', $roh) === $p['pruef'] && in_array($roh, [$j($bund), $j($kv)], true) && $modul->invoke(null, $roh, $d . '/p.json') && !$modul->invoke(null, $roh . ' ', $d . '/p.json'), 'Paket ' . $p['pfad']);
}
// Andere Antworten tragen denselben Schlüssel, sind aber nie ein Paket
foreach ([$lizenzen->antwort($key, $s1, $s1), holen('/v1/regelpakete/stand', $s1, $z1)[1], $a] as $y) { try { Regelpakete::pruefen((string)base64_decode($y['daten'])); pruefe(false, 'Antwort gilt als Paket'); } catch (Fehler) {} }

// Fassungen
pruefe(str_contains($hoch([$j($kv)]), 'Fassung 3 war schon da') && str_contains($hoch([$j(['fassung' => 2] + $kv)]), 'höhere Fassung') && $stand()['nummer'] === 1, 'gleiche oder ältere Fassung');
$hoch([$j(['fassung' => 4] + $kv)]);
pruefe($stand()['nummer'] === 2 && $stand()['anzahl'] === 2 && lesen(holen('/v1/regelpakete', $s1, $z1)[1])['pakete'][1]['fassung'] === 4, 'neue Fassung ersetzt die alte');
$weg = static fn(string $p, string $pw = PASSWORT): string => aktion('/regelpakete', ['aktion' => 'regel-weg', 'pfad' => $p, 'passwort' => $pw]);
pruefe(str_contains($weg('kv/XX/hausarzt/2027-1', 'falsch'), 'Passwort falsch') && str_contains($weg('kv/YY/hausarzt/2027-1'), 'wird nicht verteilt') && $stand()['nummer'] === 2, 'nichts entfernt');
$weg('kv/XX/hausarzt/2027-1');
pruefe($stand()['nummer'] === 3 && $stand()['anzahl'] === 1 && str_contains($hoch([$j(['fassung' => 4, 'name' => 'Anders'] + $kv)]), 'höhere Fassung') && str_contains($hoch([$j(['fassung' => 4] + $kv)]), 'Hochgeladen'), 'nicht mehr verteilt; dieselbe Datei darf wieder, eine andere mit gleicher Fassung nicht');
$weg('kv/XX/hausarzt/2027-1'); $weg('bund/hausarzt/2027-1');
pruefe($stand()['nummer'] === 0 && holen('/v1/regelpakete', $s1, $z1)[0] === 410, 'keine mehr');
$hoch([$j(['fassung' => 5] + $kv)]);
pruefe($stand()['nummer'] === 7, 'die Nummer geht nie zurück');

// Wer sie bekommt: dieselbe Stelle wie bei der Zuordnung
pruefe(holen('/v1/regelpakete', $s1, '', $key)[0] === 200 && holen('/v1/regelpakete', str_repeat('b', 32), $z1)[0] === 403 && holen('/v1/regelpakete/stand', $s1, str_repeat('c', 64))[0] === 403 && holen('/v1/regelpakete', $s1)[0] === 400, 'Freischaltung oder Lizenz');
$db->exec('DELETE FROM bremse');
$codes = []; for ($i = 0; $i < 11; $i++) $codes[] = holen('/v1/regelpakete', $s1, $z1)[0];
pruefe($codes === [...array_fill(0, 10, 200), 429] && holen('/v1/regelpakete/stand', $s1, $z1)[0] === 200, 'Bremse je Zugang');

// Sammeldatei: Regelpakete, Scores und Musterbögen zusammen, alles oder nichts. Nur Erfundenes.
$db->exec('DELETE FROM bremse');
$score = $j(['format' => 'praxisherz-score', 'version' => 1, 'hinweis' => '', 'scores' => [['titel' => 'Beispiel-Score', 'felder' => []]]]);
$bogen = $j(['format' => 'praxisherz-fragebogen', 'version' => 1, 'titel' => 'Beispiel-Bogen', 'kurz' => '', 'daten' => ['bausteine' => []]]);
$hzv = $j(['art' => 'hzv', 'vertrag' => 'BSP_HZV', 'name' => 'Beispiel-Vertrag'] + $kv);
$sammlung = static fn(array $x): string => $j(['format' => 'praxisherz-zusatz-sammlung-1', 'dateien' => array_map(static fn(string $o, string $i): array => ['ort' => $o, 'inhalt' => $i], array_keys($x), $x)]);
$S = ['pakete/hzv/XX/BSP_HZV/hausarzt/2027-1' => $hzv, 'fragebogen/scores/bsp-1' => $score, 'fragebogen/muster/bsp' => $bogen];
$nr = $stand()['nummer'];
foreach (['Ort' => ['fragebogen/scores/../x' => $score], 'Großschreibung' => ['fragebogen/scores/A' => $score], 'anderer Ordner' => ['kasse/x' => $score], 'Bogen als Score' => ['fragebogen/scores/a' => $bogen], 'Paket als Score' => ['fragebogen/scores/a' => $hzv],
    'Ort des Pakets' => ['pakete/hzv/YY/BSP_HZV/hausarzt/2027-1' => $hzv], 'Score als Paket' => ['pakete/scores/x' => $score], 'Code' => ['fragebogen/scores/a' => str_replace('Beispiel', '<script>', $score)], 'Code im Namen' => ['fragebogen/muster/a' => str_replace('bausteine', '<?php', $bogen)],
    'fremder Name' => ['fragebogen/scores/a' => $j(['zweck' => 'regelpakete'] + json_decode($score, true))], 'leer' => ['fragebogen/scores/a' => ''], 'zu groß' => ['fragebogen/scores/a' => str_replace('Beispiel', str_repeat('x', Regelpakete::MAX), $score)], 'ohne Titel' => ['fragebogen/scores/a' => str_replace('titel', 'name', $score)]] as $was => $x)
    pruefe(str_contains($hoch([$sammlung($x + $S)]), 'Nichts wurde übernommen') && $stand()['nummer'] === $nr, "Sammlung abgelehnt: $was");
$db->exec('DELETE FROM bremse');
pruefe(str_contains($hoch([$sammlung($S), $j($bund)]), 'allein hochladen') && str_contains($hoch([$sammlung([])]), 'Aufbau der Sammeldatei') && str_contains($hoch([$score]), 'nur mit der Sammeldatei') && $stand()['nummer'] === $nr, 'Sammeldatei allein, nie leer; einzelne Scores nicht');
pruefe(str_contains($hoch([$sammlung($S)]), '3 Dateien hochgeladen') && $stand()['nummer'] === $nr + 1 && str_contains($seite, 'Beispiel-Score') && str_contains($seite, '<td>–</td>'), 'Sammeldatei hochgeladen: ' . $seite);
$x = lesen(holen('/v1/regelpakete', $s1, $z1)[1]);
pruefe(in_array('hzv/XX/BSP_HZV/hausarzt/2027-1', array_column($x['pakete'], 'pfad'), true) && array_column($x['zusatz'], 'pfad') === ['fragebogen/muster/bsp', 'fragebogen/scores/bsp-1'] && array_column($x['zusatz'], 'fassung') === [1, 1], 'Bündel mit Zusatz');
$p = $x['zusatz'][1]; file_put_contents($d . '/p.json.sig', $p['signatur']);
pruefe(array_keys($p) === ['pfad', 'fassung', 'modul_ab', 'pruef', 'signatur', 'inhalt'] && base64_decode($p['inhalt']) === $score && hash('sha256', $score) === $p['pruef'] && $modul->invoke(null, $score, $d . '/p.json'), 'Score unverändert und unterschrieben');
pruefe(str_contains($hoch([$sammlung($S)]), 'Nichts Neues') && $stand()['nummer'] === $nr + 1, 'dieselbe noch einmal: nichts');
$S2 = ['fragebogen/scores/bsp-1' => str_replace('Beispiel', 'Muster', $score)] + $S; $hoch([$sammlung($S2)]);
$x = lesen(holen('/v1/regelpakete', $s1, $z1)[1])['zusatz']; pruefe(array_column($x, 'fassung') === [1, 2] && $stand()['nummer'] === $nr + 2, 'nur Geändertes zählt weiter');
$weg('fragebogen/scores/bsp-1'); $hoch([$sammlung($S2)]); pruefe(array_column(lesen(holen('/v1/regelpakete', $s1, $z1)[1])['zusatz'], 'fassung') === [1, 2], 'nicht mehr verteilt und wieder');
pruefe(str_contains($hoch([$sammlung(['pakete/hzv/XX/BSP_HZV/hausarzt/2027-1' => str_replace('Vertrag', 'anders', $hzv)] + $S)]), 'höhere Fassung'), 'geändertes Regelpaket braucht eine höhere Fassung, dann gilt auch der Rest nicht');
$db->exec("UPDATE regelpakete SET verteilt=0 WHERE pfad LIKE 'fragebogen/%' OR pfad LIKE 'hzv/%'");

// Je Bundesland: Eine Praxis bekommt die gemeinsamen Dateien und ihr Land. Ohne Angabe alles, was in ein Bündel passt; Länder, die eine neuere Auswertung brauchen, bleiben zuerst draußen
$db->exec('DELETE FROM bremse'); $db->exec('UPDATE regelpakete SET verteilt=0');
$je = static function (string $land, int $n, string $ab) use ($kv, $j): array { $aus = []; for ($i = 1; $i <= $n; $i++) $aus["pakete/hzv/$land/V{$i}_HZV/hausarzt/2027-1"] = $j(['art' => 'hzv', 'land' => $land, 'vertrag' => "V{$i}_HZV", 'modul_ab' => $ab] + $kv); return $aus; };
$pfade = static function (string $frage) use ($s1, $z1, $db): array { $db->exec('DELETE FROM bremse'); $x = lesen(holen('/v1/regelpakete' . $frage, $s1, $z1)[1]); return array_count_values(array_map(static fn(array $p): string => explode('/', $p['pfad'])[1], array_merge($x['pakete'], $x['zusatz']))); };
$hoch([$sammlung(['pakete/bund/hausarzt/2027-1' => $j(['fassung' => 9] + $bund), 'fragebogen/scores/bsp-1' => $score] + $je('XA', 90, '0.2.0') + $je('XB', 100, '0.1.0-beta.9'))]);
pruefe($pfade('') === ['hausarzt' => 1, 'XA' => 90, 'XB' => 100, 'scores' => 1], 'passt alles in ein Bündel: alles');
$hoch([$sammlung($je('XC', 20, '0.1.0') + ['pakete/kv/XC-NO/hausarzt/2027-1' => $j(['land' => 'XC-NO'] + $kv)])]);
pruefe($stand()['anzahl'] === 213 && $pfade('') === ['hausarzt' => 1, 'XB' => 100, 'XC' => 20, 'XC-NO' => 1, 'scores' => 1], 'zu viel für ein Bündel: nur ganze Länder, ältere Auswertung zuerst: ' . json_encode($pfade('')));
pruefe($pfade('?land=XA') === ['hausarzt' => 1, 'XA' => 90, 'scores' => 1] && $pfade('?land=XC') === ['hausarzt' => 1, 'XC' => 20, 'XC-NO' => 1, 'scores' => 1] && $pfade('?land=XZ') === ['hausarzt' => 1, 'scores' => 1] && $pfade('?land=../XA') === $pfade('') && $pfade('?land[]=XA') === $pfade(''), 'je Land');
$n = $stand()['nummer']; $db->exec('DELETE FROM bremse');
pruefe(str_contains($hoch([$sammlung($je('XD', 199, '0.1.0'))]), 'Für XD sind es zu viele Dateien') && $stand()['nummer'] === $n, 'ein Land passt immer in ein Bündel');
$db->exec("DELETE FROM regelpakete WHERE pfad LIKE '%/X_/V%' OR pfad LIKE 'kv/XC%'"); $db->exec('UPDATE regelpakete SET verteilt=0');
$hoch([$j(['fassung' => 20] + $kv)]);

// Die echte Sammlung des Herausgebers, wenn sie hier liegt (Umgebungsvariable PRAXISHERZ_ZUSATZ)
if ($o = (string)getenv('PRAXISHERZ_ZUSATZ')) {
    exec(escapeshellarg($repo . '/scripts/zusatz-buendeln') . ' ' . escapeshellarg($o) . ' ' . escapeshellarg($d . '/sammlung.json'), $_, $c);
    $alle = glob($d . '/sammlung*.json'); $sum = 0;
    foreach ($alle as $f) { $sum += $n = count(json_decode((string)file_get_contents($f), true)['dateien']); $db->exec('DELETE FROM bremse'); pruefe($c === 0 && str_contains($hoch([(string)file_get_contents($f)]), "$n Dateien hochgeladen"), 'echte Sammlung: ' . strip_tags($seite)); }
    pruefe($sum > 40, 'echte Sammlung vollständig');
    $db->exec("UPDATE regelpakete SET verteilt=0 WHERE pfad NOT LIKE 'kv/XX/%'");
} else echo "echte Sammlung: übersprungen (PRAXISHERZ_ZUSATZ fehlt)\n";

// Alle mitgelieferten auf einmal
$db->exec("DELETE FROM regelpakete WHERE verteilt=0");
$R = new Regelpakete($d . '/daten/lizenzen.sqlite', $geheim);
pruefe(count($R->hochladen($da)) === count($da), 'alle mitgelieferten zusammen');
$db->exec('DELETE FROM bremse');
pruefe(count(lesen(holen('/v1/regelpakete', $s1, $z1)[1])['pakete']) === count($da) + 1, 'großes Bündel');
$prot = (string)json_encode($db->query('SELECT text FROM protokoll')->fetchAll(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
pruefe(str_contains($prot, 'Regelpaket kv/XX/hausarzt/2027-1, Fassung 4 hochgeladen.') && str_contains($prot, 'ausgeliefert.') && !str_contains($prot, 'praxis@'), 'Protokoll');

ende('Regelpakete');
