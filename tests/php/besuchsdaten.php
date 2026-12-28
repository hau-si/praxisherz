<?php
declare(strict_types=1);
// Stammdaten für Hausbesuche: Wohnform, Stockwerk und Tür, HZV-Vertrag, Heim mit Vertrag und Stationen, Benutzer mit Rolle und Genehmigung, bestellt und besucht.
// Palliativ und die übrigen Gesundheitsangaben nur mit beiden Rechten und nirgends außerhalb der eigenen Datei. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Bereiche, Besuchsdaten as D, HausbesuchSeite, Hausbesuche, Request, Verzeichnis, Web, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$spool = tmpdir(); mkdir("$spool/tasks"); Bereiche::$wurzel = $spool;
$wirft = static function (callable $f, string $text): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return; } check(false, "ohne Fehler: $text"); };
$heute = Zeiten::heute();
$plus = static fn(int $n): string => Zeiten::plus($heute, $n);

// ---- Stockwerk: gleiche Schreibweise, Reihenfolge von unten nach oben ----
foreach (['2' => '2. OG', '2.OG' => '2. OG', '2. Stock' => '2. OG', '12. Etage' => '12. OG', 'eg' => 'EG', 'Erdgeschoss' => 'EG', '0' => 'EG', 'Keller' => 'UG', '-1' => 'UG', '2. UG' => '2. UG', 'Dachgeschoss' => 'DG', ' Hochparterre ' => 'Hochparterre', '' => ''] as $ein => $aus)
    check(D::stockwerk((string)$ein) === $aus, "Stockwerk „{$ein}“: " . D::stockwerk((string)$ein));
$s = ['', 'DG', '10. OG', '2. OG', 'EG', 'UG', '2. UG', '1. OG'];
usort($s, static fn(string $a, string $b): int => D::stockRang($a) <=> D::stockRang($b));
check($s === ['2. UG', 'UG', 'EG', '1. OG', '2. OG', '10. OG', 'DG', ''], 'Reihenfolge: ' . implode('|', $s));

$heim = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '', 'email_fest' => '', 'kim' => '', 'anschrift' => "Parkweg 1\n12345 Musterstadt"], 'fest', 'Anna');
$zwei = Verzeichnis::speichern(0, ['name' => 'Haus am See', 'symbol' => 'pflegeheim', 'telefon' => '030 5550200', 'fax' => '', 'email_fest' => '', 'kim' => '', 'anschrift' => "Seeweg 2\n12345 Musterstadt"], 'fest', 'Anna');
$bereich = static fn(string $name, string $symbol = ''): int => Verzeichnis::bereichSpeichern($heim, 0, ['name' => $name, 'kurz' => '', 'telefon' => '030 5550120', 'fax' => '', 'symbol' => $symbol], 'Anna');
$west = $bereich('West', '1'); $ost = $bereich('Ost');
$pat = static fn(string $nr, string $nach, string $anschrift = ''): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => 'Alex', 'nachname' => $nach, 'geburt' => '01.02.1940', 'anschrift' => $anschrift, 'tel' => ['']], 'patient', 'Test');
$haus = "Hauptstr. 5a\n12345 Musterstadt";
[$ada, $ben, $cem, $dan] = [$pat('1', 'Aal', $haus), $pat('2', 'Bär', $haus), $pat('3', 'Chamäleon'), $pat('4', 'Dachs')];
$elf = $pat('5', 'Elch'); $fay = $pat('6', 'Falke');
foreach ([[$cem, $west, '10'], [$dan, $west, '9'], [$elf, $ost, '1'], [$fay, $west, '2']] as [$p, $w, $z]) Verzeichnis::heimSetzen($p, $heim, $w, $z, 'Test');

// ---- Datei der vorigen Fassung wird umgestellt, Besuche bleiben ----
$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
$alt = $h->vormerken($ada, ['tag' => 'heute', 'grund' => 'Verband'], 'Carla')['id'];
$h = null;
$roh = new PDO("sqlite:$dir/hausbesuche.sqlite");
foreach (['DROP TABLE orte', 'DROP TABLE angaben', 'DROP TABLE heime', 'DROP TABLE stockwerke', 'DROP TABLE ziffern', 'DROP TABLE merker', 'ALTER TABLE besuche DROP COLUMN bestellt', 'ALTER TABLE besuche DROP COLUMN besucht', 'ALTER TABLE besuche DROP COLUMN von', 'PRAGMA user_version = 1'] as $sql) $roh->exec($sql);
$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
check($h->besuch($alt)['grund'] === 'Verband' && $h->besuch($alt)['von'] === '' && $h->daten()->patient($ada) === D::leer(), 'umgestellt');
$d = $h->daten();

// ---- Patient: nur Geändertes, HZV-Vertrag nur bei HZV, Heim geht vor ----
$form = static fn(array $ang, array $mehr = [], array $vor = []): array => ['ang' => $ang, 'ang_vorher' => $vor] + $mehr;
$n = D::pruefen($form(['stock' => '2', 'tuer' => 'links', 'klingel' => 'Muster', 'weg' => 'Eingang im Hof', 'hzv' => 'aok', 'betreuarzt' => '1'], ['wohnform' => 'haushalt', 'versicherung' => 'hzv'], D::vorher(D::leer(), null, false)), false);
check($n === ['wohnform' => 'haushalt', 'stock' => '2. OG', 'tuer' => 'links', 'klingel' => 'Muster', 'weg' => 'Eingang im Hof', 'hzv' => 'aok'], 'geprüft: ' . json_encode($n));
$d->speichern($ada, $n, 'Carla');
check($d->platz(Verzeichnis::eintrag($ada), null)['text'] === '2. OG, Tür links' && $d->patient($ada)['wer'] === 'Carla' && D::wohnform($d->patient($ada), Verzeichnis::eintrag($ada)) === 'haushalt', 'Stockwerk und Tür');
$d->speichern($ben, D::pruefen($form(['stock' => 'EG', 'tuer' => 'Whg. 3']), false), 'x');
check($d->platz(Verzeichnis::eintrag($ben), null)['text'] === 'EG, Whg. 3', 'eigene Schreibweise der Tür bleibt');
$vor = D::vorher($d->patient($ada), Verzeichnis::eintrag($ada), false);
check(D::pruefen($form($vor, ['wohnform' => 'haushalt', 'versicherung' => 'hzv'], $vor), false) === [], 'nichts geändert ⇒ nichts schreiben (zweites Gerät)');
check(D::pruefen($form(['hzv' => 'aok', 'betreuarzt' => '1'], ['versicherung' => 'gesetzlich'], $vor), false) === ['hzv' => ''], 'nicht mehr HZV: der Vertrag geht mit');
$wirft(fn() => D::pruefen($form(['hzv' => 'xyz'], ['versicherung' => 'hzv']), false), 'HZV-Vertrag');
check(array_keys(D::HZV) === ['', 'aok', 'bkk', 'ek', 'tk', 'bahn', 'bosch', 'ikk', 'svlfg'], 'acht Verträge in Bayern');

// ---- Gesundheitsangaben: ohne das zweite Recht zählen sie nie ----
$g = ['besuch_da' => '1', 'pflegegrad' => '1', 'geri' => 'syndrom', 'pall' => '1', 'palliativ' => $plus(-30), 'sapv' => '1', 'assess' => $plus(-60)];
check(D::pruefen($form($g), false) === [], 'mitgeschickt, aber ohne Recht: nichts');
$n = D::pruefen($form($g, [], D::vorher(D::leer(), null, true)), true);
check($n === ['pflegegrad' => 1, 'geri' => 'syndrom', 'assess' => $plus(-60), 'palliativ' => $plus(-30), 'sapv' => 1], 'mit beiden Rechten: ' . json_encode($n));
$d->speichern($cem, $n, 'Carla');
check(D::pruefen($form(['besuch_da' => '1', 'pflegegrad' => '1', 'geri' => 'syndrom', 'assess' => $plus(-60), 'sapv' => '1'], [], D::vorher($d->patient($cem), Verzeichnis::eintrag($cem), true)), true) === ['palliativ' => '', 'sapv' => 0], 'Haken weg: auch SAPV weg');
$wirft(fn() => D::pruefen($form(['palliativ' => $plus(3)] + $g), true), 'Zukunft');
check(D::pruefen($form(['palliativ' => ''] + $g), true)['palliativ'] === $heute, 'ohne Datum: ab heute');

// ---- Heim: Stockwerk des Wohnbereichs, eigenes geht vor und gilt nur dort; Reihenfolge nach Station, Stockwerk, Zimmer ----
check($d->platz(Verzeichnis::eintrag($cem), Verzeichnis::heimVon(Verzeichnis::eintrag($cem)))['text'] === '1. OG', 'Stockwerk-Zeichen des Wohnbereichs zählt');
$d->stockwerkSetzen($west, '2'); $d->stockwerkSetzen($ost, 'EG');
$d->speichern($fay, D::pruefen($form(['h_stock' => '3'], ['wohnform' => 'heim', 'heim' => (string)$heim, 'vorher_heim' => "$heim|$west|2"], ['h_stock' => '', 'wohnform' => 'heim']), false), 'x');
$wo = static fn(int $p): string => $d->platz(Verzeichnis::eintrag($p), Verzeichnis::heimVon(Verzeichnis::eintrag($p)))['text'];
check([$wo($cem), $wo($fay), $wo($elf)] === ['2. OG', '3. OG', 'EG'], 'eingetragen: ' . json_encode([$wo($cem), $wo($fay), $wo($elf)]));
check(array_column($d->ordnen($heim, Verzeichnis::bewohner($heim)), 'nachname') === ['Dachs', 'Chamäleon', 'Falke', 'Elch'], 'Bewohner: ' . json_encode(array_column($d->ordnen($heim, Verzeichnis::bewohner($heim)), 'nachname'), JSON_UNESCAPED_UNICODE));
foreach ([$cem, $dan, $elf, $fay, $ben] as $p) $h->vormerken($p, ['tag' => 'heute'], 'Carla');
$namen = static fn(): array => array_map(static fn(array $o): array => array_column(array_column($o['besuche'], 'e'), 'nachname'), $h->uebersicht()['heute']);
check($namen() === [['Dachs', 'Chamäleon', 'Falke', 'Elch'], ['Bär', 'Aal']], 'Fahrt nach Station, Stockwerk, Zimmer; Nachbarn von unten nach oben: ' . json_encode($namen(), JSON_UNESCAPED_UNICODE));
$roh->exec("UPDATE besuche SET tag = '" . $plus(-1) . "' WHERE rid = $elf");
check($namen()[0] === ['Dachs', 'Chamäleon', 'Falke', 'Elch'], 'von gestern übrig: die Reihenfolge bleibt');
$h->speichern((int)$h->offenFuer($elf)['id'], ['dringend_da' => '1', 'dringend' => '1']);
check($namen()[0][0] === 'Elch', 'Dringendes zuerst');
Verzeichnis::speichern($fay, ['nachname' => 'Falke', 'heim_da' => '1', 'wohnform' => 'heim', 'heim' => (string)$zwei, 'heim_bereich' => '0', 'zimmer' => '4'], 'patient', 'Test');
check($wo($fay) === '', 'umgezogen: das Stockwerk des früheren Heims gilt nicht mehr');

// ---- Heim: Vertrag mit Zeitraum, Berechtigung und Auskunft ----
check(D::vertrag($d->heim($heim), $heute) === '' && $d->heim($heim)['personal'] === 1, 'ohne Vertrag, mit Pflegepersonal');
$wirft(fn() => D::heimPruefen(['koop' => '1']), 'ab wann');
$wirft(fn() => D::heimPruefen(['koop' => '1', 'koop_ab' => '2026-05-01', 'koop_bis' => '2026-04-01']), 'vor seinem Beginn');
$wirft(fn() => D::heimPruefen(['kvb' => $plus(2)]), 'Zukunft');
$d->heimSpeichern($heim, D::heimPruefen(['koop' => '1', 'koop_ab' => '01.01.2026', 'kvb' => '2026-02-15', 'personal' => '1', 'stationen' => '1', 'auskunft' => '2026-03-01']), 'Carla');
$k = $d->heim($heim);
check([D::vertrag($k, '2025-12-31'), D::vertrag($k, '2026-02-14'), D::vertrag($k, '2026-02-15'), D::vertrag(['koop_bis' => '2026-06-30'] + $k, '2026-07-01')] === ['kuenftig', 'ohne', 'gilt', 'vorbei'], 'Vertrag je Tag');

// ---- Benutzer: Rolle, Genehmigungen, Vorauswahl ----
[$doc] = $env->user('doktor'); $env->db->query('UPDATE users SET display = ? WHERE id = ?', ['Dr. Beispiel', $doc]);
[$cid] = $env->user('carla'); $env->users->setRoles($cid, ['MFA']);
check(D::besucher($env->db) === D::ROLLEN && D::vorwahl($env->db, $doc) === '', 'noch niemand eingetragen: nur die Rollen, nichts vorgewählt');
D::personSpeichern($env->db, $doc, D::personPruefen(['rolle' => 'arzt', 'palli_zusatz' => '1', 'palli_kvb' => '2026-01-05', 'naepa' => '2026-01-01']));
D::personSpeichern($env->db, $cid, D::personPruefen(['rolle' => 'naepa', 'naepa' => '2026-07-01', 'verah' => '2024-03-01', 'palli_zusatz' => '1']));
$p = D::person($env->db, $doc);
check($p['palli_zusatz'] && $p['palli_kvb'] === '2026-01-05' && $p['naepa'] === '' && !D::person($env->db, $cid)['palli_zusatz'] && D::person($env->db, $cid)['verah'] === '2024-03-01', 'je Rolle nur, was dazugehört');
check(D::besucher($env->db) === ["arzt:$doc" => 'Dr. Beispiel', "naepa:$cid" => 'Carla (NäPa)', 'verah' => 'VERAH', 'mfa' => 'MFA'], 'Auswahl: ' . json_encode(D::besucher($env->db)));
check(D::vorwahl($env->db, $cid) === "naepa:$cid", 'sie selbst');

// ---- Besuch: bestellt, besucht von, besucht um; Rückgängig nimmt es mit ----
$eingang = time() - 7200;
$gus = $pat('7', 'Gans', $haus);
$g = $h->vormerken($gus, ['tag' => 'heute', 'dringend' => true, 'modul' => 'telefon', 'kennung' => date('Ymd_His', $eingang) . '_auf-0a1b'], 'Carla')['id'];
check(Hausbesuche::bestelltAm($h->besuch($g)) === $eingang, 'bestellt = Eingang des Anliegens');
$wirft(fn() => $h->speichern($g, ['bestellt' => date('Y-m-d\TH:i', time() + 7200), 'dringend_da' => '1', 'dringend' => '1']), 'Zukunft');
$um = date('Y-m-d\TH:i', $eingang - 600);
$h->speichern($g, $in = ['dringend_da' => '1', 'dringend' => '1', 'bestellt' => $um, 'von' => "arzt:$doc"]);
check(date('Y-m-d\TH:i', Hausbesuche::bestelltAm($h->besuch($g))) === $um && $h->besuch($g)['von'] === "arzt:$doc" && Hausbesuche::vorher($in) === ['dringend' => '1', 'bestellt' => $um, 'von' => "arzt:$doc"], 'geändert');
$h->speichern($g, ['dringend_da' => '1', 'bestellt' => $um]);
check(Hausbesuche::bestelltAm($h->besuch($g)) === 0 && (int)$h->besuch($g)['bestellt'] === 0, 'nicht mehr dringend: nichts bestellt');
$h->speichern($g, ['von' => "naepa:$doc"]); check($h->besuch($g)['von'] === 'naepa', 'Konto ohne diese Rolle: nur die Rolle');
$h->speichern($g, ['von' => 'chef']); check($h->besuch($g)['von'] === '', 'unbekannte Rolle');
$e = $h->erledigen($g, 'Carla', "arzt:$doc");
$b = $h->besuch($g);
check($b['von'] === "arzt:$doc" && Hausbesuche::besuchtAm($b) === (int)$b['erledigt'], 'erledigt: Vorauswahl und Uhrzeit von selbst');
$h->besuchtSetzen($g, ['von' => "naepa:$cid", 'besucht' => $um]);
check($h->besuch($g)['von'] === "naepa:$cid" && date('Y-m-d\TH:i', Hausbesuche::besuchtAm($h->besuch($g))) === $um, 'berichtigt');
$h->zurueck($g, $e['fassung']);
check($h->besuch($g)['stand'] === 'offen' && $h->besuch($g)['von'] === '' && (int)$h->besuch($g)['besucht'] === 0, 'Rückgängig geht auch nach der Berichtigung');
$wirft(fn() => $h->besuchtSetzen($g, []), 'noch nicht erledigt');

// ---- Seiten: Rechte, Formulare, Anzeige ----
$anmelden = static function (string $login) use ($env): Browser { $b = new Browser($env); $b->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']); $b->get('/konto'); return $b; };
[$vid] = $env->user('vera'); $env->users->setBasisRechte($vid, ['patienten']);          // darf ins Verzeichnis, nicht zu den Hausbesuchen
// Die Wörter der Menüsuche stehen auf jeder Seite und sagen nichts über Patienten: Für die Prüfungen auf „palliativ“ zählen sie nicht mit
$ohneSuche = static fn(string $s): string => (string)preg_replace('~<script type="application/json" id="menu-suchindex">.*?</script>~s', '', $s);
[$c, $vera] = [$anmelden('carla'), $anmelden('vera')];
$v = '/verwaltung/patienten'; $p = HausbesuchSeite::PFAD;
$s = $c->get("$v?id=$cem")->body;
check(str_contains($s, 'Für Hausbesuche') && str_contains($s, 'name="ang[pall]" value="1" checked') && str_contains($s, 'name="ang[palliativ]" value="' . $plus(-30) . '"') && !preg_match('/style="|onclick=/', $s), 'mit beiden Rechten alles da');
$s = $ohneSuche($vera->get("$v?id=$cem")->body);          // ohne Recht fehlen auch die Suchwörter
check($vera->last->status === 200 && !preg_match('/palliativ|pflegegrad|geriatr|sapv|assess/i', $s) && str_contains($s, 'name="wohnform" value="heim" checked') && str_contains($s, 'name="ang[hzv]"'), 'ohne das Recht Hausbesuche steht nichts davon auf der Seite');
$grund = ['aktion' => 'speichern', 'art' => 'patient', 'nummer' => '3', 'vorname' => 'Alex', 'nachname' => 'Chamäleon', 'geburt' => '01.02.1940', 'heim_da' => '1', 'vorher_heim' => "$heim|$west|10", 'heim' => (string)$heim, 'heim_bereich' => (string)$west, 'zimmer' => '10', 'wohnform' => 'heim', 'versicherung' => 'hzv', 'rid' => (string)$cem];
check($vera->post($v, $grund + $form(['h_stock' => '', 'hzv' => 'tk', 'betreuarzt' => '1', 'besuch_da' => '1', 'pflegegrad' => '0', 'geri' => ''], [], ['h_stock' => '', 'hzv' => '', 'betreuarzt' => '1', 'wohnform' => 'heim']))->status === 303, 'gespeichert');
$a = $d->patient($cem);
check($a['hzv'] === 'tk' && $a['palliativ'] === $plus(-30) && $a['pflegegrad'] === 1, 'Vertrag da, Gesundheitsangaben unberührt');
$r = $c->post($v, ['nachname' => 'Anders'] + $grund + $form(['besuch_da' => '1', 'pflegegrad' => '1', 'geri' => '', 'pall' => '1', 'palliativ' => $plus(5)]));
check($r->status === 422 && str_contains($r->body, 'Zukunft') && Verzeichnis::eintrag($cem)['nachname'] === 'Chamäleon', 'falsches Datum: gar nichts gespeichert');
$s = $ohneSuche($c->get("$v?art=fest&id=$heim")->body);
check(str_contains($s, 'id="heimdaten"') && str_contains($s, 'Vertrag gilt') && str_contains($s, 'West · 2. OG · Zi. 9') && !str_contains($s, 'palliativ'), 'Heim: Vertrag und Bewohner mit Stockwerk');
check($c->post($v, ['aktion' => 'heim-daten', 'art' => 'fest', 'rid' => (string)$heim, 'koop' => '1', 'koop_ab' => '2026-01-01', 'koop_bis' => '2026-01-31'])->status === 303 && str_contains($c->get("$v?art=fest&id=$heim")->body, 'Vertrag abgelaufen'), 'abgelaufen');
check($c->post($v, ['aktion' => 'heim-daten', 'art' => 'fest', 'rid' => (string)$cem])->status === 422 && $env->user('bert') && $anmelden('bert')->post($v, ['aktion' => 'heim-daten', 'rid' => (string)$heim])->status === 403, 'nur an festen Einträgen, nur mit Recht');
$c->post($v, ['aktion' => 'bereich-speichern', 'art' => 'fest', 'rid' => (string)$heim, 'bid' => (string)$ost, 'name' => 'Ost', 'kurz' => '', 'telefon' => '030 5550121', 'stock' => 'Erdgeschoss']);
check(str_contains($c->get("$v?art=fest&id=$heim&b=$ost")->body, 'name="stock" maxlength="20" value="EG"'), 'Stockwerk am Wohnbereich');

$b1 = (int)$h->offenFuer($ada)['id']; $b2 = (int)$h->offenFuer($cem)['id'];
$s = $c->get("$p?id=$b1")->body;
check(str_contains($s, '<strong class="hb-platz">2. OG, Tür links</strong>') && str_contains($s, 'Klingel Muster · Eingang im Hof') && str_contains($s, 'Hauptstr. 5a, 2. OG, Tür links') && str_contains($s, 'name="von" value="naepa:' . $cid . '" checked'), 'am Besuch bei der Adresse, in der Liste, eigene Rolle vorgewählt');
check(!str_contains($s, 'class="tag warn">palliativ') && str_contains($c->get("$p?id=$b2")->body, 'class="tag warn">palliativ'), 'palliativ steht nur an diesem Besuch');
check($c->post($p, ['aktion' => 'platz', 'id' => (string)$b1, 'ang' => ['stock' => '4', 'tuer' => 'links'], 'ang_vorher' => ['stock' => '2. OG', 'tuer' => 'links']])->status === 303 && $d->patient($ada)['stock'] === '4. OG' && $d->patient($ada)['klingel'] === 'Muster', 'vor Ort ergänzt');
check($c->post($p, ['aktion' => 'platz', 'id' => (string)$b2, 'ang' => ['h_stock' => '5', 'besuch_da' => '1', 'pflegegrad' => '0', 'geri' => ''], 'ang_vorher' => ['h_stock' => '']])->status === 303 && $wo($cem) === '5. OG' && $d->patient($cem)['pflegegrad'] === 1, 'im Heim nur das Stockwerk');
$c->post($p, ['aktion' => 'speichern', 'still' => '1', 'id' => (string)$b1, 'grund' => 'Verband', 'von' => "arzt:$doc", 'vorher' => ['von' => "naepa:$cid"]]);
check($h->besuch($b1)['von'] === "arzt:$doc" && str_contains($c->get("$p?id=$b2")->body, 'name="von" value="arzt:' . $doc . '" checked'), 'für den Arzt mitgeschrieben: gilt heute auch für den nächsten');
$c->post($p, ['aktion' => 'erledigt', 'id' => (string)$b2]);
$s = $c->get("$p?id=$b2&ansicht=erledigt")->body;
check($h->besuch($b2)['von'] === "arzt:$doc" && str_contains($s, 'von Dr. Beispiel') && $c->post($p, ['aktion' => 'besucht', 'id' => (string)$b2, 'von' => "naepa:$cid", 'besucht' => date('Y-m-d\TH:i', time() - 3600)])->status === 303 && $h->besuch($b2)['von'] === "naepa:$cid", 'nachträglich berichtigt');
$druck = $c->get("$p/druck")->body;
check(str_contains($druck, '4. OG, Tür links · Klingel Muster · Eingang im Hof') && !preg_match('/palliativ|pflegegrad/i', $druck), 'Fahrtliste mit Stockwerk und Klingel, ohne Gesundheitsangaben');

// ---- Benutzer: nur Admin ----
[$adm] = admin_browser($env);
$s = $adm->get("/verwaltung/benutzer/$doc")->body;
check(str_contains($s, 'id="hausbesuch"') && str_contains($s, 'name="hb[rolle]" value="arzt" checked') && str_contains($s, 'name="hb[palli_kvb]" value="2026-01-05"'), 'Rolle und Genehmigung am Benutzer');
check($adm->post("/verwaltung/benutzer/$doc", ['display' => 'Dr. Beispiel', 'active' => '1', 'hb' => ['da' => '1', 'rolle' => 'arzt', 'palli_kvb' => $plus(9)]])->status === 422 && D::person($env->db, $doc)['palli_kvb'] === '2026-01-05', 'Genehmigung in der Zukunft: nichts gespeichert');
check($adm->post("/verwaltung/benutzer/$doc", ['display' => 'Dr. Beispiel', 'active' => '1', 'hb' => ['da' => '1', 'rolle' => 'arzt', 'kurs40' => '1']])->status === 200 && D::person($env->db, $doc)['kurs40'] && D::person($env->db, $doc)['palli_kvb'] === '', 'gespeichert');
$adm->post("/verwaltung/benutzer/$doc", ['display' => 'Dr. Beispiel', 'active' => '1']);
check(D::person($env->db, $doc)['kurs40'], 'Formular ohne den Bereich ändert ihn nicht');
check($c->post("/verwaltung/benutzer/$cid", ['hb' => ['da' => '1', 'rolle' => 'arzt']])->status === 403, 'nicht für sich selbst');

// ---- Palliativ steht nur in der eigenen Datei ----
$marke = $plus(-30);
$pdo = new PDO('sqlite:' . Verzeichnis::$ordner . '/patienten.sqlite');
$alles = '';
foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN) as $t) $alles .= json_encode($pdo->query("SELECT * FROM $t")->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
$alles .= (string)file_get_contents($env->audit->path()) . json_encode($env->db->query("SELECT * FROM settings WHERE key NOT LIKE 'ziffern.person.%'")->fetchAll(), JSON_UNESCAPED_UNICODE);
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($spool, FilesystemIterator::SKIP_DOTS)) as $f) $alles .= (string)file_get_contents((string)$f);
$karte = $c->defaultWeb()->handle(new Request('POST', '/patienten/karte', [], [], [Auth::COOKIE => $c->cookie], ['host' => $c->host, 'origin' => 'https://' . $c->host, 'user-agent' => 'Test', 'content-type' => 'application/json'], $c->ip,
    json_encode(['modul' => 'core', 'csrf' => Web::moduleCsrf($c->csrf, 'core'), 'rid' => $cem, 'patient' => (object)[]])))->body;
foreach (['Verzeichnis, Protokoll, Austausch' => $alles, 'Patientenkarte' => $karte, 'Startseite' => $c->get('/')->body, 'Liste der Patienten' => $c->get($v)->body, 'Übersicht' => $c->get("$v?id=$cem&ansicht=uebersicht")->body] as $wo2 => $text)
    check($text !== '' && !preg_match('/palliativ/i', $text = $ohneSuche($text)) && !str_contains($text, $marke), "$wo2 ohne palliativ");
check(str_contains($karte, 'Cham') || str_contains($karte, 'verzeichnis'), 'Karte antwortet');

// ---- Gelöscht: Angaben gehen gleich mit ----
$zahl = static fn(string $t): int => (int)$roh->query("SELECT COUNT(*) FROM $t")->fetchColumn();
$c->post($v, ['aktion' => 'loeschen', 'art' => 'patient', 'rid' => (string)$cem]);
check($d->patient($cem) === D::leer(), 'Patient gelöscht');
$c->post($v, ['aktion' => 'bereich-loeschen', 'art' => 'fest', 'rid' => (string)$heim, 'bid' => (string)$west]);
check($zahl('stockwerke') === 1, 'Wohnbereich gelöscht');
$c->post($v, ['aktion' => 'loeschen', 'art' => 'fest', 'rid' => (string)$heim]);
check($zahl('heime') === 0 && $zahl('stockwerke') === 0, 'Heim gelöscht');
$adm->post($v, ['aktion' => 'alle-loeschen', 'bestaetigung' => Praxisherz\Core\PatientenSeite::LOESCHEN_TEXT]);
check($zahl('angaben') === 0, 'alle Patienten gelöscht');
$env->users->delete($doc);
check($env->db->setting('ziffern.person.' . $doc) === null, 'Konto gelöscht');

echo "Besuchsdaten: ok\n";
