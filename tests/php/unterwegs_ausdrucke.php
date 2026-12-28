<?php
declare(strict_types=1);
// Ausdrucke aus T2med am Handy („Unterwegs“): Was die Tour nennt, was eine Seite freigibt, Grenze und Rangfolge. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Bereiche, Hausbesuche, Request, Unterwegs, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$spool = tmpdir(); mkdir("$spool/dokumente"); mkdir("$spool/tasks"); Bereiche::$wurzel = $spool;
$ruf = static function (string $was, array $daten, string $zugang) use ($env): array {
    $r = (new Browser($env, '192.0.2.50'))->defaultWeb()->handle(new Request('POST', '/unterwegs/api/' . $was, [], [], [], ['host' => 'praxisherz.example.org', 'origin' => 'https://praxisherz.example.org', 'accept' => 'application/json', 'authorization' => 'Bearer ' . $zugang], '192.0.2.50', json_encode($daten + ['format' => 1])));
    check($r->header('Cache-Control') === 'no-store', "$was: nie zwischenspeichern");
    return ['status' => $r->status] + (array)json_decode($r->body, true);
};
$pat = static fn(string $nr, string $vor, string $nach): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => '01.02.1940', 'anschrift' => '', 'tel' => [], 'email' => ''], 'patient', 'Test');
$eva = $pat('4711', 'Eva', 'Beispiel'); $udo = $pat('4712', 'Udo', 'Muster'); $fremd = $pat('4713', 'Kai', 'Probe');
$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
$be = $h->vormerken($eva, ['tag' => 'heute', 'grund' => 'Fieber'], 'Carla')['id']; $bu = $h->vormerken($udo, ['tag' => 'heute', 'grund' => 'Verband'], 'Carla')['id'];
$d = $h->drucke($env->secrets); $d->schluesselHinlegen();
$offen = base64_decode(json_decode((string)file_get_contents("$spool/dokumente/besuchsdruck-schluessel.json"), true)['schluessel']);
$jetzt = time();
$leg = static function (string $name, string $titel, int $gedruckt, int $seiten = 1) use ($spool, $offen, $d): string {
    $k = bin2hex(random_bytes(16)); $bild = static function (): string { $i = imagecreatetruecolor(200, 280); imagefill($i, 0, 0, 0xffffff); imagestring($i, 5, 10, 10, bin2hex(random_bytes(4)), 0); ob_start(); imagepng($i); return base64_encode((string)ob_get_clean()); };
    $texte = array_map(static fn(int $n): string => "$titel\n$name geb. 01.02.1940\nSeite $n von $seiten", range(1, $seiten));
    file_put_contents("$spool/dokumente/besuchsdruck-$k.box", sodium_crypto_box_seal((string)json_encode(['format' => 1, 'kennung' => $k, 'gedruckt' => $gedruckt, 'seiten' => $seiten, 'ganz' => true, 'fehler' => '', 'texte' => $texte, 'bilder' => array_map(static fn(): string => $bild(), $texte)]), $offen));
    $d->einsammeln();
    return $k;
};
$plan = $leg('Eva Beispiel', 'Medikationsplan', $jetzt - 100, 2); $impf = $leg('Eva Beispiel', 'Impfübersicht', $jetzt - 100 * 86400);
$uplan = $leg('Udo Muster', 'Medikationsplan', $jetzt - 50); $ander = $leg('Kai Probe', 'Medikationsplan', $jetzt - 50); $wartet = $leg('Niemand Bekanntes', 'Medikationsplan', $jetzt - 50);
check((int)$d->eins($plan)['rid'] === $eva && (int)$d->eins($uplan)['rid'] === $udo && (int)$d->eins($ander)['rid'] === $fremd && (int)$d->eins($wartet)['rid'] === 0, 'zugeordnet');

[$cid] = $env->user('carla'); [$bid] = $env->user('bert');
$uw = new Unterwegs($env->db, $env->users, $env->audit); $uw->schalten(true, 'mg/dl', 'Test');
$rechte = static fn(int $id, bool $akte) => $env->users->setBasisRechte($id, ['patienten', 'hausbesuche', 'unterwegs', ...($akte ? ['akte'] : [])]);
$koppeln = static function (int $id) use ($uw, $ruf): string { $x = $ruf('koppeln', ['code' => $uw->codeFuer($id)], ''); return $x['geraet'] . '.' . $x['lesen']; };
$rechte($cid, true); $rechte($bid, true);
$H = $koppeln($cid); $B = $koppeln($bid);

// ---- Was die Tour nennt ----
$tour = static fn(string $z, array $ids): array => $ruf('tour', ['besuche' => $ids], $z);
$t = $tour($H, [$be, $bu]);
check($t['besuche'][0]['drucke'] === [['k' => $plan, 'art' => 'plan', 'vom' => $jetzt - 100, 'laut' => '', 'alt' => false, 'seiten' => 2, 'mit' => true], ['k' => $impf, 'art' => 'impfung', 'vom' => $jetzt - 100 * 86400, 'laut' => '', 'alt' => true, 'seiten' => 1, 'mit' => true]]
    && array_column($t['besuche'][1]['drucke'], 'k') === [$uplan] && $t['ausdrucke'] === 'mit', 'Tour: Art, Datum, Seiten; Bilder nicht: ' . json_encode($t['besuche']));
$rechte($cid, false);
$t = $tour($H, [$be]); check($t['besuche'][0]['drucke'] === [] && $t['ausdrucke'] === 'nein', 'ohne Recht „Akte“ keine, und das Handy sagt es');
$rechte($cid, true); Unterwegs::ausdruckeSchalten($env->db, false);
check($tour($H, [$be])['besuche'][0]['drucke'] === [], 'abgeschaltet: keine');
Unterwegs::ausdruckeSchalten($env->db, true);

// ---- Eine Seite ----
$t = $tour($H, [$be]); $id = $t['tour']['id'];
$seite = static fn(string $z, string $tour, mixed $k, mixed $n = 1): array => $ruf('seite', ['tour' => $tour, 'k' => $k, 'seite' => $n], $z);
$x = $seite($H, $id, $plan, 2);
check($x['status'] === 200 && $x['stand'] === 'aktiv' && base64_decode(strtr($x['bild'], '-_', '+/')) === $d->bild($plan, 2), 'das richtige Bild');
foreach (['dritte Seite' => [$plan, 3], 'Seite null' => [$plan, 0], 'Seite als Text' => [$plan, '1'], 'nicht in der Tour' => [$uplan, 1], 'fremder Patient' => [$ander, 1], 'keinem zugeordnet' => [$wartet, 1], 'erfunden' => [str_repeat('0', 32), 1], 'Pfad' => ["../$plan", 1], 'Liste' => [[$plan], 1]] as $was => [$k, $n]) {
    $x = $seite($H, $id, $k, $n); check($x['status'] === 404 && !isset($x['bild']) && $x['stand'] === 'aktiv', "Seite: $was");
}
$tb = $tour($B, [$bu])['tour']['id'];
check($seite($B, $id, $plan)['status'] === 404 && $seite($H, $tb, $uplan)['status'] === 404 && $seite($B, $tb, $uplan)['status'] === 200, 'fremde Tour: nichts');
check($seite('x.y', $id, $plan)['status'] === 401 && $ruf('seite', [], $H)['status'] === 404, 'ohne Zugang, ohne Angaben');
$neu = $tour($H, [$be])['tour']['id'];
check($seite($H, $id, $plan)['status'] === 404 && $seite($H, $neu, $plan)['status'] === 200, 'alte Tour gilt nicht mehr');
$jung = $leg('Eva Beispiel', 'Medikationsplan', $jetzt - 5);
check($seite($H, $neu, $plan)['status'] === 404 && $seite($H, $neu, $jung)['status'] === 200, 'abgelöst: der alte nicht mehr');
$d->loesen($impf); check($seite($H, $neu, $impf)['status'] === 404, 'gelöst: nicht mehr');
$d->zuordnen($impf, $eva, 'impfung', 'Anna');
$rechte($cid, false); check($seite($H, $neu, $jung)['status'] === 404, 'Recht entzogen'); $rechte($cid, true);
Unterwegs::ausdruckeSchalten($env->db, false); check($seite($H, $neu, $jung)['status'] === 404, 'abgeschaltet'); Unterwegs::ausdruckeSchalten($env->db, true);
(new PDO("sqlite:$dir/unterwegs.sqlite"))->exec('UPDATE touren SET ablauf = ' . ($jetzt - 1));
check($seite($H, $neu, $jung)['status'] === 404, 'Tour abgelaufen');

// ---- Abgleich: was in der Praxis geändert wurde ----
$ab = static fn(string $z, string $t, array $weg = []): ?array => $ruf('abgeben', ['umschlaege' => [], 'tour' => $t, 'druck_weg' => $weg], $z)['drucke'] ?? null;
$stand = static fn(array $weg, array $anders): array => ['weg' => $weg, 'anders' => $anders];
$ohne = static fn(?array $x): ?array => $x === null ? null : array_diff_key($x, ['tour' => 1]);
// Der Zugang zum Abgeben ist ein eigener: neu koppeln und beide merken
$beide = static function (int $id) use ($uw, $ruf): array { $x = $ruf('koppeln', ['code' => $uw->codeFuer($id)], ''); return [$x['geraet'] . '.' . $x['lesen'], $x['geraet'] . '.' . $x['abgabe']]; };
[$hl, $ha] = $beide($cid);
$hin = static fn(int $b): array => $uw->druckHinweis($b, $d);
$t = $tour($hl, [$be, $bu])['tour']['id'];
check($ab($ha, $t) === ['tour' => $t] + $stand([], []) && $hin($be) === ['falsch' => [], 'alt' => []] && $uw->mitDruck($impf) !== [] && $uw->mitDruck($ander) === [], 'alles wie mitgegeben');
$wer = $uw->mitDruck($impf);
$d->loesen($impf); check($hin($be) === ['falsch' => $wer, 'alt' => []] && $hin($bu) === ['falsch' => [], 'alt' => []] && $ohne($ab($ha, $t)) === $stand([$impf], []), 'gelöst: am PC deutlich, das Handy löscht');
$d->zuordnen($impf, $udo, 'impfung', 'Anna'); check($hin($be)['falsch'] === $wer && $hin($bu)['alt'] === $wer && $ohne($ab($ha, $t)) === $stand([$impf], []), 'umgehängt: hier falsch, dort fehlt er');
check($ohne($ab($ha, $t, [$impf])) === $stand([], []) && $hin($be) === ['falsch' => [], 'alt' => []] && $uw->mitDruck($impf) === [], 'das Handy hat gelöscht: Hinweis weg');
$d->loeschen($jung); check($hin($be)['falsch'] === $wer && $ohne($ab($ha, $t)) === $stand([$jung], []), 'alle gelöscht: Hinweis auch ohne Ausdruck');
$ab($ha, $t, [$jung]);
$t = $tour($hl, [$be, $bu])['tour']['id']; $jung = $leg('Udo Muster', 'Medikationsplan', $jetzt - 2);
check($hin($bu) === ['falsch' => [], 'alt' => $wer] && $ohne($ab($ha, $t)) === $stand([], [$uplan]), 'neuer gedruckt: der alte bleibt, mit Hinweis');
$d->loeschen($jung); check($ohne($ab($ha, $t)) === $stand([$uplan], []), 'samt vorigem gelöscht'); $uplan = $leg('Udo Muster', 'Medikationsplan', $jetzt - 50);
$t = $tour($hl, [$be, $bu])['tour']['id']; $d->artSetzen($uplan, 'sonstiges'); check($ohne($ab($ha, $t)) === $stand([], [$uplan]) && $hin($bu)['alt'] === $wer, 'andere Art'); $d->artSetzen($uplan, 'plan');
$rechte($cid, false); check(in_array($uplan, $ab($ha, $t)['weg'], true), 'Recht entzogen: alles weg'); $rechte($cid, true);
check($ab($ha, str_repeat('0', 32)) === null && $ab($ha, '') === null, 'fremde Tour: nichts');
// Zwei Handys: Das ältere fällt auf, auch wenn das zweite neu geladen hat. Eine abgelaufene Tour zählt nicht mehr
[$bl] = $beide($bid); $t = $tour($hl, [$bu])['tour']['id']; $neuer = $leg('Udo Muster', 'Medikationsplan', $jetzt - 1); $tour($bl, [$bu]);
check($hin($bu)['alt'] === $wer, 'nur das alte Handy');
(new PDO("sqlite:$dir/unterwegs.sqlite"))->exec('UPDATE touren SET ablauf = ' . ($jetzt - 1)); check($hin($bu) === ['falsch' => [], 'alt' => []] && $uw->mitDruck($uplan) === [], 'nach 24 Stunden kein Hinweis');
$d->loeschen($neuer); $uplan = $leg('Udo Muster', 'Medikationsplan', $jetzt - 50); $d->loeschen($impf);
$jung = $leg('Eva Beispiel', 'Medikationsplan', $jetzt - 5); $impf = $leg('Eva Beispiel', 'Impfübersicht', $jetzt - 100 * 86400);

// Dasselbe auf den Seiten: Meldung beim Lösen und Hinweis am Besuch, auch wenn dort kein Ausdruck mehr steht
$b = new Browser($env); $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']); $P = '/verwaltung/hausbesuche';
$tour($hl, [$be]); check(!str_contains($b->get("$P?id=$be")->body, 'Auf dem Handy von'), 'kein Hinweis');
foreach ([$jung, $impf] as $k) check($b->post($P, ['aktion' => 'ausdruck-loesen', 'wo' => 'besuch', 'id' => (string)$be, 'ausdruck' => $k])->status === 303, 'gelöst');
$x = $b->get("$P?ansicht=ausdrucke&d=$impf")->body; check(str_contains($x, 'Er ist noch auf dem Handy von ' . $wer[0]) && !str_contains($x, 'Beispiel, Eva'), 'Meldung ohne Patienten');
$x = $b->get("$P?id=$be")->body; check(str_contains($x, 'Auf dem Handy von ' . $wer[0] . ' ist noch ein Ausdruck, der hier entfernt wurde.') && str_contains($x, 'Kein Ausdruck.'), 'Hinweis am Besuch');
$d->zuordnen($jung, $eva, 'plan', 'Anna'); $d->zuordnen($impf, $eva, 'impfung', 'Anna');

// Bild fehlt in der Praxis: nicht „zu groß“
unlink("$dir/besuchsdruck/$impf-1"); $x = $tour($H, [$be])['besuche'][0]['drucke'][1]; check($x['mit'] === false && ($x['fehlt'] ?? false) === true, 'defekt'); $d->loeschen($impf); $impf = $leg('Eva Beispiel', 'Impfübersicht', $jetzt - 100 * 86400);

// ---- Zusammen höchstens 20 MB: zuerst alle Medikationspläne ----
$gross = static function (string $k, int $mb) use ($dir): void { (new PDO("sqlite:$dir/hausbesuche.sqlite"))->exec('UPDATE drucke SET groesse = ' . $mb * 1048576 . " WHERE kennung = '$k'"); };
$mit = static function () use ($tour, $H, $be, $bu): array { $o = []; foreach ($tour($H, [$be, $bu])['besuche'] as $b) foreach ($b['drucke'] as $x) $o[$x['k']] = $x['mit']; return $o; };
$gross($jung, 9); $gross($impf, 9); $gross($uplan, 9);
check($mit() === [$jung => true, $impf => false, $uplan => true], 'die Impfliste weicht dem zweiten Plan');
$gross($uplan, 21); check($mit() === [$jung => true, $impf => true, $uplan => false], 'zu groß allein: genannt, aber nicht dabei');

// ---- Fassung 1 der Datei ----
$alt = "$dir/unterwegs.sqlite"; $p = new PDO("sqlite:$alt"); $p->exec('ALTER TABLE touren DROP COLUMN drucke'); $p->exec('PRAGMA user_version = 1'); $p = null;
$uw = new Unterwegs($env->db, $env->users, $env->audit); check($hin($be) === ['falsch' => [], 'alt' => []] && (new PDO("sqlite:$alt"))->query('PRAGMA user_version')->fetchColumn() == 2, 'neue Spalte, alte Touren ohne Hinweis');
$uw->alleSperren('Test');
check($seite($H, $neu, $jung)['status'] === 403, 'gesperrtes Handy');
$log = (string)@file_get_contents("$dir/audit.log");
foreach (['Beispiel', $plan, $jung] as $x) check(!str_contains($log, $x), 'nichts davon im Protokoll');
echo "Ausdrucke unterwegs: alles in Ordnung\n";
