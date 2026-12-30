<?php
declare(strict_types=1);
// Ziffern zum Hausbesuch in der Oberfläche: ab Werk aus, Karte, Klicks, Tour, „In T2med eingetragen“, Rechte; nichts davon in Protokoll, Startseite, Druck, Verzeichnis. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Bereiche, Besuchsdaten, Hausbesuche, Verzeichnis, Zeiten, Ziffern};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$spool = tmpdir(); mkdir("$spool/tasks"); Bereiche::$wurzel = $spool;
$heute = Zeiten::heute();
$p = '/verwaltung/hausbesuche';
$pat = static function (string $nr, string $nach, string $vers, string $anschrift) : int {
    $id = Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => 'Eva', 'nachname' => $nach, 'geburt' => '01.02.1940', 'anschrift' => $anschrift, 'tel' => []], 'patient', 'Test');
    if ($vers !== '') Verzeichnis::versicherungSetzen($id, $vers, 'Test');
    return $id;
};
$weg = "Musterweg 3\n12345 Musterstadt";
$ada = $pat('1', 'Adam', 'gesetzlich', $weg); $ben = $pat('2', 'Beispiel', 'gesetzlich', $weg); $cem = $pat('3', 'Celik', '', "Weg 4\n12345 Musterstadt");
$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
foreach ([$ada, $ben] as $x) $h->daten()->speichern($x, ['wohnform' => 'haushalt'], 'Test');
[$admin, $aid] = admin_browser($env);
[$cid] = $env->user('carla'); $env->users->setRoles($cid, ['MFA']);
[$arzt] = $env->user('arzt'); $env->db->query('UPDATE users SET display = ? WHERE id = ?', ['Dr. Beispiel', $arzt]); Besuchsdaten::personSpeichern($env->db, $arzt, Besuchsdaten::personPruefen(['rolle' => 'arzt']));
$von = "arzt:$arzt"; Ziffern::$zusatz = [$zf = tmpdir()]; hzv_beispiel($zf);
$c = new Browser($env); $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$ids = []; foreach (['ada' => $ada, 'ben' => $ben, 'cem' => $cem] as $k => $x) $ids[$k] = (int)$h->vormerken($x, ['tag' => 'heute', 'grund' => 'Kontrolle'], 'Carla')['id'];
$merker = static fn(int $rid): string => implode(' ', array_column($h->merker()->fuer($rid), 'ziffer'));
$klick = static function (int $id, string $befehl, string $wo = 'karte', int $soll = 200) use ($c, $p): array {
    $r = $c->post($p, ['aktion' => 'ziffern', 'id' => (string)$id, 'befehl' => $befehl, 'wo' => $wo, 'still' => '1']);
    check($r->status === $soll, "$befehl: HTTP {$r->status} " . substr($r->body, 0, 200));
    return json_decode($r->body, true);
};

// ---- Ab Werk aus: nirgends etwas, kein Merker, kein Klick ----
foreach (["$p?id={$ids['ada']}", $p] as $x) check(!preg_match('/data-zf|>Ziffern</', $c->get($x)->body), "aus: $x");
check($c->get("$p?ansicht=ziffern")->status === 303, 'Suche führt ausgeschaltet zur Einstellung');
$h->erledigen($ids['ada'], 'Carla', $von); check($merker($ada) === '', 'aus: kein Merker');
check(str_contains($klick($ids['ada'], 'an:01410:1', soll: 422)['error'], 'ausgeschaltet'), 'aus: Klick abgelehnt');
$e = $c->get("$p?ansicht=einstellungen")->body;
check(str_contains($e, 'Der Arzt entscheidet, was abgerechnet wird.') && str_contains($e, 'Stand der Regeln: gültig ab') && str_contains($e, 'Einschalten kann es ein Admin.') && !str_contains($e, 'value="ziffern-einst"'), 'Einstellung ohne Admin nur lesen');
check($c->post($p, ['aktion' => 'ziffern-einst', 'an' => '1'])->status === 403, 'nur Admin');
check($admin->post($p, ['aktion' => 'ziffern-einst', 'an' => '1', 'trenner' => 'strich'])->status === 303 && Hausbesuche::ziffernEinst($env->db)['an'], 'eingeschaltet');
check($merker($ada) === '01410', 'Besuche von heute sind beim Einschalten dabei: ' . $merker($ada));

// ---- Karte: Person, Haken, Angaben; die Tour rechnet sich neu ----
$k = $c->get("$p?id={$ids['ben']}")->body;
check(str_contains($k, 'id="ziffern"') && str_contains($k, 'Bitte oben wählen, wer besucht hat.') && !str_contains($k, 'name="von"'), 'offen, ohne Person: fragt; „Besucht von“ nur einmal');
$k = $klick($ids['ben'], "von:$von")['html'];
check(str_contains($k, 'value="an:01413:0"') && $h->besuch($ids['ben'])['von'] === $von, 'weiterer im Haushalt');
$c->post($p, ['aktion' => 'erledigt', 'id' => (string)$ids['ben'], 'grund' => 'Kontrolle']);
check($h->besuch($ids['ben'])['von'] === $von && $merker($ben) === '01413', 'erledigt, Person bleibt: ' . $merker($ben));
$h->oeffnen($ids['ada']); check($merker($ada) === '' && $merker($ben) === '01410', 'Ada wieder offen: Ben führt jetzt: ' . $merker($ben));
$pdo = new PDO("sqlite:$dir/hausbesuche.sqlite"); $pdo->exec('UPDATE besuche SET erledigt = MAX(erledigt - 120, ' . strtotime('today') . ') WHERE id = ' . $ids['ben']);      // auch kurz nach Mitternacht noch heute
$h->erledigen($ids['ada'], 'Carla', $von); check($merker($ada) === '01413', 'und umgekehrt: ' . $merker($ada));
$k = $klick($ids['ben'], 'an:01410:0')['html']; check(str_contains($k, 'value="an:01410:1"') && $merker($ben) === '' && !str_contains($k, 'data-copy='), 'abgewählt, nichts zu kopieren');
$klick($ids['ben'], 'an:01410:1');
check($klick($ids['ben'], 'an:99999:1', soll: 422)['error'] !== '' && $klick($ids['ben'], 'ang:minuten:9999', soll: 422)['error'] !== '' && $klick($ids['ben'], 'ang:quatsch:1', soll: 422)['error'] !== '' && $klick($ids['ben'], 'von:', soll: 422)['error'] !== '' && $klick($ids['ben'], 'quatsch', soll: 422)['error'] !== '' && $klick(99999, 'ein:1', soll: 422)['error'] !== '', 'Ungültiges abgelehnt');
$c->post($p, ['aktion' => 'besucht', 'id' => (string)$ids['ben'], 'besucht' => Hausbesuche::eingabeZeit(max(strtotime('today'), time() - 60))]);      // auf die Minute gerundet, immer vor Ada
check($h->besuch($ids['ben'])['von'] === $von, 'Uhrzeit geändert, Person bleibt');

// ---- „Schon abgerechnet“ von Hand, Versicherung gleich hier ----
$v = $h->ziffernStand($ids['ben'])['v'];
$q = array_values(array_filter($v['zeilen'], static fn(array $z): bool => !$z['an'] && isset($z['je']['quartal']) && $z['gesperrt'] === ''))[0]['ziffer'] ?? '';
if ($q !== '') { check(str_contains($klick($ids['ben'], "hand:$q")['html'], 'Vermerk entfernen') && str_contains($merker($ben), $q), "von Hand $q"); $m = array_values(array_filter($h->merker()->fuer($ben), static fn(array $m): bool => $m['besuch'] === 0))[0]; $klick($ids['ben'], "handweg:{$m['system']}:{$m['ziffer']}:{$m['tag']}"); check(!str_contains($merker($ben), $q), 'Vermerk weg'); }
$h->erledigen($ids['cem'], 'Carla', $von);
check(str_contains($c->get("$p?ansicht=ziffern")->body, 'Angabe fehlt'), 'Liste sagt, dass etwas fehlt');
check(!str_contains($k = $klick($ids['cem'], 'vers:hzv-aok')['html'], 'Bitte noch angeben') && str_contains($k, 'HZV AOK Bayern') && Verzeichnis::eintrag($cem)['versicherung'] === 'hzv' && $merker($cem) !== '', 'HZV mit Vertrag gewählt');
$klick($ids['cem'], 'vers:hzv-quatsch', soll: 422); $klick($ids['cem'], 'vers:hzv', soll: 422);

// ---- Tour: eintragen, danach geändert ----
check($h->ziffernOffen() === 3, 'drei offen');
$marke = static fn(int $id): string => 'ein:1:' . Hausbesuche::ziffernMarke($h->ziffernStand($id)['v']);
$alt = $marke($ids['ben']); $klick($ids['ben'], 'an:01410:0');          // am anderen Gerät abgewählt, während die Liste hier noch den alten Wortlaut zeigt
$t = $klick($ids['ben'], $alt, 'tour', 422); check(str_contains($t['error'], 'inzwischen geändert') && str_contains($t['html'], 'id="tour"') && $h->merker()->besuch($ids['ben'])['ein_zeit'] === 0, 'nur abhaken, was die Seite gezeigt hat; dazu der Stand von jetzt');
$klick($ids['ben'], 'ein:1', 'tour', 422); $klick($ids['ben'], 'an:01410:1');
$t = $klick($ids['ben'], $marke($ids['ben']), 'tour'); check($t['offen'] === 2 && str_contains($t['html'], 'aria-checked="true"') && str_contains($t['html'], 'Carla'), 'abgehakt mit Name');
$klick($ids['ben'], 'an:01410:0'); $m = $h->merker()->besuch($ids['ben']);
check($m['ein_zeit'] === 0 && $m['ein_text'] !== '' && $h->ziffernOffen() === 3 && str_contains($c->get("$p?ansicht=ziffern")->body, 'Schon eingetragen war: ' . $m['ein_text']), 'geändert: Haken weg, Wortlaut bleibt');
$klick($ids['ben'], $marke($ids['ben'])); $klick($ids['ben'], 'ein:0'); check($h->merker()->besuch($ids['ben'])['ein_text'] === '', 'selbst zurückgenommen: kein Rest');
$f = $h->vormerken($pat('9', 'Frueher', 'gesetzlich', "Weg 9\n12345 Musterstadt"), ['tag' => 'heute'], 'Carla')['id']; $h->erledigen($f, 'Carla', $von);
$pdo->exec('UPDATE besuche SET erledigt = erledigt - 172800, besucht = 0 WHERE id = ' . (int)$f);
check($h->ziffernListe()['frueher'] === [], 'vor dem Einschalten Erledigtes zählt nicht');
$env->db->store('ziffern.einst', (string)json_encode(['an' => true, 'seit' => time() - 400000, 'trenner' => 'strich']));
check(count($h->ziffernListe()['frueher']) === 1 && str_contains($c->get("$p?ansicht=ziffern")->body, 'Von früher noch offen'), 'von früher noch offen');
$ohne = $c->post($p, ['aktion' => 'ziffern', 'id' => (string)$f, 'befehl' => $marke((int)$f), 'wo' => 'tour']); check($ohne->status === 303 && $h->ziffernListe()['frueher'] === [], 'geht auch ohne Skript');

// ---- Nachträglich im Verzeichnis geändert: Liste und Merker ziehen nach, ein Haken zu anderem Wortlaut geht weg; Abgehaktes von früher bleibt ----
$n = $pat('10', 'Nachtrag', '', "Weg 10\n12345 Musterstadt"); $ni = (int)$h->vormerken($n, ['tag' => 'heute'], 'Carla')['id']; $h->erledigen($ni, 'Carla', $von); check($merker($n) === '', 'ohne Versicherung kein Merker');
Verzeichnis::versicherungSetzen($n, 'gesetzlich', 'Test'); $c->get("$p?ansicht=ziffern"); check(str_contains($merker($n), '01410'), 'Versicherung im Verzeichnis eingetragen: gemerkt');
$klick($ni, $marke($ni), 'tour'); Verzeichnis::versicherungSetzen($n, 'privat', 'Test');
$s = $c->get("$p?id=$ni&ansicht=erledigt")->body; check($h->merker()->besuch($ni)['ein_zeit'] === 0 && str_contains($s, 'Schon eingetragen war: 01410') && !str_contains($merker($n), '01410'), 'danach privat: Haken weg, alter Wortlaut daneben');
Verzeichnis::versicherungSetzen($n, 'gesetzlich', 'Test'); $c->get("$p?ansicht=ziffern"); $klick($ni, $marke($ni), 'tour'); $pdo->exec("UPDATE besuche SET erledigt = erledigt - 86400 WHERE id = $ni");
Verzeichnis::versicherungSetzen($n, 'privat', 'Test'); $c->get("$p?id=$ni&ansicht=erledigt"); $c->get("$p?ansicht=ziffern"); check($h->merker()->besuch($ni)['ein_zeit'] > 0 && str_contains($merker($n), '01410'), 'gestern abgehakt: bleibt');
$n2 = $pat('11', 'Nachbar', 'gesetzlich', "Weg 11\n12345 Musterstadt"); $ni2 = (int)$h->vormerken($n2, ['tag' => 'heute'], 'Carla')['id']; $h->erledigen($ni2, 'Carla', $von); $pdo->exec("UPDATE besuche SET erledigt = erledigt - 86400 WHERE id = $ni2");
$c->get("$p?id=$ni2&ansicht=erledigt"); check($h->merker()->besuch($ni)['ein_zeit'] > 0 && str_contains($merker($n2), '01410'), 'einen Besuch von gestern ansehen: der Haken beim Nachbarn bleibt');
check($c->post($p, ['aktion' => 'ziffern', 'id' => (string)$ni, 'befehl' => 'ein:0', 'csrf' => 'falsch', 'still' => '1'])->status === 403 && $h->merker()->besuch($ni)['ein_zeit'] > 0, 'ohne gültige Marke geht kein Klick');
check($c->post($p, ['aktion' => 'platz', 'id' => (string)$ni, 'ang' => ['stock' => '2'], 'ang_vorher' => ['stock' => '']])->header('Location') === "$p?id=$ni&ansicht=erledigt", 'Stockwerk am erledigten Besuch: zurück zu ihm');

// ---- Kopieren: mehrfach, HZV und KVB getrennt, Wegegeld ohne Ziffer ----
$z = static fn(string $ziffer, array $x = []): array => $x + ['an' => true, 'ziffer' => $ziffer, 'anzeige' => $ziffer, 'mal' => 1, 'mit' => [], 'kvb' => false, 'cent' => 0];
check(Ziffern::text(['system' => 'ebm', 'zeilen' => [$z('01410'), $z('03372', ['mal' => 2]), $z('01415', ['an' => false])]]) === '01410 03372 03372', 'mehrfach, nur Angehaktes');
$u = Ziffern::uebertragen(['system' => 'hzv-aok', 'zeilen' => [$z('37102', ['kvb' => true]), $z('1410')]]); check(array_column($u['gruppen'], 'titel') === ['HZV', 'KVB'] && $u['gruppen'][1]['ziffern'] === ['37102'], 'zwei Scheine');
check(Ziffern::uebertragen(['system' => 'goae', 'zeilen' => [$z('50'), $z('Wegegeld', ['cent' => 716])]])['dazu'] === 'Wegegeld 7,16 €', 'Wegegeld dazu');
check(str_contains($c->get("$p?id={$ids['cem']}&ansicht=erledigt")->body, 'data-copy="'), 'Knopf zum Kopieren');

$knoepfe = static function (string $html): array { preg_match_all('/data-copy="([^"]*)"[^>]*>.*?<span data-copy-text>([^<]*)</s', $html, $m); return array_combine($m[1], $m[2]); };
foreach ($knoepfe($c->get("$p?ansicht=ziffern")->body) as $was => $text) check(is_string($was = (string)$was) && (str_contains($text, ' kopieren') ? $text !== 'Alle kopieren' || str_contains($was, '-') : $text === 'Kopieren' && !str_contains($was, '-')), "„{$text}“ bei „{$was}“");
$klick($ids['ben'], 'an:01410:1'); $eine = $knoepfe($c->get("$p?id={$ids['ben']}&ansicht=erledigt")->body); check(array_values($eine) === ['Kopieren'], 'eine Ziffer: ' . json_encode($eine));

// ---- Ohne Entfernung fehlt die Ziffer für den Weg: Das sagt auch die Liste ----
$t = $c->get("$p?ansicht=ziffern")->body; $n0 = substr_count($t, 'Entfernung fehlt'); check($n0 > 0, 'Liste nennt die fehlende Entfernung');
$h->entfernung()->einstellen(true, '48,13712', '11,57541'); $h->entfernung()->handSetzen($weg, '3,4', '', 'Anna');
$t = $c->get("$p?ansicht=ziffern")->body; $eine = $knoepfe($c->get("$p?id={$ids['ben']}&ansicht=erledigt")->body);
check(substr_count($t, 'Entfernung fehlt') < $n0 && in_array('Alle kopieren', $eine, true) && str_contains((string)array_search('Alle kopieren', $eine, true), 'Z2'), 'eingetragen: Hinweis weg, zwei Ziffern: ' . json_encode($eine));
$h->entfernung()->einstellen(false, '', '');

// ---- Nirgends sonst; ein Fehler hält den Besuch nicht auf ----
$aussen = $c->get('/')->body . $c->get("$p/druck")->body . file_get_contents($env->audit->path()) . json_encode($env->db->query('SELECT key, value FROM settings')->fetchAll());
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Verzeichnis::$ordner, FilesystemIterator::SKIP_DOTS)) as $x) $aussen .= file_get_contents((string)$x);
foreach (glob("$spool/*/*") ?: [] as $x) if (is_file($x)) $aussen .= file_get_contents($x);
$aussen = str_replace(['01410 01411 01412 01413 01415 38100', 'berechtigung 01410'], '', $aussen);          // Suchwörter der Seitenleiste
check(!preg_match('/(?<![0-9a-z_-])(?:0141[0-8]|1410)(?![0-9a-z_-])|Adam.{0,40}ziffer/i', $aussen) && str_contains($aussen, 'ziffern-einstellung'), 'keine Ziffer außerhalb der eigenen Datei');
$h->oeffnen($ids['ada']);
$pdo->exec('ALTER TABLE merker RENAME TO merker_weg');
$h->erledigen($ids['ada'], 'Carla', $von); check($h->besuch($ids['ada'])['stand'] === 'erledigt', 'Fehler bei den Ziffern hält nichts auf');
echo "Ziffern, Oberfläche: ok\n";
