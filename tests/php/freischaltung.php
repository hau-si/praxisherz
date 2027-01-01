<?php
declare(strict_types=1);
// Freischaltung für Zuordnungsdatei und Regelpakete, der ganze Weg: Seite → Auftragsdatei → root-Dienst → echter Lizenzserver (php -S) → Code → Dateien → Modul Auswertung. Nur erfundene Angaben.
// Bilder: PRAXISHERZ_BILDER=<Ordner> legt die Seiten der einzelnen Stände dort ab.
require __DIR__ . '/verbindungen_hilfe.php';
require __DIR__ . '/browser.php';
$repo = dirname(__DIR__, 2);
foreach (['Lizenzen', 'Schema', 'Zuordnung', 'Freischaltungen', 'Regelpakete', 'Post'] as $k) require $repo . '/lizenzserver/src/' . $k . '.php';

use Praxisherz\Core\{Auth, Freischaltung, Lizenz, Modules, Overview, Response, Users, Web};
use Praxisherz\Lizenzserver\{Freischaltungen, Lizenzen, Regelpakete, Zuordnung};

[$env, $con] = con_env(); $env->user('carla');
$env->db->store('praxis.anschrift', (string)json_encode(['street' => 'Musterweg 1', 'city' => '12345 Musterstadt', 'contact' => '']));
$mods = array_values($env->modules->all()); $m = $env->modules->all()['kasse'];
$m['module'] = ['id' => 'auswertung', 'name' => 'Auswertung'] + $m['module']; $m['web'] = ['path' => '/auswertung', 'agent' => true] + $m['web'];
$env->modules = Modules::fromArray([...$mods, $m]); $env->users = new Users($env->db, $env->secrets, $env->modules);
$t = $env->dir; Lizenz::$state = "$t/lizenz"; Lizenz::$unit = "$t/lizenz.path"; touch(Lizenz::$unit);
foreach (["$t/lizenz", "$t/etc/keys", "$t/ls", "$t/quelle"] as $o) mkdir($o, 0755, true);
[$b] = admin_browser($env);
$web = static fn(string $ip): Web => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $ip), $env->passkeys, $env->modules, $env->audit, static fn(string $u) => '<svg/>', null, null, $con);
$b->web = static fn(): Web => $web($b->ip);

// ---- Lizenzserver mit leerer Datenbank
$paar = sodium_crypto_sign_keypair(); $geheim = sodium_crypto_sign_secretkey($paar); $dbf = "$t/ls/lizenzen.sqlite";
file_put_contents("$t/ls/config.php", "<?php\nreturn " . var_export(['signierschluessel' => base64_encode($geheim), 'salz' => 'test', 'passwort_hash' => 'x', 'quelle' => "ordner:$t/quelle", 'github_token' => ''], true) . ";\n");
file_put_contents("$t/quelle/releases.json", '[]'); file_put_contents("$t/etc/keys/test.pub.pem", Lizenzen::pem(sodium_crypto_sign_publickey($paar)));
$port = random_int(32001, 45000); $da = false;
$p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$repo/lizenzserver/public", "$repo/lizenzserver/public/index.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $_, null, ['LIZENZSERVER_DATEN' => "$t/ls", 'LIZENZSERVER_TEST' => '1'] + getenv());
register_shutdown_function(static function () use ($p) { proc_terminate($p); });
for ($i = 0; $i < 50 && !$da; $i++) { usleep(100000); $da = (bool)@fsockopen('127.0.0.1', $port); } check($da, 'Lizenzserver läuft');
file_put_contents("$t/etc/server.json", json_encode(['adresse' => "http://127.0.0.1:$port"])); file_put_contents("$t/aw", "99.0.0\n");
$ls = new Lizenzen($dbf, $geheim); $hersteller = new Freischaltungen($dbf, 'test');
/** Der root-Dienst, wie systemd ihn startet */
$dienst = static function (string $was = 'anwenden') use ($t, $repo, $env): void {
    $q = proc_open(['python3', '-IB', "$repo/core/bin/praxisherz-lizenz", $was], [1 => STDERR, 2 => STDERR], $_, null, ['PRAXISHERZ_LIZENZ_ETC' => "$t/etc", 'PRAXISHERZ_LIZENZ_STATE' => "$t/lizenz", 'PRAXISHERZ_LIZENZ_REQUEST' => $env->config->dataDir . '/anfragen/lizenz.json',
        'PRAXISHERZ_LIZENZ_VERSION' => "$repo/core/VERSION", 'PRAXISHERZ_LIZENZ_TEST_HTTP' => '1', 'PRAXISHERZ_LIZENZ_UID' => (string)posix_getuid(), 'PRAXISHERZ_LIZENZ_AUSWERTUNG' => "$t/aw"] + getenv());
    check(proc_close($q) === 0, "Dienst $was");
};
$dienst('jetzt');
$voll = static fn(): string => $b->get('/verwaltung/t2med?reiter=auswertung')->body; $frei = static fn(): string => $b->get(Freischaltung::HIER)->body;
$karte = static fn(?string $h = null): string => preg_match('#<h2[^>]*>(?:(?!</h2>).)*Freischaltung und Forum.*?</section>#s', $h ?? $frei(), $x) ? $x[0] : '';
$tun = static fn(string $aktion, array $f = []): Response => $b->post(Freischaltung::PFAD, ['aktion' => $aktion] + $f);
$bild = static function (string $name) use ($frei, $repo): void { if ($o = getenv('PRAXISHERZ_BILDER')) file_put_contents("$o/$name.html", $frei()); };
$gut = ['praxis' => 'Praxis Dr. Beispiel', 'anschrift' => 'Musterweg 1, 12345 Musterstadt', 'name' => 'Dr. Erika Beispiel', 'aufgabe' => 'Praxisinhaberin', 'email' => 'praxis@example.org', 'internet' => 'example.org', 'gehoert' => '1', 'melden' => '1'];

// ---- Formular: vorbelegt aus den Praxisdaten, die Haken leer und Pflicht
$h = $karte(); $bild('anfrage');
check(str_contains($h, 'noch nicht angefragt') && str_contains($h, 'action="' . Freischaltung::PFAD . '"') && str_contains($h, 'name="aktion" value="anfrage"') && str_contains($h, 'Anfrage senden</button>'), 'Formular mit Aktion und Knopf: ' . $h);
check(str_contains($h, 'name="praxis" value="Praxis Beispiel"') && str_contains($h, 'name="anschrift" value="Musterweg 1, 12345 Musterstadt"') && str_contains($h, 'name="name" value=""') && str_contains($h, 'name="email" value=""'), 'vorbelegt');
foreach (['gehoert' => Freischaltung::GEHOERT, 'melden' => Freischaltung::MELDEN] as $k => $x) check(str_contains($h, '<input type="checkbox" name="' . $k . '" value="1" required> <span>' . $x), "Haken $k leer und Pflicht");
$L = Freischaltungen::LOESCHEN; check($L['abgelehnt'] === $L['beendet'] && str_contains($h, "beendete Freischaltungen löscht er nach {$L['beendet']} Tagen, nie bearbeitete Anfragen nach {$L['offen']} Tagen.") && str_contains($h, "Angaben {$L['code']} Tage nach dessen Ablauf") && str_contains($h, 'Patientendaten werden nie übertragen') && !preg_match('/anonym|€|Preis/i', $h), 'Datenschutz am Formular');
check(array_map(static fn(array $x): int => $x[1], Freischaltung::FELDER) === array_map(static fn(array $x): int => $x[1], Freischaltungen::FELDER), 'Felder und Längen wie im Lizenzserver');
$uebersicht = static fn(): string => $b->get('/verwaltung/verbindungen')->body; check(str_contains($uebersicht(), 'href="' . Freischaltung::HIER . '"') && str_contains($uebersicht(), 'noch nicht angefragt') && !str_contains($voll(), 'Anfrage senden'), 'eigene Kachel unter Verbindungen, nicht mehr unter T2med');

// ---- Falsche Eingaben: nichts geht hinaus
$datei = $env->config->dataDir . '/anfragen/lizenz.json';
foreach (['praxis' => ' ', 'email' => 'keine', 'gehoert' => '', 'melden' => '', 'name' => "Dr. X\r\nBcc: y@example.org", 'aufgabe' => str_repeat('a', 81), 'anschrift' => "Weg\u{202e}1"] as $k => $w) {
    $r = $tun('anfrage', [$k => $w] + $gut); check($r->status === 422 && str_contains($r->body, 'class="error" role="alert"') && !is_file($datei), "falsch: $k");
}
$c = new Browser($env, '192.0.2.11'); $c->web = static fn(): Web => $web($c->ip); $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
check($c->post(Freischaltung::PFAD, ['aktion' => 'anfrage'] + $gut)->status === 403 && $tun('anfrage', ['csrf' => str_repeat('0', 64)] + $gut)->status === 403 && $tun('unbekannt')->status === 422 && !is_file($datei), 'nur Admin, nur mit Marke');

// ---- Anfragen; die Seite wartet, bis der Dienst wirklich fertig ist
$r = $tun('anfrage', $gut); check($r->status === 303 && $r->header('Location') === Freischaltung::HIER, 'Anfrage gesendet');
check(str_contains($karte(), 'fragt beim Hersteller nach') && str_contains($karte(), ' disabled>Anfrage senden') && str_contains((string)$b->get(Freischaltung::HIER)->header('Refresh'), 'v=freischaltung'), 'wartet und lädt neu');
$a = file_get_contents($datei); unlink($datei); check(str_contains($karte(), 'fragt beim Hersteller nach') && in_array($tun('stand')->status, [409, 422], true) && !is_file($datei), 'auch wenn die Auftragsdatei schon abgeholt ist'); file_put_contents($datei, $a);
$dienst(); $h = $karte(); $bild('code');
check(str_contains($h, 'wartet auf Freischaltung') && str_contains($h, 'name="code"') && str_contains($h, 'Dr. Erika Beispiel, Praxisinhaberin') && str_contains($h, 'Zurückziehen und Angaben löschen') && !str_contains($h, 'fragt beim Hersteller'), 'offen: ' . $h);
check(count($hersteller->liste()) === 1 && $hersteller->eine(1)['praxis'] === 'Praxis Dr. Beispiel' && $hersteller->eine(1)['internet'] === 'https://example.org', 'beim Hersteller angekommen');
$tun('anfrage', ['praxis' => 'Praxis <b>Muster</b>'] + $gut); $dienst(); check(count($hersteller->liste()) === 1 && str_contains($karte(), '&lt;b&gt;Muster') && !str_contains($karte(), '<b>Muster'), 'noch einmal: ersetzt, maskiert');

// ---- Der Hersteller schaltet frei und lädt Dateien hoch
$ja = static function (int $nr) use ($hersteller): string { $code = ''; $hersteller->codeSchicken($nr, Freischaltungen::merkmal($hersteller->eine($nr)), static function (array $z, string $c) use (&$code): void { $code = $c; }); return $code; };
$code = $ja(1); (new Zuordnung($dbf, $geheim))->hochladen((string)file_get_contents($repo . '/core/client/starter/testdaten/zuordnung-demo.json'), '');
$ort = 'bund/hausarzt/2026-4'; $paket = json_decode((string)file_get_contents("$repo/modules/auswertung/pakete/$ort.json"), true); $werk = $paket['fassung'];
$regeln = new Regelpakete($dbf, $geheim); $hoch = static fn(array $x) => $regeln->hochladen(['a.json' => json_encode($x + $paket, JSON_UNESCAPED_UNICODE)]);
$hoch(['name' => 'Bund, neue Fassung', 'fassung' => $werk + 1]);
$auswertung = static function () use ($t, $repo, $paar): array {
    $php = 'require $argv[1] . "/src/bootstrap.php"; use PraxisherzAuswertung\Pakete; PraxisherzAuswertung\Speicher::$data = $argv[2] . "/aw-daten"; Pakete::$geladen = $argv[2] . "/lizenz/regelpakete"; Pakete::$bestand = $argv[2] . "/lizenz/regelpakete-bestand"; Pakete::$schluessel = [$argv[3]]; $l = Pakete::alle($f); $d = Pakete::zum($l["bund/hausarzt"], "2026-4"); echo json_encode([$d["name"], $d["fassung"], $d["woher"] === "geladen", $f]);';
    return (array)json_decode((string)shell_exec(PHP_BINARY . ' -r ' . escapeshellarg($php) . ' ' . escapeshellarg("$repo/modules/auswertung") . ' ' . escapeshellarg($t) . ' ' . escapeshellarg(base64_encode(sodium_crypto_sign_publickey($paar)))), true);
};
$x = $auswertung(); check($x[1] === $werk && $x[2] === false && $x[3] === [], 'vorher gilt das mitgelieferte: ' . json_encode($x));

// ---- Code: Tippfehler, dann richtig; beide Dateien kommen gleich mit
check($tun('code', ['code' => 'K7PM'])->status === 422 && !is_file($datei), 'Code zu kurz');
$tun('code', ['code' => 'AAAA-AAAA-AAAA']); $dienst(); check(str_contains($h = $karte(), 'Der Code stimmt nicht') && str_contains($h, 'name="code"'), 'falscher Code');
$tun('stand'); $dienst(); check(str_contains($karte(), 'Code eingeben') && str_contains($karte(), 'gilt bis ' . date('d.m.Y', time() + 14 * 86400)) && !str_contains($karte(), 'stimmt nicht'), 'nachgesehen');
check($tun('code', ['code' => ' ' . strtolower(str_replace('-', ' ', $code))])->status === 303, 'Schreibweise egal'); $dienst(); $voll(); $h = $karte(); $bild('frei');
check(str_contains($h, 'aktiv') && str_contains($h, 'Neue Fassungen bekommen Sie ohne neuen Code') && !str_contains($h, 'Alles stimmt noch') && str_contains($h, 'Zuletzt geladen am') && str_contains($h, 'eine Datei') && !str_contains($h, 'class="error"'), 'freigeschaltet: ' . $h);
check(str_contains($uebersicht(), '✓ aktiv') && str_contains($h, '<form method="post" action="/forum" target="_blank">') && str_contains($h, 'Forum öffnen</button>') && str_contains($h, '<strong>praxis@example.org</strong>'), 'fertig: Kachel grün, Weg ins Forum');
check(str_contains($voll(), 'Geladen: <strong>Fassung 26.12.2026') && !str_contains($voll(), 'Zuordnung laden</button>'), 'Zuordnung geladen');
$x = $auswertung(); check($x === ['Bund, neue Fassung', $werk + 1, true, []], 'die Auswertung benutzt das geladene Paket: ' . json_encode($x));
$spur = $env->db->directory; $alles = ''; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($spur, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile() && preg_match('/audit|protokoll|\.log$/', $f->getFilename())) $alles .= file_get_contents($f->getPathname());
check(str_contains($alles, 't2med-freischaltung') && !str_contains($alles, 'example.org"') && !str_contains($alles, 'Erika') && !str_contains($alles, $code), 'Protokoll ohne Angaben und Code');

// ---- Forum öffnen: Marke bleibt hier, der Lizenzserver legt mit ihrem Prüfwert einen Einsprung an; die Seite schickt sie ans Forum
check(str_contains($b->get('/hilfe')->body, 'Forum öffnen</button>'), 'Forum öffnen unter Hilfe');
$einsprung = static function () use ($b, $dienst): Response { $r = $b->post('/forum'); check($r->status === 303 && preg_match('#^/forum\?w=[0-9a-f]{16}$#D', (string)$r->header('Location')) === 1, 'Einsprung beauftragt'); $w = $b->follow(); check(str_contains((string)$w->header('Refresh'), '/forum?w='), 'wartet auf den Dienst'); $dienst(); return $b->get((string)$r->header('Location')); };
$r = $einsprung(); check($r->status === 409 && str_contains($r->body, 'Das Forum ist gerade geschlossen.') && str_contains($r->body, 'Noch einmal versuchen') && str_contains($r->body, 'Forum ohne automatische Anmeldung öffnen</a>'), 'Forum zu: ' . $r->body);
$lsc = require "$t/ls/config.php"; file_put_contents("$t/ls/config.php", "<?php\nreturn " . var_export(['forum' => ['an' => true, 'adresse' => 'https://praxisherz.example.org/forum'], 'salz' => str_repeat('s', 32)] + $lsc, true) . ";\n"); sleep(3);      // opcache des eingebauten Servers
$r = $einsprung();
check($r->status === 200 && preg_match('#<form method="post" action="' . preg_quote(Freischaltung::FORUM, '#') . '" data-sofort><input type="hidden" name="aktion" value="einsprung"><input type="hidden" name="marke" value="([0-9a-f]{64})">#', $r->body, $mk) === 1, 'Formular mit Marke ans Forum: ' . $r->body);
check(str_contains((string)$r->header('Content-Security-Policy'), "form-action 'self' https://praxisherz.de;") && $r->header('Referrer-Policy') === 'no-referrer', 'nur diese Seite darf ans Forum schicken, ohne Referrer');
check(!str_contains((string)json_encode($env->db->query("SELECT * FROM settings")->fetchAll()), $mk[1]) && !str_contains((string)file_get_contents("$t/lizenz/forum-stand.json"), $mk[1]), 'Marke nach dem Lesen nirgends mehr gespeichert');
foreach (['Daten', 'Praxen', 'Text', 'Konten', 'Zugang'] as $k) require_once "$repo/lizenzserver/forum/src/$k.php";
$fd = new Praxisherz\Forum\Daten("$t/ls/forum.sqlite", str_repeat('s', 32));
check($fd->zahl('SELECT COUNT(*) FROM eintritte WHERE praxis=1 AND id=?', $fd->pruefwert('einsprung', hash('sha256', $mk[1]))) === 1, 'Einsprung im Forum für Freischaltung 1');
$nutzer = static function () use ($env, $b): string { check($b->post('/forum')->status === 303, 'Forum öffnen beauftragt'); $f = $env->db->directory . '/anfragen/lizenz.json'; $x = json_decode((string)file_get_contents($f), true); unlink($f); return (string)($x['nutzer'] ?? ''); };
$n1 = $nutzer(); $n2 = $nutzer(); $env->db->query('UPDATE users SET created_at=created_at-86400'); $n3 = $nutzer(); $env->db->query('UPDATE users SET created_at=created_at+86400');
check(strlen($n1) === 64 && $n1 === $n2 && $n3 !== $n1, 'derselbe Benutzer bleibt verknüpft, ein Nachfolger mit derselben Nummer nicht: ' . json_encode([$n1, $n2, $n3]));
$z = $b->get('/forum?w=' . str_repeat('0', 16)); check($z->status === 409 && str_contains($z->body, 'abgelaufen'), 'fremde oder alte Kennung');
file_put_contents("$t/ls/config.php", "<?php\nreturn " . var_export($lsc, true) . ";\n"); sleep(3); unset($fd);

// ---- Neue Fassung: gemeldet, geladen auf Klick. Eine fehlerhafte ändert nichts.
$hoch(['name' => 'Bund, noch neuer', 'fassung' => $werk + 2]); $dienst('pruefen'); check(str_contains($karte(), 'Neue Fassung verfügbar') && str_contains($karte(), 'Zusatzinhalte laden</button>') && $auswertung()[1] === $werk + 1, 'neue Fassung gemeldet');
$tun('regeln-laden'); check(str_contains($karte(), 'fragt beim Hersteller'), 'wartet'); $dienst(); check($auswertung()[1] === $werk + 2 && str_contains($karte(), 'Aktuell, nachgesehen'), 'geladen');
$hoch(['name' => 'Falsch', 'fassung' => $werk + 3, 'regeln' => [['kennung' => 'kaputt']]]); $tun('regeln-laden'); $dienst(); $x = $auswertung();
check($x[1] === $werk + 2 && $x[2] === true && array_keys($x[3]) === ["geladen: $ort"], 'fehlerhaft: Es gilt die vorige: ' . json_encode($x));
foreach ([4, 5] as $i) { $hoch(['name' => 'Wieder falsch', 'fassung' => $werk + $i, 'regeln' => [['kennung' => 'kaputt']]]); $tun('regeln-laden'); $dienst(); } check($auswertung()[1] === $werk + 2 && str_contains($karte(), 'Passt eine nicht, gilt weiter, was vorher galt'), 'drei fehlerhafte hintereinander: Es gilt weiter die letzte gute');
$tun('regeln-stand'); $dienst(); check(str_contains($karte(), 'Aktuell, nachgesehen'), 'nachgesehen');
// ---- Das Bundesland aus Praxis → Öffnungszeiten geht mit; ein anderes heißt noch einmal laden
$geladen = static fn(): array => json_decode((string)file_get_contents("$t/lizenz/regelpakete-stand.json"), true)['geladen']; $z = new Praxisherz\Core\Zeiten($env->db);
$z->feiertageSpeichern('HE', [], [], false, false); check(str_contains($h = $karte(), 'Ihr Bundesland ist jetzt Hessen') && str_contains($h, 'Zusatzinhalte laden</button>'), 'Land eingetragen: ' . $h);
$tun('regeln-laden'); $dienst(); check($geladen()['land'] === 'HE' && !str_contains($karte(), 'Ihr Bundesland ist jetzt') && str_contains($karte(), 'Aktuell, nachgesehen'), 'für Hessen geladen');
$dienst('pruefen'); check(str_contains($karte(), 'Aktuell, nachgesehen'), 'der tägliche Lauf bietet nichts Falsches an');

// ---- Zusatzinhalte für den Fragebogen kommen mit demselben Knopf, auch ohne die Auswertung
$score = json_encode(['format' => 'praxisherz-score', 'version' => 1, 'hinweis' => '', 'scores' => [['titel' => 'Beispiel']]]); $regeln->hochladen(['s.json' => json_encode(['format' => Regelpakete::SAMMLUNG, 'dateien' => [['ort' => 'fragebogen/scores/bsp', 'inhalt' => $score]]])]);
unlink("$t/aw"); $tun('regeln-laden'); $dienst(); $h = $karte(); check(@file_get_contents("$t/lizenz/zusatz/fragebogen/scores/bsp.json") === $score && str_contains($h, 'eine Datei') && str_contains($h, Freischaltung::ZUSATZ) && !str_contains($h, 'class="error"'), 'nur Fragebogen: ' . $h);
file_put_contents("$t/aw", "99.0.0\n"); $dienst('pruefen'); check(str_contains($karte(), 'Zusatzinhalte laden</button>'), 'Auswertung kam dazu: noch einmal laden'); $tun('regeln-laden'); $dienst(); check(str_contains($karte(), '2 Dateien') && $auswertung()[1] === $werk + 2, 'beide');

// ---- Angaben neu bestätigen (Vorgabe alle 3 Jahre)
$sql = new PDO("sqlite:$dbf"); $offen = static fn(): array => array_values(array_filter((new Overview($env->db, $env->users, $env->modules))->core(), static fn(array $x): bool => $x['title'] === 'Freischaltung bestätigen'));
check($offen() === [], 'nichts zu bestätigen'); $sql->exec('UPDATE freischaltungen SET bestaetigt=bestaetigt-' . 1096 * 86400); $dienst('pruefen');
check(str_contains($h = $karte(), 'Alles stimmt noch</button>') && str_contains($h, 'Ohne Bestätigung gibt es ab') && str_contains($h, 'bitte bestätigen') && count($offen()) === 1, 'fällig'); $bild('bestaetigen');
$sql->exec('UPDATE freischaltungen SET frist_ab=frist_ab-' . 100 * 86400); $dienst('pruefen'); check(str_contains($karte(), 'Bis dahin gibt es keine neuen Fassungen') && $auswertung()[1] === $werk + 2, 'ruht: Geladenes läuft weiter');
check(!str_contains($voll() . $karte(), 'Dafür braucht es eine aktive') && substr_count($voll() . $karte(), Freischaltung::NUR_MIT) === 2, 'ruht: beide Karten sagen es ruhig');
$tun('bestaetigen'); $dienst(); check(!str_contains($karte(), 'Alles stimmt noch') && $offen() === [] && str_contains($karte(), 'das nächste Mal zum ' . date('d.m.Y', time() + 1095 * 86400)), 'bestätigt');
$hersteller->abstandSetzen(0); $dienst('pruefen'); check(str_contains($karte(), 'gilt unbegrenzt') && !str_contains($karte(), 'nächste Mal') && !str_contains($karte(), '2100') && $offen() === [], 'unbegrenzt'); $hersteller->abstandSetzen(3); $dienst('pruefen');

// ---- Angaben ändern, beenden, löschen
$tun('anfrage', ['name' => 'Dr. Max Muster'] + $gut); $dienst(); check(str_contains($karte(), 'Geänderte Angaben werden geprüft') && str_contains($karte(), 'aktiv'), 'geändert: bisherige gilt weiter');
$zeigt = static fn(string $titel): string => preg_match('#<p class="muted">' . $titel . ': (.*?)</p>#', $karte(), $x) ? $x[1] : ''; check(str_contains($zeigt('Ihre Angaben'), 'Dr. Erika Beispiel') && str_contains($zeigt('Neue Angaben'), 'Dr. Max Muster'), 'geltende und neue Angaben getrennt');
$ablehnen = static function (int $nr) use ($hersteller): void { $hersteller->ablehnen($nr, Freischaltungen::merkmal($hersteller->eine($nr)), static fn() => null); };
$ablehnen(2); $sql->exec('UPDATE freischaltungen SET geaendert=geaendert-9, bestaetigt=bestaetigt-' . 1096 * 86400 . ' WHERE nr=1'); $dienst('pruefen');
check(str_contains($karte(), 'geänderten Angaben wurden abgelehnt') && str_contains($karte(), 'Alles stimmt noch') && str_contains($zeigt('Ihre Angaben'), 'Erika') && !str_contains($zeigt('Ihre Angaben'), 'Max'), 'bestätigt wird, was der Hersteller hat'); $tun('bestaetigen'); $dienst();
// Code abgelaufen: Die Seite bietet einen neuen an, der Knopf wirkt
$tun('anfrage', ['name' => 'Dr. Max Muster'] + $gut); $dienst(); $ja(3); $sql->exec('UPDATE freischaltungen SET code_bis=' . (time() - 9) . ' WHERE nr=3'); $dienst('pruefen'); $h = $karte();
check(str_contains($h, 'abgelaufen. Fragen Sie hier noch einmal an') && str_contains($h, '>Neuen Code anfragen</button>') && str_contains($h, '>Nachsehen</button>') && !str_contains($h, 'name="code"') && str_contains($h, 'name="name" value="Dr. Max Muster"'), 'abgelaufen: ' . $h); $bild('abgelaufen');
$tun('anfrage', ['name' => 'Dr. Max Muster'] + $gut); $dienst(); check($hersteller->eine(3)['stand'] === 'offen' && str_contains($karte(), 'werden geprüft'), 'neuer Code angefragt');
$tun('code', ['code' => $ja(3)]); $dienst(); check(count($hersteller->liste()) === 2 && $hersteller->eine(3) === null && $hersteller->eine(1)['name'] === 'Dr. Max Muster' && !str_contains($karte(), 'werden geprüft') && str_contains($zeigt('Ihre Angaben'), 'Dr. Max Muster'), 'neue Angaben, gleiche Nummer');
$sql->exec('UPDATE freischaltungen SET geaendert=geaendert-9'); $hersteller->beenden(1); $dienst('pruefen'); check(str_contains($karte(), 'Ihre Freischaltung ist beendet') && str_contains($karte(), 'Anfrage senden') && $auswertung()[1] === $werk + 2 && str_contains($voll(), 'Geladen: <strong>Fassung'), 'beendet: nichts entfernt');
$sql->exec('DELETE FROM bremse'); $tun('anfrage', $gut); $dienst(); $ablehnen($hersteller->liste()[0]['nr']); $tun('stand'); $dienst(); check(str_contains($karte(), 'abgelehnt') && str_contains($karte(), 'Begründung steht in der E-Mail'), 'abgelehnt');
$tun('loeschen'); check(str_contains((string)$env->db->setting('freischaltung.angaben'), 'Erika'), 'noch da, bis der Hersteller gelöscht hat'); $dienst(); $h = $karte();
check($hersteller->liste() === [] && $env->db->setting('freischaltung.angaben') === null && !str_contains($karte(), 'Erika') && str_contains($karte(), 'noch nicht angefragt'), 'gelöscht, hier und dort: ' . $h);

// ---- Fünfmal falsch: gesperrt, mit Weg zu einem neuen Code. Vertippte E-Mail berichtigen. Antwort auf den richtigen Code geht verloren.
$tun('anfrage', $gut); $dienst(); $nr = (int)$hersteller->liste()[0]['nr']; $ja($nr); $sql->exec('DELETE FROM bremse');
for ($i = 0; $i < 5; $i++) { $tun('code', ['code' => 'AAAA-AAAA-AAAA']); $dienst(); } $h = $karte();
check(str_contains($h, 'Der Code stimmt nicht') && str_contains($h, 'Der Code ist gesperrt') && str_contains($h, '>Neuen Code anfragen</button>') && !str_contains($h, 'name="code"') && !str_contains($h, 'prüft sie persönlich'), 'gesperrt: ' . $h);
$tun('anfrage', $gut); $dienst(); check($hersteller->eine($nr)['stand'] === 'offen' && str_contains($karte(), 'wartet auf Freischaltung') && !str_contains($karte(), 'gesperrt'), 'neuer Code angefragt'); $sql->exec('DELETE FROM bremse');
$ja($nr); $tun('stand'); $dienst(); check(str_contains($karte(), '<summary>Die E-Mail kommt nicht an</summary>') && str_contains($karte(), 'Neuen Code anfragen'), 'Weg bei falscher Adresse'); $bild('kommt-nicht-an');
$tun('anfrage', $gut); $dienst(); check(str_contains($karte(), 'Der Code ist schon unterwegs') && $hersteller->eine($nr)['stand'] === 'code', 'gleich noch einmal: Der Code bleibt'); $dienst('pruefen'); check(!str_contains($karte(), 'schon unterwegs'), 'nach dem täglichen Lauf ist die alte Meldung weg');
$tun('anfrage', ['email' => 'richtig@example.org'] + $gut); $dienst(); check($hersteller->eine($nr)['stand'] === 'offen' && $hersteller->eine($nr)['email'] === 'richtig@example.org' && str_contains($zeigt('Ihre Angaben'), 'richtig@example.org'), 'Adresse berichtigt');
$code = $ja($nr); $hersteller->einloesen($hersteller->eine($nr)['zugang'], $hersteller->eine($nr)['server'], $code); $tun('code', ['code' => $code]); $dienst(); check(str_contains($h = $karte(), 'Ihre Praxis ist freigeschaltet. Neue Fassungen') && !str_contains($h, 'class="error"') && str_contains($h, 'Zuletzt geladen am'), 'schon eingelöst, nur die Antwort fehlte: ' . $h);
$tun('loeschen'); $dienst(); check($hersteller->liste() === [], 'wieder leer'); $sql->exec('DELETE FROM bremse');

// ---- Mit gültiger Lizenz genügt sie; Lizenzserver weg; kein Lizenzserver eingerichtet
$key = $ls->ausstellen('Praxis Beispiel', 'voll', 0); $b->post('/verwaltung/lizenz', ['aktion' => 'schluessel', 'schluessel' => is_array($key) ? end($key) : $key]); $dienst(); $h = $karte();
check(str_contains($h, 'mit Lizenz') && str_contains($h, 'auch ohne Freischaltung') && str_contains($h, 'Nach neuen Zusatzinhalten sehen') && str_contains($h, '<summary>Trotzdem anfragen</summary>'), 'mit Lizenz: ' . $h);
// Freischaltung ruht, Lizenz gilt: kein roter Punkt, keine falsche Warnung
$tun('anfrage', $gut); $dienst(); $tun('code', ['code' => $ja((int)$hersteller->liste()[0]['nr'])]); $dienst(); $sql->exec('UPDATE freischaltungen SET bestaetigt=bestaetigt-' . 1196 * 86400 . ', frist_ab=' . (time() - 100 * 86400)); $dienst('pruefen'); $h = $karte();
check($offen() === [] && str_contains($h, 'mit Ihrer Lizenz auch ohne Bestätigung') && str_contains($h, 'Alles stimmt noch') && !str_contains($h, 'keine neuen Fassungen. Was'), 'ruht mit Lizenz: ' . $h); $tun('loeschen'); $dienst(); $sql->exec('DELETE FROM bremse');
proc_terminate($p); while (proc_get_status($p)['running']) usleep(20000);
$tun('anfrage', $gut); $dienst(); check(str_contains($karte(), 'Lizenzserver ist nicht erreichbar') && str_contains($karte(), 'value="Dr. Erika Beispiel"'), 'nicht erreichbar, Eingaben bleiben');
$tun('stand'); $env->db->store('freischaltung.auftrag', (string)json_encode(['id' => 'x', 'zeit' => time() - 400])); unlink($datei); check(str_contains($karte(), 'Es kam keine Antwort'), 'keine Antwort: nicht ewig warten');
file_put_contents("$t/lizenz/status.json", '{"eingerichtet": false}'); check($karte() === '', 'ohne Lizenzserver keine Karte');
echo "freischaltung.php: alles in Ordnung\n";
