<?php
declare(strict_types=1);
// „Unterwegs“ (Hausbesuche ohne Netz am Handy), Serverseite: Hülle ohne Anmeldung und ohne Daten, Kopplung mit Bremse, zwei Zugänge, Sperre, Umschläge (Verschlüsselung), jede Zeile
// der Konflikttabelle aus docs/PLAN-HAUSBESUCHE-OFFLINE.md, Abbruch zwischen Bericht und Wirkung, Rechte und CSRF; nichts vom Patienten in Protokoll oder Fehlern. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Bereiche, Besuchsdaten, Groups, Handyberichte, HausbesuchSeite, Hausbesuche, Kontaktliste, Request, Response, Unterwegs, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$spool = tmpdir(); mkdir("$spool/tasks"); Bereiche::$wurzel = $spool;
$host = 'praxisherz.example.org';
$wirft = static function (callable $f, string $text): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return; } check(false, "ohne Fehler: $text"); };

/** Anfrage des Handys: ohne Cookie, mit Zugang im Kopf. */
$ruf = static function (string $was, array $daten, string $zugang = '', array $kopf = [], string $ip = '192.0.2.50') use ($env, $host): array {
    $b = new Browser($env, $ip);
    $r = $b->defaultWeb()->handle(new Request('POST', '/unterwegs/api/' . $was, [], [], [], $kopf + ['host' => $host, 'origin' => "https://$host", 'user-agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X)', 'accept' => 'application/json']
        + ($zugang !== '' ? ['authorization' => 'Bearer ' . $zugang] : []), $ip, json_encode($daten + ['format' => 1])));
    $d = json_decode($r->body, true);
    check(is_array($d) && str_starts_with((string)$r->header('Content-Type'), 'application/json') && $r->header('Set-Cookie') === null && $r->header('Cache-Control') === 'no-store', "$was: immer JSON, nie ein Cookie ({$r->status})");
    return ['status' => $r->status] + $d;
};
$hole = static fn(string $pfad, array $kopf = []): Response => (new Browser($env))->get($pfad, $kopf);
$b64 = static fn(string $b): string => rtrim(strtr(base64_encode($b), '+/', '-_'), '=');
/** Umschlag so, wie ihn das Handy baut. */
$umschlag = static function (array $h, string $bericht, int $n, array $mappe, array $anders = []) use ($b64): array {
    $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $ec = openssl_pkey_get_details($k)['ec'];
    $epk = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    $praxis = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . base64_decode(strtr($h['schluessel'], '-_', '+/'))), 64, "\n") . "-----END PUBLIC KEY-----\n");
    $iv = random_bytes(12);
    $ct = openssl_encrypt(json_encode($mappe), 'aes-256-gcm', hash_hkdf('sha256', openssl_pkey_derive($praxis, $k, 32), 32, 'praxisherz-unterwegs-v1', $epk), OPENSSL_RAW_DATA, $iv, $tag, "praxisherz-unterwegs-v1|{$h['geraet']}|$bericht|$n");
    return $anders + ['bericht' => $bericht, 'n' => $n, 'geraet' => $h['geraet'], 'epk' => $b64($epk), 'iv' => $b64($iv), 'ct' => $b64($ct . $tag)];
};
$protokoll = static fn(): string => (string)@file_get_contents("$dir/audit.log");

// ---- Ausgeschaltet: überall 404, nichts angelegt ----
foreach (['/unterwegs/', '/unterwegs/app.js', '/unterwegs/sw.js'] as $x) check($hole($x)->status === 404, "aus: $x");
check($ruf('abgeben', [])['status'] === 404 && $ruf('koppeln', ['code' => 'x'])['status'] === 404 && !is_file("$dir/unterwegs.sqlite"), 'aus: Schnittstelle 404, keine Datei');

// ---- Daten ----
$heim = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => '', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '', 'email_fest' => '', 'kim' => '', 'anschrift' => "Parkweg 1\n12345 Musterstadt"], 'fest', 'Anna');
$wb = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich 1', 'kurz' => '', 'telefon' => '030 5550120', 'fax' => ''], 'Anna');
$pat = static fn(string $nr, string $vor, string $nach, string $anschrift = ''): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => '01.02.1940', 'anschrift' => $anschrift, 'tel' => ['030 1234567'], 'email' => 'eva@example.org'], 'patient', 'Test');
$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
$k = new Kontaktliste($env->db, $dir);
$l = $h->berichte($env->secrets, $k);
$eva = $pat('4711', 'Eva', 'Beispiel', "Hauptstr. 5a\n12345 Musterstadt");
$udo = $pat('4712', 'Udo', 'Muster'); Verzeichnis::heimSetzen($udo, $heim, $wb, '12', 'Test');
$a = $h->vormerken($eva, ['tag' => 'heute', 'grund' => 'Fieber seit gestern', 'dringend' => true, 'mitnehmen' => ['Blutabnahme'], 'danach' => 'Labor'], 'Carla')['id'];
$u = $h->vormerken($udo, ['tag' => 'heute', 'grund' => 'Verbandwechsel', 'routine' => '4'], 'Carla')['id'];
$k->dazu($eva, ['texte' => ['Rezept Metoprolol erneuern', 'Blutbild kontrollieren']], 'Carla');
[$p1, $p2] = array_column($k->punkte($eva), 'id');
[$cid] = $env->user('carla'); [$bid] = $env->user('bert'); $env->db->query('UPDATE users SET display = ? WHERE id = ?', ['Dr. Beispiel', $cid]);
$uw = new Unterwegs($env->db, $env->users, $env->audit);
check((fileperms("$dir/unterwegs.sqlite") & 0777) === 0600, 'eigene Datei nur für die Basis');

// ---- Recht: nicht für die MFA, nur zusammen mit „Hausbesuche“ ----
$g = new Groups($env->db, $env->modules);
check(!in_array('core:unterwegs', $g->get('MFA')['rechte'], true) && in_array('core:unterwegs', $g->get('Arzt')['rechte'], true) && in_array('core:hausbesuche', $g->get('MFA')['rechte'], true), 'Recht: Arzt ja, MFA nein');
$wirft(static fn() => $uw->codeFuer($cid), 'ausgeschaltet');
$uw->schalten(true, 'mmol/l', 'anna');
$wirft(static fn() => $uw->codeFuer($cid), 'fehlt das Recht');
$env->users->setBasisRechte($cid, ['unterwegs']);
$wirft(static fn() => $uw->codeFuer($cid), 'fehlt das Recht');
$env->users->setBasisRechte($cid, ['patienten', 'hausbesuche', 'unterwegs']);

// ---- Hülle: ohne Anmeldung, immer gleich, ohne Namen; feste Liste; CSP ----
$r = $hole('/unterwegs/');
check($r->status === 200 && $r->body === (new Browser($env, '192.0.2.99'))->get('/unterwegs/')->body && !str_contains($r->body, $env->config->practice) && $r->header('Set-Cookie') === null, 'Hülle ohne Daten und ohne Cookie');
$csp = (string)$r->header('Content-Security-Policy');
foreach (["default-src 'none'", "script-src 'self'", "form-action 'none'", "base-uri 'none'", "require-trusted-types-for 'script'", 'trusted-types unterwegs'] as $x) check(str_contains($csp, $x), "CSP: $x");
check($r->header('Cache-Control') === 'no-cache' && $hole('/anmelden')->header('Cache-Control') === 'no-store', 'nur die Hülle darf der Browser aufheben');
check(!str_contains($csp, 'unsafe') && !str_contains($csp, 'data:') && $r->header('Service-Worker-Allowed') === null, 'CSP ohne Ausnahmen');
check(str_contains($r->body, 'translate="no"') && str_contains($r->body, 'content="notranslate"'), 'der Browser schickt die Seite nicht an einen Übersetzer');
foreach (['app.js' => 'text/javascript', 'app.css' => 'text/css', 'sw.js' => 'text/javascript', 'manifest.webmanifest' => 'application/manifest+json', 'symbol-180.png' => 'image/png', 'symbol-512.png' => 'image/png'] as $x => $typ) {
    $r = $hole("/unterwegs/$x");
    check($r->status === 200 && str_starts_with((string)$r->header('Content-Type'), $typ) && $r->body !== '', "Hülle: $x");
}
check(preg_match("/'unterwegs-[0-9a-f]{16}'/", $hole('/unterwegs/sw.js')->body) === 1, 'Service Worker mit Fassung');
foreach (['../php/Web.php', 'index.html', 'app.js/', 'gibtesnicht', '%2e%2e/index.php'] as $x) check($hole("/unterwegs/$x")->status === 404, "nur die feste Liste: $x");
check($hole('/unterwegs')->header('Location') === '/unterwegs/' && (new Browser($env))->post('/unterwegs/')->status === 405, 'Weiterleitung und Methode');
$js = (string)preg_replace('~^\s*(//|/\*\*).*$~m', '', (string)file_get_contents(dirname(__DIR__, 2) . '/core/public/unterwegs/app.js'));
check(preg_match('/innerHTML|outerHTML|insertAdjacentHTML|document\.write|\beval\(|localStorage\.|sessionStorage\.|document\.cookie|console\./', $js) === 0, 'App: kein innerHTML, kein fremder Speicher, keine Konsole');

// ---- Koppeln ----
$koppeln = static function (int $uid = 0) use ($uw, $ruf, $cid): array { $x = $ruf('koppeln', ['code' => $uw->codeFuer($uid ?: $cid)]); check($x['status'] === 200, 'gekoppelt: ' . json_encode($x)); return $x + ['l' => $x['geraet'] . '.' . $x['lesen'], 'a' => $x['geraet'] . '.' . $x['abgabe']]; };
$code = $uw->codeFuer($cid);
check(preg_match('/^[A-HJ-KM-NP-Z2-9]{5}-[A-HJ-KM-NP-Z2-9]{5}$/', $code) === 1, "Code ohne Verwechsler: $code");
check($ruf('koppeln', ['code' => $code], '', ['host' => '192.0.2.5'])['status'] === 409, 'nur unter dem Namen, nicht unter der IP-Adresse');
$alt = $code; $code = $uw->codeFuer($cid);
check($ruf('koppeln', ['code' => $alt])['status'] === 403, 'je Person nur ein Code');
$x = $ruf('koppeln', ['code' => strtolower($code)]);
check($x['status'] === 200 && $x['format'] === 1 && abs($x['zeit'] - time()) < 5 && preg_match('/^[0-9a-f]{32}$/', $x['geraet']) && strlen($x['lesen']) === 43 && $x['lesen'] !== $x['abgabe'], 'gekoppelt');
$roh = implode('', (new PDO("sqlite:$dir/unterwegs.sqlite"))->query('SELECT * FROM geraete')->fetch(PDO::FETCH_NUM));
check(!str_contains($roh, $x['lesen']) && !str_contains($roh, $x['abgabe']), 'auf dem Server nur Prüfwerte');
$H = $x + ['l' => $x['geraet'] . '.' . $x['lesen'], 'a' => $x['geraet'] . '.' . $x['abgabe']];
check($ruf('koppeln', ['code' => $code])['status'] === 403, 'Code nur einmal');
$code = $uw->codeFuer($cid, time() - 601);
check($ruf('koppeln', ['code' => $code])['status'] === 403, 'abgelaufen');
// Bremse je Code: fünf falsche Versuche von verschiedenen Anschlüssen machen ihn ungültig; je Anschluss: 429
$code = $uw->codeFuer($cid);
for ($i = 0; $i < 5; $i++) check($ruf('koppeln', ['code' => substr($code, 0, 3) . 'AAAAAAA'], '', [], "192.0.2.6$i")['status'] === 403, 'falsch');
check($ruf('koppeln', ['code' => $code], '', [], '192.0.2.70')['status'] === 403, 'nach fünf falschen ungültig');
for ($i = 0; $i < 5; $i++) $ruf('koppeln', ['code' => 'ZZZZZZZZZZ'], '', [], '192.0.2.71');
check($ruf('koppeln', ['code' => $uw->codeFuer($cid)], '', [], '192.0.2.71')['status'] === 429, 'Bremse je Anschluss');
check($ruf('koppeln', ['code' => ['x']])['status'] === 403 && $ruf('koppeln', ['format' => 2])['status'] === 400, 'falsche Form');

// ---- Zwei Zugänge ----
check($ruf('auswahl', [])['status'] === 401 && $ruf('auswahl', [], $H['a'])['status'] === 401 && $ruf('abgeben', [], $H['l'])['status'] === 401 && $ruf('tour', ['besuche' => [$a]], $H['a'])['status'] === 401, 'jeder Zugang nur für seine Aufgabe');
$x = $ruf('auswahl', [], $H['l']);
check(array_column($x['besuche'], 'id') === [$a, $u] && $x['besuche'][0]['dringend'] === true, 'Auswahl: heute, Dringendes zuerst');

// ---- Tour: nur was unterwegs gebraucht wird ----
check($ruf('tour', ['besuche' => []], $H['l'])['status'] === 422 && $ruf('tour', ['besuche' => range(1, 26)], $H['l'])['status'] === 422 && $ruf('tour', ['besuche' => [999999]], $H['l'])['status'] === 409, 'Tour: leer, zu viele, unbekannt');
$t = $ruf('tour', ['besuche' => [$a, $u]], $H['l']);
$b = $t['besuche'][0];
check($t['tour']['ablauf'] - $t['tour']['geholt'] === 86400 && $t['einheit'] === 'mmol/l' && $b['name'] === 'Beispiel, Eva' && $b['geb'] === '1940-02-01' && $b['grund'] === 'Fieber seit gestern' && $b['karte'] === 'Hauptstr. 5a, 12345 Musterstadt'
    && array_column($b['liste'], 'id') === [$p1, $p2] && $b['rufe'][0]['wahl'] !== '' && $t['besuche'][1]['heim'] === ['name' => 'Seniorenheim Beispiel', 'bereich' => 'Wohnbereich 1', 'zimmer' => '12'], 'Tour: ' . json_encode($t));
check(!str_contains(json_encode($t), '4711') && !str_contains(json_encode($t), 'example.org'), 'ohne Patientennummer und E-Mail');
check(array_keys($b) === ['id', 'rid', 'fassung', 'name', 'geb', 'ort', 'heim', 'anschrift', 'karte', 'rufe', 'dringend', 'grund', 'mitnehmen', 'danach', 'liste', 'platz', 'entfernung', 'ziffern', 'akte', 'drucke'] && $b['drucke'] === [] && $b['platz'] === null && $b['akte'] === null, 'genau diese Felder');
$env->users->setBasisRechte($cid, ['hausbesuche', 'unterwegs']);
check($ruf('tour', ['besuche' => [$a]], $H['l'])['besuche'][0]['liste'] === [], 'Liste nur mit dem Recht auf das Verzeichnis');
$env->users->setBasisRechte($cid, ['patienten', 'hausbesuche', 'unterwegs']);
$t = $ruf('tour', ['besuche' => [$a, $u]], $H['l']);
check(str_starts_with($uw->dabei($a)[0]['text'], 'Unterwegs mit Dr. Beispiel, geladen ' . date('H:i', $t['tour']['geholt'])) && !$uw->dabei($a)[0]['fehlt'] && count($uw->dabei($a)) === 1, 'am Besuch: wer ihn dabei hat');
check(str_contains($uw->dabei($a, time() + 90000)[0]['text'], 'noch nichts zurück') && $uw->ueberfaellig(time() + 90000) === 1 && $uw->ueberfaellig() === 0, 'nach 24 Stunden fällt es auf');

// ---- Umschläge: Verschlüsselung ----
$mappe = static function (array $tour, int $i, array $dazu = []): array { $b = $tour['besuche'][$i]; return $dazu + ['besuch' => ['id' => $b['id'], 'rid' => $b['rid'], 'fassung' => $b['fassung'], 'name' => $b['name'], 'geb' => $b['geb']], 'tour' => $tour['tour']['id'], 'zeit' => time(), 'erledigt' => 0, 'haken' => [], 'notiz' => '', 'werte' => [], 'wunsch' => ['zeilen' => [], 'arten' => []]]; };
$neu = static fn(): string => bin2hex(random_bytes(16));
$zeile = static fn(string $bericht): array => (new PDO("sqlite:$dir/hausbesuche.sqlite", null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]))->query("SELECT * FROM berichte WHERE bericht = '$bericht'")->fetch() ?: [];
$ab = static fn(array $H, array ...$u): array => $ruf('abgeben', ['umschlaege' => $u], $H['a']);
$x1 = $neu();
$m = $mappe($t, 0, ['notiz' => "Lunge frei.\nTrinkt wenig.", 'werte' => ['rr' => ['135', '80'], 'puls' => '72', 'temp' => '38.2', 'bz' => '7,1', 'einheit' => 'mmol/l', 'zeit' => time()], 'haken' => [$p1], 'wunsch' => ['zeilen' => ['Rezept Paracetamol'], 'arten' => ['Labor', 'Quatsch']]]);
$gut = $umschlag($H, $x1, 1, $m);
foreach (['anderes n' => ['n' => 2], 'anderer Bericht' => ['bericht' => $neu()], 'anderes Handy' => ['geraet' => $neu()], 'verändert' => ['ct' => strrev($gut['ct'])], 'Unsinn' => ['epk' => 'xx'], 'leer' => ['ct' => '']] as $was => $anders) {
    $x = $ab($H, $anders + $gut);
    check($x['status'] === 200 && $x['quittung'] === [] && count($x['fehler']) === 1, "Umschlag $was: nicht quittiert");
}
check($zeile($x1) === [] && $uw->handys()[0]['unlesbar'] === 1, 'nichts gespeichert, „1 Eintrag nicht lesbar“');
check($ruf('abgeben', ['umschlaege' => 'x'], $H['a'])['quittung'] === [] && $ruf('abgeben', ['umschlaege' => [1, ['bericht' => 5]]], $H['a'])['quittung'] === [], 'falsche Form ohne Absturz');

// ---- Besuch unverändert: Haken gelten, Text steht daneben ----
$x = $ab($H, $gut);
check($x['quittung'] === [['bericht' => $x1, 'n' => 1]] && $x['fehler'] === [] && $x['stand'] === 'aktiv' && $uw->handys()[0]['unlesbar'] === 0, 'quittiert');
$b = $l->zumBesuch($a)[0];
check($b['stand'] === 'offen' && $b['wer'] === 'Dr. Beispiel' && $b['hinweise'] === [] && $b['m']['notiz'] === "Lunge frei.\nTrinkt wenig." && Handyberichte::werteText($b['m']) === 'RR 135/80 mmHg · Puls 72/min · Temperatur 38,2 °C · Blutzucker 7,1 mmol/l' && Handyberichte::wuensche($b['m']) === ['Rezept Paracetamol', 'Labor'], 'Bericht: ' . json_encode($b));
check(!str_contains(Handyberichte::kopie($b['m']), 'Beispiel') && str_contains(Handyberichte::kopie($b['m']), 'RR 135/80') && !str_contains(Handyberichte::kopie($b['m']), 'Paracetamol'), 'Text kopieren: ohne Namen, ohne Wünsche');
check(array_column($k->punkte($eva, null, true), 'id') === [$p2] && $h->besuch($a)['stand'] === 'offen' && $h->besuch($a)['danach'] === 'Labor', 'Punkt abgehakt, Besuch offen, „Danach“ unberührt');
check(!str_contains(file_get_contents("$dir/hausbesuche.sqlite"), 'Lunge frei') && !str_contains(file_get_contents("$dir/hausbesuche.sqlite"), 'Paracetamol'), 'Inhalt liegt verschlüsselt');
check(Hausbesuche::stand($env->db)['handy'] === 1 && Hausbesuche::stand($env->db)['danach'] === 1 && json_decode(file_get_contents("$spool/tasks/hausbesuche.json"), true)['danach'] === 1, 'Zahlen für Startseite und Aufgaben');

// ---- Dasselbe n noch einmal und veraltetes n: nur Quittung ----
$vor = $zeile($x1);
check($ab($H, $gut)['quittung'] === [['bericht' => $x1, 'n' => 1]] && $zeile($x1) === $vor, 'doppelt: nur Quittung');
$ab($H, $umschlag($H, $x1, 4, ['notiz' => 'vier'] + $m));
check($ab($H, $umschlag($H, $x1, 3, ['notiz' => 'drei'] + $m))['quittung'][0]['n'] === 3 && $l->zumBesuch($a)[0]['m']['notiz'] === 'vier' && count($l->zumBesuch($a)) === 1, 'veraltet: quittiert, nichts geändert');

// ---- Haken am Handy entfernt: nur zurück, wenn er aus diesem Bericht stammt ----
$k->erledigen($p2, 'Carla', $eva);
$ab($H, $umschlag($H, $x1, 5, ['haken' => [$p1, $p2]] + $m));
$ab($H, $umschlag($H, $x1, 6, ['haken' => []] + $m));
check(array_column($k->punkte($eva, null, true), 'id') === [$p1], 'eigener Haken zurück, der aus der Praxis bleibt');
$ab($H, $umschlag($H, $x1, 7, ['haken' => [$p1]] + $m));
$k->loeschen($p1, $eva);
check($ab($H, $umschlag($H, $x1, 8, ['haken' => [], 'notiz' => 'Nach dem Löschen'] + $m))['quittung'] !== [] && $k->punkte($eva, null, true) === [], 'gelöschter Punkt bleibt gelöscht');

// ---- „Übernommen“, dann Nachtrag ----
$b = $l->zumBesuch($a)[0];
$wirft(static fn() => $l->uebernehmen($b['id'], $b['n'] - 1, 'Carla'), 'Nachtrag');
$l->uebernehmen($b['id'], $b['n'], 'Carla');
check($l->zumBesuch($a)[0]['stand'] === 'uebernommen' && $l->offene() === [], 'übernommen');
$ab($H, $umschlag($H, $x1, 9, ['haken' => [], 'notiz' => 'Nach dem Löschen'] + $m));
check($l->zumBesuch($a)[0]['stand'] === 'uebernommen', 'ohne neuen Text kein Nachtrag');
$ab($H, $umschlag($H, $x1, 10, ['haken' => [], 'notiz' => 'Doch Husten'] + $m));
$b = $l->zumBesuch($a)[0];
check($b['stand'] === 'offen' && $b['frueher'][0]['m']['notiz'] === 'Nach dem Löschen' && $b['frueher'][0]['wer'] === 'Carla' && $b['m']['notiz'] === 'Doch Husten', 'Nachtrag: alter Text bleibt, wieder offen');

// ---- Grund in der Praxis geändert: bleibt; „erledigt“ gilt mit der Uhrzeit vom Handy ----
$h->speichern($a, ['grund' => 'Fieber, jetzt auch Husten']);
(new PDO("sqlite:$dir/unterwegs.sqlite"))->exec("UPDATE touren SET geholt = geholt - 7200 WHERE id = '{$t['tour']['id']}'");
$wann = time() - 3600;
$ab($H, $umschlag($H, $x1, 11, ['erledigt' => $wann, 'haken' => [], 'notiz' => 'Doch Husten'] + $m));
$v = $h->besuch($a); $b = $l->zumBesuch($a)[0];
check($v['stand'] === 'erledigt' && Hausbesuche::besuchtAm($v) === $wann && abs((int)$v['erledigt'] - time()) < 10 && $v['von'] === '' && $v['erledigt_wer'] === 'Dr. Beispiel' && $v['grund'] === 'Fieber, jetzt auch Husten' && $v['danach_stand'] === 'offen' && preg_match('/^In der Praxis um \d\d:\d\d geändert\.$/', $b['hinweise'][0]) === 1, 'geändert: ' . json_encode($b['hinweise']));
// ---- „Rückgängig“ am Handy: wieder offen, und noch einmal erledigt ----
$ab($H, $umschlag($H, $x1, 12, ['haken' => [], 'notiz' => 'Doch Husten'] + $m));
check($h->besuch($a)['stand'] === 'offen', 'am Handy wieder geöffnet');
$ab($H, $umschlag($H, $x1, 13, ['erledigt' => $wann, 'haken' => [], 'notiz' => 'Doch Husten'] + $m));
check($h->besuch($a)['stand'] === 'erledigt', 'und wieder erledigt');

// ---- Uhrzeit vom Handy unmöglich: Zeit des Abgleichs und Hinweis; Routine legt nur einen nächsten an ----
$x2 = $neu();
foreach ([1, 2] as $n) $ab($H, $umschlag($H, $x2, $n, $mappe($t, 1, ['erledigt' => time() + 86400, 'notiz' => 'Verband trocken'])));
$v = $h->besuch($u);
check($v['stand'] === 'erledigt' && abs((int)$v['erledigt'] - time()) < 10 && str_contains(implode($l->zumBesuch($u)[0]['hinweise']), 'Uhrzeit') && $h->offenFuer($udo) !== null && $h->zahlen() === ['offen' => 1, 'erledigt' => 2], 'Uhrzeit begrenzt, ein Folgebesuch');

// ---- Besuch in der Praxis schon erledigt: bleibt, Bericht daneben mit beiden Uhrzeiten; Praxis öffnet wieder: Handy erledigt ihn nicht noch einmal ----
$ina = $pat('4713', 'Ina', 'Musterfrau'); $i = $h->vormerken($ina, ['tag' => 'heute', 'grund' => 'Sturz'], 'Carla')['id'];
$kai = $pat('4714', 'Kai', 'Probe'); $q = $h->vormerken($kai, ['tag' => 'heute', 'grund' => 'Blutdruck'], 'Carla')['id'];
$t = $ruf('tour', ['besuche' => [$i, $q]], $H['l']);
$nr = array_flip(array_column($t['besuche'], 'id'));
$h->erledigen($i, 'Carla'); $vor = (int)$h->besuch($i)['erledigt'];
$x3 = $neu();
$ab($H, $umschlag($H, $x3, 1, $mappe($t, $nr[$i], ['erledigt' => time(), 'notiz' => 'Prellung'])));
check((int)$h->besuch($i)['erledigt'] === $vor && $h->besuch($i)['erledigt_wer'] === 'Carla' && preg_match('/schon um \d\d:\d\d erledigt, am Handy um \d\d:\d\d/', $l->zumBesuch($i)[0]['hinweise'][0]) === 1, 'schon erledigt bleibt');
$h->oeffnen($i);
$ab($H, $umschlag($H, $x3, 2, $mappe($t, $nr[$i], ['erledigt' => time(), 'notiz' => 'Prellung, Kühlung'])));
check($h->besuch($i)['stand'] === 'offen', 'in der Praxis wieder geöffnet: gilt');

// ---- Zwei Handys, ein Besuch: zwei Berichte; ein fremder Bericht lässt sich nicht überschreiben ----
$H2 = $koppeln();
$t2 = $ruf('tour', ['besuche' => [$i]], $H2['l']);
$x4 = $neu();
$ab($H2, $umschlag($H2, $x4, 1, $mappe($t2, 0, ['notiz' => 'Zweites Handy'])));
check(array_map(static fn(array $b): string => $b['m']['notiz'], $l->zumBesuch($i)) === ['Prellung, Kühlung', 'Zweites Handy'], 'zwei Berichte');
check($ab($H2, $umschlag($H2, $x3, 9, $mappe($t2, 0, ['notiz' => 'überschrieben'])))['quittung'] === [] && $l->zumBesuch($i)[0]['m']['notiz'] === 'Prellung, Kühlung', 'fremder Bericht bleibt');
// Besuch, den dieses Handy nie geladen hat: gespeichert, ohne Wirkung
$x5 = $neu();
$ab($H2, $umschlag($H2, $x5, 1, ['tour' => $t2['tour']['id'], 'erledigt' => time()] + $mappe($t, $nr[$q])));
check($h->besuch($q)['stand'] === 'offen' && $l->zumBesuch($q)[0]['stand'] === 'offen' && str_contains($l->zumBesuch($q)[0]['hinweise'][0], 'keiner geladenen Tour'), 'nicht geladen: keine Wirkung');

// ---- Gestrichen, neu angelegt: nichts ändern, „ohne Besuch“, von Hand zuordnen ----
$h->loeschen($q); $q2 = $h->vormerken($kai, ['tag' => 'heute', 'grund' => 'neu angelegt'], 'Carla')['id'];
$x6 = $neu();
$ab($H, $umschlag($H, $x6, 1, $mappe($t, $nr[$q], ['erledigt' => time(), 'notiz' => 'RR gemessen'])));
$o = $l->offene()[0];
check($o['besuch'] === 0 && $o['m']['besuch']['name'] === 'Probe, Kai' && $h->besuch($q2)['stand'] === 'offen' && $o['passende'][0]['id'] === $q2, 'ohne Besuch: ' . json_encode($o));
$wirft(static fn() => $l->zuordnen($o['id'], $i), 'anderen Patienten');
$l->zuordnen($o['id'], $q2);
$ab($H, $umschlag($H, $x6, 2, $mappe($t, $nr[$q], ['erledigt' => time(), 'notiz' => 'RR gemessen, 140/85'])));
check(count($l->zumBesuch($q2)) === 1 && $h->besuch($q2)['stand'] === 'offen', 'zugeordnet, ohne Wirkung, auch nach einem Nachtrag');

// ---- Patient im Verzeichnis gelöscht: Bericht bleibt, bis ihn jemand prüft ----
$x7 = $neu();
Verzeichnis::entfernen($ina);
$ab($H, $umschlag($H, $x7, 1, $mappe($t, $nr[$i], ['notiz' => 'Nach dem Löschen des Patienten'])));
$h->aufraeumen();
check(count(array_filter($l->offene(), static fn(array $b): bool => $b['besuch'] === 0 && $b['m']['besuch']['name'] === 'Musterfrau, Ina')) === 3 && $h->besuch($i) === null, 'Patient gelöscht: seine drei Berichte stehen ohne Besuch da');

// ---- Abbruch zwischen Bericht und Wirkung: der nächste Aufruf holt es nach, ohne Doppeltes ----
$olaf = $pat('4715', 'Olaf', 'Beispielmann'); $ob = $h->vormerken($olaf, ['tag' => 'heute', 'grund' => 'Kontrolle', 'routine' => '4'], 'Carla')['id'];
$k->dazu($olaf, ['text' => 'Impfpass ansehen'], 'Carla'); $pp = $k->punkte($olaf)[0]['id'];
$t = $ruf('tour', ['besuche' => [$ob]], $H['l']);
$x8 = $neu();
$ab($H, $umschlag($H, $x8, 1, $mappe($t, 0, ['notiz' => 'ok'])));
foreach (['vor der Wirkung' => false, 'nach der Wirkung' => true] as $was => $schon) {
    $m = Handyberichte::pruefen($mappe($t, 0, ['notiz' => 'ok', 'erledigt' => time(), 'haken' => [$pp]]));
    if ($schon) $ab($H, $umschlag($H, $x8, 3, $m));
    $db = new PDO("sqlite:$dir/hausbesuche.sqlite");
    $db->prepare("UPDATE berichte SET wirkung = 0, folgen = '{}', inhalt = ? WHERE bericht = ?")->execute([$env->secrets->encrypt(json_encode($m), 'hausbesuch-bericht:' . $x8), $x8]);
    $l->nachholen($uw->geladen(...)); $l->nachholen($uw->geladen(...));
    check($zeile($x8)['wirkung'] == 1 && $h->besuch($ob)['stand'] === 'erledigt' && $k->punkte($olaf, null, true) === [] && count(array_filter($h->uebersicht()['spaeter'], static fn(array $g): bool => array_filter($g['besuche'], static fn(array $b): bool => (int)$b['rid'] === $olaf) !== [])) === 1, "Abbruch $was");
}

// ---- Falsche Werte verwerfen nie die Mappe ----
$m = Handyberichte::pruefen($mappe($t, 0, ['notiz' => str_repeat('ä', 2100), 'werte' => ['rr' => ['135', ''], 'puls' => 'siebzig', 'spo2' => ['x' => 1], 'temp' => '36,8'], 'wunsch' => ['zeilen' => [...array_fill(0, 11, 'Rezept'), str_repeat('x', 130)], 'arten' => 'Labor'], 'befund' => 'aus einer neueren App']));
check(mb_strlen($m['notiz']) === 2000 && $m['werte'] === ['temp' => '36,8'] && count($m['pruefen']) === 6 && count($m['wunsch']['zeilen']) === 10 && $m['befund'] !== '' && in_array('RR: 135/', $m['pruefen'], true), 'Bitte prüfen: ' . json_encode($m['pruefen'], JSON_UNESCAPED_UNICODE));
check(Handyberichte::pruefen('x') === null && Handyberichte::pruefen(['besuch' => ['id' => 0]]) === null, 'keine Mappe');

// ---- Gesperrt: Abgeben geht, ohne Wirkung und mit Warnung; Lesen nicht; dann „leer“ ----
$rosa = $pat('4716', 'Rosa', 'Probe'); $rb = $h->vormerken($rosa, ['tag' => 'heute', 'grund' => 'Schwindel'], 'Carla')['id'];
$t = $ruf('tour', ['besuche' => [$rb]], $H['l']);
$uw->sperren($H['geraet'], 'bert', $bid);
check($ruf('auswahl', [], $H['l'])['status'] === 200, 'fremdes Handy sperrt nur ein Admin');
$uw->sperren($H['geraet'], 'carla', $cid);
$x = $ruf('auswahl', [], $H['l']);
check($x['status'] === 403 && $x['stand'] === 'gesperrt' && $ruf('tour', ['besuche' => [$rb]], $H['l'])['status'] === 403, 'gesperrt: nichts mehr lesen');
$x9 = $neu();
$x = $ab($H, $umschlag($H, $x9, 1, $mappe($t, 0, ['erledigt' => time(), 'notiz' => 'vom gesperrten', 'wunsch' => ['zeilen' => ['Rezept'], 'arten' => []]])));
$b = $l->zumBesuch($rb)[0];
check($x['stand'] === 'gesperrt' && count($x['quittung']) === 1 && $b['gesperrt'] && $h->besuch($rb)['stand'] === 'offen' && $l->wunschliste() !== [] && !in_array($b['id'], array_column($l->wunschliste(), 'id'), true), 'gesperrt: Bericht mit Warnung, keine Wirkung');
$l->uebernehmen($b['id'], $b['n'], 'Carla');
check(in_array($b['id'], array_column($l->wunschliste(), 'id'), true), 'Wunsch gilt, sobald jemand ihn gesehen hat');
$ruf('abgeben', ['umschlaege' => [], 'tour' => '', 'leer' => true], $H['a']);
check(!in_array($H['geraet'], array_column($uw->handys(), 'id'), true) && $uw->dabei($rb) === [], 'leer gemeldet: aus der Liste');

// ---- Umschlag einer früheren Kopplung über den neuen Zugang: angenommen, ohne Wirkung ----
$x = $ab($H2, $umschlag($H, $neu(), 1, $mappe($t, 0, ['erledigt' => time(), 'notiz' => 'frühere Kopplung'])));
check(count($x['quittung']) === 1 && $h->besuch($rb)['stand'] === 'offen' && end($l->zumBesuch($rb)[0]['m']) !== null && $l->zumBesuch($rb)[1]['gesperrt'], 'frühere Kopplung');

// Den Namen bekommt, wer geschrieben hat – nie, wer inzwischen mit demselben Handy gekoppelt ist
$db = new PDO("sqlite:$dir/unterwegs.sqlite"); $db->prepare('UPDATE geraete SET benutzer = ? WHERE id = ?')->execute([$bid, $H['geraet']]);
$ab($H2, $umschlag($H, $x10 = $neu(), 1, $mappe($t, 0, ['notiz' => 'von Bert'])), $umschlag(['geraet' => $neu()] + $H, $x11 = $neu(), 1, $mappe($t, 0, ['notiz' => 'von wem?'])));
check(!str_contains($zeile($x10)['wer'], 'Beispiel') && strtolower($zeile($x10)['wer']) === 'bert' && $zeile($x11)['wer'] === 'unbekannt, abgegeben von Dr. Beispiel', 'anderer Benutzer am selben Handy: ' . $zeile($x10)['wer'] . ' / ' . $zeile($x11)['wer']);
$db->prepare('UPDATE geraete SET benutzer = ? WHERE id = ?')->execute([$cid, $H['geraet']]);
(new PDO("sqlite:$dir/hausbesuche.sqlite"))->prepare('DELETE FROM berichte WHERE bericht IN (?, ?)')->execute([$x10, $x11]);

// ---- Weg zur Tür und Entfernung gehen mit, Gesundheitsangaben und Ziffern nie; ohne bekannte Entfernung wird niemand gefragt ----
$ben = $pat('4720', 'Ben', 'Beispiel', "Waldweg 1\n12345 Musterstadt"); $cem = $pat('4721', 'Cem', 'Celik', "Waldweg 9\n12345 Musterstadt");
foreach ([$ben, $cem] as $x) { Verzeichnis::versicherungSetzen($x, 'gesetzlich', 'Test'); $h->daten()->speichern($x, ['wohnform' => 'wohnung'], 'Test'); }
$h->daten()->speichern($ben, ['stock' => '2. OG', 'tuer' => 'links', 'klingel' => 'Schmidt', 'weg' => 'Eingang im Hof', 'palliativ' => '2026-01-02', 'geri' => 'demenz', 'pflegegrad' => 1], 'Test');
$h->daten()->stockwerkSetzen($wb, '1');
$h->entfernung()->handSetzen("Waldweg 1\n12345 Musterstadt", '3,4', '', 'Anna');
$h->entfernung()->einstellen(true, '48,13712', '11,57541');
[$bb, $cb] = array_map(static fn(int $x): int => $h->vormerken($x, ['tag' => 'heute', 'grund' => 'Kontrolle'], 'Carla')['id'], [$ben, $cem]);
$uu = (int)($h->offenFuer($udo) ?: ['id' => 0])['id']; $h->tagSetzen($uu, 'heute');
$t = $ruf('tour', ['besuche' => [$bb, $cb, $uu]], $H2['l']); $z = array_column($t['besuche'], null, 'id'); $roh = json_encode($t, JSON_UNESCAPED_UNICODE);
check($z[$bb]['platz'] === ['stock' => '2. OG', 'tuer' => 'Tür links', 'klingel' => 'Schmidt', 'weg' => 'Eingang im Hof'] && $z[$bb]['entfernung'] === '3,4 km Luftlinie', 'Weg und Entfernung: ' . json_encode($z[$bb]));
check($z[$cb]['platz'] === null && $z[$cb]['entfernung'] === '' && $z[$uu]['platz']['stock'] === '1. OG', 'ohne Angabe leer; im Heim das Stockwerk des Wohnbereichs');
check((int)(new PDO("sqlite:$dir/hausbesuche.sqlite"))->query("SELECT COUNT(*) FROM orte WHERE stand = 'wartet' AND schluessel <> 'praxis'")->fetchColumn() === 0, 'die Tour schickt keine Anschrift an die Adresssuche');
$h->entfernung()->fuer("Waldweg 9\n12345 Musterstadt"); check((int)(new PDO("sqlite:$dir/hausbesuche.sqlite"))->query("SELECT COUNT(*) FROM orte WHERE stand = 'wartet' AND schluessel <> 'praxis'")->fetchColumn() === 1, 'Gegenprobe: am Besuch wird gefragt');
foreach (['alliativ', 'demenz', 'flegegrad', '2026-01-02', 'breite'] as $x) check(!str_contains($roh, $x), "nicht aufs Handy: $x");
foreach (['privat', 'hzv', 'gesetzlich'] as $v) { Verzeichnis::versicherungSetzen($ben, $v, 'Test'); check(array_column($ruf('tour', ['besuche' => [$bb]], $H2['l'])['besuche'], 'entfernung') === ['3,4 km Luftlinie'], "Versicherung nicht zu erkennen: $v"); }
$t = $ruf('tour', ['besuche' => [$bb, $cb, $uu]], $H2['l']); $z = array_column($t['besuche'], null, 'id');
check($z[$bb]['ziffern'] === [], 'keine Ziffern aufs Handy');

// ---- Erledigt am Handy = Klick in der Praxis: „Besucht von“, Uhrzeit, Merker der Ziffern ----
Besuchsdaten::personSpeichern($env->db, $cid, Besuchsdaten::personPruefen(['rolle' => 'arzt']));
$h->ziffernEinstellen(true, 'leer'); $h->daten()->speichern($ben, ['palliativ' => '', 'geri' => '', 'pflegegrad' => 0], 'Test'); $h->daten()->speichern($cem, ['pflegegrad' => 0], 'Test');
$h->entfernung()->handSetzen("Waldweg 9\n12345 Musterstadt", '3,4', '', 'Anna');
$merker = static fn(int $rid): array => array_map(static fn(array $m): array => [$m['ziffer'], $m['tag']], $h->merker()->fuer($rid));
(new PDO("sqlite:$dir/unterwegs.sqlite"))->exec("UPDATE touren SET geholt = geholt - 7200 WHERE id = '{$t['tour']['id']}'");
$wann = time() - 1800; $folge = array_flip(array_column($t['besuche'], 'id'));
$ab($H2, $umschlag($H2, $xb = $neu(), 1, $mappe($t, $folge[$bb], ['erledigt' => $wann])));
$am = $h->besuch($bb);
check($am['von'] === "arzt:$cid" && Hausbesuche::besuchtAm($am) === $wann && $merker($ben) !== [] && $merker($ben)[0][1] === date('Y-m-d', $wann), 'vom Handy: ' . json_encode([$am['von'], $merker($ben)]));
$h->besuchtSetzen($bb, ['von' => '', 'besucht' => Hausbesuche::eingabeZeit($wann)]);          // eigene Tour, damit beide gleich dastehen
$h->erledigen($cb, 'Dr. Beispiel', Besuchsdaten::vorwahl($env->db, $cid)); $h->besuchtSetzen($cb, ['besucht' => Hausbesuche::eingabeZeit($wann)]);
$h->besuchtSetzen($bb, ['von' => "arzt:$cid", 'besucht' => Hausbesuche::eingabeZeit($wann)]);
check($merker($ben) === $merker($cem) && $h->besuch($cb)['von'] === "arzt:$cid", 'wie der Klick in der Praxis: ' . json_encode([$merker($ben), $merker($cem)]));
check($zeile($xb)['stand'] === 'leer', 'ohne Text und mit guter Uhrzeit gibt es nichts anzusehen');
$ab($H2, $umschlag($H2, $xb, 2, $mappe($t, $folge[$bb])));
check($h->besuch($bb)['stand'] === 'offen' && $h->besuch($bb)['von'] === '' && $merker($ben) === [], 'am Handy wieder geöffnet: Merker weg');
// In der Praxis schon jemand gewählt: bleibt. Uhrzeit vor der Bestellung: gilt, aber jemand soll hinsehen
$h->speichern($bb, ['von' => 'mfa', 'dringend_da' => '1', 'dringend' => '1', 'bestellt' => Hausbesuche::eingabeZeit(time() - 600)]);
$ab($H2, $umschlag($H2, $xb, 3, $mappe($t, $folge[$bb], ['erledigt' => $wann])));
$b = $l->zumBesuch($bb)[0];
check($h->besuch($bb)['von'] === 'mfa' && Hausbesuche::besuchtAm($h->besuch($bb)) === $wann && $b['stand'] === 'offen' && str_contains(implode($b['hinweise']), 'vor der Bestellung'), 'gewählte Person bleibt, Hinweis zur Bestellung: ' . json_encode($b['hinweise']));
// Uhrzeit unmöglich und sonst kein Text: trotzdem etwas anzusehen
$ab($H2, $umschlag($H2, $neu(), 1, $mappe($t, $folge[$uu], ['erledigt' => $wann - 90000])));
check($h->besuch($uu)['stand'] === 'erledigt' && (int)$h->besuch($uu)['besucht'] === 0 && str_contains(implode($l->zumBesuch($uu)[0]['hinweise']), 'Uhrzeit') && $l->zumBesuch($uu)[0]['stand'] === 'offen', 'unmögliche Uhrzeit fällt auf');
// Vor dem Abgleich zurückgenommen und später noch einmal erledigt: Die zweite Uhrzeit gilt, der Merker zieht mit
$dd = $h->vormerken($pat('4731', 'Dora', 'Muster'), ['tag' => 'heute', 'grund' => 'Kontrolle', 'routine' => '4'], 'Carla')['id']; $dora = (int)$h->besuch($dd)['rid']; Verzeichnis::versicherungSetzen($dora, 'gesetzlich', 'Test');
$t = $ruf('tour', ['besuche' => [$dd]], $H2['l']);
(new PDO("sqlite:$dir/unterwegs.sqlite"))->exec("UPDATE touren SET geholt = geholt - 7200 WHERE id = '{$t['tour']['id']}'");
$n = 0; $xd = $neu(); $melden = static function (int $erledigt) use (&$n, $ab, $umschlag, $H2, $xd, $mappe, $t): void { $ab($H2, $umschlag($H2, $xd, ++$n, $mappe($t, 0, ['erledigt' => $erledigt]))); };
$bleibt = static fn(): bool => str_contains(implode($l->zumBesuch($dd)[0]['hinweise'] ?? []), 'bleibt der Besuch erledigt');
$folgende = static fn(): int => (int)(new PDO("sqlite:$dir/hausbesuche.sqlite"))->query("SELECT COUNT(*) FROM besuche WHERE rid = $dora AND stand = 'offen'")->fetchColumn();
$melden($wann); $melden($wann + 600);
check(Hausbesuche::besuchtAm($h->besuch($dd)) === $wann + 600 && $folgende() === 1 && count($merker($dora)) > 0 && $merker($dora) === array_values(array_unique($merker($dora), SORT_REGULAR)) && !$bleibt(), 'neue Uhrzeit vom Handy gilt, ein Folgebesuch: ' . json_encode($merker($dora)));
// In der Praxis inzwischen berichtigt (ohne neue Fassung): Weder eine neue Uhrzeit noch „Rückgängig“ vom Handy ändert daran etwas
$h->besuchtSetzen($dd, ['besucht' => Hausbesuche::eingabeZeit($wann - 600)]);
$melden($wann + 1200);
check(Hausbesuche::eingabeZeit(Hausbesuche::besuchtAm($h->besuch($dd))) === Hausbesuche::eingabeZeit($wann - 600) && str_contains(implode($l->zumBesuch($dd)[0]['hinweise']), 'schon um'), 'Uhrzeit der Praxis bleibt, beide stehen da');
foreach (['von' => static fn() => $h->ziffernKlick($dd, 'von:mfa', 'Carla'), 'Uhrzeit' => static fn() => $h->besuchtSetzen($dd, ['besucht' => Hausbesuche::eingabeZeit($wann - 600)]), 'in T2med' => static fn() => $h->ziffernKlick($dd, 'ein:1:' . Hausbesuche::ziffernMarke($h->ziffernStand($dd)['v']), 'Carla')] as $was => $klick) {
    $h->oeffnen($dd); $n = 0; $xd = $neu();
    $melden = static function (int $erledigt) use (&$n, $ab, $umschlag, $H2, $xd, $mappe, $t): void { $ab($H2, $umschlag($H2, $xd, ++$n, $mappe($t, 0, ['erledigt' => $erledigt]))); };
    $melden($wann); $klick(); $vor = [$h->besuch($dd), $merker($dora)]; $melden(0);
    check([$h->besuch($dd), $merker($dora)] == $vor && $vor[0]['stand'] === 'erledigt' && str_contains(implode(array_merge(...array_column($l->zumBesuch($dd), 'hinweise'))), 'bleibt der Besuch erledigt'), "in der Praxis geändert ($was): bleibt erledigt");
}
// In der Praxis schon wieder geöffnet, dann auch am Handy: kein falscher Hinweis
$h->oeffnen($dd); $xd = $neu(); $ab($H2, $umschlag($H2, $xd, 1, $mappe($t, 0, ['erledigt' => $wann]))); $h->oeffnen($dd); $ab($H2, $umschlag($H2, $xd, 2, $mappe($t, 0)));
check($h->besuch($dd)['stand'] === 'offen' && !str_contains(json_encode($zeile($xd), JSON_UNESCAPED_UNICODE), 'bleibt der Besuch') && !str_contains(stripslashes($zeile($xd)['folgen']), 'bleibt der Besuch') && $merker($dora) === [], 'schon offen: kein Hinweis');
// Auch ein schon übernommener Bericht meldet sich wieder, wenn Handy und Praxis sich widersprechen
$xd = $neu(); $ab($H2, $umschlag($H2, $xd, 1, $mappe($t, 0, ['erledigt' => $wann, 'notiz' => 'Bein trocken']))); $r = array_values(array_filter($l->zumBesuch($dd), static fn(array $x): bool => $x['m']['notiz'] === 'Bein trocken'))[0];
$l->uebernehmen($r['id'], $r['n'], 'Carla'); $h->besuchtSetzen($dd, ['besucht' => Hausbesuche::eingabeZeit($wann - 600)]); check($zeile($xd)['stand'] === 'uebernommen', 'übernommen');
$ab($H2, $umschlag($H2, $xd, 2, $mappe($t, 0, ['notiz' => 'Bein trocken']))); check($zeile($xd)['stand'] === 'offen' && $h->besuch($dd)['stand'] === 'erledigt', 'Widerspruch: wieder offen'); $h->oeffnen($dd);
// Liste „Erledigt“: nach der Uhrzeit, die dasteht, nicht nach dem Abgleich
$h->erledigen($dd, 'Carla'); $spaet = $h->vormerken($pat('4732', 'Emil', 'Muster'), ['tag' => 'heute'], 'Carla')['id']; $h->erledigen($spaet, 'Dr. Beispiel', zeit: $wann - 4000);
$zeiten = array_map(Hausbesuche::besuchtAm(...), $h->erledigte()); $sortiert = $zeiten; rsort($sortiert); check($zeiten === $sortiert && array_column($h->erledigte(), 'id')[0] === $dd, 'Erledigt nach der Uhrzeit des Besuchs');
$h->ziffernEinstellen(false, 'leer'); $h->entfernung()->einstellen(false, '', '');

// ---- Recht weg, Konto gesperrt, Passwort geändert, 30 Tage still, Funktion aus, alle Patienten gelöscht: gesperrt ----
$lage = static fn(array $H): int => $ruf('auswahl', [], $H['l'])['status'];
$env->users->setBasisRechte($cid, ['hausbesuche']);
check($lage($H2) === 403, 'Recht entzogen'); $env->users->setBasisRechte($cid, ['patienten', 'hausbesuche', 'unterwegs']); check($lage($H2) === 403, 'bleibt gesperrt');
$H3 = $koppeln(); check($lage($H3) === 200, 'neu gekoppelt'); $env->users->setPassword($cid, 'Garten-Lampe-Fenster-3'); check($lage($H3) === 403, 'Passwort geändert');
$H3 = $koppeln(); $env->users->update($cid, 'Dr. Beispiel', false, false); check($lage($H3) === 403, 'Konto gesperrt'); $env->users->update($cid, 'Dr. Beispiel', false, true); check($lage($H3) === 403, 'auch danach');
$H3 = $koppeln(); (new PDO("sqlite:$dir/unterwegs.sqlite"))->exec('UPDATE geraete SET zuletzt = zuletzt - 31 * 86400'); check($lage($H3) === 403, '30 Tage ohne Kontakt');
$koppeln(); $koppeln(); $H3 = $koppeln();
$wirft(static fn() => $uw->codeFuer($cid), 'Höchstens 3');
$uw->schalten(false, 'mg/dl', 'anna');
check($lage($H3) === 403 && $ruf('abgeben', [], $H3['a'])['stand'] === 'gesperrt' && $hole('/unterwegs/')->status === 200 && $ruf('koppeln', ['code' => 'x'])['status'] === 404, 'ausgeschaltet: alle gesperrt, abgeben und Hülle gehen noch');
$uw->schalten(true, 'mg/dl', 'anna');

// ---- 25 Besuche auf einmal, Grenze je Tag ----
$H = $koppeln();
$ids = [];
for ($n = 0; $n < 25; $n++) $ids[] = $h->vormerken($pat((string)(5000 + $n), "Vor$n", 'Test'), ['tag' => 'heute', 'grund' => str_repeat('Text ', 50)], 'Carla')['id'];
$t = $ruf('tour', ['besuche' => $ids], $H['l']);
$alle = array_map(static fn(int $n): array => $umschlag($H, bin2hex(random_bytes(16)), 1, $mappe($t, $n, ['notiz' => str_repeat('Ä', 2000), 'erledigt' => time()])), range(0, 24));
check(strlen(json_encode($alle)) < Unterwegs::KOERPER_MAX && count($ruf('abgeben', ['umschlaege' => $alle], $H['a'])['quittung']) === 25 && $h->besuch($ids[24])['stand'] === 'erledigt', '25 Besuche');
$q = (new PDO("sqlite:$dir/hausbesuche.sqlite"))->prepare("INSERT INTO berichte (bericht, n, geraet, angekommen, inhalt, wirkung, stand) VALUES (?, 1, ?, ?, '', 1, 'leer')");
for ($n = 0; $n < 200; $n++) $q->execute([bin2hex(random_bytes(16)), $H['geraet'], time()]);
check($ab($H, $umschlag($H, $neu(), 1, $mappe($t, 0, ['notiz' => 'zu viel'])))['quittung'] === [], 'höchstens 200 neue Berichte je Handy und Tag');
(new PDO("sqlite:$dir/hausbesuche.sqlite"))->exec("DELETE FROM berichte WHERE inhalt = ''");

// ---- Aufräumen: Offenes hält seinen Besuch ----
(new PDO("sqlite:$dir/hausbesuche.sqlite"))->exec('UPDATE besuche SET erledigt = erledigt - 200 * 86400 WHERE erledigt > 0');
$h->aufraeumen();
check($h->besuch($ids[0]) !== null, 'nicht übernommener Bericht hält den Besuch');
$b = $l->zumBesuch($ids[0])[0]; $l->uebernehmen($b['id'], $b['n'], 'Carla'); $h->aufraeumen();
check($h->besuch($ids[0]) === null && $l->zumBesuch($ids[0]) === [], 'danach geht beides');

// ---- Seiten in Praxisherz ----
$env->users->setPassword($cid, 'Wiesen-Blume-Fahrrad-7');
$c = new Browser($env); $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']); $c->get('/konto');
[$anna] = admin_browser($env, 'anna');
$env->users->setBasisRechte($bid, ['hausbesuche']);
$bert = new Browser($env); $bert->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']); $bert->get('/konto');
$p = HausbesuchSeite::PFAD;
$s = $c->get($p)->body;
check(str_contains($s, 'Vom Handy') && str_contains($s, 'ansicht=handy') && !str_contains($s, 'style='), 'Seite mit Berichten');
check(!str_contains(explode('</header>', explode('seitenkopf', $bert->get($p)->body, 2)[1] ?? '', 2)[0], 'ansicht=handy') && $bert->post($p, ['aktion' => 'unterwegs', 'an' => '1'])->status === 403, 'ohne das Recht kein Knopf „Handy“; Schalter nur für Admins');
check($bert->post($p, ['aktion' => 'handy-koppeln'])->status === 422 && !str_contains($bert->last->body, 'data-uw-code'), 'ohne das Recht kein Code');
check($c->post($p, ['aktion' => 'handy-koppeln', 'csrf' => 'falsch'])->status === 403, 'CSRF');
$r = $c->post($p, ['aktion' => 'handy-koppeln']);
check($r->status === 200 && preg_match('/data-uw-code>([A-Z0-9]{5}-[A-Z0-9]{5})</', $r->body, $mm) === 1 && str_contains($r->body, 'https://' . $host . '/unterwegs/'), 'Code am PC');
$H = $ruf('koppeln', ['code' => $mm[1]]);
check($H['status'] === 200 && str_contains($c->get("$p?ansicht=handy")->body, 'iPhone') && str_contains($c->last->body, 'data-loeschen="Handy sperren?"'), 'Handy steht da');
$env->db->query('UPDATE sessions SET confirmed_at = 0 WHERE user_id = ?', [$cid]);
check(str_starts_with((string)$c->post($p, ['aktion' => 'handy-koppeln'])->header('Location'), '/bestaetigen'), 'koppeln nur frisch bestätigt');
check(str_contains($anna->get("$p?ansicht=einstellungen")->body, 'id="unterwegs"') && !str_contains($c->get("$p?ansicht=einstellungen")->body, 'id="unterwegs"'), 'Schalter nur für Admins');
check(str_contains($anna->get('/verwaltung/server')->body, 'gekoppelt und hängen am jetzigen Namen'), 'Warnung vor dem Ändern des Servernamens');
$b = $l->zumBesuch($rb)[1];
check(str_contains($c->get("$p?id=$rb")->body, 'Vom gesperrten oder neu gekoppelten Handy') && $c->post($p, ['aktion' => 'bericht-uebernommen', 'bericht' => (string)$b['id'], 'n' => (string)$b['n'], 'id' => (string)$rb])->status === 303 && $l->zumBesuch($rb)[1]['stand'] === 'uebernommen', '„Übernommen“');
$w = $l->wunschliste()[0];
$c->post($p, ['aktion' => 'wunsch-erledigt', 'bericht' => (string)$w['id']]);
check(!in_array($w['id'], array_column($l->wunschliste(), 'id'), true), 'Wunsch abgehakt');
$anna->post($p, ['aktion' => 'handy-sperren', 'handy' => $H['geraet']]);
check($ruf('auswahl', [], $H['geraet'] . '.' . $H['lesen'])['status'] === 403 && str_contains($anna->get("$p?ansicht=handy")->body, 'Gelöscht wird, sobald das Handy die Praxis erreicht.'), 'Admin sperrt jedes Handy');
$env->db->query('UPDATE sessions SET confirmed_at = ?', [time()]);
$c->post($p, ['aktion' => 'handy-koppeln']); preg_match('/data-uw-code>([A-Z0-9-]+)</', $c->last->body, $mm); $H = $ruf('koppeln', ['code' => $mm[1]]);
$anna->post('/verwaltung/patienten', ['aktion' => 'alle-loeschen', 'bestaetigung' => Praxisherz\Core\PatientenSeite::LOESCHEN_TEXT]);
check($ruf('auswahl', [], $H['geraet'] . '.' . $H['lesen'])['status'] === 403 && $l->offene() === [] && Hausbesuche::stand($env->db)['handy'] === 0, '„Alle Patienten löschen“ leert die Berichte und sperrt alle Handys');

// ---- Protokoll: nur wer und wie viele ----
$log = $protokoll();
foreach (['handy-gekoppelt', 'handy-gesperrt', 'handy-tour-geholt', 'handy-abgegeben'] as $x) check(str_contains($log, $x), "Protokoll: $x");
foreach (['Eva', 'Musterfrau', 'Probe', 'Fieber', 'Lunge', $x1] as $x) check(!str_contains($log, $x), "Protokoll ohne „{$x}“");
echo "Unterwegs: ok\n";
