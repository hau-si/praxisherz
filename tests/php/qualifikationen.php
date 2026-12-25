<?php
declare(strict_types=1);
// Qualifikationen aus der Personalakte: geprüft lesen, Rang vor dem Benutzerkonto, Abgelaufenes, Anzeige am Benutzer mit Weg in die Akte, Rückfall ohne das Modul, Wirkung auf die
// Ziffern. Dazu: Die Datei, die das Modul Personal schreibt, versteht die Basis. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Besuchsdaten as D, Hausbesuche, Modules, Qualifikationen as Q, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$dir = tmpdir(); Q::$ordner = $dir; $datei = "$dir/qualifikationen.json";
$leer = ['naepa' => '', 'verah' => '', 'tele' => '', 'geri' => false, 'palli_zusatz' => false, 'palli_kvb' => '', 'kurs40' => false];
$legen = static function (array $personen, array $dazu = []) use ($datei): void { file_put_contents($datei, json_encode($dazu + ['format' => 1, 'stand' => '2027-01-01T08:00:00', 'personen' => $personen])); };
$p = static fn(string $login, string $art, array $x): array => ['login' => $login, 'art' => $art] + $x + $leer;
$plus = static fn(int $t): string => date('Y-m-d', time() + $t * 86400);
[$carla] = $env->user('carla'); [$doc] = $env->user('doc'); [$udo] = $env->user('udo');
D::personSpeichern($env->db, $carla, D::personPruefen(['rolle' => 'verah', 'verah' => '2022-01-01']));
D::personSpeichern($env->db, $doc, D::personPruefen(['rolle' => 'arzt', 'palli_zusatz' => '1', 'palli_kvb' => '2025-01-01', 'geri' => '1']));
$ist = static fn(int $uid): array => D::person($env->db, $uid);

// ---- Ohne Datei gilt das Konto ----
check(Q::lesen() === null && $ist($carla)['verah'] === '2022-01-01' && $ist($doc)['geri'], 'ohne Modul Personal: Benutzerkonto');

// ---- Rang: Akte vor Konto, auch wenn dort nichts (mehr) steht ----
$legen([$p('carla', 'mfa', ['naepa' => '2024-02-01'])]);
check($ist($carla) == ['rolle' => 'naepa', 'naepa' => '2024-02-01'] + $leer, 'Akte: NäPa statt VERAH vom Konto: ' . json_encode($ist($carla)));
check($ist($doc) == ['rolle' => 'arzt'] + $leer, 'nicht in der Datei: Rolle bleibt, Qualifikationen vom Konto gelten nicht mehr');
$legen([$p('carla', 'mfa', ['naepa' => '2024-02-01', 'verah' => '2023-03-01'])]);
check($ist($carla)['rolle'] === 'verah' && $ist($carla)['naepa'] === '2024-02-01', 'beides: die Wahl am Konto entscheidet');
$legen([$p('doc', 'arzt', ['geri' => true]), $p('udo', 'arzt', ['kurs40' => true])]);
check($ist($doc)['geri'] && !$ist($doc)['palli_zusatz'] && $ist($doc)['palli_kvb'] === '' && $ist($udo)['rolle'] === 'arzt', 'Arzt aus der Akte, auch ohne Rolle am Konto');
check(isset(D::besucher($env->db)["arzt:$udo"]) && D::vorwahl($env->db, $udo) === "arzt:$udo", '„Besucht von“ kennt ihn');
$legen([$p('doc', 'mfa', ['tele' => '2024-01-01'])]); check($ist($doc)['rolle'] === 'mfa', 'Akte widerspricht der Rolle Arzt');
$legen([]); check($ist($carla) == ['rolle' => 'verah'] + $leer && Q::lesen() === ['alt' => false, 'kaputt' => false, 'personen' => []], 'leere Datei: Akten gelten, niemand hat etwas');

// ---- Jede Angabe geprüft ----
$legen([$p('carla', 'mfa', ['naepa' => $plus(3), 'verah' => '2026-02-30', 'tele' => 'gestern', 'geri' => true])]);
check($ist($carla) == ['rolle' => 'verah'] + $leer, 'Zukunft, Unfug und Unpassendes gelten nicht');
$legen([$p('udo', 'arzt', ['geri' => 1, 'kurs40' => 'ja', 'palli_kvb' => ['x']])]); check($ist($udo) == ['rolle' => 'arzt'] + $leer, 'Haken nur bei true');
$legen(['x', $p('../doc', 'arzt', ['geri' => true]), $p('doc', 'azubi', ['geri' => true]), $p('carla', 'mfa', ['naepa' => '2024-02-01']), $p('carla', 'mfa', ['naepa' => '2020-02-01'])]);
check(array_keys(Q::lesen()['personen']) === ['carla'] && $ist($carla)['naepa'] === '2024-02-01', 'fremde Namen und Beschäftigungen fallen weg, der erste Eintrag zählt');
foreach (['kein JSON' => '{', 'anderes Format' => '{"format":2,"personen":[{"login":"carla","art":"mfa","naepa":"2024-02-01"}]}', 'zu groß' => str_repeat(' ', 300000) . '{}', 'keine Liste' => '{"format":1,"personen":"x"}'] as $was => $roh) {
    file_put_contents($datei, $roh); check(Q::lesen() === ['alt' => false, 'kaputt' => true, 'personen' => []] && $ist($carla)['naepa'] === '' && $ist($carla)['verah'] === '', "$was: keine Angabe, auch nicht die vom Konto");
}

// ---- Abgelaufenes: wer ausscheidet, fällt aus der Datei; eine nicht mehr geprüfte Datei gilt nicht ----
$legen([$p('carla', 'mfa', ['naepa' => '2024-02-01'])]);
touch($datei, time() - 13 * 86400); check($ist($carla)['naepa'] !== '', '13 Tage: gilt noch');
touch($datei, time() - 15 * 86400); check(Q::lesen() === ['alt' => true, 'kaputt' => false, 'personen' => []] && $ist($carla) == ['rolle' => 'verah'] + $leer, '15 Tage nicht geprüft: gilt nicht');
touch($datei);
Q::$modul = false; check(Q::lesen() === null && $ist($carla)['verah'] === '2022-01-01', 'Datei ohne installiertes Modul: Benutzerkonto'); Q::$modul = true;

// ---- Am Benutzer: nur Anzeige mit Weg in die Akte ----
$modul = static fn(string $id, array $rechte): array => ['module' => ['id' => $id, 'name' => ucfirst($id), 'version' => '1.0.0', 'icon' => 'x', 'core_api' => '2'], 'web' => ['path' => "/$id"], 'rights' => $rechte];
[$adm, $aid] = admin_browser($env);
check(str_contains($adm->get("/verwaltung/benutzer/$carla")->body, 'name="hb[verah]" value="2022-01-01"'), 'ohne Modul in der Basis: von Hand, auch wenn eine Datei liegt');
$env->modules = Modules::fromArray([...array_values($env->modules->all()), $modul('personal', [['id' => 'akte', 'label' => 'Personalakten']])]);
$env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
$s = $adm->get("/verwaltung/benutzer/$carla")->body;
check(str_contains($s, 'Qualifikationen aus der Personalakte') && str_contains($s, 'NäPa: Genehmigung der KVB vom 01.02.2024') && str_contains($s, 'href="/personal/team?konto=carla"') && !str_contains($s, 'name="hb['), 'nur Anzeige mit Link');
check(str_contains($s, 'Rolle: <strong>NäPa</strong>') && str_contains($s, 'gilt nicht mehr') && str_contains($s, 'VERAH seit 01.01.2022'), 'was am Konto stand, geht nicht still verloren');
$adm->post("/verwaltung/benutzer/$carla", ['display' => 'Carla', 'active' => '1', 'hb' => ['da' => '1', 'rolle' => 'mfa', 'verah' => '2020-01-01', 'naepa' => '2020-01-01']]);
check(D::konto($env->db, $carla) == ['rolle' => 'mfa', 'verah' => '2022-01-01'] + $leer && $ist($carla)['naepa'] === '2024-02-01', 'älteres Formular: nur die Rolle, sonst bleibt das Konto');
$s = $adm->get("/verwaltung/benutzer/$doc")->body;
check(str_contains($s, 'Keine eingetragen.') && str_contains($s, 'name="hb[rolle]" value="arzt" checked') && !str_contains($s, 'name="hb[palli_kvb]"'), 'ohne Akte: Rolle weiter von Hand');
$adm->post("/verwaltung/benutzer/$udo", ['display' => 'Udo', 'active' => '1', 'hb' => ['da' => '1', 'rolle' => 'naepa']]);
check($ist($udo)['rolle'] === 'naepa' && str_contains($adm->get("/verwaltung/benutzer/$udo")->body, '>Datum fehlt<'), 'NäPa ohne Datum: Datum fehlt');
$legen([$p('carla', 'mfa', ['naepa' => '2024-02-01', 'verah' => '2023-03-01'])]);
$s = $adm->get("/verwaltung/benutzer/$carla")->body; check(str_contains($s, 'name="hb[rolle]" value="verah"') && !str_contains($s, 'value="arzt"'), 'NäPa und VERAH: Wahl zwischen beiden');
touch($datei, time() - 15 * 86400); check(str_contains($adm->get("/verwaltung/benutzer/$carla")->body, 'Stand zu alt'), 'zu alt: steht da');
$davor = (string)file_get_contents($datei); file_put_contents($datei, '{'); $t = $adm->get("/verwaltung/benutzer/$carla")->body; check(str_contains($t, 'Nicht lesbar') && !str_contains($t, 'Keine eingetragen') && !str_contains($t, 'gilt nicht mehr'), 'nicht lesbar: steht da'); file_put_contents($datei, $davor);

// ---- Bis zur Ziffer: Genehmigung aus der Akte, dann entzogen ----
$rid = Verzeichnis::speichern(0, ['nummer' => '77', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '01.02.1940', 'anschrift' => "Musterweg 3\n12345 Musterstadt", 'tel' => []], 'patient', 'Test');
Verzeichnis::versicherungSetzen($rid, 'gesetzlich', 'Test');
$h = new Hausbesuche($env->db, new Zeiten($env->db), $env->config->dataDir); $h->ziffernEinstellen(true, 'leer'); $h->daten()->speichern($rid, ['wohnform' => 'wohnung'], 'Test');
$b = (int)$h->vormerken($rid, ['tag' => 'heute'], 'Carla')['id']; $h->erledigen($b, 'Carla', "naepa:$carla");
$merker = static fn(): string => implode(' ', array_column($h->merker()->fuer($rid), 'ziffer'));
check(str_contains($merker(), '03062'), 'NäPa mit Genehmigung aus der Akte: ' . $merker());
$legen([]); D::personSpeichern($env->db, $carla, D::personPruefen(['rolle' => 'naepa', 'naepa' => '2024-02-01']));
$v = $h->ziffernFrisch($b, '')['v']; $w = implode(' ', array_column($v['warum'], 'text'));
check(in_array('38100', array_column($v['zeilen'], 'ziffer'), true) && !in_array('03062', array_column($v['zeilen'], 'ziffer'), true) && str_contains($w, 'Datum fehlt'), 'aus der Akte genommen: 38100, Begründung „Datum fehlt“, das Konto zählt nicht: ' . $w);

// ---- Was das Modul schreibt, versteht die Basis ----
$quelle = (string)file_get_contents(dirname(__DIR__, 2) . '/modules/personal/src/Qualifikationen.php');
preg_match_all("/'([a-z0-9_]+)' => \['[^']+', (?:true|false)\]/", $quelle, $m);
$felder = $m[1]; sort($felder); $basis = array_diff(array_keys(D::PERSON), ['rolle']); sort($basis);
check($felder === $basis && str_contains($quelle, "'/qualifikationen.json'") && str_contains($quelle, "'format' => 1"), 'gleiche Felder in Modul und Basis: ' . implode(' ', $felder));
echo "Qualifikationen: ok\n";
