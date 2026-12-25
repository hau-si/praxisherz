<?php
declare(strict_types=1);
// Heim am Patienten (Praxis → Verzeichnis): Heim, Wohnbereich, Zimmer und Anschrift, Bewohner, Zeile und Vorschlag der Patientenkarte. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Request, Verzeichnis, Web};

function wirft(callable $f, string $msg, string $teil): void {
    try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $teil), "$msg: " . $e->getMessage()); return; }
    check(false, "$msg: keine Ausnahme");
}
$env = new Env();
Verzeichnis::$ordner = tmpdir() . '/patienten';
Verzeichnis::zuruecksetzen();
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$heimForm = ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '030 5550199', 'email_fest' => '', 'kim' => '', 'anschrift' => "Parkweg 1\r\n\r\n12345  Musterstadt "];
$heim = Verzeichnis::speichern(0, $heimForm, 'fest', 'Anna');
$wbZ = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich Zwiesel', 'kurz' => '', 'telefon' => '030 5550120', 'fax' => '030 5550129'], 'Anna');
$wbA = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich Arber', 'kurz' => 'WB Arber', 'telefon' => '', 'fax' => ''], 'Anna');
$zwei = Verzeichnis::speichern(0, ['name' => 'Haus am See', 'telefon' => '030 7770100', 'symbol' => ''], 'fest', 'Anna');
$wbS = Verzeichnis::bereichSpeichern($zwei, 0, ['name' => 'Station 1', 'telefon' => '030 7770110'], 'Anna');
check(Verzeichnis::eintrag($heim)['anschrift'] === "Parkweg 1\n12345  Musterstadt", 'Anschrift mehrzeilig, ohne leere Zeilen');
check(array_column(Verzeichnis::heime(), 'name') === ['Seniorenheim Beispiel', 'Haus am See'] && array_column(Verzeichnis::heime()[0]['bereiche'], 'bid') === [$wbZ, $wbA], 'Pflegeheime zuerst, mit ihren Bereichen');

// ---- Datei der Fassung 9: neue Spalten, alles andere bleibt ----
$maxF = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1940', 'tel' => ['030 1234567']];
$max = Verzeichnis::speichern(0, $maxF, 'patient', 'Test');
$alt = new PDO('sqlite:' . Verzeichnis::datei());
$alt->exec('DROP INDEX patienten_heim');
foreach (['anschrift', 'heim', 'heim_bereich', 'zimmer'] as $sp) $alt->exec("ALTER TABLE patienten DROP COLUMN $sp");
$alt->exec('PRAGMA user_version = 9'); $alt = null;
Verzeichnis::zuruecksetzen(); Verzeichnis::$nurLesen = true;
check(!Verzeichnis::bereit(), 'Module lesen eine ältere Datei nicht');
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$e = Verzeichnis::eintrag($max);
check($e['nachname'] === 'Mustermann' && $e['telefone'] === ['030 1234567'] && (int)$e['heim'] === 0 && $e['zimmer'] === '' && Verzeichnis::heimVon($e) === null, 'umgestellt');
Verzeichnis::speichern($heim, $heimForm, 'fest', 'Anna');

// ---- Speichern: ein Haken, dann die Auswahl ----
$wohnt = static fn(int $h, int $b = 0, string $z = ''): array => ['heim_da' => '1', 'heimpatient' => '1', 'heim' => (string)$h, 'heim_bereich' => (string)$b, 'zimmer' => $z];
wirft(fn() => Verzeichnis::speichern($max, $maxF + $wohnt(0), 'patient', 'Test'), 'Haken ohne Heim', 'Bitte das Heim wählen');
wirft(fn() => Verzeichnis::speichern($max, $maxF + $wohnt($max), 'patient', 'Test'), 'Patient als Heim', 'Bitte das Heim wählen');
wirft(fn() => Verzeichnis::speichern($max, $maxF + $wohnt($heim, $wbS), 'patient', 'Test'), 'Bereich eines anderen Heims', 'gehört nicht zum gewählten Heim');
Verzeichnis::speichern($max, $maxF + ['anschrift' => 'Altweg 3'] + $wohnt($heim, $wbZ, str_repeat('2', 30)), 'patient', 'Test');
check(Verzeichnis::eintrag($max)['zimmer'] === str_repeat('2', 20), 'Zimmer höchstens 20 Zeichen');
Verzeichnis::speichern($max, $maxF + $wohnt($heim, $wbZ, '214'), 'patient', 'Test');
$h = Verzeichnis::heimVon(Verzeichnis::eintrag($max));
check($h['text'] === 'SH Beispiel · Wohnbereich Zwiesel · Zi. 214' && $h['rufe'] === [['nummer' => '030 5550120', 'art' => 'Wohnbereich'], ['nummer' => '030 5550100', 'art' => 'Heim']]
    && $h['fax'] === ['nummer' => '030 5550129', 'bid' => $wbZ] && Verzeichnis::anschriftVon(Verzeichnis::eintrag($max)) === "Parkweg 1\n12345  Musterstadt", 'Wohnbereich vor Heim, Anschrift des Heims: ' . json_encode($h));
check(Verzeichnis::eintrag($max)['anschrift'] === 'Altweg 3', 'eigene Anschrift bleibt gemerkt');
$v = implode(' | ', array_column(Verzeichnis::verlauf($max), 'text'));
check(str_contains($v, 'Heim') && !str_contains($v, 'Beispiel') && !str_contains($v, 'Zwiesel') && !str_contains($v, '214') && !str_contains($v, 'Altweg'), 'Verlauf ohne Inhalte: ' . $v);
Verzeichnis::speichern($max, $maxF, 'patient', 'Test');
check((int)Verzeichnis::eintrag($max)['heim'] === $heim && Verzeichnis::eintrag($max)['anschrift'] === 'Altweg 3', 'Aufrufe ohne die Felder lassen alles stehen');

// Formular von vorhin (dort noch kein Heim, nichts daran geändert): nimmt das inzwischen eingetragene nicht wieder weg
Verzeichnis::speichern($max, $maxF + ['heim_da' => '1', 'vorher_heim' => '0|0|', 'heim' => (string)$heim, 'anschrift' => 'Altweg 3'], 'patient', 'Test');
check((int)Verzeichnis::eintrag($max)['heim'] === $heim && Verzeichnis::eintrag($max)['zimmer'] === '214', 'älteres Formular ohne Änderung lässt das Heim stehen');

// ---- Heim ändern: Verweise bleiben, die Anzeige stimmt von selbst ----
Verzeichnis::speichern($heim, ['name' => 'Seniorenheim Muster', 'kurz' => ''] + $heimForm, 'fest', 'Anna');
Verzeichnis::bereichSpeichern($heim, $wbZ, ['name' => 'Wohnbereich Zwiesel', 'kurz' => 'WB Zwiesel', 'telefon' => '030 5550120', 'fax' => ''], 'Anna');
$h = Verzeichnis::heimVon(Verzeichnis::eintrag($max));
check($h['bid'] === $wbZ && $h['text'] === 'Seniorenheim Muster · WB Zwiesel · Zi. 214' && $h['fax']['nummer'] === '030 5550199' && $h['fax']['bid'] !== $wbZ, 'umbenannt; ohne Fax am Wohnbereich gilt das des Heims');
Verzeichnis::speichern($heim, ['name' => 'Seniorenheim Beispiel', 'tel' => ['030 5550100', '030 5550121'], 'tel_art' => ['', 'Wohnbereich Zwiesel']], 'fest', 'Anna');       // alte Form
check(Verzeichnis::heimVon(Verzeichnis::eintrag($max))['bereich'] === 'Wohnbereich Zwiesel', 'alte Form mit Nummern: gleicher Bereich, gleicher Verweis');
Verzeichnis::speichern($heim, ['name' => 'Seniorenheim Beispiel', 'tel' => ['030 5550100', '030 5550131', '030 5550121'], 'tel_art' => ['', 'Neuer Bereich', 'Wohnbereich Zwiesel']], 'fest', 'Anna');
check(Verzeichnis::heimVon(Verzeichnis::eintrag($max))['bereich'] === 'Wohnbereich Zwiesel' && count(Verzeichnis::eintrag($heim)['bereiche']) === 2, 'neuer Bereich vor einem vorhandenen nimmt ihm nicht die Kennung');
Verzeichnis::bereichLoeschen($heim, (int)Verzeichnis::eintrag($heim)['bereiche'][0]['bid'], 'Anna');
Verzeichnis::speichern($heim, $heimForm, 'fest', 'Anna');
$wbA = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich Arber', 'telefon' => '030 5550130'], 'Anna');

// ---- Bewohner: nach Wohnbereich, Zimmer (2 vor 10) und Namen ----
foreach ([['4801', 'Berta', $wbZ, '10'], ['4802', 'Carl', $wbZ, '2'], ['4803', 'Dora', $wbA, '1'], ['4804', 'Emil', 0, '']] as [$nr, $vor, $b, $zi])
    Verzeichnis::heimSetzen(Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => 'Muster' . $vor, 'geburt' => '02.02.1935'], 'patient', 'Test'), $heim, $b, $zi, 'Anna');
check(array_column(Verzeichnis::bewohner($heim), 'vorname') === ['Carl', 'Berta', 'Max', 'Dora', 'Emil'], 'Reihenfolge: ' . json_encode(array_column(Verzeichnis::bewohner($heim), 'vorname')));
check(Verzeichnis::zahlen()['heim'] === 5 && count(Verzeichnis::liste('patient', '', '', 200, 'heim')) === 5 && Verzeichnis::bewohner($zwei) === [] && Verzeichnis::bewohner(0) === [], 'Filter „Heimpatienten“');
wirft(fn() => Verzeichnis::heimSetzen($max, $zwei, 0, '', 'Anna'), 'schon in einem anderen Heim', 'schon in einem anderen Heim');

// ---- Liste aus T2med: Heim bleibt, außer die Nummer gehört jetzt jemand anderem ----
$liste = static function (string $zeile): void { Verzeichnis::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat)\n$zeile\n"); Verzeichnis::abgleich(true, 't2med'); };
$liste('4711;Max;Mustermann-Neu;01.04.1940;030 1234568');
check(Verzeichnis::eintrag($max)['nachname'] === 'Mustermann-Neu' && Verzeichnis::eintrag($max)['zimmer'] === '214' && Verzeichnis::eintrag($max)['anschrift'] === 'Altweg 3', 'Einlesen lässt Heim und Anschrift stehen');
$carl = (int)Verzeichnis::nachPatientennummer('4802')['rid'];
$liste('4802;Ganz;Anders;09.09.1999;030 1234569');
$ganz = Verzeichnis::nachPatientennummer('4802');          // neuer Eintrag, der frühere ist weg (tests/php/andere_person.php)
check(Verzeichnis::eintrag($carl) === null && $ganz['nachname'] === 'Anders' && (int)$ganz['heim'] === 0 && $ganz['zimmer'] === '', 'andere Person hinter der Nummer: Heim gilt nicht weiter');

// ---- Löschen: nur der Verweis verschwindet ----
$dora = (int)Verzeichnis::nachPatientennummer('4803')['rid'];
Verzeichnis::bereichLoeschen($heim, $wbA, 'Anna');
$d = Verzeichnis::eintrag($dora);
check((int)$d['heim'] === $heim && (int)$d['heim_bereich'] === 0 && $d['zimmer'] === '1' && str_contains(Verzeichnis::verlauf($dora)[0]['text'], 'Wohnbereich entfernt'), 'Bereich gelöscht: Heim bleibt');

// ---- Seite ----
[$b] = admin_browser($env);
$p = '/verwaltung/patienten';
$s = $b->get("$p?id=$max")->body;
check(str_contains($s, 'name="wohnform" value="heim" checked') && str_contains($s, '<option value="' . $heim . '" selected>') && str_contains($s, 'value="' . $wbZ . '" selected') && str_contains($s, 'name="zimmer" value="214"')
    && str_contains($s, '<optgroup label="Andere feste Einträge">') && str_contains($s, 'Heim anlegen') && !preg_match('/style="|onclick=/', $s), 'Heimpatient: alles offen und gewählt');
$s = $b->get("$p?neu=1")->body;
check(str_contains($s, 'name="wohnform" value="heim">') && !preg_match('/name="wohnform" value="\w+" checked/', $s) && str_contains($s, '<option value="' . $heim . '" selected>'), 'neuer Patient: keine Wohnform gewählt, das einzige Pflegeheim vorgewählt');
$form = ['aktion' => 'speichern', 'art' => 'patient', 'rid' => (string)$max, 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.04.1940', 'nummer' => '4711', 'heim_da' => '1', 'anschrift' => 'Altweg 3'];
$r = $b->post($p, $form + ['wohnform' => 'heim', 'heim' => '0', 'zimmer' => '7']);
check($r->status === 422 && str_contains($r->body, 'class="error"') && str_contains($r->body, 'Bitte das Heim wählen') && Verzeichnis::eintrag($max)['zimmer'] === '214', 'Pflegeheim ohne Heim: Meldung, nichts gespeichert');
$r = $b->post($p, $form + ['wohnform' => 'wohnung']);
check($r->status === 303 && (int)Verzeichnis::eintrag($max)['heim'] === 0 && Verzeichnis::eintrag($max)['zimmer'] === '' && Verzeichnis::anschriftVon(Verzeichnis::eintrag($max)) === 'Altweg 3', 'andere Wohnform: Verknüpfung gelöst, eigene Anschrift gilt wieder');
$s = $b->get("$p?art=fest&id=$heim")->body;
check(str_contains($s, 'id="bewohner"') && str_contains($s, 'MusterBerta, Berta') && str_contains($s, 'Wohnbereich Zwiesel · Zi. 10') && str_contains($s, 'data-vz-bsuche') && str_contains($s, "Parkweg 1\n12345"), 'Eintrag des Heims: Anschrift, Bewohner, Suche');
check(!str_contains($b->get("$p?art=fest&id=$zwei")->body, 'id="bewohner"') && str_contains($b->get("$p?art=fest&neu=1&symbol=pflegeheim")->body, 'value="pflegeheim" checked'), 'Apotheke & Co. ohne Bewohner; „Heim anlegen“ wählt das Symbol vor');
$r = $b->post($p, ['aktion' => 'bewohner', 'art' => 'fest', 'rid' => (string)$heim, 'patient' => (string)$max, 'heim_bereich' => (string)$wbZ, 'zimmer' => '3']);
check($r->status === 303 && (string)$r->header('Location') === "$p?art=fest&id=$heim#bewohner" && Verzeichnis::heimVon(Verzeichnis::eintrag($max))['zimmer'] === '3', 'Bewohner hinzugefügt, nichts über ihn in der Adresse');
$r = $b->post($p, ['aktion' => 'bewohner', 'art' => 'fest', 'rid' => (string)$heim, 'patient' => '', 'zimmer' => '3']);
check($r->status === 422 && str_contains($r->body, 'aus der Liste wählen'), 'ohne Patient: Meldung');
$s = $b->get("$p?filter=heim")->body;
check(str_contains($s, 'Heimpatienten 4') && str_contains($s, 'SH Beispiel · Wohnbereich Zwiesel · Zi. 3'), 'Liste der Heimpatienten');

// ---- Patientenkarte: Zeile und Vorschlag (nur auf Klick, nur mit Recht) ----
$frage = static fn(array $j): array => json_decode($b->defaultWeb()->handle(new Request('POST', '/patienten/karte', [], [], [Auth::COOKIE => $b->cookie],
    ['host' => $b->host, 'origin' => 'https://' . $b->host, 'user-agent' => 'Test', 'content-type' => 'application/json'], $b->ip,
    json_encode($j + ['modul' => 'core', 'csrf' => Web::moduleCsrf($b->csrf, 'core'), 'patient' => ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1940-04-01']])))->body, true);
check($frage([])['verzeichnis']['heim'] === ['text' => 'SH Beispiel · Wohnbereich Zwiesel · Zi. 3', 'link' => "$p?art=fest&id=$heim"], 'Zeile der Karte');
check(isset($frage(['aktion' => 'heim', 'heim' => $zwei])['error']) && Verzeichnis::heimVon(Verzeichnis::eintrag($max))['rid'] === $heim, 'ein eingetragenes Heim ersetzt der Vorschlag nie');
$b->post($p, $form);
check($frage([])['verzeichnis']['heim'] === null && isset($frage(['aktion' => 'heim', 'heim' => $heim, 'bereich' => $wbS])['error']), 'ohne Heim; fremder Bereich abgelehnt');
$j = $frage(['aktion' => 'heim', 'heim' => $heim, 'bereich' => $wbZ]);
check($j['ok'] && $j['verzeichnis']['heim']['text'] === 'SH Beispiel · Wohnbereich Zwiesel', 'Vorschlag übernommen');

Verzeichnis::entfernen($heim, 'Anna');
$e = Verzeichnis::eintrag($max);
check($e !== null && (int)$e['heim'] === 0 && (int)$e['heim_bereich'] === 0 && Verzeichnis::zahlen()['heim'] === 0 && str_contains(Verzeichnis::verlauf($max)[0]['text'], 'Heim entfernt') && !str_contains(Verzeichnis::verlauf($max)[0]['text'], 'Beispiel'), 'Heim gelöscht: Patienten bleiben, Vermerk ohne Namen');
echo "Heim am Patienten in Ordnung.\n";
