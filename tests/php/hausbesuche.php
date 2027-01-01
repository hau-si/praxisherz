<?php
declare(strict_types=1);
// Hausbesuche (Praxis → Hausbesuche): Vormerken ohne Doppeltes, Gruppen nach Heim und Ort, Reihenfolge, Routine auf Praxistagen, Rückgängig, Aufgabe danach,
// Patientenkarte, Startseite, Druck, Löschfrist, Rechte und CSRF; nichts vom Patienten in Protokoll, Startseite oder Adresse. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Bereiche, Groups, HausbesuchSeite, Hausbesuche, PatientenKarte, Recall, Request, Response, StartSeite, Verzeichnis, Web, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$spool = tmpdir(); mkdir("$spool/tasks"); Bereiche::$wurzel = $spool;
$wirft = static function (callable $f, string $text): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return; } check(false, "ohne Fehler: $text"); };
$heute = Zeiten::heute();
$plus = static fn(int $n): string => Zeiten::plus($heute, $n);

$heim = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '030 5550199', 'email_fest' => '', 'kim' => '', 'anschrift' => "Parkweg 1\n12345 Musterstadt"], 'fest', 'Anna');
$wb = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich 1', 'kurz' => '', 'telefon' => '030 5550120', 'fax' => ''], 'Anna');
$pat = static fn(string $nr, string $vor, string $nach, string $anschrift = '', string $tel = ''): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => '01.02.1940', 'anschrift' => $anschrift, 'tel' => [$tel]], 'patient', 'Test');
$eva = $pat('1', 'Eva', 'Beispiel', "Hauptstr. 5a\n12345 Musterstadt", '030 1234567');
$udo = $pat('2', 'Udo', 'Muster');
$ina = $pat('3', 'Ina', 'Musterfrau');
$kai = $pat('4', 'Kai', 'Probe');
foreach ([$udo, $ina, $kai] as $p) Verzeichnis::heimSetzen($p, $heim, $wb, '12', 'Test');

$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
check((fileperms("$dir/hausbesuche.sqlite") & 0777) === 0600, 'eigene Datei nur für die Basis');

// ---- Vormerken: nichts doppelt, Grund wird ergänzt ----
$a = $h->vormerken($eva, ['tag' => 'heute', 'grund' => 'Fieber seit gestern', 'modul' => 'telefon', 'kennung' => 'a1'], 'Carla');
check($a['neu'] && $h->besuch($a['id'])['tag'] === $heute && $h->besuch($a['id'])['quellen'][0]['link'] === '/telefon/?id=a1', 'heute mit Weg zum Anliegen');
$a2 = $h->vormerken($eva, ['tag' => 'morgen', 'grund' => 'Rezept mitbringen', 'dringend' => true, 'modul' => 'dokumente', 'kennung' => '7'], 'Carla');
$b = $h->besuch($a['id']);
check(!$a2['neu'] && $a2['id'] === $a['id'] && $b['grund'] === "Fieber seit gestern\nRezept mitbringen" && $b['tag'] === $heute && $b['dringend'] > 0 && count($b['quellen']) === 2, 'offener Besuch wird ergänzt: ' . json_encode($b['grund']));
check($h->vormerken($eva, ['tag' => 'heute', 'grund' => 'rezept mitbringen'], 'x')['fassung'] === 0, 'derselbe Grund nicht noch einmal');
check(str_starts_with($h->zurueck($a['id'], $a2['fassung']), 'Zurückgenommen') && $h->besuch($a['id'])['grund'] === 'Fieber seit gestern', 'Ergänzung zurückgenommen');
check(count($h->besuch($a['id'])['quellen']) === 1, 'mit der Ergänzung geht auch ihr Vorgang');
$wirft(fn() => $h->zurueck($a['id'], $a2['fassung']), 'Zu spät');
$wirft(fn() => $h->vormerken($heim, ['tag' => 'heute'], 'x'), 'Patienten');
$wirft(fn() => $h->vormerken($udo, ['tag' => '01.01.2020'], 'x'), 'Vergangenheit');
$x = $h->vormerken($kai, ['tag' => ''], 'x'); $h->zurueck($x['id'], 1);
check($h->offenFuer($kai) === null, 'neu angelegt und zurückgenommen: kein Besuch');
$l = $h->vormerken($kai, ['tag' => 'heute', 'grund' => str_repeat('Sehr langer Text ', 60)], 'x');
check(mb_strlen($h->besuch($l['id'])['grund']) === Hausbesuche::GRUND_MAX, 'langer Text aus einem Dokument wird gekürzt');
$h->loeschen($l['id']); check($h->offenFuer($kai) === null, 'entfällt');
$wirft(fn() => $h->erledigen($l['id'], 'x'), 'gestrichen'); $wirft(fn() => $h->speichern($l['id'], ['grund' => 'x']), 'gestrichen');

// ---- Gruppen, Dringendes vorn, Reihenfolge der Fahrt ----
$u = $h->vormerken($udo, ['tag' => 'heute', 'grund' => 'Verband'], 'Carla')['id'];
$i = $h->vormerken($ina, ['tag' => 'heute', 'grund' => 'Sturz', 'dringend' => true], 'Carla')['id'];
$g = $h->uebersicht()['heute'];
check(array_column($g, 'name') === ['Seniorenheim Beispiel', 'Musterstadt'] && array_column($g[0]['besuche'], 'id') === [$i, $u] && $g[0]['rufe'][0]['nummer'] === '030 5550100' && $g[0]['karte'] === 'Parkweg 1, 12345 Musterstadt', 'Heim zusammengefasst: ' . json_encode(array_column($g, 'name')));
$b = $h->besuch($u);
check($b['wohnt']['text'] !== '' && $b['rufe'][0]['nummer'] === '030 5550120' && $b['rufe'][0]['art'] === 'Station', 'Station zuerst');
sleep(1);
$h->reihenfolge([$g[1]['ort'], $g[0]['ort']]);
check(array_column($h->uebersicht()['heute'], 'name') === ['Musterstadt', 'Seniorenheim Beispiel'], 'selbst sortiert gilt');
check(Hausbesuche::stand($env->db) === ['heute' => 3, 'dringend' => 1, 'danach' => 0, 'handy' => 0, 'akte' => 0, 'druck' => 0, 'druck_bald' => 0], 'Zahlen: ' . json_encode(Hausbesuche::stand($env->db)));
check(Hausbesuche::kartenAdresse("c/o Beispiel, Eva\nHauptstr. 5a\n12345 Musterstadt") === 'Hauptstr. 5a, 12345 Musterstadt' && Hausbesuche::kartenAdresse('Eva Beispiel') === '', 'an die Karte nur Straße und Ort');

// ---- Tag, Formular, zwei Geräte ----
check($h->tagSetzen($u, $plus(400))[0] > 0 && $h->uebersicht()['spaeter'][0]['besuche'][0]['id'] === $u && $h->tagSetzen($u, $plus(400))[0] === 0, 'Später; derselbe Tag ändert nichts');
$h->tagSetzen($u, ''); check($h->uebersicht()['ohne'][0]['besuche'][0]['id'] === $u, 'ohne Tag');
check($h->tagAlle([$u, 999999], 'heute') === 1, 'alle heute');
$h->speichern($u, ['grund' => 'Verband links', 'danach' => 'Rezept', 'mitnehmen_da' => '1', 'mitnehmen' => ['Verbandmaterial'], 'mitnehmen_frei' => 'Lampe, Pflaster', 'routine' => 'frei', 'routine_frei' => '5']);
$b = $h->besuch($u);
check($b['grund'] === 'Verband links' && $b['mitnehmen'] === ['Verbandmaterial', 'Lampe', 'Pflaster'] && (int)$b['routine'] === 5, 'Formular gespeichert');
$h->speichern($u, ['grund' => 'Verband', 'danach' => 'Rezept, Labor'], ['grund' => 'Verband', 'danach' => 'Rezept']);
check($h->besuch($u)['grund'] === 'Verband links' && $h->besuch($u)['danach'] === 'Rezept, Labor', 'was am zweiten Gerät niemand geändert hat, bleibt');
// Von selbst gespeichert und wieder zurückgeändert: gegen das zuletzt Gespeicherte verglichen, nicht gegen den Stand beim Laden
$in = ['grund' => 'Verband links', 'mitnehmen_da' => '1', 'mitnehmen' => ['EKG-Gerät']]; $alt = $h->besuch($u)['mitnehmen'];
$h->speichern($u, $in, ['mitnehmen' => json_encode($alt, JSON_UNESCAPED_UNICODE)]);
$h->speichern($u, ['mitnehmen_da' => '1', 'mitnehmen' => $alt], Hausbesuche::vorher($in));
check($h->besuch($u)['mitnehmen'] === $alt && Hausbesuche::vorher(['grund' => " a\r\nb ", 'dringend_da' => '1', 'routine' => '0']) === ['grund' => "a\nb", 'routine' => '0', 'dringend' => ''], 'zurückgeändert');
$wirft(fn() => $h->speichern($u, ['routine' => '500']), 'Routine');

// ---- Erledigt: Routine auf einem Praxistag, Aufgabe danach, Rückgängig ----
$e = $h->erledigen($u, 'Dr. Beispiel');
check($e['naechster'] >= $plus(35) && (int)date('N', (int)strtotime($e['naechster'])) <= 5 && $h->erledigen($u, 'x')['fassung'] === 0, 'nächster an einem Praxistag; zweiter Tipp ändert nichts');
$o = $h->offenFuer($udo);
check($o && $o['tag'] === '' && $o['faellig'] === $e['naechster'] && $o['danach'] === '', 'nächster Besuch steht bereit');
check(Hausbesuche::stand($env->db)['danach'] === 1 && json_decode((string)file_get_contents("$spool/tasks/hausbesuche.json"), true) === ['format' => 1, 'danach' => 1], 'an das Modul Aufgaben geht nur die Zahl');
check($h->rueckLeiste($u, $e['fassung'])['art'] === 'erledigt' && $h->rueckLeiste($u, $e['fassung'] - 1) === [], 'Leiste nur für diesen Schritt');
$h->zurueck($u, $e['fassung']);
check($h->offenFuer($udo)['id'] == $u && Hausbesuche::stand($env->db)['danach'] === 0, 'Rückgängig: wieder offen, der nächste ist weg');
$e = $h->erledigen($u, 'Dr. Beispiel');
$f = $h->danachErledigt($u, 'Carla');
check($f > 0 && $h->danach() === [] && $h->danachErledigt($u, 'x') === 0, 'Aufgabe abgehakt');
$h->zurueck($u, $f); check(count($h->danach()) === 1 && $h->besuch($u)['stand'] === 'erledigt', 'Aufgabe wieder offen, Besuch bleibt erledigt');

// ---- Löschfrist: eine offene Aufgabe hält ihren Besuch ----
check($h->aufraeumen(time() + 91 * 86400) >= 0 && $h->besuch($u) !== null, 'mit offener Aufgabe bleibt er');
$h->danachErledigt($u, 'Carla');
check($h->aufraeumen(time() + 89 * 86400) === 0 && $h->besuch($u) !== null && $h->aufraeumen(time() + 91 * 86400) === 1 && $h->besuch($u) === null, '90 Tage');
$env->db->store('hausbesuche.einst', '{"behalten":30}');
$h->einstellungenSpeichern(['mitnehmen' => "Lampe\nPflaster", 'danach' => 'Rezept', 'behalten' => '5']);
check(array_intersect_key($h->einstellungen(), ['mitnehmen' => 1, 'danach' => 1, 'behalten' => 1]) === ['mitnehmen' => ['Lampe', 'Pflaster'], 'danach' => ['Rezept'], 'behalten' => 30], 'Einstellungen, die früher gewählte Frist bleibt: ' . json_encode($h->einstellungen()));

// ---- Seite: Recht „core:hausbesuche“ (MFA vorgewählt), CSRF, alle Aktionen ----
check(in_array('core:hausbesuche', (new Groups($env->db, $env->modules))->get('MFA')['rechte'], true), 'MFA mit dem Recht');
[$cid] = $env->user('carla'); $env->users->setRoles($cid, ['MFA']); $env->user('bert');
$anmelden = static function (string $login) use ($env): Browser { $b = new Browser($env); $b->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']); $b->get('/konto'); return $b; };
$c = $anmelden('carla'); $bert = $anmelden('bert');
$p = HausbesuchSeite::PFAD;
check($bert->get($p)->status === 403 && $bert->get("$p/druck")->status === 403 && $bert->post($p, ['aktion' => 'erledigt', 'id' => (string)$i])->status === 403 && $h->besuch($i)['stand'] === 'offen', 'ohne Recht nichts');
check($c->post($p, ['aktion' => 'erledigt', 'id' => (string)$i, 'csrf' => 'falsch'])->status === 403 && $h->besuch($i)['stand'] === 'offen', 'ohne CSRF-Marke nichts');
$s = $c->get($p)->body;
check(str_contains($s, 'Musterfrau, Ina') && str_contains($s, 'Seniorenheim Beispiel') && preg_match('#href="/verwaltung/hausbesuche".*?badge[^>]*>2<#s', $s) === 1, 'Liste mit Zahl für heute im Menü');
check(!str_contains($s, 'style='), 'keine style-Attribute');
foreach (['?id=' . $i, '?ansicht=erledigt', '?ansicht=einstellungen', '?neu=1', '?neu=1&q=Kai', '?neu=1&rid=' . $kai, '/druck', '/druck?ansicht=woche', '?id=999999', '?rueck=9.9'] as $q) check($c->get($p . $q)->status === 200, "Seite $q: " . $c->last->status);
check($c->get("$p?neu=1&rid=$ina")->header('Location') === "$p?id=$i", 'schon offen: gleich dorthin');
check($c->get("$p/gibt-es-nicht")->status === 404, '404');
$s = $c->get("$p?id=$i")->body;
check(str_contains($s, 'data-hb-karte="Parkweg 1, 12345 Musterstadt"') && preg_match('/data-hb-karte="[^"]*Muster(frau)/', $s) === 0 && str_contains($s, 'href="tel:'), 'Karte nur mit Adresse, Anrufen als Link');
$r = $c->post($p, ['aktion' => 'tag:morgen', 'id' => (string)$i, 'grund' => 'Sturz, Hüfte']);
check($r->status === 303 && $h->besuch($i)['tag'] === $h->praxistag($plus(1)) && $h->besuch($i)['grund'] === 'Sturz, Hüfte' && preg_match('#rueck=' . $i . '\.\d+$#', (string)$r->header('Location')) === 1, 'Morgen; Eingaben gehen mit: ' . $r->header('Location'));
check(str_contains($c->get((string)$r->header('Location'))->body, 'name="aktion" value="zurueck"') || str_contains($c->last->body, 'value="zurueck"'), 'Rückgängig wird angeboten');
check($c->post($p, ['aktion' => 'tag:datum', 'id' => (string)$i, 'datum' => ''])->status === 422, 'anderer Tag ohne Datum');
$r = $c->post($p, ['aktion' => 'speichern', 'still' => '1', 'id' => (string)$i, 'grund' => 'Sturz', 'danach' => 'Labor']);
check($r->status === 200 && json_decode($r->body, true)['ok'] === true && $h->besuch($i)['danach'] === 'Labor', 'im Hintergrund gespeichert');
$c->post($p, ['aktion' => 'tag', 'id' => (string)$i, 'wert' => 'heute']);
$r = $c->post($p, ['aktion' => 'erledigt', 'id' => (string)$i]);
$s = $c->get((string)$r->header('Location'))->body;
check(str_contains($s, 'Besuch erledigt.') && str_contains($s, 'id="danach"') && str_contains($s, 'Labor'), 'erledigt, Aufgabe steht bei der Anmeldung');
$r = $c->post($p, ['aktion' => 'erledigt', 'id' => (string)$i, 'grund' => 'Sturz', 'danach' => 'Labor']);
check($r->status === 303 && str_contains($c->get((string)$r->header('Location'))->body, 'war schon erledigt'), 'zweiter Klick auf „Besuch erledigt“ mit dem ganzen Formular: kein Fehler');
check($c->post($p, ['aktion' => 'danach-erledigt', 'id' => (string)$i])->status === 303 && $h->danach() === [], 'abgehakt');
check($c->post($p, ['aktion' => 'oeffnen', 'id' => (string)$i])->status === 303 && $h->besuch($i)['stand'] === 'offen', 'wieder öffnen');
$c->post($p, ['aktion' => 'neu', 'rid' => (string)$kai, 'wert' => 'ohne', 'grund' => 'Kontrolle']);
$k = (int)$h->offenFuer($kai)['id'];
check($h->besuch($k)['tag'] === '' && $c->post($p, ['aktion' => 'tag-alle', 'ids' => "$k,$i"])->status === 303 && $h->besuch($k)['tag'] === $heute, 'alle heute');
$orte = array_column($h->uebersicht()['heute'], 'ort');
$c->post($p, ['aktion' => 'ort', 'abschnitt' => 'heute', 'ort' => $orte[1], 'wohin' => 'hoch']);
check(array_column($h->uebersicht()['heute'], 'ort') === array_reverse($orte), 'Pfeil nach oben');
check(json_decode($c->post($p, ['aktion' => 'reihe', 'still' => '1', 'abschnitt' => 'heute', 'orte' => $orte])->body, true)['ok'] === true && array_column($h->uebersicht()['heute'], 'ort') === $orte, 'gezogen');
check($c->post($p, ['aktion' => 'weg', 'id' => (string)$k])->status === 303 && $h->offenFuer($kai) === null, 'entfällt');
check($c->post($p, ['aktion' => 'quatsch'])->status === 400, 'unbekannte Aktion');
check($c->post($p, ['aktion' => 'anschrift', 'id' => (string)$a['id'], 'anschrift' => 'Andere Str. 1, 12345 Musterstadt'])->status === 422, 'vorhandene Anschrift wird nicht überschrieben');

// Ortsnummer ohne Vorwahl: am Handy mit der Ortsvorwahl der Praxis
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$rolf = $pat('9', 'Rolf', 'Ortsnetz', "Weg 1\n12345 Musterstadt", '5551234');
$h->vormerken($rolf, ['tag' => 'heute'], 'x');
check(str_contains($c->get($p)->body, 'href="tel:0305551234"'), 'Anrufen mit Vorwahl');
$h->loeschen((int)$h->offenFuer($rolf)['id']);

// ---- Recall im Heim „dazunehmen“ ----
Recall::$meldungen = tmpdir(); Recall::$ausgang = tmpdir(); Recall::$tagesstand = $dir . '/tag.json'; Recall::$sono = tmpdir(); Recall::$dokumente = tmpdir();
$rc = new Recall($env->db, new Zeiten($env->db), $dir, []);
$rc->vormerken($kai, 1, Zeiten::lang($heute), 'Carla');
$s = $c->get($p)->body;
if (count($rc->faelligVon([$kai])) > 0) {
    check(str_contains($s, 'Probe, Kai') && str_contains($s, 'dazunehmen'), 'fällige Bewohner am Heim');
    $c->post($p, ['aktion' => 'dazunehmen', 'rid' => (string)$kai, 'wert' => 'heute']);
    check(str_contains((string)$h->offenFuer($kai)['grund'], 'Fällig: '), 'dazugenommen');
    $h->loeschen((int)$h->offenFuer($kai)['id']);
} else check((int)date('n') < 10, 'Recall heute nicht fällig');

// ---- Patientenkarte: ein Klick, danach der Stand ----
[$adm] = admin_browser($env);
$mods = $env->modules->all();
$frage = static fn(Browser $b, array $j, string $marke = ''): Response => $b->defaultWeb()->handle(new Request('POST', '/patienten/karte', [], [], [Auth::COOKIE => $b->cookie],
    ['host' => $b->host, 'origin' => 'https://' . $b->host, 'user-agent' => 'Test', 'content-type' => 'application/json'], $b->ip, json_encode($j + ['modul' => 'core', 'csrf' => $marke ?: Web::moduleCsrf($b->csrf, 'core'), 'rid' => $kai, 'patient' => (object)[]])));
$j = json_decode($frage($adm, [])->body, true);
check(($j['verzeichnis']['besuch'] ?? null) === ['offen' => false], 'Karte ohne Besuch: ' . substr((string)json_encode($j), 0, 300));
$j = json_decode($frage($adm, ['aktion' => 'besuch', 'grund' => 'Heimfax: Verband', 'vorgang' => '12'])->body, true);
check($j['verzeichnis']['besuch']['heute'] === true && $j['verzeichnis']['besuch']['text'] === 'Hausbesuch heute vorgemerkt' && $h->offenFuer($kai)['grund'] === 'Heimfax: Verband', 'ein Klick: ' . json_encode($j));
$n = json_decode($frage($adm, $j['rueckgaengig'])->body, true);
check($n['verzeichnis']['besuch'] === ['offen' => false] && $h->offenFuer($kai) === null, 'Rückgängig an der Karte: ' . json_encode($n));
check($frage($adm, ['aktion' => 'besuch'], 'falsch')->status === 403, 'Karte: CSRF');
check($frage($bert, ['aktion' => 'besuch'])->status >= 400 && $h->offenFuer($kai) === null, 'Karte: ohne Recht nicht');

// ---- Startseite und Protokoll ohne Patienten ----
$h->vormerken($ina, ['dringend' => true], 'x');
$s = $c->get('/')->body;
check(str_contains($s, 'Hausbesuche heute') || str_contains($s, 'Hausbesuch heute'), 'Zeile auf der Startseite');
check(preg_match('#Jetzt wichtig.*?Hausbesuch.*?Zu tun#s', $s) === 1 && !str_contains($s, 'Musterfrau') && !str_contains($s, 'Sturz'), 'Dringendes unter „Jetzt wichtig“, ohne Namen und Grund');
check(!str_contains($bert->get('/')->body, '/verwaltung/hausbesuche'), 'ohne Recht keine Zeile');
$log = (string)file_get_contents($env->audit->path());
check(str_contains($log, 'hausbesuch-erledigt') && !preg_match('/Muster|Beispiel, |Sturz|Labor/u', $log), 'Protokoll ohne Patientendaten');

// ---- Andere Person hinter derselben Patientennummer, einzelner Patient gelöscht: der Besuch geht sofort mit, nicht erst mit dem nächtlichen Aufräumen ----
$pia = Verzeichnis::speichern(0, ['nummer' => '77', 'vorname' => 'Pia', 'nachname' => 'Vorher', 'geburt' => '01.02.1950', 'tel' => ['']], 'patient', 'Test');
$ute = $pat('78', 'Ute', 'Probe');
$vorAll = Hausbesuche::stand($env->db);
$bp = $h->vormerken($pia, ['tag' => 'heute', 'grund' => 'Wunde ansehen', 'dringend' => true, 'danach' => 'Rezept'], 'Carla')['id'];
$h->vormerken($ute, ['tag' => 'heute', 'grund' => 'Blutdruck'], 'Carla');
check(Hausbesuche::stand($env->db)['heute'] === $vorAll['heute'] + 2, 'beide vorgemerkt');
Verzeichnis::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat);E-Mail\n77;Max;Nachfolger;09.09.1980;;\n");
$adm->post('/verwaltung/patienten', ['aktion' => 'import-anwenden', 'wahl' => 't2med']);
$jetzt77 = Verzeichnis::nachPatientennummer('77');
check($jetzt77['nachname'] === 'Nachfolger' && $h->offenFuer((int)$jetzt77['rid']) === null && $h->besuch($bp) === null, 'der neue Patient erbt keinen Besuch');
check(Hausbesuche::stand($env->db)['heute'] === $vorAll['heute'] + 1 && Hausbesuche::stand($env->db)['dringend'] === $vorAll['dringend'], 'Startseite zählt ihn sofort nicht mehr: ' . json_encode(Hausbesuche::stand($env->db)));
check((int)(new PDO("sqlite:$dir/hausbesuche.sqlite"))->query("SELECT COUNT(*) FROM besuche WHERE grund LIKE '%Wunde%'")->fetchColumn() === 0, 'auch der Grund ist weg');
$adm->post('/verwaltung/patienten', ['aktion' => 'loeschen', 'rid' => (string)$ute]);
check(Hausbesuche::stand($env->db)['heute'] === $vorAll['heute'], 'einzeln gelöscht: sofort weg');

// ---- Alle Patienten gelöscht: kein Grund und keine Aufgabe bleibt zurück ----
$adm->post('/verwaltung/patienten', ['aktion' => 'alle-loeschen', 'bestaetigung' => Praxisherz\Core\PatientenSeite::LOESCHEN_TEXT]);
check($h->zahlen() === ['offen' => 0, 'erledigt' => 0] && Hausbesuche::stand($env->db) === ['heute' => 0, 'dringend' => 0, 'danach' => 0, 'handy' => 0, 'akte' => 0, 'druck' => 0, 'druck_bald' => 0], 'mit den Patienten gehen ihre Besuche');
// ---- Schließtage: „morgen“ und die Routine nie an Feiertag oder Praxisurlaub, mit und ohne eingetragene Sprechzeiten ----
$env2 = new Env(); $z2 = new Zeiten($env2->db); $h2 = new Hausbesuche($env2->db, $z2, $env2->config->dataDir);
$z2->feiertageSpeichern('BY', [], [], true, true);
$z2->ereignisSpeichern(['art' => 'urlaub', 'von' => '2027-08-02', 'bis' => '2027-08-13']);
check($h2->praxistag('2026-12-25') === '2026-12-28' && $h2->praxistag('2027-08-01') === '2027-08-16', 'ohne Sprechzeiten: ' . $h2->praxistag('2026-12-25') . ' ' . $h2->praxistag('2027-08-01'));
$z2->wocheSpeichern(['di' => '8-12'], []);
check($h2->praxistag('2026-12-25') === '2026-12-29' && $h2->praxistag('2027-08-01') === '2027-08-17', 'mit Sprechzeiten');

echo "Hausbesuche: ok\n";
