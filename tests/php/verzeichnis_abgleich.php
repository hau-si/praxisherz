<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Patientenverzeichnis aus der Datensicherung: Schalter, Weg des Agents, Vorschau, Regeln, HZV-Vertrag, Verstorbene, andere Person hinter der Nummer, jede Nacht, Stopp. Alles erfunden.
require __DIR__ . '/verbindungen_hilfe.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Besuchsdaten, Hausbesuche, Huelle, PatientenKarte, PatientenSeite, Recall, Request, Response, Starter, Verzeichnis, VerzeichnisAbgleich, Web, Zeiten};

[$env, $con] = con_env();
$st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $env->dir . '/server.crt');
[$b] = admin_browser($env);
$web = static fn(string $ip): Web => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $ip), $env->passkeys, $env->modules, $env->audit, static fn(string $u) => '<svg/>', null, null, $con, null, null, null, null, null, null, $st);
$b->web = static fn(): Web => $web($b->ip);
Web::$clientDist = $env->dir . '/dist'; mkdir(Web::$clientDist); file_put_contents(Web::$clientDist . '/VERSION', "2.31.0\n"); file_put_contents(Web::$clientDist . '/SHA256SUMS', '');
$agent = static fn(string $pfad, array $json, string $token, ?string $zert = null): Response =>
    $web('192.0.2.50')->handle(new Request('POST', $pfad, [], [], [], ['host' => 'praxisherz.example.org' . ($zert === null ? '' : ':8444'), 'authorization' => 'Bearer ' . $token], '192.0.2.50', (string)json_encode($json), $zert));
$pcs = [];
(new \Praxisherz\Core\Arbeitsplaetze($env->db))->annahme(true);   // neue PCs ohne Rückfrage (die Freigabe prüft pc_freigabe.php)
foreach (['T2MED-SERVER', 'EMPFANG-PC'] as $n) {
    $a = json_decode($agent('/agent/anmelden', ['rechner' => $n, 'system' => 'windows'], $st->key())->body, true);
    exec('openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -keyout ' . escapeshellarg("$env->dir/$n.key") . ' -out ' . escapeshellarg("$env->dir/$n.crt") . ' -subj /CN=Praxisherz-Agent -days 2 2>/dev/null', $o, $code);
    $a['zert'] = rawurlencode((string)file_get_contents("$env->dir/$n.crt")); $pcs[] = $a;
}
[$server, $empfang] = $pcs;
$sagt = static function (array $json, ?array $a = null, int $status = 200) use ($agent, $server): array {
    $a ??= $server; $r = $agent('/agent/verzeichnis', $json, $a['token'], $a['zert']);
    check($r->status === $status, 'HTTP ' . $r->status . ' statt ' . $status . ': ' . $r->body); return json_decode($r->body, true);
};
$holen = static fn(array $a): array => json_decode($agent('/agent/abholen', ['version' => '2.31.0'], $a['token'], $a['zert'])->body, true);
$schalter = static fn(array $p): Response => $b->post('/verwaltung/t2med/verzeichnis', $p);
$seite = static fn(): string => $b->get('/verwaltung/t2med?reiter=auswertung')->body;
$stand = static fn(string $k): ?array => json_decode((string)$env->db->setting('verzeichnis.sicherung.' . $k), true);
$besuch = static fn(): Besuchsdaten => (new Hausbesuche($env->db, new Zeiten($env->db), $env->dir))->daten();
$eintrag = static fn(string $nr): ?array => ($z = Verzeichnis::zuNummern([$nr])[$nr] ?? null) ? Verzeichnis::eintrag((int)$z['rid']) : null;
$basis = json_decode((string)file_get_contents(__DIR__ . '/t2med-verzeichnis.json'), true);
/** Wie der Agent: ein Teil mit Einmalschlüssel verschlüsselt. */
$packen = static function (array $a, array $teil): array {
    $pk = base64_decode(strtr($a['schluessel'], '-_', '+/')); $g = random_bytes(32); $epk = sodium_crypto_scalarmult_base($g); $iv = random_bytes(12);
    $k = hash_hkdf('sha256', sodium_crypto_scalarmult($g, $pk), 32, Huelle::INFO, $epk . $pk);
    $ct = openssl_encrypt((string)gzencode((string)json_encode($teil)), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag, Huelle::INFO . "|{$a['platz']}|{$a['lauf']}|verzeichnis|{$teil['nr']}|{$teil['von']}");
    return array_map(static fn(string $x): string => rtrim(strtr(base64_encode($x), '+/', '-_'), '='), ['epk' => $epk, 'iv' => $iv, 'ct' => $ct . $tag]);
};
$nr = 0;
/** Eine ganze Lieferung in $von Teilen. */
$liefern = static function (array $d, int $von = 1) use ($sagt, $packen, &$nr): array {
    $a = $sagt(['action' => 'bereit', 'zuordnung' => $d['zuordnung'], 'sicherung' => hash('sha256', 'sicherung' . ++$nr), 'stand' => $d['stand'], 'marke' => '']);
    check($a['weiter'] === true, 'neue Sicherung wird gebraucht');
    $je = array_chunk($d['patienten'], max(1, (int)ceil(count($d['patienten']) / $von)));
    foreach (range($von, 1) as $i) $o = $sagt(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => $i, 'von' => $von, 'paket' => $packen($a, ['nr' => $i, 'von' => $von, 'patienten' => $je[$i - 1] ?? []] + $d)]);
    return $o + ['lauf' => $a['lauf']];
};
$mit = static function (array $d, string $nummer, ?callable $f): array {
    foreach ($d['patienten'] as $i => $p) if ($p['nr'] === $nummer) { if ($f === null) unset($d['patienten'][$i]); else { $f($p); $d['patienten'][$i] = $p; } }
    $d['patienten'] = array_values($d['patienten']); return $d;
};

// ---- Ab Werk aus; ohne Zertifikat und für andere Rechner nie
check(!isset($holen($server)['verzeichnis']), 'ab Werk aus');
$sagt(['action' => 'bereit'], $server, 403);
$agent('/agent/zertifikat', [], $server['token'], $server['zert']); $agent('/agent/zertifikat', [], $empfang['token'], $empfang['zert']);
$sagt(['action' => 'bereit'], $server, 403);
$h = $seite();
check(str_contains($h, 'action="/verwaltung/t2med/verzeichnis"') && str_contains($h, 'Angaben zu jedem einzelnen Patienten') && str_contains($h, 'mit-icon" href="/verwaltung/t2med?reiter=auswertung"'), 'Schalter mit eigener Warnung');
foreach ([['aktion' => 'an', 'pc' => $server['id']], ['aktion' => 'an', 'gelesen' => '1'], ['aktion' => 'nacht-an'], ['aktion' => 'x']] as $p) check($schalter($p)->status === 422 && !isset($holen($server)['verzeichnis']), 'unvollständig bleibt aus');
check($schalter(['aktion' => 'an', 'gelesen' => '1', 'pc' => $server['id']])->status === 303, 'eingeschaltet');
$x = $holen($server);
check($x['verzeichnis']['pfad'] === '/agent/verzeichnis' && !isset($x['auswertung']) && !isset($holen($empfang)['verzeichnis']), 'eigener Schalter, nur dieser Rechner');
$sagt(['action' => 'bereit'], $empfang, 403); $sagt(['action' => 'weg'], null, 400);
$env->db->query('DELETE FROM arbeitsplatz_zertifikate WHERE platz=?', [$server['id']]); $sagt(['action' => 'bereit'], null, 403); $agent('/agent/zertifikat', [], $server['token'], $server['zert']);

// ---- Verzeichnis vorher: 1001 von Hand mit eigener Anschrift, 1002 andere Person, 1003 von Hand gesetzlich, 1005 HZV aus T2med (dort beendet), 1009 lebt, 1099 fehlt dort
$kopf = "Patientennummer;Namensvorsatz;Vorname;Nachname;Geburtsdatum;Telefon (Privat)\n";
Verzeichnis::importAblegen($kopf . "1001;von;Max;Beispiel;01.01.1980;030 23125 101\n1002;;Otto;Vorgänger;02.02.1930;030 999888\n1003;;Erika;Muster mann;05.05.2022;030 23125 102\n1005;;Erika;Muster mann;01.01.1980;\n1009;;Erika;Muster mann;01.01.1980;0171 5550001\n1099;;Nicht;Dort;03.03.1960;\n");
Verzeichnis::abgleich(true, 't2med', false, 'Test');
$rid = static fn(string $nr): int => (int)$eintrag($nr)['rid'];
$voll = static fn(string $nr): array => array_intersect_key($eintrag($nr), array_flip(['vorname', 'nachname', 'notiz', 'email', 'handy'])) + ['geburt' => Zeiten::lang($eintrag($nr)['geburt']), 'tel' => $eintrag($nr)['telefone']];
Verzeichnis::anschriftSetzen($rid('1001'), "Andere Straße 5\n00001 Woanders", 'Test');
Verzeichnis::versicherungSetzen($rid('1003'), 'gesetzlich', 'Test');
$besuch()->speichern($rid('1005'), ['hzv' => 'bkk'], 'Test');
Verzeichnis::importAblegen("Patientennummer\n1005\n", 'hzv'); Verzeichnis::versListe(true, 'Test'); Verzeichnis::importAbbrechen();
$otto = $rid('1002'); Verzeichnis::notizSpeichern($otto, 'Zettel des Vorgängers', 'Test');
$d = $basis;
$d = $mit($d, '1003', function (array &$p): void { $p['hzv'][0]['v'] = 'AOK_BY_HZV'; });
$jahr = substr(Zeiten::heute(), 0, 4);

// ---- Erste Lieferung in drei Teilen: nur Vorschau, nichts geändert, nichts im Klartext auf der Platte
$vorher = [Verzeichnis::stand()['patienten'], $eintrag('1009')['gestorben']];
$o = $liefern($d, 3);
check($o['ok'] === true && $stand('lauf')['phase'] === 'offen' && $stand('lauf')['stopp'] === ['erstes'] && [Verzeichnis::stand()['patienten'], $eintrag('1009')['gestorben']] === $vorher, 'erst Vorschau');
$ordner = Verzeichnis::$ordner . '/abgleich';
check((fileperms($ordner) & 0777) === 0700, 'Ordner nur für die Basis');
$klar = ''; foreach (glob("$ordner/*") as $f) { check((fileperms($f) & 0777) === 0600 || basename($f) === 'sperre', 'Datei 0600'); $klar .= file_get_contents($f); }
foreach (['Muster', 'Beispiel', '23125', 'gestorben'] as $t) check(!str_contains($klar, $t), "im Klartext: $t");
foreach (['lauf', 'grund', 'letzte', 'fehler'] as $k) check(!preg_match('/Muster|Beispiel|100\d"/', (string)$env->db->setting('verzeichnis.sicherung.' . $k)), "Einstellung $k ohne Patienten");
$h = $seite();
foreach (['Das würde sich ändern', 'neue Patienten', 'andere Person hinter derselben Patientennummer', 'HZV beendet', 'mit neuem Sterbedatum', 'fehlen in der Sicherung', 'Vorgänger', 'Danach jede Nacht von selbst', 'bei einer anderen Praxis (Vertretung)'] as $t) check(str_contains($h, $t), "Vorschau: $t");
check(VerzeichnisAbgleich::wartet($env->db) && $sagt(['action' => 'bereit', 'zuordnung' => $d['zuordnung'], 'sicherung' => $stand('lauf')['kennung'], 'stand' => $d['stand'], 'marke' => ''])['weiter'] === false, 'wartet auf die Entscheidung');
$vor = $env->db->one("SELECT group_concat(key || value || updated_at) AS x FROM settings WHERE key LIKE 'verzeichnis.sicherung%'"); $sagt(['action' => 'bereit', 'zuordnung' => $d['zuordnung'], 'sicherung' => $stand('lauf')['kennung'], 'stand' => $d['stand'], 'marke' => '']); $seite();
check($env->db->one("SELECT group_concat(key || value || updated_at) AS x FROM settings WHERE key LIKE 'verzeichnis.sicherung%'") === $vor, 'Abfragen schreiben nichts');

// ---- Übernehmen, von Hand Geändertes bleibt offen
check($schalter(['aktion' => 'uebernehmen', 'lauf' => str_repeat('0', 32), 'wahl' => 'offen'])->status === 422, 'veralteter Stand');
$r = $schalter(['aktion' => 'uebernehmen', 'lauf' => $stand('lauf')['lauf'], 'wahl' => 'offen']); check($r->status === 303, 'übernommen: ' . strip_tags(substr($r->body, 0, 0)));
$e = $eintrag('1001');
check($e['email'] === 'max@example.org' && count($e['telefone']) === 2 && str_starts_with($e['anschrift'], 'Andere Straße') && $e['geschlecht'] === 'female', 'Kontakt ergänzt, eigene Anschrift bleibt: ' . json_encode($e, JSON_UNESCAPED_UNICODE));
$e = $eintrag('1002');
check((int)$e['rid'] !== $otto && $e['nachname'] === 'Muster mann' && Verzeichnis::notizen((int)$e['rid']) === [] && Verzeichnis::eintrag($otto) === null, 'andere Person: neuer Eintrag, vom Vorgänger bleibt nichts');
$a = $besuch()->patient((int)$e['rid']);
check($e['versicherung'] === 'hzv' && $a['hzv'] === '' && $a['hzv_stand'] === 'bestaetigt' && Besuchsdaten::teilnahmeText($a, 'hzv') === ['warn', 'HZV AOK_XX_HZV zuletzt bestätigt 3/2026'], 'zuletzt bestätigt, unbekannter Vertrag nur mit Namen: ' . json_encode($a));
check($eintrag('1003')['versicherung'] === 'gesetzlich' && $besuch()->patient($rid('1003'))['hzv'] === '' && $stand('lauf')['stopp'] === ['rest'] && $stand('letzte')['zahlen']['offen'] === 1, 'von Hand Eingetragenes wartet: ' . json_encode($stand('letzte')));
check($eintrag('1005')['versicherung'] === 'gesetzlich' && $besuch()->patient($rid('1005'))['hzv'] === '', 'beendet leert Vertrag und Versicherung');
$a = $besuch()->patient($rid('1006'));
check($eintrag('1006')['versicherung'] === 'gesetzlich' && $a['hzv'] === '' && $a['hzv_stand'] === 'vertretung' && str_contains(Besuchsdaten::teilnahmeText($a, 'gesetzlich')[1], 'nur Vertretung'), 'Vertretung ist keine eigene Teilnahme');
check($eintrag('1007')['versicherung'] === 'privat' && $besuch()->patient($rid('1001'))['chronisch'] === 1 && $besuch()->patient($rid('1004'))['pflegegrad'] === 1, 'Privat, chronisch, Pflegegrad');
check($eintrag('1009')['gestorben'] === '2026-11-02' && $eintrag('1099') !== null, 'verstorben gekennzeichnet, Fehlende bleiben nach der Regel');
$text = json_encode(Verzeichnis::verlauf($rid('1009')), JSON_UNESCAPED_UNICODE);
check(str_contains($text, 'Sterbedatum aus T2med übernommen') && !str_contains($text, '2026-11') && !preg_match('/hronisch|flegegrad/', json_encode(Verzeichnis::verlauf($rid('1004')))), 'Verlauf ohne Werte und ohne Gesundheitsangaben');
$log = (string)file_get_contents($env->config->dataDir . '/audit.log');
check(str_contains($log, 'verzeichnis-abgleich') && !preg_match('/Muster|Beispiel|\b10\d\d\b/', $log), 'Protokoll nur mit Zahlen');

// ---- Rest: Vertrag jetzt übernehmen
$h = $seite(); check(str_contains($h, 'Noch zu entscheiden') && str_contains($h, 'HZV AOK Bayern'), 'Rückfrage zum Vertrag');
check($schalter(['aktion' => 'uebernehmen', 'lauf' => $stand('lauf')['lauf'], 'wahl' => 't2med', 'nacht' => '1'])->status === 303, 'Rest');
$a = $besuch()->patient($rid('1003'));
check($eintrag('1003')['versicherung'] === 'hzv' && $a['hzv'] === 'aok' && $a['hzv_stand'] === 'aktiv' && Besuchsdaten::teilnahmeText($a, 'hzv')[0] === 'ok' && !VerzeichnisAbgleich::wartet($env->db), 'Vertrag übernommen');
check(glob("$ordner/*") === ["$ordner/sperre"], 'Lieferung gelöscht');

// ---- Verstorben: nichts geht von selbst hinaus
$e = $eintrag('1009'); $t = $rid('1009');
check(Verzeichnis::fremderKontakt(['rid' => $t], '0171 5550001')['fest'] === true && Verzeichnis::eigenerKontakt($e) === ['email' => '', 'handy' => ''] && Verzeichnis::fremdeKontakte($e) === [] && !Verzeichnis::seineNummer($e, '0171 5550001') && !Verzeichnis::pruefungFaellig($e), 'jeder Weg von selbst gesperrt');
try { Verzeichnis::anfordern($t, 'Test'); check(false, 'Fragebogen an Verstorbene'); } catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'verstorben'), 'Fragebogen abgelehnt'); }
$recall = new Recall($env->db, new Zeiten($env->db), $env->dir); $anlass = (int)array_key_first($recall->anlaesse());
if ($anlass > 0) { try { $recall->vormerken($t, $anlass, '01.01.' . $jahr, 'Test'); check(false, 'Recall'); } catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'verstorben'), 'Recall abgelehnt'); } }
$karte = (new PatientenKarte(true, false, null, null, null, null, null, fn(int $r): array => $besuch()->patient($r)));
check($karte->standVon($t)['lage'][0]['kurz'] === 'Verstorben 02.11.2026' && $karte->standVon($rid('1006'))['lage'][0]['kurz'] === 'HZV-Vertretung' && $karte->standVon($rid('1002'))['lage'][0]['kurz'] === 'zuletzt bestätigt 3/2026' && $karte->standVon($rid('1003'))['lage'] === [], 'Patientenleiste');
$h = $b->get(PatientenSeite::PFAD . '?id=' . $t)->body; check(str_contains($h, 'Verstorben am 02.11.2026') && str_contains($h, 'name="gestorben"'), 'Seite des Patienten');

// ---- Jede Nacht von selbst: Änderung ohne Rückfrage; Fehlendes ändert nichts
check($stand('nacht') !== null && str_contains($seite(), 'jede Nacht von selbst'), 'nachts an');
$d2 = $mit($d, '1003', function (array &$p): void { $p['nachname'] = 'Muster mann-Neu'; $p['hzv'] = [['v' => 'AOK_BY_HZV', 'stand' => 'nicht', 'quartal' => '2026-4']]; });
$d2 = $mit($d2, '1001', function (array &$p): void { unset($p['telefon'], $p['email'], $p['hzv'], $p['versicherung']); });
$liefern($d2);
check($eintrag('1003')['nachname'] === 'Muster mann-Neu' && $eintrag('1003')['versicherung'] === 'gesetzlich' && $besuch()->patient($rid('1003'))['hzv'] === '' && $stand('letzte')['wer'] === VerzeichnisAbgleich::WER, 'von selbst übernommen: ' . json_encode($stand('lauf')));
check(count($eintrag('1001')['telefone']) === 2 && $eintrag('1001')['email'] === 'max@example.org', 'was die Lieferung nicht nennt, bleibt');

// ---- Pins „nicht mehr bei uns“: ab Werk aus, zuerst nur Namen mit Zahl, dann je Patient ja/nein
check(!isset($holen($server)['verzeichnis']['pins']) && str_contains($h = $seite(), 'id="pins"') && !str_contains($h, 'name="pins[]"'), 'Pins ab Werk aus');
$m1 = $holen($server)['verzeichnis']['marke']; check($schalter(['aktion' => 'pins-an'])->status === 303 && ($x = $holen($server)['verzeichnis'])['pins'] === [] && $x['marke'] !== $m1, 'eingeschaltet: liest neu, noch nichts gewählt');
$mitPins = ['pins' => [['k' => 'aa11aa11aa11aa11', 'name' => 'Stop', 'n' => 12], ['k' => 'bb22bb22bb22bb22', 'name' => 'Rollstuhl', 'n' => 7]], 'pinwahl' => []];
$d0 = $mitPins + $d2; $liefernPins = static function (array $d, int $von = 1) use ($sagt, $packen, &$nr): array {
    $a = $sagt(['action' => 'bereit', 'zuordnung' => $d['zuordnung'], 'sicherung' => hash('sha256', 'sicherung' . ++$nr), 'stand' => $d['stand'], 'marke' => '']); $je = array_chunk($d['patienten'], (int)ceil(count($d['patienten']) / $von));
    foreach (range($von, 1) as $i) { $t = ['nr' => $i, 'von' => $von, 'patienten' => $je[$i - 1] ?? []] + $d; if ($i > 1) unset($t['pins']); $o = $sagt(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => $i, 'von' => $von, 'paket' => $packen($a, $t)]); }
    return $o;
};
$liefernPins($d0, 2); $h = $seite();
check($eintrag('1003')['weg'] === '' && str_contains($h, 'Vorschlag: „Stop“') && preg_match_all('/name="pins\[\]" value="[a-z0-9]+">/', $h) === 2 && str_contains($h, 'Rollstuhl <span class="muted">7</span>'), 'Namen und Zahlen, Vorschlag ohne Haken: ' . json_encode($stand('fehler')));
check($schalter(['aktion' => 'pins-wahl', 'pins' => ['aa11aa11aa11aa11', 'cc33cc33cc33cc33']])->status === 303 && $holen($server)['verzeichnis']['pins'] === ['aa11aa11aa11aa11'], 'gewählt, Unbekanntes fällt weg');
$weg = static fn(string $n): string => (string)$eintrag($n)['weg']; $pin = static function (array &$p): void { $p['pin'] = true; };
$liefernPins(['pinwahl' => ['bb22bb22bb22bb22']] + $mit($d0, '1003', $pin)); check($weg('1003') === '', 'mit alter Auswahl gelesen: ändert nichts');
$d3 = ['pinwahl' => ['aa11aa11aa11aa11']] + $mit($mit($d0, '1003', $pin), '1001', $pin); $liefernPins($d3, 2);
check($weg('1003') === 'pin' && $weg('1001') === 'pin' && $weg('1004') === '' && str_contains((string)json_encode(Verzeichnis::verlauf($rid('1003')), JSON_UNESCAPED_UNICODE), 'Pin „nicht mehr bei uns“ aus T2med übernommen'), 'Pin kennzeichnet: ' . json_encode($stand('letzte')));
Verzeichnis::speichern($rid('1001'), ['weg_da' => '1', 'weg' => '1'] + $voll('1001'), 'patient', 'Test'); check($weg('1001') === 'beide', 'zusätzlich von Hand');
try { $recall->vormerken($rid('1003'), $anlass, '01.01.' . $jahr, 'Test'); check(false, 'Recall trotz Kennzeichen'); } catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'nicht mehr bei uns'), 'Recall gesperrt'); }
check(Verzeichnis::fremderKontakt($eintrag('1003'), '0171 1234567') === null && $karte->standVon($rid('1003'))['lage'][0]['kurz'] === 'Nicht mehr bei uns' && Verzeichnis::zahlen()['weg'] === 2, 'Rechnung und Befund gehen weiter, Leiste zeigt es');
check(str_contains($b->get(PatientenSeite::PFAD . '?id=' . $rid('1003'))->body, 'Auch wegen eines Pins in T2med'), 'Herkunft auf der Seite');
$liefern($d2); check($weg('1003') === 'pin', 'Lieferung ohne Pins ändert nichts');
$liefernPins(['pinwahl' => ['aa11aa11aa11aa11']] + $d0); check($weg('1003') === '' && $weg('1001') === 'hand', 'Pin entfernt: Kennzeichen weg, von Hand bleibt');
$liefernPins($d3); check($weg('1003') === 'pin' && $weg('1001') === 'beide', 'Pin wieder da');
$selten = ['pins' => [$mitPins['pins'][1]]] + $d3; $liefernPins($selten); $h = $seite();
check($weg('1003') === 'pin' && preg_match('/value="aa11aa11aa11aa11" checked> Stop <span class="muted">unter 5</', $h) === 1, 'gewählter Pin mit unter fünf Patienten bleibt sichtbar');
$umbenannt = $d3; $umbenannt['pins'][0]['name'] = 'Gewechselt'; $liefernPins($umbenannt); check($weg('1003') === 'pin' && preg_match('/value="aa11aa11aa11aa11" checked> Gewechselt/', $seite()) === 1, 'umbenannt: Auswahl gilt weiter');
$schalter(['aktion' => 'pins-aus']); check($weg('1003') === '' && $weg('1001') === 'hand' && !isset($holen($server)['verzeichnis']['pins']) && $stand('pins') === null, 'ausgeschaltet: sofort weg');
Verzeichnis::speichern($rid('1001'), ['weg_da' => '1'] + $voll('1001'), 'patient', 'Test'); check($weg('1001') === '', 'von Hand zurückgenommen');

// ---- Von Hand geändert: nachts unberührt; „meine Fassung bleibt“ fragt nicht noch einmal
Verzeichnis::versicherungSetzen($rid('1007'), 'gesetzlich', 'Test'); Verzeichnis::speichern($rid('1009'), ['gestorben' => ''] + $voll('1009'), 'patient', 'Test');
check($eintrag('1009')['gestorben'] === '' && Verzeichnis::fremderKontakt(['rid' => $t], '0171 5550001') === null, 'Sterbedatum von Hand geleert');
$liefern($d2);
check($eintrag('1007')['versicherung'] === 'gesetzlich' && $eintrag('1009')['gestorben'] === '' && $stand('letzte')['zahlen']['offen'] >= 2 && $stand('lauf')['stopp'] === ['rest'], 'nachts nichts von Hand Geändertes: ' . json_encode($stand('letzte')));
$schalter(['aktion' => 'uebernehmen', 'lauf' => $stand('lauf')['lauf'], 'wahl' => 'hand']);
$liefern($d2);
check($eintrag('1007')['versicherung'] === 'gesetzlich' && $eintrag('1009')['gestorben'] === '' && $stand('letzte')['zahlen']['offen'] === 0 && $stand('lauf') === null, 'entschieden ist entschieden: ' . json_encode($stand('letzte')));

// ---- Quelle auseinanderhalten: Der Abgleich aus der Sicherung ist keine eingelesene Liste; jeder Schritt auf der Karte führt an eine Stelle, die es gibt, auch wenn nur dieser Schalter an ist
$meta = new PDO('sqlite:' . Verzeichnis::$ordner . '/patienten.sqlite'); $meta->exec("UPDATE meta SET v = '5000' WHERE k = 'stand'"); $meta->exec("DELETE FROM meta WHERE k = 'stand_datei'"); $meta = null;       // zuletzt eine Liste, vor dieser Fassung
$h = $seite(); check(!(new \Praxisherz\Core\SicherungsWeg($env->db))->conf()['an'], 'Summen sind aus');
foreach (['agent-neu', 'zuordnung', 'datensicherung', 'zahlen', 'verzeichnis'] as $x) check(substr_count($h, 'id="' . $x . '"') === 1, "Ziel #$x steht genau einmal da: " . substr_count($h, 'id="' . $x . '"'));

// ---- Stopp: neue Zuordnung, viele neue, viele Fehlende, mehrere andere Personen
$viele = $d2; for ($i = 2000; $i < 2060; $i++) $viele['patienten'][] = ['nr' => (string)$i, 'vorname' => 'Test' . $i, 'nachname' => 'Probe', 'geburt' => '1950-01-01'];
$n = Verzeichnis::stand()['patienten']; $liefern($viele, 2);
check($stand('lauf')['stopp'] === ['neu'] && Verzeichnis::stand()['patienten'] === $n && str_contains($seite(), 'Praxisherz hat angehalten und fragt'), 'viele neue: ' . json_encode($stand('lauf')));
$schalter(['aktion' => 'uebernehmen', 'lauf' => $stand('lauf')['lauf'], 'wahl' => 'offen']); check(Verzeichnis::stand()['patienten'] === $n + 60, 'nach Bestätigung');
check(Verzeichnis::stand()['zeit'] > 5000 && Verzeichnis::stand()['datei'] === 5000, 'der Abgleich zählt nicht als eingelesene Liste: ' . json_encode(Verzeichnis::stand()));
$liefern($d2); check(in_array('fehlende', $stand('lauf')['stopp'], true) && in_array('weniger', $stand('lauf')['stopp'], true), 'viele fehlen');
check($schalter(['aktion' => 'verwerfen'])->status === 303 && $stand('lauf') === null && Verzeichnis::stand()['patienten'] === $n + 60, 'nicht übernommen');
$anders = $viele; foreach ($anders['patienten'] as &$p) if ((int)$p['nr'] >= 2000 && (int)$p['nr'] < 2005) $p = ['nr' => $p['nr'], 'vorname' => 'Karl', 'nachname' => 'Ganzanders', 'geburt' => '1999-09-0' . ((int)$p['nr'] - 1999)]; unset($p);
$liefern($anders); check($stand('lauf')['stopp'] === ['personen'] && $eintrag('2000')['nachname'] === 'Probe', 'andere Personen: ' . json_encode($stand('lauf')['stopp']));
$liefern(['zuordnung' => str_repeat('a', 16)] + $viele); check($stand('lauf')['stopp'] === ['zuordnung'], 'neue Zuordnung');

// ---- Fehlerhaftes: nichts übernommen, die Meldung nennt nichts
foreach (['leer' => ['patienten' => []] + $viele, 'doppelt' => ['patienten' => [...$viele['patienten'], $viele['patienten'][3]]] + $viele] as $was => $x) { check($liefern($x, 2)['ok'] === false && $stand('fehler')['grund'] === 'format' && $stand('lauf') === null, "abgelehnt: $was"); }
$a = $sagt(['action' => 'bereit', 'zuordnung' => $d['zuordnung'], 'sicherung' => str_repeat('b', 64), 'stand' => $d['stand'], 'marke' => '']); $pk = $packen($a, ['nr' => 1, 'von' => 2] + $d);
check($sagt(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => 2, 'von' => 2, 'paket' => $pk])['ok'] === false, 'Paket an falscher Stelle');
$sagt(['action' => 'abbruch', 'grund' => 'verboten']); check(str_contains($seite(), 'erlaubt „Patientenverzeichnis“ nicht'), 'Grund des Agents'); $sagt(['action' => 'abbruch', 'grund' => 'Beispiel'], null, 400);

// ---- Ausschalten löscht Geliefertes sofort, das Verzeichnis bleibt; alle Patienten löschen setzt zurück
$liefern($viele); $liefern($d2); check(VerzeichnisAbgleich::wartet($env->db), 'wartet');
$schalter(['aktion' => 'pins-an']); (new PDO('sqlite:' . Verzeichnis::$ordner . '/patienten.sqlite'))->exec("UPDATE patienten SET weg = CASE nummer WHEN '1003' THEN 'pin' ELSE 'beide' END WHERE nummer IN ('1003', '1001')");
check($schalter(['aktion' => 'aus'])->status === 303 && glob("$ordner/*") === ["$ordner/sperre"] && $stand('lauf') === null && $stand('grund') === null && $stand('schluessel') === null && Verzeichnis::stand()['patienten'] === $n + 60 && !isset($holen($server)['verzeichnis']) && $weg('1003') === '' && $weg('1001') === 'hand' && $stand('pinwahl') === null, 'ausgeschaltet, Kennzeichen aus Pins enden');
$sagt(['action' => 'bereit'], null, 403);
check($b->get('/verwaltung/uebersicht')->status !== 500, 'Übersicht');
echo "verzeichnis_abgleich.php: alles in Ordnung\n";
