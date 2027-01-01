<?php
declare(strict_types=1);
// „Für den nächsten Kontakt“ (Kontaktliste): anlegen ohne Doppeltes, abhaken, ändern, Rückgängig, überfällig, Recall dazunehmen, Karte, Übersicht, Hausbesuch, Startseite,
// Druck, Rechte, Aufräumen und der Austausch mit Telefon und Dokumente. Nichts vom Patienten in Protokoll, Startseite, Adresse oder Austausch. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Bereiche, Hausbesuche, Kontaktliste, PatientenSeite, Recall, Request, Response, Symbole, Verzeichnis, Web, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$spool = tmpdir(); foreach (['tasks', 'telefon', 'dokumente'] as $o) mkdir("$spool/$o"); Bereiche::$wurzel = $spool;
$wirft = static function (callable $f, string $text): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return; } check(false, "ohne Fehler: $text"); };
$heute = Zeiten::heute();
$plus = static fn(int $n): string => Zeiten::plus($heute, $n);
$pat = static fn(string $nr, string $vor, string $nach): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => '01.02.1940', 'tel' => ['']], 'patient', 'Test');
$eva = $pat('1', 'Eva', 'Beispiel'); $udo = $pat('2', 'Udo', 'Muster'); $kai = $pat('4', 'Kai', 'Probe');
$roh = static fn(string $sql, array $w = []) => (static function () use ($dir, $sql, $w) { $p = new PDO("sqlite:$dir/kontaktliste.sqlite"); $s = $p->prepare($sql); $s->execute($w); return $s; })();
$tel = static fn(string $m = 'telefon'): array => json_decode((string)file_get_contents("$spool/$m/kontaktliste.json"), true)['vorgaenge'];
$texte = static fn(Kontaktliste $l, int $rid): array => array_map(static fn(array $p): string => ($p['zu'] ? '[x] ' : '') . $p['text'], $l->punkte($rid));

$l = new Kontaktliste($env->db, $dir);
check((fileperms("$dir/kontaktliste.sqlite") & 0777) === 0600, 'eigene Datei nur für die Basis');

// ---- Anlegen: derselbe Vorgang nur einmal offen ----
[[$a, $f]] = $l->dazu($eva, ['text' => "  Rezept   Metoprolol\nerneuern ", 'modul' => 'telefon', 'kennung' => 'a1', 'woher' => 'Anliegen der Tochter'], 'Carla');
$p = $l->punkte($eva)[0];
check($p['text'] === 'Rezept Metoprolol erneuern' && $p['link'] === '/telefon/?id=a1' && $p['woher'] === 'Anliegen der Tochter, ' . Zeiten::kurz($heute) && $p['quelle'] === 'telefon:a1' && !$p['ueber'], 'Punkt mit Weg zurück: ' . json_encode($p));
check($l->punkte($eva, ['dokumente'])[0]['link'] === '', 'ohne Zugang zum Modul kein Link');
check($l->dazu($eva, ['text' => 'Ganz anderer Text', 'modul' => 'telefon', 'kennung' => 'a1'], 'x') === [] && $l->offen($eva) === 1, 'dasselbe Anliegen steht nur einmal offen');
check(count($l->dazu($eva, ['texte' => ['Labor in 2 Wochen', 'EKG', 'labor in 2 wochen', 'EKG'], 'modul' => 'dokumente', 'kennung' => '7'], 'Carla')) === 3 - 1, 'aus einem Dokument mehrere, jeder Text einmal: ' . json_encode($texte($l, $eva)));
check($l->dazu($eva, ['text' => 'ekg'], 'x') === [], 'von Hand nicht noch einmal dasselbe');
$wirft(fn() => $l->dazu($eva, ['text' => "  \n"], 'x'), 'Bitte eintragen'); $wirft(fn() => $l->dazu($eva, ['text' => str_repeat('x', 201)], 'x'), '200');
$wirft(fn() => $l->dazu(999, ['text' => 'x'], 'x'), 'Verzeichnis'); $wirft(fn() => $l->dazu($eva, ['text' => 'x', 'faellig' => '01.01.2020'], 'x'), 'Vergangenheit');
check($l->dazu($eva, ['text' => 'Fremd', 'modul' => 'kasse', 'kennung' => '../x'], 'x') !== [] && $l->punkte($eva)[3]['quelle'] === '', 'unbekannte Herkunft zählt als von Hand');

// ---- Austausch: nur Kennung und Stand ----
$datei = "$spool/telefon/kontaktliste.json";
check((fileperms($datei) & 0777) === 0644 && array_keys($tel()) === ['a1'] && $tel()['a1']['stand'] === 'offen' && $tel()['a1']['marke'] === "$a.$f" && $tel('dokumente')['7']['stand'] === 'offen', 'Stand an die Module: ' . file_get_contents($datei));
check(!preg_match('/Metoprolol|Tochter|Beispiel|Eva|Labor|EKG|rid/u', file_get_contents($datei) . file_get_contents("$spool/dokumente/kontaktliste.json")), 'weder Text noch Patient im Austausch');
[[, $f]] = $l->erledigen($a, 'Dr. Beispiel', $eva);
check($tel()['a1'] === ['stand' => 'erledigt', 'marke' => "$a.$f", 'zeit' => $tel()['a1']['zeit'], 'wer' => 'Dr. Beispiel'] && $texte($l, $eva)[3] === '[x] Rezept Metoprolol erneuern', 'abgehakt, heute noch zu sehen');
check($l->erledigen($a, 'x') === [], 'Doppelklick ändert nichts');
$wirft(fn() => $l->erledigen($a, 'x', $udo), 'gibt es nicht mehr');
$l->zurueck([[$a, $f]]);
check($tel()['a1']['stand'] === 'offen' && $tel()['a1']['marke'] !== "$a.$f", 'Rückgängig: das Anliegen wartet wieder, mit neuer Marke');
$wirft(fn() => $l->zurueck([[$a, $f]]), 'Zu spät');
[[, $f]] = $l->loeschen($a);
check($tel() === [], 'gelöscht: das Telefon holt es nach Offen'); $l->zurueck([[$a, $f]]); check($tel()['a1']['stand'] === 'offen', 'und wieder zurück');
$o = $l->vorgangWeg('telefon', 'a1'); check(count($o) === 1 && $tel() === [] && $l->vorgangWeg('telefon', 'a1') === [], 'Zurückholen im Telefon');
[[$n, $f]] = $l->dazu($eva, ['text' => 'Rezept', 'modul' => 'telefon', 'kennung' => 'a1'], 'x');
$wirft(fn() => $l->zurueck($o), 'steht schon');
[[$n2, $f2]] = $l->dazu($udo, ['text' => 'Rezept', 'modul' => 'telefon', 'kennung' => 'a1'], 'x');
check($l->offen($udo) === 1 && !in_array('telefon:a1', array_column($l->punkte($eva), 'quelle'), true) && $tel()['a1']['marke'] === "$n2.$f2", 'anderem Patienten zugeordnet: steht nicht mehr beim falschen');
$l->zurueck([[$n2, $f2]]); check($l->offen($udo) === 0 && $tel() === [], 'neu angelegt und zurückgenommen: weg');
// Auch ein Dokument gehört nur einem Patienten: beim richtigen aufgeschrieben, verlässt es die Liste des falschen
// – mit allen Punkten, ihren Daten und geänderten Texten; „Rückgängig“ stellt beide Listen wieder her
$l->dazu($kai, ['texte' => ['Kalium', 'EKG', 'Langzeit-RR'], 'modul' => 'dokumente', 'kennung' => '8', 'woher' => 'Laborbericht'], 'Carla'); $l->dazu($kai, ['text' => 'Von Hand'], 'x');
$ekg = array_values(array_filter($l->punkte($kai), static fn(array $p): bool => $p['text'] === 'EKG'))[0]['id']; $l->aendern($ekg, ['text' => 'EKG in Ruhe', 'faellig' => $plus(9)]);
$vorher = $l->punkte($kai);
$o = $l->dazu($udo, ['text' => 'Kalium', 'modul' => 'dokumente', 'kennung' => '8'], 'x');
check($texte($l, $kai) === ['Von Hand'] && $texte($l, $udo) === ['EKG in Ruhe', 'Kalium', 'Langzeit-RR'] && $l->punkte($udo)[0]['faellig'] === $plus(9) && str_starts_with($l->punkte($udo)[0]['woher'], 'Laborbericht') && $l->umgezogen === 2 && $tel('dokumente')['8']['stand'] === 'offen',
    'Dokument einem anderen Patienten zugeordnet, nichts geht verloren: ' . json_encode([$texte($l, $kai), $texte($l, $udo), $l->umgezogen]));
$wirft(fn() => $l->zurueck($o, $udo), 'Zu spät'); $l->zurueck($o, $udo, 'dokumente', '8');
check($l->punkte($kai) == $vorher && $l->offen($udo) === 0 && $tel('dokumente')['8']['stand'] === 'offen', 'Rückgängig: wieder alles beim früheren: ' . json_encode($texte($l, $kai)));
$l->dazu($udo, ['texte' => ['Kalium', 'Neu dazu'], 'modul' => 'dokumente', 'kennung' => '8'], 'x'); check($l->offen($udo) === 4 && $l->neu === 4, 'noch einmal, mit einem neuen');
$l->vorgangWeg('dokumente', '8'); $l->loeschen($l->punkte($kai)[0]['id']);
// Zwei Punkte aus einem Dokument, einer erledigt: noch offen
$dok = array_values(array_filter($l->punkte($eva), static fn(array $p): bool => $p['quelle'] === 'dokumente:7'));
$l->erledigen($dok[0]['id'], 'x'); check($tel('dokumente')['7']['stand'] === 'offen', 'ein Punkt des Dokuments noch offen'); $l->erledigen($dok[1]['id'], 'x'); check($tel('dokumente')['7']['stand'] === 'erledigt', 'alle erledigt');

// ---- Ändern, mehrere auf einmal zurück ----
$o = $l->dazu($udo, ['texte' => ['Eins', 'Zwei']], 'Carla'); $l->zurueck($o); check($l->offen($udo) === 0, 'beide zurückgenommen');
[[$u]] = $l->dazu($udo, ['text' => 'Impfpass mitbringen'], 'Carla');
$l->aendern($u, ['text' => 'Impfpass ansehen', 'faellig' => $plus(3)]);
$p = $l->punkte($udo)[0]; check($p['text'] === 'Impfpass ansehen' && $p['faellig'] === $plus(3) && $p['bis'] !== '' && str_starts_with($p['woher'], 'von Carla'), 'Text und Datum geändert');
check($l->aendern($u, ['text' => 'Impfpass ansehen', 'faellig' => $plus(3)]) === [], 'nichts geändert');
$wirft(fn() => $l->aendern($u, ['faellig' => '2020-01-01']), 'Vergangenheit');
// Zwei Geräte: Eine hat die Liste noch ohne das neue Datum offen und ändert nur den Text (und umgekehrt) – nichts des anderen geht verloren
$davor = ['text' => 'Impfpass ansehen', 'faellig' => ''];
$l->aendern($u, ['text' => 'Impfpass prüfen', 'faellig' => ''], 0, $davor); $p = $l->punkte($udo)[0];
check($p['text'] === 'Impfpass prüfen' && $p['faellig'] === $plus(3), 'nur der Text ist neu, das Datum des anderen bleibt: ' . json_encode($p));
$l->aendern($u, ['text' => 'Impfpass ansehen', 'faellig' => $plus(5)], 0, ['text' => 'Impfpass ansehen', 'faellig' => $plus(3)]); $p = $l->punkte($udo)[0];
check($p['text'] === 'Impfpass prüfen' && $p['faellig'] === $plus(5), 'nur das Datum ist neu, der Text des anderen bleibt');
$wirft(fn() => $l->aendern($u, ['text' => 'Etwas Drittes'], 0, $davor), 'inzwischen geändert');
$l->aendern($u, ['text' => 'Impfpass ansehen', 'faellig' => $plus(3)]);

// ---- Überfällig: Datum erreicht, ohne Datum nach vier Wochen, weiter warten ----
[[$alt]] = $l->dazu($udo, ['text' => 'Ohne Datum'], 'Carla');
$roh('UPDATE punkte SET zeit = ? WHERE id = ?', [time() - 29 * 86400, $alt]); $roh('UPDATE punkte SET faellig = ? WHERE id = ?', [$heute, $u]); $l->merken();
check(array_column($l->ueberfaellig(), 'id') === [$alt, $u] && Kontaktliste::stand($env->db) === 2 && $l->ueberfaellig()[0]['name'] !== '', 'beide überfällig: ' . json_encode(array_column($l->ueberfaellig(), 'id')));
check(Kontaktliste::stand($env->db, $plus(-1)) === 1 && Kontaktliste::stand($env->db, $plus(-2)) === 0, 'gestern nur einer');
Kontaktliste::einstellungenSpeichern($env->db, ['wochen' => '0', 'behalten' => '90']); $l->merken();
check(array_column($l->ueberfaellig(), 'id') === [$u] && Kontaktliste::stand($env->db) === 1, '0 = ohne Datum nie');
$wirft(fn() => Kontaktliste::einstellungenSpeichern($env->db, ['wochen' => 'x', 'behalten' => '90']), 'Zahl');
Kontaktliste::einstellungenSpeichern($env->db, ['wochen' => '4', 'behalten' => '90']); $l->merken();
$l->warten($alt); $l->warten($u);
check($l->ueberfaellig() === [] && Kontaktliste::stand($env->db) === 0 && Kontaktliste::stand($env->db, $plus(28)) >= 2 && $l->punkte($udo)[0]['faellig'] === $plus(28), 'vier Wochen weiter');

// ---- Seiten: Startseite nur mit Zahl, „Überfällig“ mit einem Klick, Rechte ----
[$cid] = $env->user('carla'); $env->users->setRoles($cid, ['MFA']); $env->user('bert');
$anmelden = static function (string $login) use ($env): Browser { $b = new Browser($env); $b->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']); $b->get('/konto'); return $b; };
$c = $anmelden('carla'); $bert = $anmelden('bert');
$q = PatientenSeite::PFAD . '?ansicht=ueberfaellig';
$roh("UPDATE punkte SET faellig = ? WHERE id = ?", [$heute, $u]); $l->merken();
$s = $c->get('/')->body;
check(str_contains($s, '1 Punkt überfällig') && str_contains($s, 'ansicht=ueberfaellig') && !str_contains($s, 'Impfpass') && !str_contains($s, 'Muster, Udo'), 'Startseite: Zahl mit Link, ohne Inhalt');
check(!str_contains($bert->get('/')->body, 'überfällig') && $bert->get($q)->status === 403, 'ohne Recht nichts');
$s = $c->get($q)->body;
check(str_contains($s, 'Impfpass ansehen') && str_contains($s, 'Udo') && str_contains($s, 'Weiter warten') && !str_contains($s, 'Ohne Datum'), 'Seite Überfällig');
$r = $c->post(PatientenSeite::PFAD, ['aktion' => 'liste-warten', 'id' => (string)$u]);
$ort = $r->header('Location') ?? '';
check($r->status === 303 && preg_match('/rueck=' . $u . '\.\d+$/D', $ort) === 1, "weiter warten: $ort");
$s = $c->get($ort)->body; preg_match('/name="fassung" value="(\d+)"/', $s, $m);
check(str_contains($s, 'Wartet bis') && str_contains($s, 'Nichts überfällig'), 'Leiste mit Rückgängig');
$c->post(PatientenSeite::PFAD, ['aktion' => 'liste-zurueck', 'id' => (string)$u, 'fassung' => $m[1]]);
check(Kontaktliste::stand($env->db) === 1, 'zurückgenommen');
$c->post(PatientenSeite::PFAD, ['aktion' => 'liste-erledigt', 'id' => (string)$u]); check(Kontaktliste::stand($env->db) === 0 && $l->offen($udo) === 1, 'erledigt');
check($c->post(PatientenSeite::PFAD, ['aktion' => 'liste-erledigt', 'id' => '99999'])->status === 422, 'gibt es nicht');
$c->post(PatientenSeite::PFAD, ['aktion' => 'liste-einst', 'wochen' => '6']);
check(Kontaktliste::einstellungen($env->db) === ['wochen' => 6, 'behalten' => 90] && str_contains($c->get(PatientenSeite::PFAD . '?ansicht=einstellungen')->body, 'id="kontaktliste"'), 'Einstellung');

// ---- Patientenkarte: ein Klick mit dem Text des Moduls, Recall dazunehmen ----
Recall::$meldungen = tmpdir(); Recall::$ausgang = tmpdir(); Recall::$tagesstand = $dir . '/tag.json'; Recall::$sono = tmpdir(); Recall::$dokumente = tmpdir();
$rc = new Recall($env->db, new Zeiten($env->db), $dir, []);
$rc->vormerken($kai, 2, Zeiten::lang($heute), 'Carla');
[$adm] = admin_browser($env);
$frage = static fn(Browser $b, array $j, string $marke = ''): Response => $b->defaultWeb()->handle(new Request('POST', '/patienten/karte', [], [], [Auth::COOKIE => $b->cookie],
    ['host' => $b->host, 'origin' => 'https://' . $b->host, 'user-agent' => 'Test', 'content-type' => 'application/json'], $b->ip, json_encode($j + ['modul' => 'core', 'csrf' => $marke ?: Web::moduleCsrf($b->csrf, 'core'), 'rid' => $kai, 'patient' => (object)[]])));
$js = static fn(Response $r): array => json_decode($r->body, true);
$j = $js($frage($adm, []))['verzeichnis']['liste'];
check($j['offen'] === 0 && $j['punkte'] === [] && count($j['recall']) === 1 && $j['druck'] === "/verwaltung/patienten/liste-druck?id=$kai" && $j['besuch']['text'] === 'Hausbesuch planen', 'leere Liste mit fälligem Recall: ' . json_encode($j));
$vorher = json_encode($rc->fuerPatient($kai));
$j = $js($frage($adm, ['aktion' => 'liste-recall', 'kennung' => $j['recall'][0]['id']]));
$name = $rc->fuerPatient($kai)[0]['name'];
check($j['verzeichnis']['liste']['punkte'][0]['text'] === $name && $j['verzeichnis']['liste']['recall'] === [] && json_encode($rc->fuerPatient($kai)) === $vorher, 'dazugenommen, am Recall ändert sich nichts: ' . json_encode($j['verzeichnis']['liste']));
$n = $js($frage($adm, $j['rueckgaengig'])); check($n['verzeichnis']['liste']['offen'] === 0 && count($n['verzeichnis']['liste']['recall']) === 1, 'Rückgängig an der Karte');
$j = $js($frage($adm, ['aktion' => 'liste-neu', 'text' => 'Blutdruck besprechen', 'vorgang' => 'b2']));
$id = $j['verzeichnis']['liste']['punkte'][0]['id'];
check($j['meldung'] === 'Steht auf der Liste für den nächsten Kontakt.' && $j['verzeichnis']['liste']['punkte'][0]['quelle'] === '', 'ein Klick; „core“ hat keinen Vorgang');
foreach ([['liste-erledigt', 0], ['liste-offen', 1], ['liste-warten', 1], ['liste-loeschen', 0]] as [$was, $offen]) check($js($frage($adm, ['aktion' => $was, 'kennung' => $id]))['verzeichnis']['liste']['offen'] === $offen, $was);
// Aus dem Telefon: Die Meldung sagt, was mit dem Anliegen geschieht; „von der Liste“ geht auch, wenn der Punkt noch beim früheren Patienten steht, und ohne Patient
$tm = static fn(array $j, string $nr) => ['modul' => 'telefon', 'csrf' => 'x', 'patient' => ['nummer' => $nr]] + $j;
$tk = new Praxisherz\Core\PatientenKarte(true, false, static fn(): Recall => $rc, null, null, static fn(bool $a): Kontaktliste => $l);
$j = $tk->aktion($tm(['aktion' => 'liste-neu', 'text' => 'Rückruf', 'vorgang' => 't5'], '1'), 'Carla');
check($j['meldung'] === 'Auf der Liste. Das Anliegen wartet unter „Später“.', $j['meldung']);
$id = (int)explode('.', $tel()['t5']['marke'])[0];
check($tk->aktion($tm(['aktion' => 'liste-erledigt', 'kennung' => $id], '1'), 'x')['meldung'] === 'Abgehakt, auch im Telefon.', 'abhaken schließt auch das Anliegen');
$tk->aktion($tm(['aktion' => 'liste-offen', 'kennung' => $id], '1'), 'x');
$j = $tk->aktion($tm(['aktion' => 'liste-weg', 'vorgang' => 't5'], '2'), 'x');
check($j['meldung'] === 'Von der Liste genommen.' && !isset($tel()['t5']), 'Punkt beim früheren Patienten entfernt');
$tk->aktion($tm($j['rueckgaengig'], '2'), 'x'); check($tel()['t5']['stand'] === 'offen', 'und zurück');
check($tk->aktion(['aktion' => 'liste-weg', 'vorgang' => 't5', 'modul' => 'telefon'], 'x')['meldung'] === 'Von der Liste genommen.' && !isset($tel()['t5']), 'abgeschlossenes Anliegen: ohne Patient');
$wirft(fn() => (new Praxisherz\Core\PatientenKarte(false, false, null, null, null, static fn(bool $a): Kontaktliste => $l))->aktion(['aktion' => 'liste-weg', 'vorgang' => 't5', 'modul' => 'telefon'], 'x'), 'Recht');
$l->dazu($eva, ['texte' => ['Eins', 'Zwei'], 'modul' => 'dokumente', 'kennung' => '55'], 'x');
$j = $tk->aktion(['aktion' => 'liste-neu', 'text' => 'Eins', 'vorgang' => '55', 'modul' => 'dokumente', 'patient' => ['nummer' => '2']], 'x');
check(str_contains($j['meldung'], 'Ein weiterer Punkt kam vom früheren Patienten mit.'), $j['meldung']); $l->vorgangWeg('dokumente', '55');
// Recall-Punkt abgehakt: Dort ist er noch fällig, das steht dabei
$rk = $rc->fuerPatient($kai)[0]['id']; $j = $js($frage($adm, ['aktion' => 'liste-recall', 'kennung' => $rk])); $id = $j['verzeichnis']['liste']['punkte'][0]['id'];
check($js($frage($adm, ['aktion' => 'liste-erledigt', 'kennung' => $id]))['meldung'] === 'Erledigt. Im Recall noch fällig.', 'Recall bleibt fällig, und es steht dabei');
$rc->schrittFuer($kai, $rk, 'erledigt', 'x'); check($tk->erledigtText($l->quelle($id)) === 'Erledigt.', 'dort schon erledigt'); $rc->schrittFuer($kai, $rk, 'offen', 'x'); $l->loeschen($id);
check($frage($adm, ['aktion' => 'liste-neu', 'text' => 'x'], 'falsch')->status === 403 && $frage($bert, ['aktion' => 'liste-neu', 'text' => 'x'])->status >= 400 && $l->offen($kai) === 0, 'CSRF und Recht');
check($frage($adm, ['aktion' => 'liste-erledigt', 'kennung' => $alt])->status === 422 && $l->offen($udo) === 1, 'Punkt eines anderen Patienten geht hier nicht');
// Ohne Recht auf den Recall kein Vorschlag, ohne Hausbesuche kein Weg dorthin
$frei = new Praxisherz\Core\PatientenKarte(true, false, null, null, null, static fn(bool $a): Kontaktliste => $l);
check($frei->listeStand($kai)['recall'] === [] && $frei->listeStand($kai)['besuch'] === null, 'nur mit Recht');
$wirft(fn() => $frei->aktion(['aktion' => 'liste-recall', 'kennung' => 1, 'patient' => []], 'x', $kai), 'nicht mehr fällig');

// Vorschlag eines Moduls an patientKarte()
$k = Symbole::patientKarte(['vorname' => 'Kai', 'nachname' => 'Probe', 'nummer' => '4', 'modul' => 'telefon', 'csrf' => 'x', 'vorgang' => 'a9', 'liste' => ['text' => str_repeat('Lang ', 60), 'dringend' => 1, 'auswahl' => [' EKG ', '', 'EKG']]]);
preg_match('/data-pk-liste="([^"]+)"/', $k, $m); $v = json_decode(html_entity_decode($m[1] ?? ''), true);
check(mb_strlen($v['text']) <= 200 && str_ends_with($v['text'], '…') && $v['dringend'] === false && $v['auswahl'] === ['EKG'] && $v['aendern'] === false, 'gekürzt und geprüft: ' . json_encode($v));

// ---- Übersicht, Hausbesuch, Druck ----
$l->dazu($kai, ['text' => 'Verordnung <b>Fuß</b>pflege', 'faellig' => $plus(2)], 'Carla'); $l->dazu($kai, ['text' => 'Blutabnahme TSH'], 'Carla');
$s = $c->get(PatientenSeite::uebersichtAdresse($kai))->body;
check(str_contains($s, 'data-ph-liste="' . $kai . '"') && !str_contains($s, '<b>Fuß') && strpos($s, 'pu-naechster') < strpos($s, 'pu-offen') && str_contains($s, 'uebersicht liste'), 'Übersicht: Liste zuerst, nicht noch einmal an der Karte');
check(strpos($t = $c->get(PatientenSeite::uebersichtAdresse($eva))->body, 'pu-naechster') < strpos($t, 'pu-offen'), 'auch bei Eva');
$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
$b = $h->vormerken($kai, ['tag' => 'heute', 'grund' => 'Blutdruck'], 'Carla')['id'];
$s = $c->get("/verwaltung/hausbesuche?id=$b")->body;
check(str_contains($s, 'data-ph-liste="' . $kai . '"') && str_contains($s, 'data-ohne-besuch') && substr_count($s, 'Blutabnahme TSH') === 1, 'am Hausbesuch zum Abhaken');
$d = $c->get('/verwaltung/hausbesuche/druck')->body;
check(str_contains($d, '<ul class="abhaken"><li>Verordnung &lt;b&gt;Fuß') && str_contains($d, 'Blutabnahme TSH'), 'Druckblatt mit Kästchen');
$r = $c->post('/verwaltung/hausbesuche', ['aktion' => 'erledigt', 'id' => (string)$b]);
check(str_contains($c->get($r->header('Location'))->body, '2 Punkte bleiben auf der Liste') && $l->offen($kai) === 2, 'Besuch erledigt lässt Offenes stehen und sagt es');
$d = $c->get("/verwaltung/patienten/liste-druck?id=$kai");
check($d->status === 200 && str_contains($d->body, 'Probe') && str_contains($d->body, 'Blutabnahme TSH') && !str_contains((string)strstr($d->body, '</title>', true), 'Probe'), 'Druck, ohne Namen im Titel');
check($c->get('/verwaltung/patienten/liste-druck?id=99999')->status === 404 && $bert->get("/verwaltung/patienten/liste-druck?id=$kai")->status === 403, 'Druck: Recht');

// ---- Protokoll, Zahlen und Adressen ohne Patienten ----
check(!preg_match('/Blutabnahme|Verordnung|Impfpass|Probe|Udo/u', (string)file_get_contents($env->audit->path()) . $env->db->setting('kontaktliste.stand')), 'Protokoll und Zahlen ohne Inhalte');

// ---- Aufräumen: Frist, gelöschter Patient, andere Person hinter der Nummer ----
$l->dazu($kai, ['text' => 'Fax beantworten', 'modul' => 'telefon', 'kennung' => 'k1'], 'x'); check(isset($tel()['k1']), 'steht im Austausch');
$adm->post('/verwaltung/patienten', ['aktion' => 'loeschen', 'rid' => (string)$kai]);
check((int)$roh('SELECT COUNT(*) FROM punkte WHERE rid = ?', [$kai])->fetchColumn() === 0 && !isset($tel()['k1']), 'mit dem Patienten geht die Liste, sein Anliegen kommt zurück');
$pia = $pat('77', 'Pia', 'Vorher'); $l->dazu($pia, ['text' => 'Wunde ansehen'], 'x');
Verzeichnis::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat);E-Mail\n77;Max;Nachfolger;09.09.1980;;\n");
$adm->post('/verwaltung/patienten', ['aktion' => 'import-anwenden', 'wahl' => 't2med']);
check((int)$roh("SELECT COUNT(*) FROM punkte WHERE text = 'Wunde ansehen'")->fetchColumn() === 0, 'der neue Patient erbt nichts');
$roh("UPDATE punkte SET erledigt = ? WHERE stand = 'erledigt'", [time() - 31 * 86400]); $env->db->store('kontaktliste.einst', '{"wochen":6,"behalten":30}');
$offen = (int)$roh("SELECT COUNT(*) FROM punkte WHERE stand = 'offen'")->fetchColumn();
check($l->aufraeumen() > 0 && (int)$roh("SELECT COUNT(*) FROM punkte WHERE stand = 'erledigt'")->fetchColumn() === 0 && (int)$roh("SELECT COUNT(*) FROM punkte WHERE stand = 'offen'")->fetchColumn() === $offen, 'Erledigtes nach 30 Tagen weg, Offenes bleibt');
$l->dazu($eva, ['text' => 'x', 'modul' => 'telefon', 'kennung' => 'z9'], 'x');
$adm->post('/verwaltung/patienten', ['aktion' => 'alle-loeschen', 'bestaetigung' => PatientenSeite::LOESCHEN_TEXT]);
check((int)$roh('SELECT COUNT(*) FROM punkte')->fetchColumn() === 0 && $tel() === [], 'alle Patienten gelöscht: keine Listen');
// Erledigt, im Telefon wieder geöffnet, erneut auf die Liste und dann zurückgeholt: der früher abgehakte Punkt darf das Anliegen nicht noch einmal erledigen – auch nicht nach dem Aufräumen
$zoe = $pat("6", "Zoe", "Muster"); [[$z1]] = $l->dazu($zoe, ['text' => 'Attest schreiben', 'modul' => 'telefon', 'kennung' => 'z1'], 'x'); $l->erledigen($z1, 'x'); check($tel()['z1']['stand'] === 'erledigt', 'z1 erledigt');
check(count($l->dazu($zoe, ['text' => 'Attest schreiben', 'modul' => 'telefon', 'kennung' => 'z1'], 'x')) === 1 && $tel()['z1']['stand'] === 'offen', 'dasselbe Anliegen noch einmal');
$l->vorgangWeg('telefon', 'z1'); check(!isset($tel()['z1']), 'zurückgeholt gilt, nicht der frühere Haken');
$l->aufraeumen(time() + 2 * 86400); check(!isset($tel()['z1']), 'auch wenn das Gelöschte aufgeräumt ist');
// Dasselbe mit „Rückgängig“ statt „Löschen“: Der früher abgehakte Punkt gilt nicht wieder, das Anliegen gehört nach vorn
[[$z2]] = $l->dazu($zoe, ['text' => 'Rückruf', 'modul' => 'telefon', 'kennung' => 'z2'], 'x'); $l->erledigen($z2, 'x');
$o = $l->dazu($zoe, ['text' => 'Rückruf', 'modul' => 'telefon', 'kennung' => 'z2'], 'x'); $l->zurueck($o, $zoe, 'telefon', 'z2');
check(!isset($tel()['z2']) && !in_array('Rückruf', $texte($l, $zoe), true), '„Rückgängig“ nach erneutem „Auf die Liste“: nicht erledigt, sondern nicht auf der Liste: ' . json_encode($tel()));
$l->aufraeumen(time() + 2 * 86400); check(!isset($tel()['z2']), 'auch nach dem Aufräumen');
// Kein Modul Telefon: kein Ordner, kein Fehler; ein Verweis wird nie beschrieben
Bereiche::$wurzel = tmpdir(); symlink($spool, Bereiche::$wurzel . '/telefon'); $vor = file_get_contents($datei); $neu = $pat('5', 'Ida', 'Muster'); $l->dazu($neu, ['text' => 'x', 'modul' => 'telefon', 'kennung' => 'q1'], 'x');
check(!is_file("$spool/kontaktliste.json") && file_get_contents($datei) === $vor, 'ohne Ordner und bei einem Verweis schreibt niemand');

echo "Kontaktliste: ok\n";
