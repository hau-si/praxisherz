<?php
declare(strict_types=1);
// Dokumentation am Hausbesuch: speichern ohne Überschreiben, zwei Personen zugleich, Bericht vom Handy übernehmen (auch Nachtrag, nie doppelt), Weg in die Akte mit Sperre, Nachtrag,
// nichts geht verloren (Frist, gestrichener Patient), verschlüsselt, Rechte, Druck; nichts davon in Protokoll, Startseite oder Adresse. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Bereiche, Besuchsdoku, DokuKonflikt, Handyberichte, HausbesuchSeite, Hausbesuche, Verzeichnis, Web, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$spool = tmpdir(); mkdir("$spool/tasks"); Bereiche::$wurzel = $spool;
$wirft = static function (callable $f, string $text): Throwable { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return $e; } check(false, "ohne Fehler: $text"); };
$pat = static fn(string $nr, string $vor, string $nach): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => '01.02.1940', 'anschrift' => "Hauptstr. 5a\n12345 Musterstadt"], 'patient', 'Test');
$eva = $pat('4711', 'Eva', 'Beispiel'); $udo = $pat('4712', 'Udo', 'Muster');
$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
$d = $h->dokus($env->secrets);
$pdo = new PDO("sqlite:$dir/hausbesuche.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA busy_timeout=5000');
$a = $h->vormerken($eva, ['tag' => 'heute', 'grund' => 'Fieber'], 'Carla')['id'];
$feld = static fn(array $z): array => Besuchsdoku::flach($z['d']);

// ---- Speichern: nur Geändertes, verschlüsselt, ohne Inhalt keine Zeile ----
check($d->speichern($a, ['befund' => '  ', 'rr' => ''], [], '', 'Carla') === [] && $d->offen($a) === null, 'nichts eingegeben: nichts angelegt');
$z = $d->speichern($a, ['befund' => "Herz: rhythmisch.\r\nLunge: frei.", 'rr' => '135/80', 'temp' => '37.8'], [], '', 'Carla');
check($feld($z)['befund'] === "Herz: rhythmisch.\nLunge: frei." && $z['d']['werte'] === ['rr' => '135/80', 'temp' => '37,8'] && $z['d']['wertezeit'] > 0 && $z['n'] === 1, 'gespeichert: ' . json_encode($z['d']));
check(!str_contains((string)file_get_contents("$dir/hausbesuche.sqlite"), 'rhythmisch') && !str_contains((string)$pdo->query('SELECT inhalt FROM dokus')->fetchColumn(), 'Beispiel'), 'liegt nur verschlüsselt in der Datei');
$n = $z['n'];
check($d->speichern($a, $feld($z), $feld($z), $z['kennung'], 'Bert')['n'] === $n && $d->offen($a)['wer'] === 'Carla', 'unverändert: schreibt nichts');
check(Besuchsdoku::texte($z['d']) === ['befund' => "RR 135/80 mmHg, Temperatur 37,8 °C\nHerz: rhythmisch.\nLunge: frei."], 'Werte stehen ohne Bewertung vor dem Befund');
$wirft(static fn() => $d->speichern($a, ['therapie' => str_repeat('ä', 4001)], [], $z['kennung'], 'x'), 'höchstens 4000');

// ---- Zwei zugleich: verschiedene Felder gehen beide, dasselbe Feld fragt nach ----
$vorher = $feld($z);
$d->speichern($a, ['befund' => 'Von Carla'] + $vorher, $vorher, $z['kennung'], 'Carla');
$e = $wirft(static fn() => $d->speichern($a, ['befund' => 'Von Bert', 'therapie' => 'Trinken'] + $vorher, $vorher, $z['kennung'], 'Bert'), 'Inzwischen hat Carla');
check($e instanceof DokuKonflikt && $e->andere === ['befund' => 'Von Carla'] && $feld($d->offen($a))['befund'] === 'Von Carla' && $feld($d->offen($a))['therapie'] === 'Trinken', 'dasselbe Feld bleibt, das andere ist gespeichert');
$d->speichern($a, ['befund' => "Von Carla\nVon Bert"], ['befund' => 'Von Carla'], $z['kennung'], 'Bert');
check($feld($d->offen($a))['befund'] === "Von Carla\nVon Bert", 'nach der Entscheidung gespeichert');
$o = $d->speichern($a, ['befund' => 'Von Carla', 'notiz' => 'ruft an'], ['befund' => 'Von Carla'], $z['kennung'], 'Carla');
check($o['fremd'] === ['befund' => "Von Carla\nVon Bert"] && $feld($o)['notiz'] === 'ruft an', 'fremde Änderung kommt mit zurück, damit die Seite sie zeigt');
$d->speichern($a, ['notiz' => ''], ['notiz' => 'ruft an'], $z['kennung'], 'Carla');

// ---- In die Akte: gesperrt, bis feststeht, was daraus wurde ----
$z = $d->offen($a);
$d->speichern($a, ['rr' => '13'], ['rr' => '135/80'], $z['kennung'], 'Bert'); $z = $d->offen($a);
$wirft(static fn() => $d->bereit($z['kennung'], $z['n']), 'RR „13“ bitte prüfen');
$d->speichern($a, ['rr' => '140/85'], ['rr' => '13'], $z['kennung'], 'Bert');
$wirft(static fn() => $d->bereit($z['kennung'], $z['n']), 'inzwischen etwas geändert'); $z = $d->offen($a);
$paket = $d->bereit($z['kennung'], $z['n']);
check($paket['kennung'] === $z['kennung'] && $paket['rid'] === $eva && $paket['geb'] === '1940-02-01' && array_keys($paket['texte']) === ['befund', 'therapie'] && str_starts_with($paket['texte']['befund'], 'RR 140/85 mmHg') && !str_contains(json_encode($paket), 'Beispiel'), 'Paket: ' . json_encode($paket));
$wirft(static fn() => $d->bereit($z['kennung'], $z['n']), 'inzwischen etwas geändert');
$wirft(static fn() => $d->speichern($a, ['befund' => 'x'], $feld($z), $z['kennung'], 'x'), 'gerade in die Akte geschrieben');
$wirft(static fn() => $d->verwerfen($z['kennung'], $z['n']), 'inzwischen etwas geändert');
$d->melden($z['kennung'], 'offen', 'T2med nicht erreichbar.', 'Bert');
check($d->offen($a)['stand'] === 'offen' && $d->offen($a)['meldung'] === 'T2med nicht erreichbar.' && $feld($d->offen($a))['therapie'] === 'Trinken', 'gescheitert: alles noch da, mit Grund');
$wirft(static fn() => $d->melden($z['kennung'], 'fertig', '', 'x'), 'inzwischen etwas geändert');
$d->bereit($z['kennung'], $z['n']); $d->melden($z['kennung'], 'unterwegs', 'Der PC holt sie ab.', 'Bert'); $d->melden($z['kennung'], 'offen', '', 'Bert');
check($d->offen($a)['stand'] === 'unklar', 'war unterwegs, das Modul weiß nichts mehr davon (Sicherung eingespielt): nachsehen lassen, nie still noch einmal');
$h->erledigen($a, 'Carla');
check(Hausbesuche::stand($env->db)['akte'] === 1 && count($d->liegen()) === 1, 'nach dem Besuch zählt sie als offen');
$d->melden($z['kennung'], 'fertig', 'In die Akte per GDT.', 'Bert'); $d->melden($z['kennung'], 'fertig', 'In die Akte per GDT.', 'Bert');
check($d->offen($a) === null && $d->fertige($a)[0]['fertig_wer'] === 'Bert' && Hausbesuche::stand($env->db)['akte'] === 0, 'fertig');

// ---- Danach ein Nachtrag: eigene Kennung; wer noch die alte Seite offen hat, schreibt nicht hinein ----
$wirft(static fn() => $d->speichern($a, ['befund' => 'spät'], $feld($z), $z['kennung'], 'x'), 'steht inzwischen in der Akte');
$nach = $d->speichern($a, ['notiz' => 'Tochter ruft an'], [], '', 'Carla');
check($nach['kennung'] !== $z['kennung'] && Besuchsdoku::alsText($nach['d']) === 'Notiz: Tochter ruft an', 'Nachtrag');
$d->vonHand($nach['kennung'], $nach['n'], 'Carla');
check(count($d->fertige($a)) === 2 && $d->fertige($a)[1]['weg'] === 'hand', 'von Hand eingetragen');

// ---- Vom Handy: füllen, anhängen, nie ersetzen; Nachtrag tritt an die Stelle seines eigenen Texts; nie doppelt ----
$u = $h->vormerken($udo, ['tag' => 'heute', 'grund' => 'Verband'], 'Carla')['id'];
$mappe = static fn(array $m): array => Handyberichte::pruefen($m + ['besuch' => ['id' => $u, 'rid' => $udo, 'fassung' => 1, 'name' => 'Muster', 'geb' => '1940-02-01']]);
$bericht = static fn(int $n, array $m, array $frueher = []): array => ['id' => 9, 'n' => $n, 'besuch' => $u, 'zeit' => time(), 'm' => $mappe($m), 'frueher' => $frueher];
$d->speichern($u, ['befund' => 'Wunde trocken', 'puls' => '70'], [], '', 'Carla');
$r1 = $bericht(1, ['anamnese' => 'Schmerzen', 'befund' => 'Keine Ödeme', 'werte' => ['rr' => ['130', '80'], 'puls' => '84', 'einheit' => 'mg/dl', 'zeit' => strtotime('today 10:30')]]);
$d->ausBericht($r1, 'Carla'); $d->ausBericht($r1, 'Carla');
$f = $feld($d->offen($u));
check($f['anamnese'] === 'Schmerzen' && $f['befund'] === "Wunde trocken\nKeine Ödeme\nUm 10:30 Uhr: Puls 84/min" && $f['rr'] === '130/80' && $f['puls'] === '70', 'übernommen, einmal: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
$r2 = $bericht(2, ['anamnese' => 'Schmerzen links', 'befund' => 'Keine Ödeme', 'werte' => ['rr' => ['130', '80'], 'puls' => '84']], [['m' => $r1['m']]]);
$d->ausBericht($r2, 'Carla'); $f = $feld($d->offen($u));
check($f['anamnese'] === 'Schmerzen links' && $f['befund'] === "Wunde trocken\nKeine Ödeme\nUm 10:30 Uhr: Puls 84/min", 'Nachtrag ersetzt nur seinen eigenen Text');
$d->ausBericht(['id' => 10] + $bericht(1, ['befund' => 'Ödeme']), 'Carla');
check(str_ends_with($feld($d->offen($u))['befund'], "\nÖdeme"), '„Ödeme“ fällt nicht weg, weil „Keine Ödeme“ dasteht');
$d->ausBericht(['id' => 10] + $bericht(2, ['befund' => 'Ödeme links'], [['m' => $mappe(['befund' => 'Ödeme'])]]), 'Carla');
check($feld($d->offen($u))['befund'] === "Wunde trocken\nKeine Ödeme\nUm 10:30 Uhr: Puls 84/min\nÖdeme links", 'Nachtrag ändert nur seine eigene Zeile');
$z = $d->offen($u); $d->vonHand($z['kennung'], $z['n'], 'x');
$d->ausBericht($bericht(3, ['anamnese' => "Schmerzen links\nseit gestern", 'befund' => 'Keine Ödeme', 'werte' => ['rr' => ['130', '80'], 'puls' => '84']], [['m' => $r1['m']], ['m' => $r2['m']]]), 'Carla');
check(Besuchsdoku::texte($d->offen($u)['d']) === ['anamnese' => 'seit gestern'], 'schon in der Akte: nur das Neue: ' . json_encode(Besuchsdoku::texte($d->offen($u)['d'])));

// ---- Nichts geht verloren: Offenes hält den Besuch, auch ohne Patienten; Fertiges geht nach der Frist ----
$wirft(static fn() => $h->loeschen($u), 'noch nicht in der Akte');
$h->erledigen($u, 'Carla');
$pdo->exec('UPDATE besuche SET erledigt = erledigt - 400 * 86400'); $pdo->exec("UPDATE dokus SET seit = seit - 31 * 86400 WHERE stand = 'fertig'");
$h->aufraeumen();
check($h->besuch($u) !== null && $d->offen($u) !== null && $h->besuch($a) === null && (int)$pdo->query('SELECT COUNT(*) FROM dokus')->fetchColumn() === 1, 'Frist: nur Fertiges geht');
$id = $pdo->query("SELECT kennung FROM dokus")->fetchColumn();
Verzeichnis::entfernen($udo, 'Test'); $h->aufraeumen();
check($h->besuch($u) === null && ($l = $d->liegen())[0]['besuch'] === 0 && $l[0]['d']['name'] !== '' && Hausbesuche::stand($env->db)['akte'] === 1, 'Patient gelöscht: Dokumentation bleibt mit Namen stehen');
$wirft(static fn() => $d->bereit((string)$id, 1), 'gibt es nicht mehr');
$d->verwerfen((string)$id, $l[0]['n']);
check($d->liegen() === [], 'verworfen');

// ---- Textbausteine ----
check(Besuchsdoku::bausteine(['Herz | Herz: rhythmisch.', 'Trinkt wenig.', '| x', ' ']) === [['Herz', 'Herz: rhythmisch.'], ['Trinkt wenig.', 'Trinkt wenig.'], ['x', 'x']], 'Kurz | Text');
check(Besuchsdoku::bausteine(['Wunde | Wunde: '])[0][1] === 'Wunde: ', 'Leerzeichen am Ende bleibt: Dort schreibt man weiter');
$h->dokuEinstellen(['anamnese' => '', 'befund' => "Herz | Herz: rhythmisch.\n\n", 'therapie' => 'Verband', 'doku' => '20']);
$h->einstellungenSpeichern(['mitnehmen' => 'Lampe', 'danach' => 'Rezept', 'behalten' => '30']);
check($h->bausteine() === ['anamnese' => [], 'befund' => [['Herz', 'Herz: rhythmisch.']], 'therapie' => [['Verband', 'Verband']]] && $h->einstellungen()['doku'] === 20 && $h->einstellungen()['mitnehmen'] === ['Lampe'], 'beide Formulare lassen einander stehen');
$wirft(static fn() => $h->dokuEinstellen(['doku' => '3']), '14 bis 365');

// ---- Im Browser: Karte, Speichern beim Tippen, Weg zum Modul Telefon, Druck, Rechte ----
$b = $h->vormerken($eva, ['tag' => 'heute', 'grund' => 'Kontrolle'], 'Carla')['id'];
[$cid] = $env->user('carla'); $env->users->setBasisRechte($cid, ['patienten', 'hausbesuche']);
Auth::$failDelay = 0;
$anmelden = static function (string $login) use ($env): Browser { $b = new Browser($env); $b->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']); $b->get('/konto'); return $b; };
$c = $anmelden('carla'); $p = HausbesuchSeite::PFAD;
$html = $c->get("$p?id=$b")->body;
check(str_contains($html, 'data-hb-doku') && str_contains($html, 'data-hb-baustein="hb-d-befund"') && !str_contains($html, 'data-hb-akte=') && str_contains($html, 'In die Akte schreibt das Modul Telefon'), 'ohne Modul Telefon: ausfüllen und kopieren');
$j = json_decode($c->post($p, ['aktion' => 'doku-speichern', 'still' => '1', 'id' => (string)$b, 'befund' => 'GEHEIMWORT', 'vorher' => ['befund' => '']])->body, true);
check($j['ok'] === true && $j['n'] === 1 && $j['vorher']['befund'] === 'GEHEIMWORT', 'still gespeichert: ' . json_encode($j));
$r = $c->post($p, ['aktion' => 'doku-speichern', 'still' => '1', 'id' => (string)$b, 'doku' => $j['doku'], 'befund' => 'anders', 'vorher' => ['befund' => 'älter']]);
check($r->status === 422 && json_decode($r->body, true)['andere'] === ['befund' => 'GEHEIMWORT'], 'Konflikt still');
$r = $c->post($p, ['aktion' => 'doku-speichern', 'id' => (string)$b, 'doku' => $j['doku'], 'befund' => 'anders', 'vorher' => ['befund' => 'älter']]);
check($r->status === 422 && str_contains($r->body, '>anders</textarea>') && str_contains($r->body, 'Inzwischen steht hier: GEHEIMWORT'), 'Konflikt ohne Skript: eigener Text bleibt im Feld');
$r = $c->post($p, ['aktion' => 'doku-bereit', 'still' => '1', 'id' => (string)$b, 'doku' => $j['doku'], 'n' => '1']);
check($r->status === 200 && json_decode($r->body, true)['texte'] === ['befund' => 'GEHEIMWORT'], 'Paket für das Modul: ' . $r->body);
check(str_contains($c->get("$p?id=$b")->body, 'wird geschrieben') && !str_contains($c->get("$p?id=$b")->body, 'data-hb-doku '), 'gesperrt');
check(json_decode($c->post($p, ['aktion' => 'doku-stand', 'still' => '1', 'id' => (string)$b, 'doku' => $j['doku'], 'stand' => 'fertig'])->body, true) === ['ok' => true], 'fertig gemeldet');
check(!str_contains((string)@file_get_contents("$dir/audit.log"), 'hausbesuch-akte'), 'gelungene Übergabe nicht im Änderungsprotokoll');
// Hängt das Schreiben fest und hat die Person das Modul Telefon nicht: Auch dann gilt ihre Antwort „Ja“
$f = $h->vormerken($pat('4799', 'Ina', 'Probe'), ['tag' => 'heute', 'grund' => 'Kontrolle'], 'Carla')['id'];
$y = $d->speichern($f, ['befund' => 'hängt'], [], '', 'Carla'); $d->bereit($y['kennung'], $y['n'], time() - Besuchsdoku::FRIST - 60);
$html = $c->get("$p?id=$f")->body;
$knopf = preg_match('~<form(?:(?!</form>).)*>Ja</button>~s', substr($html, (int)strpos($html, 'Steht der Eintrag in T2med?')), $m) ? $m[0] : '';
preg_match_all('~<input type="hidden" name="([a-z]+)" value="([^"]*)"~', $knopf, $m);
$r = $c->post($p, array_combine($m[1], $m[2]));
check($knopf !== '' && $r->status === 303 && $d->offen($f) === null && count($d->fertige($f)) === 1, 'hängt, „Ja“: steht in T2med (' . $r->status . ')');

$html = $c->get("$p?id=$b")->body;
check(str_contains($html, 'in der Akte') && str_contains($html, 'Nachtrag schreiben'), 'steht in der Akte, Nachtrag zugeklappt');
$druck = $c->get("$p/druck?doku=$b")->body;
check(str_contains($druck, 'GEHEIMWORT') && str_contains($druck, 'Eva') && !str_contains($druck, 'style='), 'Ausdruck');
$c->post($p, ['aktion' => 'doku-einst', 'befund' => 'Neu | Neuer Text', 'doku' => '30']);
check($h->bausteine()['befund'] === [['Neu', 'Neuer Text']] && str_contains($c->get("$p?ansicht=einstellungen")->body, 'id="textbausteine"'), 'Einstellungen');
check(!str_contains((string)@file_get_contents("$dir/audit.log"), 'GEHEIMWORT') && !str_contains((string)$env->db->setting('hausbesuche.stand'), 'GEHEIM') && !str_contains($c->get('/')->body, 'GEHEIMWORT'), 'nichts davon in Protokoll, Zahlen oder Startseite');
[$oid] = $env->user('olga'); $env->users->setBasisRechte($oid, []);
check($anmelden('olga')->get("$p/druck?doku=$b")->status === 403, 'ohne Recht 403');

echo "Besuchsdokumentation: ok\n";
