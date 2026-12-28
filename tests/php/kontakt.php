<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Wohin Nachrichten an Patienten gehen und was sie nennen dürfen: hinterlegte Nummern und Adressen (Verzeichnis::seineNummer, seineAdresse), Sperre gegen
// Nummern aus Anliegen, Liste der früher von selbst übernommenen, Einstellung „Was Nachrichten nennen dürfen“. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{Connections, Texte, Verzeichnis};

function wirft(callable $f, string $msg): void { try { $f(); } catch (InvalidArgumentException) { return; } check(false, "$msg: keine Ausnahme"); }
$dir = tmpdir();
Verzeichnis::$ordner = $dir . '/patienten';
Verzeichnis::$meldungen = $dir . '/spool';
mkdir(Verzeichnis::$meldungen, 0770);
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$p = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
$rid = Verzeichnis::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'nummer' => '4711', 'handy' => '0170 1111111', 'email' => 'max@example.org', 'tel' => ['030 7654321']], 'patient', 'Test');
$ohne = Verzeichnis::speichern(0, ['vorname' => 'Pia', 'nachname' => 'Beispiel', 'geburt' => '02.05.1980', 'nummer' => '4712'], 'patient', 'Test');
$pia = ['nummer' => '4712', 'vorname' => 'Pia', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-02'];
$m = static fn(array $wer, array $mehr, string $modul = 'telefon'): string => Verzeichnis::melden(['format' => 1, 'patient' => $wer] + $mehr, $modul);
$e = static fn(int $rid): array => (array)Verzeichnis::eintrag($rid);

// ---- von Hand eingetragen = hinterlegt; verglichen wird die Nummer, an die gesendet wird ----
check(Verzeichnis::seineNummer($e($rid), '+49 170 1111111') && Verzeichnis::seineNummer($e($rid), '7654321') && Verzeichnis::seineNummer(['rid' => $rid], '01701111111') && Verzeichnis::seineAdresse($e($rid), 'MAX@example.org'), 'von Hand eingetragen');
check(!Verzeichnis::seineNummer($e($rid), '0170 2222222') && !Verzeichnis::seineNummer(null, '0170 1111111') && !Verzeichnis::seineNummer($e($rid), '') && !Verzeichnis::seineAdresse($e($rid), 'fremd@example.org') && !Verzeichnis::seineNummer($e($ohne), '0170 1111111'), 'andere Nummer, ohne Eintrag, leer');

// ---- Sperre: eine Handynummer aus einem Anliegen kommt nie von selbst ----
check($m($p, ['handy' => '+491702222222', 'wer' => 'Modul Telefon (Anliegen)']) === 'ungeprueft' && $e($rid)['handy'] === '+491701111111', 'ersetzt keine vorhandene');
check($m($pia, ['handy' => '+491702222222', 'wer' => 'Modul Telefon (Anliegen)']) === 'ungeprueft' && $e($ohne)['handy'] === '', 'kommt auch nicht neu dazu');
check($m($pia, ['handy' => '+491702222222'], 'homepage') === 'ungeprueft', 'dasselbe aus der Homepage');
$tel = Verzeichnis::speichern(0, ['vorname' => 'Tom', 'nachname' => 'Muster', 'geburt' => '03.06.1960', 'nummer' => '4713', 'tel' => ['0170 3333333']], 'patient', 'Test');
$tom = ['nummer' => '4713', 'vorname' => 'Tom', 'nachname' => 'Muster', 'geburtsdatum' => '1960-06-03'];
check($m($tom, ['handy' => '+491703333333']) === 'ok' && $e($tel)['handy'] === '+491703333333' && Verzeichnis::seineNummer($e($tel), '0170 3333333'), 'Ausnahme: dieselbe Nummer ist schon seine Telefonnummer');
check($m($tom, ['handy' => '+491704444444']) === 'ungeprueft', 'eine andere danach nicht');
// Ältere Module: der Klick „beim Patienten speichern“ schickt die Nummer auch als Telefonnummer
check($m($pia, ['telefon' => '0170 2222222', 'handy' => '+491702222222', 'wer' => 'Carla Muster']) === 'ok' && $e($ohne)['handy'] === '+491702222222' && Verzeichnis::seineNummer($e($ohne), '0170 2222222'), 'Klick eines älteren Moduls gilt weiter');
// Vom Team angesehen und bestätigt: ersetzt
check($m($p, ['handy' => '+491705555555', 'kontakt_bestaetigt' => true, 'wer' => 'Carla Muster']) === 'ok' && $e($rid)['handy'] === '+491705555555' && Verzeichnis::seineNummer($e($rid), '0170 5555555') && !Verzeichnis::seineNummer($e($rid), '0170 1111111'), 'bestätigt ersetzt');
check(Verzeichnis::herkunft($e($rid))['handy'][2] === 'bestaetigt', 'Herkunft nennt die Bestätigung');

// ---- Fragebogen: steht da, gilt aber erst nach einem Blick des Teams ----
check($m($p, ['handy' => '+491706666666', 'email' => 'neu@example.org'], 'fragebogen') === 'ok' && !Verzeichnis::seineNummer($e($rid), '0170 6666666') && !Verzeichnis::seineAdresse($e($rid), 'neu@example.org'), 'aus dem Fragebogen nicht hinterlegt');
check($m($p, ['email' => 'neu@example.org', 'kontakt_bestaetigt' => true]) === 'ok' && Verzeichnis::seineAdresse($e($rid), 'neu@example.org'), 'Adresse am Anliegen bestätigt');
check($m($p, ['email' => 'neu@example.org', 'kontakt_bestaetigt' => true]) === 'gleich', 'noch einmal: nichts Neues');
wirft(fn() => Verzeichnis::kontaktBestaetigen($rid, 'handy', '+491701111111', 'Anna'), 'inzwischen etwas anderes');
Verzeichnis::kontaktBestaetigen($rid, 'handy', '+491706666666', 'Anna');
check(Verzeichnis::seineNummer($e($rid), '0170 6666666') && Verzeichnis::verlauf($rid)[0]['text'] === 'Handynummer bestätigt' && Verzeichnis::verlauf($rid)[0]['wer'] === 'Anna' && !str_contains(json_encode(Verzeichnis::verlauf($rid)), '6666666'), 'am Eintrag bestätigt, Verlauf ohne Nummer');
// Steht so in T2med
$m($p, ['handy' => '+491707777777'], 'fragebogen');
check(!Verzeichnis::seineNummer($e($rid), '0170 7777777'), 'neue Nummer aus dem Fragebogen wieder offen');
$m($p, ['t2med' => ['steht' => ['handy' => ['0170 7777777']]]], 'kasse');
check(Verzeichnis::seineNummer($e($rid), '0170 7777777'), 'steht nachweislich in T2med');
$m($p, ['handy' => '+491708888888'], 'fragebogen');
$offen = array_column(Verzeichnis::t2medOffen($e($rid)), 'kennung', 'feld')['handy'];
Verzeichnis::t2medSetzen($rid, 'handy', $offen, 'nein', 'Anna'); check(!Verzeichnis::seineNummer($e($rid), '0170 8888888'), '„Nein“ bestätigt nichts');
Verzeichnis::t2medSetzen($rid, 'handy', $offen, 'erledigt', 'Anna'); check(Verzeichnis::seineNummer($e($rid), '0170 8888888'), 'von Hand in T2med eingetragen');
// Angaben eines Aufrufs aus T2med gelten, egal welches Modul sie meldet
check(Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => '4714', 'vorname' => 'Ute', 'nachname' => 'Probe', 'geburtsdatum' => '1955-01-01'], 'anlegen' => true, 'nur_nummer' => true, 'handy' => '0170 9999999'], 'telefon') === 'neu'
    && Verzeichnis::seineNummer(Verzeichnis::nachPatientennummer('4714'), '0170 9999999'), 'Aufruf aus T2med');

// ---- Heim und entzogene Auskunft: nie seine ----
Verzeichnis::speichern(0, ['name' => 'Haus Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '0171 5550100', 'email_fest' => 'info@heim.example.org'], 'fest', 'Test');
$heim = Verzeichnis::speichern(0, ['vorname' => 'Eva', 'nachname' => 'Heim', 'geburt' => '01.01.1930', 'nummer' => '4715', 'handy' => '0171 5550100', 'email' => 'info@heim.example.org'], 'patient', 'Test');
check(!Verzeichnis::seineNummer($e($heim), '0171 5550100') && !Verzeichnis::seineAdresse($e($heim), 'info@heim.example.org'), 'Nummer und Adresse des Heims');
$ap = Verzeichnis::auskunftSpeichern($tel, 0, ['name' => 'Anna Muster', 'art' => 'andere', 'art_text' => 'Nachbarin', 'umfang' => 'alles', 'telefon' => '0170 3333333'], 'Test');
check(Verzeichnis::seineNummer($e($tel), '0170 3333333'), 'gemeinsames Handy mit einer Auskunftsperson');
Verzeichnis::auskunftWiderrufen($tel, $ap, 'Test'); check(!Verzeichnis::seineNummer($e($tel), '0170 3333333'), 'Auskunft entzogen');

// ---- Liste der früher von selbst übernommenen Nummern ----
$pdo = new PDO('sqlite:' . Verzeichnis::datei());
$pdo->prepare('UPDATE patienten SET handy = ?, herkunft = ? WHERE rid = ?')->execute(['+491601234567', json_encode(['handy' => ['telefon', strtotime('2026-12-20 10:00')]]), $rid]);
$pdo->exec("UPDATE patienten SET handy = '' WHERE rid = $tel");      // dort ist die Auskunft entzogen (oben)
check(array_column(Verzeichnis::vonSelbst(), 'handy', 'rid') === [$rid => '+491601234567'], 'früher von selbst übernommen: ' . json_encode(Verzeichnis::vonSelbst()));

// ---- Modulhilfe: dieselbe Regel; eine eben bestätigte Nummer zählt, bevor der Dienst sie übernommen hat ----
PraxisherzPatienten::$ordner = Verzeichnis::$ordner; PraxisherzPatienten::$meldungen = Verzeichnis::$meldungen;
check(!PraxisherzPatienten::seine($e($rid), '0160 1234567') && !PraxisherzPatienten::seine(null, '0160 1234567') && PraxisherzPatienten::seine($e($rid), 'neu@example.org'), 'Modulhilfe');
file_put_contents(Verzeichnis::$meldungen . '/20261224-100000-0123456789ab.json', json_encode(['format' => 1, 'patient' => $p, 'handy' => '+491601234567', 'kontakt_bestaetigt' => true]));
check(PraxisherzPatienten::seine($e($rid), '0160 1234567') && !PraxisherzPatienten::seine($e($rid), '0160 7654321'), 'eben bestätigt');
unlink(Verzeichnis::$meldungen . '/20261224-100000-0123456789ab.json');

// ---- Seite Verzeichnis ----
$env = new Env();
Verzeichnis::$ordner = $dir . '/patienten'; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();       // Env nimmt sonst einen eigenen Ordner
[$b] = admin_browser($env);
$s = $b->get('/verwaltung/patienten')->body;
check(str_contains($s, '1 Handynummer kam') && str_contains($s, '?ansicht=nummern'), 'Hinweis über der Liste');
$s = $b->get('/verwaltung/patienten?ansicht=nummern')->body;
check(str_contains($s, 'Mustermann') && str_contains($s, '+491601234567') && str_contains($s, '20.12.2026') && !str_contains($s, 'name="aktion" value="kontakt-stimmt"'), 'Liste nur zum Nachsehen');
$s = $b->get('/verwaltung/patienten?id=' . $rid)->body;
check(str_contains($s, 'Noch nicht bestätigt') && str_contains($s, 'form="vz-stimmt-handy"') && str_contains($s, 'id="vz-stimmt-handy"') && !str_contains($s, 'vz-stimmt-email'), 'am Patienten bestätigen');
$b->post('/verwaltung/patienten', ['aktion' => 'selbst-aus']); check(!str_contains($b->get('/verwaltung/patienten')->body, 'Handynummer kam') && str_contains($b->get('/verwaltung/patienten?ansicht=einstellungen')->body, '?ansicht=nummern'), 'ausgeblendet, unter Einstellungen erreichbar');
check($b->post('/verwaltung/patienten', ['aktion' => 'kontakt-stimmt', 'rid' => (string)$rid, 'feld' => 'handy', 'wert' => '+491601234567'])->status === 303 && Verzeichnis::vonSelbst() === [], 'bestätigt');

// ---- „Was Nachrichten nennen dürfen“ ----
$t = new Texte($env->db);
check($t->nennen() === [] && $t->paket('Praxis Beispiel')['nennen'] === [] && array_keys(Texte::NENNEN) === ['name', 'termin', 'erinnerung'], 'Vorgabe überall aus');
$s = $b->get('/verwaltung/texte')->body;
check(str_contains($s, 'id="nennen"') && substr_count($s, 'Ja, das ist so gewünscht') === 3 && str_contains($s, 'data-tx-sms=') && str_contains($s, 'Die Termin-SMS aus dem Kalender nennt die Terminart') && str_contains($s, 'aus dem Kalender nur Tag und Uhrzeit') && !str_contains($s, 'sobald er da ist'), 'Karte mit drei Schaltern');
$r = $b->post('/verwaltung/texte', ['aktion' => 'nennen', 'was' => 'name', 'an' => '1']);
check($r->status === 422 && str_contains($r->body, 'bitte „Ja, das ist so gewünscht“ ankreuzen') && $t->nennen() === [], 'ohne Bestätigung bleibt es aus');
check($b->post('/verwaltung/texte', ['aktion' => 'nennen', 'was' => 'name', 'an' => '1', 'bestaetigt' => '1'])->status === 303 && $t->nennen() === ['name'] && $t->paket('Praxis Beispiel')['nennen'] === ['name'], 'eingeschaltet und verteilt');
$wer = $t->laden()['nennen']['name'];
$s = $b->get('/verwaltung/texte')->body;
check($wer['wer'] !== '' && abs(time() - $wer['zeit']) < 60 && str_contains($s, 'Eingeschaltet am ' . date('d.m.Y, H:i', $wer['zeit']) . ' Uhr von ' . htmlspecialchars($wer['wer'])) && !str_contains($s, 'data-tx-sms='), 'wer und wann');
$t->signaturSpeichern('Ihr Team'); check($t->nennen() === ['name'], 'andere Änderungen lassen die Wahl stehen');
[$cid] = $env->user('carla'); $env->users->setRoles($cid, ['MFA']);
$c = new Browser($env); $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$s = $c->get('/verwaltung/texte');
check($s->status === 200 && str_contains($s->body, 'Ändern kann das nur ein Admin') && !str_contains($s->body, 'name="was"') && $c->post('/verwaltung/texte', ['aktion' => 'nennen', 'was' => 'erinnerung', 'an' => '1', 'bestaetigt' => '1'])->status === 403 && $t->nennen() === ['name'], 'nur Admin');
check($b->post('/verwaltung/texte', ['aktion' => 'nennen', 'was' => 'name', 'an' => '0'])->status === 303 && $t->nennen() === [], 'ausschalten ohne Rückfrage');

// Einsetzen: eine Stelle für alle Module
$w = ['anrede' => 'Guten Tag Herr Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'praxis' => 'Praxis Beispiel'];
$satz = static fn(string $weg, array $an): string => Texte::einsetzen('{{anrede}}, Ihr Rezept ist fertig, {{vorname}} {{nachname}}. Ihre {{praxis}}', Texte::werte($weg, $w, $an));
check($satz('sms', []) === 'Guten Tag, Ihr Rezept ist fertig. Ihre Praxis Beispiel' && !str_contains($satz('sms', ['termin', 'erinnerung']), 'Muster') && str_contains($satz('sms', ['name']), 'Herr Mustermann') && $satz('mail', []) === $satz('sms', []) && $satz('mail', ['name']) === $satz('sms', ['name']) && str_contains($satz('fax', []), 'Max Mustermann'), 'SMS und E-Mail ohne Namen: ' . $satz('sms', []));
foreach (Texte::vorgabe() as $v) if (in_array('sms', $v['wege'], true)) check(str_starts_with(Texte::einsetzen($v['text'], Texte::werte('sms', $w, [])), 'Guten Tag, '), 'mitgelieferter Text ' . $v['titel']);
check(!preg_match('/anrede|name|anliegen/i', Texte::NEUTRAL), 'neutraler Text');
echo "kontakt ok\n";
