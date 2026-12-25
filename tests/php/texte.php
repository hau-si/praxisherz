<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Praxis → Texte und Signatur (core/php/Texte.php, TexteSeite.php): Speichern, Reihenfolge, feste Begleittexte, einmalige Übernahme aus den Modulen,
// Verteilen, Recht „texte“ samt Übernahme der bisherigen Rechte, Modulhilfe. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
use Praxisherz\Core\{Database, Overview, Texte, Ziele};

[$env, $con] = con_env();
$t = new Texte($env->db);
$wirft = static function (callable $f, string $msg, string $text = ''): void { try { $f(); } catch (Praxisherz\Core\Problem $e) { check($text === '' || str_contains($e->getMessage(), $text), "$msg: {$e->getMessage()}"); return; } check(false, $msg); };

// --- Vorgaben: Kennungen eindeutig, jeder Text hält die eigenen Regeln ein ---
$v = Texte::vorgabe();
check(count($v) === 17 && count(array_unique(array_column($v, 'id'))) === 17 && Texte::bereinigt($v) == $v, 'mitgelieferte Texte');
check($t->laden()['liste'] == $v && $t->laden()['signatur'] === '', 'ohne Änderung gelten die Vorgaben');
foreach ($v as $x) check($t->speichern($x['id'], $x) === $x['id'], 'Vorgabe speicherbar: ' . $x['titel']);
foreach (Texte::FEST as $id => $f) { $t->festSpeichern($id, $f['betreff'], $f['text']); check(!$t->fest($id)['eigen'], "Vorgabe $id bleibt ungespeichert"); }
check($t->laden()['liste'] == $v, 'unverändert');

// --- Speichern und Prüfen ---
$neu = ['titel' => ' Befund  da ', 'text' => "{{anrede}},\r\nIhr Befund ist da.", 'art' => 'gibtsnicht', 'wege' => ['mail', 'sms', 'x'], 'orte' => ['karte', 'telefon', 'kasse']];
$id = $t->speichern('', $neu);
check($t->eins($id) === ['id' => $id, 'titel' => 'Befund da', 'text' => "{{anrede}},\nIhr Befund ist da.", 'art' => 'alle', 'wege' => ['sms', 'mail'], 'orte' => ['telefon', 'karte']], 'neuer Text bereinigt: ' . json_encode($t->eins($id)));
$wirft(fn() => $t->speichern('', ['titel' => ''] + $neu), 'ohne Titel', 'Titel');
$wirft(fn() => $t->speichern('', ['wege' => []] + $neu), 'ohne Weg', 'SMS, E-Mail oder Fax');
$wirft(fn() => $t->speichern('', ['orte' => ['x']] + $neu), 'ohne Ort', 'erscheinen');
$wirft(fn() => $t->speichern('', ['text' => str_repeat('a', 321)] + $neu), 'zu lang für SMS', 'höchstens 320');
$t->speichern($id, ['text' => str_repeat('a', 1500), 'wege' => ['mail']] + $neu);
$wirft(fn() => $t->speichern($id, ['text' => '{{geheim}}'] + $neu), 'unbekannter Platzhalter', 'kein bekannter Platzhalter');
$wirft(fn() => $t->speichern($id, ['text' => '{{anrede}} x', 'wege' => ['fax']] + $neu), 'Patient im Fax', 'gibt es im Fax nicht');
$wirft(fn() => $t->speichern($id, ['text' => '<b>x</b>'] + $neu), 'Zeichen', 'nicht erlaubt');
$wirft(fn() => $t->speichern('ffffffff', $neu), 'gelöschter Text', 'nicht mehr');
$wirft(fn() => $t->festSpeichern('fragebogen_sms', '', 'Bitte ausfüllen.'), 'Pflicht-Platzhalter', '{{link}} muss');
$wirft(fn() => $t->festSpeichern('rechnung_mail', "Rechnung {{passwort}}", '{{passwort}}'), 'Betreff ohne Passwort', 'Betreff');
$t->festSpeichern('rechnung_mail', "Rechnung\r\nBcc: x", 'Hallo, {{passwort}}');
check($t->fest('rechnung_mail') === ['betreff' => 'Rechnung Bcc: x', 'text' => 'Hallo, {{passwort}}', 'eigen' => true], 'Betreff einzeilig');
$t->festZuruecksetzen('rechnung_mail');
foreach (['fragebogen_sms', 'fragebogen_mail'] as $f) check(!preg_match('/Termin|„/u', $t->fest($f)['text'] . $t->fest($f)['betreff']) && str_contains(Texte::FEST[$f]['hinweis'], 'Namen des Fragebogens'), "Einladung neutral: $f");
check(Texte::BEISPIELE['fragebogen'][1] === 'den Fragebogen', 'Vorschau ohne Namen des Bogens');
check(!$t->fest('rechnung_mail')['eigen'], 'Vorgabe wiederhergestellt');
$wirft(fn() => $t->signaturSpeichern(str_repeat('x', 1001)), 'Signatur zu lang');

// --- Reihenfolge: nicht gezeigte Texte behalten ihren Platz ---
$ids = array_column($t->laden()['liste'], 'id');
$t->ordnen([$ids[7], $ids[0], 'quatsch', $ids[0]]);
$soll = $ids; $soll[0] = $ids[7]; $soll[7] = $ids[0];
check(array_column($t->laden()['liste'], 'id') === $soll, 'nur die gezeigten getauscht');
$t->loeschen($id);
check($t->eins($id) === null && count($t->laden()['liste']) === 17, 'gelöscht');

// --- Einmalige Übernahme ---
$env2 = new Env(); $t2 = new Texte($env2->db);
check($t2->offen(['telefon', 'dokumente', 'kasse']) === ['telefon', 'dokumente'] && $t2->offen(['kasse']) === [], 'was noch fehlt');
$alt = [['id' => 'm0000002', 'titel' => 'Abholen', 'text' => 'Eigener Text', 'art' => 'rezept', 'wege' => ['sms'], 'orte' => ['telefon']], ['id' => 'abcd1234', 'titel' => 'Mail', 'text' => 'Nur Mail', 'art' => 'email', 'wege' => ['mail'], 'orte' => ['telefon']], ['kaputt' => 1]];
$melden = static fn(string $m, ?array $texte): array => ['id' => $m, 'name' => $m, 'zeit' => 1, 'auskunft' => $texte === null ? [] : ['texte' => $texte]];
check(!$t2->uebernehmen([$melden('telefon', null)]), 'ohne Meldung nichts');
$eigen = $t2->speichern('', ['titel' => 'Schon hier', 'text' => 'x', 'art' => 'alle', 'wege' => ['sms'], 'orte' => ['telefon']]);
check($t2->uebernehmen([$melden('telefon', ['liste' => $alt, 'signatur' => "Ihr Team\nTel. 030 000000"]), $melden('dokumente', ['liste' => null, 'signatur' => ''])]), 'übernommen');
$l = $t2->laden();
check(array_slice(array_column($l['liste'], 'titel'), 0, 3) === ['Abholen', 'Mail', 'Bitte Termin vereinbaren'] && end($l['liste'])['id'] === $eigen && count($l['liste']) === 13, 'eigene Texte an der Stelle der Vorgaben, Reihenfolge und Arten bleiben: ' . json_encode(array_column($l['liste'], 'titel'), JSON_UNESCAPED_UNICODE));
check($l['signatur'] === "Ihr Team\nTel. 030 000000" && $l['liste'][1]['art'] === 'email' && $t2->offen(['telefon', 'dokumente']) === [], 'Signatur');
check(!$t2->uebernehmen([$melden('telefon', ['liste' => $alt, 'signatur' => 'anders'])]) && $t2->laden() === $l, 'nur einmal');
$env3 = new Env(); $t3 = new Texte($env3->db);
$t3->uebernehmen([$melden('telefon', ['liste' => [], 'signatur' => ''])]);
check(count($t3->laden()['liste']) === 6 + count(Texte::NEU), 'alles gelöscht bleibt gelöscht; nur die später dazugekommenen Texte erscheinen einmal');
// Später mitgelieferte Texte kommen in eine vorhandene Liste einmal dazu; gelöscht bleibt gelöscht
$envN = new Env(); $tN = new Texte($envN->db);
$envN->db->store('praxis.texte', (string)json_encode(['liste' => [Texte::VORGABEN['telefon'][0]], 'signatur' => ''], JSON_UNESCAPED_UNICODE));
check(array_column($tN->laden()['liste'], 'id') === ['m0000001', 'm0000011', 'm0000008', 'm0000009', 'm0000010'], 'vorhandene Installation bekommt die neuen Texte: ' . json_encode(array_column($tN->laden()['liste'], 'id')));
$tN->loeschen('m0000008');
check(!in_array('m0000008', array_column($tN->laden()['liste'], 'id'), true) && count($tN->laden()['liste']) === 4, 'gelöschter neuer Text kommt nicht wieder');
// Neuer Wortlaut „liegt am Empfang“ ohne „ab morgen“: einmal in vorhandene, unveränderte Texte; Geändertes bleibt, Wege, Orte und Reihenfolge auch
check(!str_contains((string)json_encode([Texte::vorgabe(), Texte::FEST]), 'ab morgen') && $t->eins('m0000002')['text'] === '{{anrede}}, Ihr Rezept liegt am Empfang zur Abholung bereit. Ihre {{praxis}}', 'mitgeliefert ohne „ab morgen“');
$frueher = ['id' => 'm0000002', 'titel' => 'Rezept zum Abholen', 'text' => '{{anrede}}, Ihr Rezept liegt ab morgen am Empfang zur Abholung bereit. Ihre {{praxis}}', 'art' => 'rezept', 'wege' => ['sms', 'mail'], 'orte' => ['telefon']];
$frueher3 = ['id' => 'm0000003', 'titel' => 'Überweisung zum Abholen', 'text' => '{{anrede}}, Ihre Überweisung liegt ab morgen am Empfang zur Abholung bereit. Bitte bringen Sie Ihre Versichertenkarte mit. Ihre {{praxis}}', 'art' => 'ueberweisung', 'wege' => ['sms'], 'orte' => ['telefon', 'karte']];
$mitListe = static function (array $liste): array { $e = new Env(); $e->db->store('praxis.texte', (string)json_encode(['liste' => $liste, 'bekannt' => Texte::NEU, 'signatur' => ''], JSON_UNESCAPED_UNICODE)); return [$e, new Texte($e->db)]; };
[, $tW] = $mitListe([$frueher3, $frueher]);
check($tW->laden()['liste'] == [array_replace($frueher3, ['text' => str_replace(' ab morgen', '', $frueher3['text'])]), array_replace($frueher, ['text' => str_replace(' ab morgen', '', $frueher['text'])])], 'unveränderte Texte: neuer Wortlaut, sonst alles gleich: ' . json_encode($tW->laden()['liste'], JSON_UNESCAPED_UNICODE));
check(!str_contains((string)json_encode($tW->paket('P')['liste']), 'ab morgen'), 'auch im Paket für die Module');
$geaendert = [array_replace($frueher, ['text' => '{{anrede}}, Ihr Rezept liegt ab morgen am Empfang.']), array_replace($frueher3, ['titel' => 'Überweisung ab morgen']), array_replace($frueher, ['id' => 'abcd1234'])];
[, $tG] = $mitListe($geaendert);
check($tG->laden()['liste'] == $geaendert, 'von der Praxis geändert (Text, Titel) oder selbst angelegt: bleibt');
$tW->signaturSpeichern('Ihr Team');
$tW->speichern('m0000002', $frueher);
check($tW->eins('m0000002')['text'] === $frueher['text'], 'nach der Umstellung bewusst wieder so eingetragen: bleibt');
$envU = new Env(); $tU = new Texte($envU->db);
$tU->uebernehmen([$melden('telefon', ['liste' => [$frueher], 'signatur' => ''])]);
check($tU->eins('m0000002')['text'] === str_replace(' ab morgen', '', $frueher['text']), 'auch bei der Übernahme aus dem Telefon');
$termin = $tN->eins('m0000009');
$wirft(fn() => $tN->speichern('m0000009', ['orte' => ['telefon', 'karte']] + $termin), '{{termin}} nur im Telefon');
$tN->speichern('m0000009', ['text' => 'Ihr Termin: {{termin}}'] + $termin);
check($tN->eins('m0000009')['text'] === 'Ihr Termin: {{termin}}', 'Text zum Termin änderbar');
$env4 = new Env(); $t4 = new Texte($env4->db);
$t4->speichern('m0000005', ['text' => 'Hier geändert'] + Texte::VORGABEN['telefon'][6]);
$t4->signaturSpeichern('Neu');
$t4->uebernehmen([$melden('telefon', ['liste' => [['id' => 'm0000005', 'titel' => 'Erledigt', 'text' => 'Alt', 'art' => 'alle', 'wege' => ['sms'], 'orte' => ['telefon']]], 'signatur' => 'Alt'])]);
$l = $t4->laden();
check($l['signatur'] === 'Neu' && $t4->eins('m0000005')['text'] === 'Hier geändert' && in_array('Alt', array_column($l['liste'], 'text'), true) && count(array_unique(array_column($l['liste'], 'id'))) === count($l['liste']), 'schon Geändertes gewinnt, nichts geht verloren');

// Übernahme schneidet nie still ab: alles kommt mit; passt es nicht, bleibt es im Modul und die Seite sagt es
$viele = static fn(string $vor, int $n): array => array_map(static fn(int $i): array => ['id' => '', 'titel' => "$vor $i", 'text' => "Text $i", 'art' => 'alle', 'wege' => [$vor === 'Fax' ? 'fax' : 'sms'], 'orte' => [$vor === 'Fax' ? 'dokumente' : 'telefon']], range(1, $n));
$env5 = new Env(); $t5 = new Texte($env5->db);
$t5->speichern('', ['titel' => 'Schon hier', 'text' => 'x', 'art' => 'alle', 'wege' => ['sms'], 'orte' => ['telefon']]);
check($t5->uebernehmen([$melden('telefon', ['liste' => $viele('SMS', 40), 'signatur' => '']), $melden('dokumente', ['liste' => $viele('Fax', 20), 'signatur' => ''])]) && count($t5->laden()['liste']) === 65 && $t5->nichtUebernommen() === [], 'eigener Text und 40 + 20 aus den Modulen');
$env6 = new Env(); $t6 = new Texte($env6->db);
$t6->uebernehmen([$melden('telefon', ['liste' => array_map(static fn($t) => ['text' => str_repeat('a', 1900), 'wege' => ['mail']] + $t, $viele('SMS', 199)), 'signatur' => '']), $melden('dokumente', ['liste' => $viele('Fax', 3), 'signatur' => ''])]);
check($t6->nichtUebernommen() === ['telefon'] && $t6->offen(['telefon', 'dokumente']) === ['telefon'] && in_array('Fax 3', array_column($t6->laden()['liste'], 'titel'), true), 'zu viel: nichts halb übernommen, das andere Modul schon');
check(str_contains((new Praxisherz\Core\TexteSeite($t6, 'x', 'Praxis', ['telefon', 'dokumente']))->seite('', '', false, null), 'ließen sich nicht übernehmen'), 'Hinweis auf der Seite');
// „Rückgängig“ nach dem Verschicken: Vorgabe 10 Sekunden, nur angebotene Zeiten, geht mit an die Module
$envR = new Env(); $tR = new Texte($envR->db);
check($tR->laden()['rueck'] === 10 && $tR->paket('P')['rueck'] === 10, 'Vorgabe');
$ohneV = new PraxisherzModul('kasse', [], $envR->dir . '/keine');
check($ohneV->rueckSekunden() === 10 && $ohneV->rueckWarten() === 17 && Praxisherz\Core\Verzeichnis::rueckSekunden() === 10, 'Modulhilfe und Verzeichnis: dieselbe Vorgabe');
// Andere Texte ändern speichert die Vorgabe nicht mit (sonst bliebe sie bei jeder späteren Änderung stehen); eine Wahl bleibt
$tR->signaturSpeichern('Ihre Praxis'); $roh = static fn(): array => json_decode((string)$envR->db->setting('praxis.texte'), true);
check(!array_key_exists('rueck', $roh()), 'Vorgabe nicht mitgespeichert');
$tR->rueckSpeichern('5'); $tR->signaturSpeichern('Ihr Team');
check($roh()['rueck'] === 5 && $tR->laden()['rueck'] === 5, 'Wahl von 5 Sekunden bleibt');
// Datenbank Version 10: die früher mitgespeicherte Vorgabe 5 fällt weg, ausdrücklich gewählt (steht auch im Verzeichnis) bleibt sie
Praxisherz\Core\Verzeichnis::$ordner = $envR->dir . '/patienten'; Praxisherz\Core\Verzeichnis::zuruecksetzen();
$alt = static function () use ($envR): void { $envR->db->query('PRAGMA user_version=9'); $envR->db->migrate(); };
$alt(); check($tR->laden()['rueck'] === 10 && $tR->laden()['signatur'] === 'Ihr Team', 'nie gewählt: neue Vorgabe');
$tR->rueckSpeichern('5'); Praxisherz\Core\Verzeichnis::rueckMerken(5); $alt(); check($tR->laden()['rueck'] === 5, 'gewählt: bleibt');
$gut = Praxisherz\Core\Verzeichnis::$ordner; Praxisherz\Core\Verzeichnis::$ordner = $envR->dir . '/kaputt'; mkdir($envR->dir . '/kaputt'); file_put_contents($envR->dir . '/kaputt/patienten.sqlite', str_repeat('keine Datenbank ', 99)); Praxisherz\Core\Verzeichnis::zuruecksetzen();
$alt(); check($tR->laden()['rueck'] === 5, 'Verzeichnis nicht lesbar: Basis startet trotzdem, Zeit bleibt'); Praxisherz\Core\Verzeichnis::$ordner = $gut; Praxisherz\Core\Verzeichnis::zuruecksetzen();
$tR->rueckSpeichern('20'); $alt(); check($tR->laden()['rueck'] === 20, 'andere Wahl bleibt');
$tR->rueckSpeichern('0');
check($tR->paket('P')['rueck'] === 0 && str_contains((new Praxisherz\Core\TexteSeite($tR, 'x', 'Praxis', []))->seite('', '', false, null), '<option value="0" selected>Aus'), 'ausgeschaltet');
foreach (['7', '-3', 'x', '99'] as $falsch) { try { $tR->rueckSpeichern($falsch); check(false, "angenommen: $falsch"); } catch (Praxisherz\Core\Problem) {} }
// Modul noch nicht übernommen (altes Modul oder Übernahme steht aus): Hinweis, Texte und Signatur gesperrt; Begleittexte bleiben änderbar
$env7 = new Env(); $t7 = new Texte($env7->db);
$s7 = static fn(array $module): string => (new Praxisherz\Core\TexteSeite($t7, 'x', 'Praxis', $module))->seite('', '', false, null);
check(str_contains($s7(['telefon', 'karte']), 'Die bisherigen Texte aus Telefon sind noch nicht hier') && !str_contains($s7(['telefon']), 'data-tx-ordnen') && !str_contains($s7(['telefon']), '<button class="primary tx-speichern">'), 'wartendes Modul sperrt');
$ohneAdmin = (new Praxisherz\Core\TexteSeite($t7, 'x', 'Praxis', ['telefon'], '', false))->seite('', '', false, null);
check(str_contains($s7(['telefon']), 'href="/verwaltung/module"') && str_contains($ohneAdmin, 'den Admin fragen') && !str_contains($ohneAdmin, '/verwaltung/module'), 'Verweis auf die Module nur für Admins');
check(!str_contains($s7(['karte', 'kasse']), 'data-tx-wartet') && str_contains($s7(['kasse']), '<button class="primary tx-speichern">') && $t6->wartend(['telefon', 'dokumente']) === [], 'ohne Telefon und Dokumente nichts gesperrt; gescheiterte Übernahme sperrt nicht (dort muss man kürzen können)');
$wirft(fn() => $t5->festSpeichern('fragebogen_sms', '', '{{link}} ' . str_repeat('a', 250)), 'Einladung mit längstem Link zu lang', 'Zeichen kürzen');
$wirft(fn() => $t5->festSpeichern('fragebogen_sms', '', '{{link}} und {{link}}'), 'Link zweimal', 'nur einmal');
$t5->festSpeichern('fragebogen_sms', '', '{{link}} ' . str_repeat('a', 190));

// --- Verteilen ---
check($t->verteilen($con, 'Praxis Beispiel', 'Tel. 030 000000 · praxis@example.org'), 'verteilt');
$a = req_v($env);
check($a['action'] === 'texte' && $a['daten']['praxis'] === ['name' => 'Praxis Beispiel', 'telefon' => '030 000000'] && $a['daten']['signatur'] === "Mit freundlichen Grüßen\nPraxis Beispiel" && strlen($a['daten']['stand']) === 32, 'Auftrag an den Dienst');
check(!$t->verteilen($con, 'Praxis Beispiel', 'Tel. 030 000000 · praxis@example.org') && !$t->veraltet($a['daten']['stand']) && $t->veraltet('x'), 'unverändert: kein zweiter Auftrag');
$paket = $a['daten'];

// --- Modulhilfe ---
mkdir($env->dir . '/modul');
$modul = static function (array $server = []) use ($env): PraxisherzModul { return new PraxisherzModul('telefon', $server, $env->dir . '/modul'); };
check(count($modul()->texte('sms')) === 11 && count($modul()->texte('fax', 'dokumente')) === 6 && $modul()->texte('fax') === [] && !$modul()->texteUebernommen(), 'ohne Verbindung die mitgelieferten');
check($modul()->signatur() === "Mit freundlichen Grüßen\nIhr Praxisteam", 'Signatur ohne Praxis');
file_put_contents($env->dir . '/modul/telefon.json', json_encode(['texte' => ['signatur' => 'Ihr Team', 'uebernommen' => ['telefon'], 'fest' => ['fragebogen_sms' => ['betreff' => '', 'text' => 'Los: {{link}} {{praxis}}']]] + $paket]));
$m = $modul();
check($m->texteUebernommen() && $m->signatur() === 'Ihr Team' && $m->festerText('fragebogen_sms', ['link' => 'https://example.org/f/1'])['text'] === 'Los: https://example.org/f/1 Praxis Beispiel', 'aus der Verbindung, Praxisname auch im Hintergrund');
check($m->textEinsetzen('{{anrede}}, am {{datum}}{{praxis_telefon_satz}} , {{medikamente}}.', ['anrede' => 'Guten Tag {{praxis}}']) === 'Guten Tag {{praxis}}, am ' . date('d.m.Y') . ' (030 000000).', 'ein Durchgang, leere fallen weg: ' . $m->textEinsetzen('{{anrede}}, am {{datum}}{{praxis_telefon_satz}} , {{medikamente}}.', ['anrede' => 'Guten Tag {{praxis}}']));
check(str_contains($m->festerText('dokument_mail', ['anhang' => 'A', 'passwort' => 'P'])['text'], "unserer Praxis. A\n\nP\n\nBitte"), 'fester Text ohne eigenen: Vorgabe');
check(!str_contains($m->festerText('fragebogen_sms', ['link' => 'https://example.org/f/' . str_repeat('x', 280)])['text'], 'Los:'), 'eigener Text würde zu lang: Vorgabe statt abgeschnittenem Link');
check(!$m->darfTexte() && $modul(['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => [], 'basis' => ['texte']]))])->darfTexte(), 'Recht zum Ändern');
check(PraxisherzModul::texteAdresse('abcd1234') === '/verwaltung/texte?id=abcd1234' && PraxisherzModul::texteAdresse('neu', 'sms') === '/verwaltung/texte?weg=sms&neu=1' && PraxisherzModul::texteAdresse('signatur') === '/verwaltung/texte#signatur', 'Adressen');

// --- Anrede an Patienten: Frau/Herr nur, wenn sicher bekannt; sonst neutral ---
$an = static fn(array $p, bool $s = true): string => PraxisherzModul::anrede($p + ['vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-05', 'geschlecht' => 'female'], $s);
check($an([]) === 'Guten Tag Frau Beispiel' && $an(['geschlecht' => 'male']) === 'Guten Tag Herr Beispiel' && $an(['geburtsdatum' => '', 'geburt' => '1980-05-05']) === 'Guten Tag Frau Beispiel', 'Anrede: ' . $an([]));
foreach (['other', '', 'unknown', 'w'] as $g) check($an(['geschlecht' => $g]) === 'Guten Tag Eva Beispiel', "neutral bei „{$g}“");
check($an([], false) === 'Guten Tag Eva Beispiel' && $an(['geburtsdatum' => '']) === 'Guten Tag Eva Beispiel' && $an(['geburtsdatum' => '05.05.1980']) === 'Guten Tag Eva Beispiel', 'nicht sicher oder ohne Geburtsdatum: neutral');
check($an(['geburtsdatum' => date('Y-m-d', strtotime('-18 years +1 day'))]) === 'Guten Tag Eva Beispiel' && $an(['geburtsdatum' => date('Y-m-d', strtotime('-18 years'))]) === 'Guten Tag Frau Beispiel', 'Minderjährige neutral');
check($an(['nachname' => '']) === 'Guten Tag Eva' && PraxisherzModul::anrede([]) === 'Guten Tag', 'ohne Namen');
$vz = $env->dir . '/verzeichnis'; mkdir($vz);
$z = Praxisherz\Core\Verzeichnis::class; $z::$ordner = $vz; $z::$nurLesen = false; $z::zuruecksetzen();
$z::speichern(0, ['vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '05.05.1980', 'nummer' => '812', 'geschlecht' => 'female'], 'patient', 'Test');
$z::zuruecksetzen(); PraxisherzPatienten::$ordner = $vz;
check(PraxisherzModul::anrede(['vorname' => 'Eva', 'nachname' => 'Beispiel', 'nummer' => '812']) === 'Guten Tag Frau Beispiel', 'mit Patientennummer aus dem Verzeichnis ergänzt');
check(PraxisherzModul::anrede(['vorname' => 'Eva', 'nachname' => 'Beispiel']) === 'Guten Tag Eva Beispiel' && PraxisherzModul::anrede(['vorname' => 'Otto', 'nachname' => 'Anders', 'nummer' => '812']) === 'Guten Tag Otto Anders'
    && $an(['nummer' => '812', 'geburtsdatum' => '1981-01-01', 'geschlecht' => '']) === 'Guten Tag Eva Beispiel', 'ohne Nummer oder andere Person: nicht ergänzt');
$eva = ['vorname' => 'Eva', 'nachname' => 'Beispiel'];
check(PraxisherzModul::selbst('Beispiel, Dr. Eva', $eva) && !PraxisherzModul::selbst('Otto Beispiel', $eva) && !PraxisherzModul::selbst('Beispiel', $eva) && !PraxisherzModul::selbst('E. Beispiel', $eva) && !PraxisherzModul::selbst('', $eva), 'Absender ist der Patient selbst');
PraxisherzPatienten::$ordner = $env->dir . '/keins';
// Nachrichten mit Link oder Passwort nennen keinen Namen – auch nicht auf Wunsch
foreach (Texte::FEST as $id => $f) {
    check(!array_intersect(['anrede', 'vorname', 'nachname'], array_keys($f['platzhalter'])) && !preg_match('/\{\{(anrede|vorname|nachname)\}\}/', $f['betreff'] . $f['text']), "$id nennt keinen Namen");
    $wirft(fn() => $t->festSpeichern($id, $f['betreff'], '{{anrede}}, ' . $f['text']), "$id mit Anrede", 'aus Datenschutz');
}

// --- Recht: wer bisher durfte, darf weiter ---
$env5 = new Env();
[$uA] = $env5->user('anna'); [$uB] = $env5->user('berta'); [$uC] = $env5->user('carla');
$env5->db->store('benutzer.gruppen', (string)json_encode(['MFA' => ['admin' => [], 'rechte' => ['telefon:vorgaenge']], 'Azubi' => ['admin' => [], 'rechte' => ['telefon:anrufe']], 'Leitung' => ['admin' => ['dokumente'], 'rechte' => []]]));
$env5->db->query("INSERT INTO user_overrides(user_id,perm,allow) VALUES(?,'telefon:vorgaenge',1),(?,'telefon:vorgaenge',0),(?,'telefon:anrufe',1)", [$uA, $uB, $uC]);
$env5->db->query('PRAGMA user_version=8');
(new Database($env5->dir))->migrate();
$g = json_decode((string)$env5->db->setting('benutzer.gruppen'), true);
check(in_array('core:texte', $g['MFA']['rechte'], true) && !in_array('core:texte', $g['Azubi']['rechte'], true) && in_array('core:texte', $g['Leitung']['rechte'], true), 'Gruppen');
$o = array_column($env5->db->query("SELECT user_id, allow FROM user_overrides WHERE perm='core:texte'")->fetchAll(), 'allow', 'user_id');
check($o == [$uA => 1, $uB => 0], 'Einzelrechte: ' . json_encode($o));

// --- Seite ---
check(Ziele::adresse('texte') === '/verwaltung/texte' && Ziele::darf('texte', false, ['texte']) && !Ziele::darf('texte', false, ['zeiten']), 'Ziel');
$env6 = new Env();
[$b] = admin_browser($env6);
$s = $b->get('/verwaltung/texte');
check($s->status === 200 && str_contains($s->body, 'data-tx-ordnen="/verwaltung/texte"') && str_contains($s->body, 'E-Rezept auf der Karte') && str_contains($s->body, 'id="signatur"') && str_contains($s->body, 'name="aktion" value="speichern"'), 'Seite: ' . $s->status);
check(str_contains($b->get('/verwaltung/texte?weg=fax')->body, 'Medikation wie bisher') && !str_contains($b->get('/verwaltung/texte?weg=fax')->body, 'E-Rezept auf der Karte'), 'Filter');
check(str_contains($b->get('/')->body, 'href="/verwaltung/texte"'), 'Seitenleiste');
$r = $b->post('/verwaltung/texte', ['aktion' => 'speichern', 'id' => '', 'weg' => 'sms', 'titel' => 'Impfung', 'text' => 'Bitte Impfpass mitbringen.', 'wege' => ['sms'], 'orte' => ['karte'], 'art' => 'alle']);
check($r->status === 303 && preg_match('#^/verwaltung/texte\?weg=sms&id=([0-9a-f]{8})$#', (string)$r->header('Location'), $mm) === 1, 'gespeichert: ' . $r->header('Location'));
check(str_contains($b->get((string)$r->header('Location'))->body, 'Gespeichert.'), 'Meldung');
$r = $b->post('/verwaltung/texte', ['aktion' => 'speichern', 'id' => '', 'titel' => 'Zu lang', 'text' => str_repeat('b', 400), 'wege' => ['sms'], 'orte' => ['karte']]);
check($r->status === 422 && str_contains($r->body, 'höchstens 320') && str_contains($r->body, str_repeat('b', 400)) && str_contains($r->body, 'value="Zu lang"'), 'Fehler: Eingaben bleiben');
$r = $b->post('/verwaltung/texte', ['aktion' => 'ordnen', 'ids' => [$mm[1], 'm0000001']]);
check($r->status === 200 && json_decode($r->body, true) === ['ok' => true] && (new Texte($env6->db))->laden()['liste'][0]['id'] === $mm[1], 'Reihenfolge');
check($b->post('/verwaltung/texte', ['aktion' => 'loeschen', 'id' => $mm[1]])->status === 303 && (new Texte($env6->db))->eins($mm[1]) === null, 'löschen');
$b->post('/verwaltung/texte', ['aktion' => 'signatur', 'signatur' => "Ihr Team\nPraxis Beispiel"]);
check((new Texte($env6->db))->laden()['signatur'] === "Ihr Team\nPraxis Beispiel", 'Signatur');
echo "texte: alle grün\n";
