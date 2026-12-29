<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Patientenkarte: Antwort der Basis (POST /patienten/karte) und die Antworten aller Module (POST <pfad>/patient-karte) gegen die Vorschaudaten.
// Rechte je Person und Modul, CSRF, nie raten, eigener Vorgang, SMS nur an die Nummer des Verzeichnisses, nichts im Protokoll. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{Auth, Modules, PatientenKarte, Request, Response, Verzeichnis, Web};

$root = dirname(__DIR__, 2);
const MAX = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];

// Merkmal des Patienten (Übersicht): nur bekannte Felder und Stufen, Knopf mit Link oder Schritt
require_once $root . '/core/php/modul/Praxisherz.php';
$m = PraxisherzKarte::merkmal('DMP Asthma', ['symbol' => 'dokument', 'stand' => 'dringend', 'stufe' => 'warn', 'text' => 'zuletzt 3. Quartal 2026 · kein Termin', 'marken' => [['mit Lungenfunktion', 'ok'], ['x', 'erfunden'], 'kaputt'],
    'knoepfe' => [['text' => 'Einladen', 'symbol' => 'senden', 'link' => '/auswertung/dmp'], ['text' => 'Will kein DMP', 'aktion' => 'dmp-nein', 'kennung' => 'a1', 'link' => '/weg'], ['text' => 'ohne alles'], ['link' => '/x']], 'nummer' => '4711']);
check($m['titel'] === 'DMP Asthma' && $m['stufe'] === 'warn' && $m['marken'] === [['text' => 'mit Lungenfunktion', 'stufe' => 'ok'], ['text' => 'x', 'stufe' => '']] && !isset($m['nummer']), 'Merkmal: ' . json_encode($m));
check(count($m['knoepfe']) === 2 && $m['knoepfe'][0]['link'] === '/auswertung/dmp' && $m['knoepfe'][1] === ['text' => 'Will kein DMP', 'symbol' => '', 'aktion' => 'dmp-nein', 'kennung' => 'a1', 'frage' => ''], 'Knöpfe des Merkmals');

// ---- Basis --------------------------------------------------------------------------------------------------------------
$env = new Env();
$mods = $env->modules->all();
foreach (['telefon', 'fragebogen'] as $id) { $m = $mods['kasse']; $m['module']['id'] = $id; $m['module']['name'] = ucfirst($id); $m['web']['path'] = "/$id"; $m['web']['patient'] = $id === 'telefon'; $m['connections'] = [['id' => 'patienten', 'purpose' => 'Test']]; $mods[$id] = $m; }
$env->modules = Modules::fromArray(array_values($mods));
$env->users = new Praxisherz\Core\Users($env->db, $env->secrets, $env->modules);
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$rid = Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'tel' => ['0151 23456789'], 'email' => 'max@example.org', 'rechnung' => 'mail'], 'patient', 'Test');
Verzeichnis::einwilligungSetzen($rid, 'ja', 'fragebogen', 'Fragebogen');
[$a] = admin_browser($env);
[$bert] = $env->user('bert');
$env->users->setAccess($bert, 'telefon', false, ['paid']);
$b = new Browser($env);
$b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$b->get('/konto');
$frage = static fn(Browser $b, array $j, ?string $marke = null, string $modul = 'telefon', $con = null): Response => $b->defaultWeb(null, null, $con)->handle(new Request('POST', '/patienten/karte', [], [], [Auth::COOKIE => $b->cookie],
    ['host' => $b->host, 'origin' => 'https://' . $b->host, 'user-agent' => 'Test', 'content-type' => 'application/json'], $b->ip, json_encode($j + ['modul' => $modul, 'csrf' => $marke ?? Web::moduleCsrf($b->csrf, $modul), 'patient' => MAX])));
$r = $frage($a, []);
$j = json_decode($r->body, true);
check($r->status === 200 && array_column($j['module'], 'id') === ['telefon'] && $j['module'][0]['pfad'] === '/telefon' && $j['module'][0]['csrf'] === Web::moduleCsrf($a->csrf, 'telefon'), 'nur Module mit „patient“: ' . $r->body);
check($j['verzeichnis']['mail']['stufe'] === 'ok' && $j['verzeichnis']['mail']['quelle'] !== '' && $j['verzeichnis']['rechnung']['stufe'] === 'ok', 'Einwilligung mit Quelle: ' . $r->body);
check($frage($a, [], 'falsch')->status === 403, 'falsche CSRF-Marke');
$r = $frage($b, []);
check($r->status === 200 && json_decode($r->body, true)['verzeichnis'] === null, 'ohne Recht auf das Verzeichnis keine Einwilligungen: ' . $r->body);
check($frage($b, [], null, 'kasse')->status === 403, 'ohne Zugang zum Modul keine Antwort');
// Stift „Patientendaten ändern“: Weg zum Eintrag bzw. „noch nicht im Verzeichnis“, nur mit dem Recht darauf und nie geraten
$stift = static fn(Browser $b, array $p): array => json_decode($frage($b, ['patient' => $p + MAX])->body, true);
$fremd = ['nummer' => '7003', 'vorname' => 'Nora', 'nachname' => 'Neuhand', 'geburtsdatum' => '1982-05-06'];
check($stift($a, [])['verzeichnis']['link'] === "/verwaltung/patienten?id=$rid" && !isset($stift($a, [])['aufnehmen']), 'Weg zum Eintrag: ' . json_encode($stift($a, [])));
check($stift($a, $fremd)['verzeichnis'] === null && ($stift($a, $fremd)['aufnehmen'] ?? false) === true && $stift($a, ['vorname' => '', 'nachname' => 'Neuhand, Nora'] + $fremd)['aufnehmen'] === true, 'fehlt im Verzeichnis: aufnehmen');
check(!isset($stift($b, $fremd)['aufnehmen']) && !isset($stift($b, [])['verzeichnis']), 'ohne Recht auf das Verzeichnis kein Stift');
foreach ([['nummer' => ''], ['geburtsdatum' => ''], ['vorname' => '']] as $x) check(!isset($stift($a, $x + $fremd)['aufnehmen']), 'zu wenig Angaben: ' . json_encode($x));
// Von Hand mit Patientennummer eingegeben (core.js patientWahl): gleich ins Verzeichnis
$handP = static fn(string $nr, string $geb = '1982-05-06'): array => ['aktion' => 'anlegen', 'patient' => ['nummer' => $nr, 'vorname' => 'Nora', 'nachname' => 'Neuhand', 'geburtsdatum' => $geb]];
check($frage($b, $handP('7001'))->status === 422 && Verzeichnis::nachPatientennummer('7001') === null, 'ohne Recht auf das Verzeichnis nicht');
$j = json_decode($frage($a, $handP('7001'))->body, true);
$nora = Verzeichnis::nachPatientennummer('7001');
check($j['stand'] === 'neu' && $j['achtung'] === false && str_contains($j['meldung'], 'Verzeichnis') && $nora['nachname'] === 'Neuhand' && str_contains((string)json_encode(Verzeichnis::verlauf((int)$nora['rid'])), 'Von Hand angelegt'), 'übernommen: ' . json_encode($j));
check(json_decode($frage($a, $handP('7001'))->body, true)['meldung'] === '' && json_decode($frage($a, $handP('7001', '1983-05-06'))->body, true)['achtung'] === true
    && json_decode($frage($a, $handP('7002'))->body, true)['stand'] === 'andere' && Verzeichnis::nachPatientennummer('7002') === null, 'schon da: still; Widerspruch: bitte prüfen');
check(json_decode($frage($a, $handP('7001', '1983-05-06'))->body, true)['link'] === '/verwaltung/patienten?id=' . $nora['rid'] && json_decode($frage($a, $handP('7002'))->body, true)['link'] === '/verwaltung/patienten?id=' . $nora['rid'],
    'Widerspruch: Weg zum Eintrag, auch bei gleichem Namen mit anderer Nummer');
check($frage($b, ['aktion' => 'widerrufen'])->status === 422 && Verzeichnis::eintrag($rid)['einw'] === 'ja', 'ohne Recht kein Widerruf');
check(json_decode($frage($a, ['patient' => ['nummer' => '', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']])->body, true)['verzeichnis'] === null, 'nur Nachname und Geburtsdatum: nichts');
check(json_decode($frage($a, ['patient' => ['geburtsdatum' => '1971-04-01'] + MAX])->body, true)['verzeichnis'] === null, 'Nummer mit anderem Geburtsdatum: nichts');
check(json_decode($frage($a, ['patient' => ['nummer' => '', 'nachname' => 'Mustermann, Max', 'geburtsdatum' => '1970-04-01']])->body, true)['verzeichnis'] !== null, 'ganzer Name und Geburtsdatum: sicherer Treffer');
check($frage($a, ['aktion' => 'muendlich'])->status === 422, 'mündlich ersetzt nie eine schriftliche Einwilligung');
$j = json_decode($frage($a, ['aktion' => 'widerrufen'])->body, true);
check($j['ok'] && $j['verzeichnis']['mail']['stufe'] === 'err' && $j['verzeichnis']['rechnung']['stufe'] === 'warn' && !Verzeichnis::ohneRueckfrage(Verzeichnis::eintrag($rid)), 'widerrufen: ' . json_encode($j));
$j = json_decode($frage($a, ['aktion' => 'muendlich'])->body, true);
check($j['verzeichnis']['mail']['stufe'] === 'warn' && !Verzeichnis::ohneRueckfrage(Verzeichnis::eintrag($rid)), 'mündlich bleibt gelb, Rückfrage vor jedem Versand');
// „In T2med übernehmen?“: E-Mail und Handynummer wurden in Praxisherz eingetragen; Nein, Erledigt und Rückgängig an der Karte
$t2 = static fn(Browser $b): array => json_decode($frage($b, [])->body, true)['verzeichnis']['t2med'] ?? [];
$offen = $t2($a);
check(array_column($offen, 'wert', 'was') === ['Handynummer' => '0151 23456789', 'E-Mail-Adresse' => 'max@example.org'] && json_decode($frage($a, [])->body, true)['verzeichnis']['t2med_hand'] === true, 'offen für T2med, ab Werk (nur GDT) von Hand: ' . json_encode($offen));
$mods['kasse']['starters'] = [['aktion' => 'kasse', 'label' => 'Kasse']];
$env->modules = Modules::fromArray(array_values($mods));
$ordner = Verzeichnis::$ordner;
[, $fhir] = con_env(['t2med_zugang' => ['kasse' => ['gdt' => false, 'aufruf' => true]]]);
Verzeichnis::$ordner = $ordner; Verzeichnis::zuruecksetzen();      // con_env legt ein eigenes Verzeichnis an
check(json_decode($frage($a, [], null, 'telefon', $fhir)->body, true)['verzeichnis']['t2med_hand'] === false, 'mit FHIR fragt Praxisherz');
$mail = ['feld' => 'email', 'kennung' => $offen[1]['kennung']];
check($frage($b, ['aktion' => 't2med-nein'] + $mail)->status === 422 && count($t2($a)) === 2, 'ohne Recht auf das Verzeichnis kein Schritt');
check($frage($a, ['aktion' => 't2med-nein', 'kennung' => 'falsch'] + $mail)->status === 422 && $frage($a, ['aktion' => 't2med-nein', 'feld' => 'nummer'] + $mail)->status === 422, 'falsche Kennung oder fremdes Feld');
$j = json_decode($frage($a, ['aktion' => 't2med-nein'] + $mail)->body, true);
check(array_column($j['verzeichnis']['t2med'], 'feld') === ['handy'] && $j['rueckgaengig']['aktion'] === 't2med-offen' && $j['rueckgaengig']['kennung'] === $mail['kennung'] && $j['rueckgaengig']['sekunden'] > 0, 'Nein: ' . json_encode($j));
$j = json_decode($frage($a, ['aktion' => 't2med-offen'] + $mail)->body, true);
check(count($j['verzeichnis']['t2med']) === 2 && !isset($j['rueckgaengig']), 'Rückgängig: wieder da');
foreach ($offen as $z) $j = json_decode($frage($a, ['aktion' => 't2med-erledigt', 'feld' => $z['feld'], 'kennung' => $z['kennung']])->body, true);
check(!isset($j['verzeichnis']['t2med'], $j['verzeichnis']['t2med_hand']) && $t2($a) === [] && Verzeichnis::eintrag($rid)['email'] === 'max@example.org', 'Erledigt: nichts mehr offen, das Verzeichnis bleibt');
// Recall an der Karte: nur mit dem Recht darauf, „Erledigt“ mit einem Klick und Rückgängig, nur Einträge dieses Patienten
$rech = $env->config->dataDir . '/recall.sqlite';
check(!is_file($rech) && json_decode($frage($a, [])->body, true)['verzeichnis']['erinnerungen'] === [] && !is_file($rech), 'nie benutzter Recall: leer, die Karte legt nichts an');
$rec = new Praxisherz\Core\Recall($env->db, new Praxisherz\Core\Zeiten($env->db), $env->config->dataDir);
$tagJ = static fn(int $t): string => Praxisherz\Core\Zeiten::lang(Praxisherz\Core\Zeiten::plus(Praxisherz\Core\Zeiten::heute(), $t));
$rec->vormerken($rid, 2, $tagJ(-3), 'Test'); $rec->vormerken($rid, 5, $tagJ(200), 'Test'); $rec->vormerken((int)$nora['rid'], 4, $tagJ(-3), 'Test');
$er = json_decode($frage($a, [])->body, true)['verzeichnis']['erinnerungen'];
check(array_column($er, 'art') === ['faellig', 'spaeter'] && $er[0]['text'] === 'Gesundheitsuntersuchung fällig' && $er[1]['text'] === 'Impfung auffrischen ab ' . $tagJ(200), 'Stand an der Karte: ' . json_encode($er, JSON_UNESCAPED_UNICODE));
$j = json_decode($frage($a, ['aktion' => 'recall-erledigt', 'kennung' => $er[0]['id']])->body, true);
check(str_contains($j['meldung'], 'Nächste Erinnerung ab') && $j['rueckgaengig'] === ['aktion' => 'recall-offen', 'kennung' => $er[0]['id']] && array_column($j['verzeichnis']['erinnerungen'], 'art') === ['spaeter', 'spaeter'], 'erledigt, der Rhythmus läuft weiter: ' . json_encode($j['verzeichnis']['erinnerungen'], JSON_UNESCAPED_UNICODE));
$j = json_decode($frage($a, ['aktion' => 'recall-erledigt', 'kennung' => $er[0]['id']])->body, true);
check($j['ok'] && $j['meldung'] === 'Das war schon erledigt.' && $j['rueckgaengig'] === null && count($j['verzeichnis']['erinnerungen']) === 2, 'zweiter PC: kein Fehler, nichts doppelt, frischer Stand');
$j = json_decode($frage($a, ['aktion' => 'recall-offen', 'kennung' => $er[0]['id']])->body, true);
check($j['verzeichnis']['erinnerungen'] === $er, 'Rückgängig: alles wie vorher, der neue Termin ist weg: ' . json_encode($j, JSON_UNESCAPED_UNICODE));
$fremdId = $rec->fuerPatient((int)$nora['rid'])[0]['id'];
foreach ([$fremdId, 0, (string)$er[0]['id'], 99999] as $falsch) check($frage($a, ['aktion' => 'recall-erledigt', 'kennung' => $falsch])->status === 422, 'nur Einträge dieses Patienten');
check($rec->fuerPatient((int)$nora['rid'])[0]['art'] === 'faellig', 'Eintrag des anderen Patienten unberührt');
$ohneR = new PatientenKarte(true, false);
check($ohneR->stand(MAX)['erinnerungen'] === [] && $ohneR->stand(MAX)['recall'] === '', 'ohne Recht auf den Recall steht nichts da');
try { $ohneR->aktion(['aktion' => 'recall-erledigt', 'kennung' => $er[0]['id'], 'patient' => MAX], 'x'); check(false, 'ohne Recht abgehakt'); } catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'Recht'), $x->getMessage()); }
check($rec->fuerPatient($rid)[0]['art'] === 'faellig', 'ohne Recht bleibt es offen');
$kaputt = new PatientenKarte(true, false, static function (): never { throw new PDOException('database is locked'); });
check($kaputt->stand(MAX)['erinnerungen'] === [] && $kaputt->stand(MAX)['mail'] !== [], 'Recall gerade nicht lesbar: die Karte bleibt');
// Rechnungsweg: „Künftig per Post“ mit Rückweg (samt Quelle), der Weg selbst statt „Ja“
$vor = Verzeichnis::eintrag($rid);
$j = json_decode($frage($a, ['aktion' => 'rechnung-post'])->body, true);
check($j['ok'] && Verzeichnis::eintrag($rid)['rechnung'] === 'post' && $j['verzeichnis']['rechnung']['stand'] === Verzeichnis::RECHNUNG['post'] && $j['verzeichnis']['rechnung']['zurueck'] === Verzeichnis::RECHNUNG['mail'], 'Rechnungen per Post, Rückgängig angeboten: ' . json_encode($j));
$j = json_decode($frage($a, ['aktion' => 'rechnung-zurueck'])->body, true);
$nach = Verzeichnis::eintrag($rid);
check($j['ok'] && $nach['rechnung'] === 'mail' && $j['verzeichnis']['rechnung']['zurueck'] === '' && Verzeichnis::herkunft($nach)['wunsch'] === Verzeichnis::herkunft($vor)['wunsch'], 'zurückgenommen, Quelle wie vorher: ' . json_encode([$j, $nach['herkunft'], $vor['herkunft']]));
check($frage($a, ['aktion' => 'rechnung-zurueck'])->status === 422, 'nur einmal');
$frage($a, ['aktion' => 'rechnung-post']);
Verzeichnis::melden(['format' => 1, 'patient' => MAX, 'rechnung' => 'postdup'], 'fragebogen');
check(Verzeichnis::rechnungVorher(Verzeichnis::eintrag($rid)) === null && $frage($a, ['aktion' => 'rechnung-zurueck'])->status === 422, 'danach anderswo geändert: kein Rückweg');
// Gesetzlich versichert, nichts festgelegt: neutral statt offen, festlegbar bleibt es; privat oder unbekannt wie bisher
$re = static fn(): array => json_decode($frage($a, [])->body, true)['verzeichnis']['rechnung'];
Verzeichnis::rechnungSetzen($rid, '', 'Test');
Verzeichnis::versicherungSetzen($rid, '', 'Test');
$offen = $re();
check($offen['stufe'] === 'warn' && $offen['marke'] === 'Rechnungsweg offen' && $offen['stand'] === '', 'Versicherung unbekannt: offen');
Verzeichnis::versicherungSetzen($rid, 'gesetzlich', 'Test');
check($re()['stufe'] === '' && $re()['stand'] === 'Nicht nötig' && $re()['text'] === 'gesetzlich versichert' && $re()['anfragen'] === $offen['anfragen'], 'gesetzlich: nicht nötig: ' . json_encode($re(), JSON_UNESCAPED_UNICODE));
Verzeichnis::rechnungSetzen($rid, 'post', 'Test');
check($re()['stufe'] === 'ok' && $re()['stand'] === Verzeichnis::RECHNUNG['post'], 'gesetzlich, aber festgelegt');
Verzeichnis::rechnungSetzen($rid, '', 'Test'); Verzeichnis::versicherungSetzen($rid, 'privat', 'Test');
check($re()['stufe'] === 'warn', 'privat: offen');
Verzeichnis::versicherungSetzen($rid, '', 'Test'); Verzeichnis::rechnungSetzen($rid, 'postdup', 'Test');
// Widerruf erledigt eine offene Anforderung: sonst verschickt der Fragebogen danach noch einen Einwilligungsbogen
$frage($a, ['aktion' => 'muendlich']);
check($frage($a, ['aktion' => 'anfordern'])->status === 200 && (int)Verzeichnis::eintrag($rid)['anfrage'] > 0, 'angefordert');
$frage($a, ['aktion' => 'widerrufen']);
check((int)Verzeichnis::eintrag($rid)['anfrage'] === 0 && Verzeichnis::eintrag($rid)['anfrage_stand'] === '', 'Widerruf nimmt die Anforderung zurück');
// Nie raten: anderer Vorname, andere Nummer, Nummer mit fremdem Namen, Namensvetter mit gleichem Geburtsdatum
$sicher = static fn(string $nr, string $vor, string $nach, string $geb): ?string => ($e = Verzeichnis::sicher(['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb])) ? (string)$e['nummer'] : null;
$patient = static fn(string $nr, string $vor, string $nach, string $geb): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb], 'patient', 'Test');
$patient('10', 'Hans Peter', 'Beispiel', '02.02.1950'); $patient('20', 'Eva', 'Muster', '03.03.1960'); $patient('21', 'Eva', 'Muster', '03.03.1960');
check($sicher('', 'Hans Peter', 'Beispiel', '1950-02-02') === '10' && $sicher('', 'Hans Jürgen', 'Beispiel', '1950-02-02') === null, 'zweiter Vorname anders');
check($sicher('4711', 'Max', 'Mustermann', '1970-04-01') === '4711' && $sicher('5000', 'Max', 'Mustermann', '1970-04-01') === null, 'andere Patientennummer, sonst gleich');
check($sicher('4711', '', '', '') === '4711' && $sicher('4711', 'Max', 'Mustermann', '') === '4711' && $sicher('4711', 'Eva', 'Muster', '') === null, 'Nummer mit fremdem Namen');
check($sicher('', 'Eva', 'Muster', '1960-03-03') === null && $sicher('21', 'Eva', 'Muster', '1960-03-03') === '21'
    && Verzeichnis::mehrdeutig(['nummer' => '', 'vorname' => 'Eva', 'nachname' => 'Muster', 'geburtsdatum' => '1960-03-03']) && Verzeichnis::mehrdeutig(['nummer' => '20', 'vorname' => 'Eva', 'nachname' => 'Muster', 'geburtsdatum' => '1960-03-03'])
    && !Verzeichnis::mehrdeutig(MAX), 'Namensvetter: nur die Nummer zählt');
$an = json_decode($frage($a, ['aktion' => 'anfordern'])->body, true);
check(($an['rueckgaengig'] ?? null) === ['aktion' => 'anfordern-zurueck', 'sekunden' => 10] && $frage($a, ['aktion' => 'loeschen'])->status === 422, 'anfordern mit Rückgängig; unbekannter Schritt');
$zur = json_decode($frage($a, ['aktion' => 'anfordern-zurueck'])->body, true);
check(str_contains($zur['meldung'] ?? '', 'nichts verschickt') && ($zur['verzeichnis']['mail']['anfragen'] ?? false) === true && (int)Verzeichnis::eintrag($rid)['anfrage'] === 0, 'zurückgenommen, wieder anfragbar');
check($frage($a, ['aktion' => 'anfordern-zurueck'])->status === 422, 'zweites Mal: zu spät');
// SMS, Erinnerungen, Privat, zuletzt geprüft
$v = json_decode($frage($a, [])->body, true)['verzeichnis'];
check($v['sms']['stufe'] === 'warn' && $v['erinnerung']['muendlich'] && $v['versicherung'] === '' && $v['geprueft']['stufe'] === 'warn' && $v['geprueft']['nie'], 'noch nichts gefragt, nie geprüft: ' . json_encode($v));
$v = json_decode($frage($a, ['aktion' => 'widerrufen', 'fuer' => 'sms'])->body, true)['verzeichnis'];
check($v['sms']['stufe'] === 'err' && $v['sms']['marke'] === 'Keine SMS' && $v['mail']['stufe'] === 'err' && $v['erinnerung']['stufe'] === 'warn', 'nur SMS abgelehnt');
$v = json_decode($frage($a, ['aktion' => 'muendlich', 'fuer' => 'erinnerung'])->body, true)['verzeichnis'];
check($v['erinnerung']['stufe'] === 'ok' && $v['erinnerung']['wer'] !== '', 'Erinnerung mündlich');
check($frage($a, ['aktion' => 'muendlich', 'fuer' => 'post'])->status === 422, 'unbekannte Art');
$vs = static fn(string $wert): string => json_decode($frage($a, ['aktion' => 'versicherung', 'wert' => $wert])->body, true)['verzeichnis']['versicherung'] ?? '?';
check($vs('privat') === 'privat' && $vs('hzv') === 'hzv' && $vs('gesetzlich') === 'gesetzlich' && $frage($a, ['aktion' => 'versicherung', 'wert' => ''])->status === 422 && $frage($a, ['aktion' => 'versicherung', 'wert' => 'quatsch'])->status === 422
    && $frage($a, ['aktion' => 'versicherung'])->status === 422 && Verzeichnis::eintrag($rid)['versicherung'] === 'gesetzlich', 'G, H und P in beide Richtungen, sonst nichts');
Verzeichnis::versicherungSetzen($rid, '', 'Test');
check($frage($b, ['aktion' => 'versicherung', 'wert' => 'privat'])->status === 422 && Verzeichnis::eintrag($rid)['versicherung'] === '', 'ohne Recht auf das Verzeichnis keine Marke');
// Abrechnung über die PVS: nur bei Privat, Papier statt mündlich, zurücksetzbar
$pvs = static fn(string $aktion): array => json_decode($frage($a, ['aktion' => $aktion, 'fuer' => 'abrechnung'])->body, true)['verzeichnis']['abrechnung'] ?? [];
check($v['abrechnung'] === null, 'nicht privat: kein Punkt');
$vs('privat');
$v = json_decode($frage($a, [])->body, true)['verzeichnis']['abrechnung'];
check($v['stufe'] === 'warn' && $v['marke'] === 'PVS offen' && $v['papier'] && !$v['muendlich'] && !$v['zurueck'], 'offen: ' . json_encode($v));
check($frage($a, ['aktion' => 'muendlich', 'fuer' => 'abrechnung'])->status === 422 && $frage($a, ['aktion' => 'papier', 'fuer' => 'sms'])->status === 422, 'mündlich gibt es hier nicht, Papier nur hier');
check(($v = $pvs('papier'))['stufe'] === 'ok' && $v['text'] === 'Liegt unterschrieben vor' && $v['zurueck'] && !$v['papier'], 'Papier: ' . json_encode($v));
check($pvs('widerrufen')['stufe'] === 'err' && $pvs('einw-zurueck')['marke'] === 'PVS offen', 'abgelehnt, zurückgesetzt');
Verzeichnis::versicherungSetzen($rid, '', 'Test');
// „Allem mündlich zugestimmt“: nur Offenes, nie ein Nein, nie die PVS; ohne Adresse bleibt der Weg offen
$alles = Verzeichnis::speichern(0, ['nummer' => '4801', 'vorname' => 'Alma', 'nachname' => 'Beispiel', 'geburt' => '01.02.1960', 'versicherung' => 'privat', 'tel' => ['0170 5550123']], 'patient', 'Test');
$alma = ['nummer' => '4801', 'vorname' => 'Alma', 'nachname' => 'Beispiel', 'geburtsdatum' => '1960-02-01'];
$am = static fn(): array => json_decode($frage($a, ['aktion' => 'alles-muendlich', 'patient' => $alma])->body, true) ?? [];
$x = $am();
check(str_contains($x['meldung'] ?? '', 'Noch offen: E-Mail-Adresse fehlt.') && $x['verzeichnis']['sms']['stufe'] === 'ok' && $x['verzeichnis']['mail']['stufe'] === 'warn' && $x['verzeichnis']['offen'] === false && Verzeichnis::eintrag($alles)['rechnung'] === '', 'ohne E-Mail-Adresse: ' . json_encode($x));
check(isset($am()['error']), 'ein zweites Mal: nichts zu setzen');
Verzeichnis::speichern($alles, ['nummer' => '4801', 'vorname' => 'Alma', 'nachname' => 'Beispiel', 'geburt' => '01.02.1960', 'email' => 'alma@example.org', 'rechnung' => 'post', 'tel' => ['0170 5550123']], 'patient', 'Test');
Verzeichnis::einwilligungSetzen($alles, 'nein', 'hand', 'Test', null, 'erinnerung');
$x = $am(); $e = Verzeichnis::eintrag($alles);
check($x['verzeichnis']['mail']['ja'] === true && $x['verzeichnis']['erinnerung']['stufe'] === 'err' && $x['verzeichnis']['abrechnung']['stufe'] === 'warn' && [$e['rechnung'], $e['dokumente'], $e['passwort']] === ['post', 'mail', 'sms']
    && !Verzeichnis::ohneRueckfrage($e), 'Nein, Post und PVS bleiben: ' . json_encode($e));
Verzeichnis::entfernen($alles, 'Test');
$jetzt = strtotime('2026-12-22 15:00');
$g = static fn(string $wann): array => PatientenKarte::geprueft(['geprueft' => strtotime($wann)], $jetzt);
check($g('2026-12-22 09:12')['marke'] === 'Daten geprüft heute 09:12' && $g('2026-12-22 09:12')['stufe'] === 'ok' && $g('2026-03-04 10:00')['marke'] === 'Daten geprüft 04.03.2026'
    && $g('2025-10-20 10:00') === ['stufe' => 'warn', 'marke' => 'Daten geprüft vor 14 Monaten', 'zeit' => strtotime('2025-10-20 10:00'), 'nie' => false] && $g('2023-01-02 10:00')['marke'] === 'Daten geprüft vor 3 Jahren', 'Wortlaut der Marke');
check(!preg_match('/4711|Mustermann|example\.org/', (string)@file_get_contents($env->dir . '/audit.log')), 'keine Patientendaten im Protokoll');

// ---- Module (jede Anfrage in einem eigenen PHP-Prozess über die Vorschau) ------------------------------------------------------
$dir = tmpdir();
$lauf = static function (array $befehl, array $u) use ($root): void {
    $p = proc_open($befehl, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $rohre, $root, $u + getenv());
    fclose($rohre[0]); $aus = stream_get_contents($rohre[1]);
    check(proc_close($p) === 0, implode(' ', $befehl) . ": $aus");
};
$lauf([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', 'scripts/kasse-vorschau/init.php'], ['VORSCHAU_DATEN' => "$dir/kasse"]);
$lauf([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', 'scripts/modul-vorschau/init.php'], ['VORSCHAU_DATEN' => "$dir/module", 'OMP_THREAD_LIMIT' => '1']);
$lauf([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', 'scripts/modul-vorschau/init-karte.php', "$dir/module", "$dir/kasse"], []);
$ruf = static function (string $modul, array $ein, string $rolle = 'admin', string $rechte = '', string $marke = 'x', string $methode = 'POST') use ($root, $dir): array {
    $s = ['REQUEST_URI' => "/$modul/patient-karte", 'REQUEST_METHOD' => $methode, 'HTTP_X_PRAXISHERZ_CSRF' => $marke, 'PRAXISHERZ_BENUTZER' => 'bert', 'PRAXISHERZ_NAME' => 'Bert', 'PRAXISHERZ_ROLLE' => $rolle, 'PRAXISHERZ_RECHTE' => $rechte, 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '192.0.2.10'];
    $code = '$_SERVER = ' . var_export($s, true) . ' + $_SERVER; register_shutdown_function(function () { echo "\n#" . (http_response_code() ?: 200); }); require ' . var_export("$root/scripts/modul-vorschau/router.php", true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $r, $root, ['VORSCHAU_DATEN' => "$dir/module", 'VORSCHAU_KASSE' => "$dir/kasse"] + getenv());
    fwrite($r[0], json_encode($ein + ['patient' => MAX])); fclose($r[0]);
    $aus = stream_get_contents($r[1]); $fehler = stream_get_contents($r[2]); proc_close($p);
    check(trim($fehler) === '' , "$modul: PHP-Meldung: $fehler");
    preg_match('/^(.*)\n#(\d+)$/s', $aus, $m);
    return [(int)($m[2] ?? 0), json_decode($m[1] ?? '', true) ?? [], $aus];
};
$module = ['kasse' => ['2 offene Rechnungen', 'kassieren'], 'telefon' => ['Rezept oder Überweisung', 'vorgaenge'], 'dokumente' => ['Krankenhausbrief', 'eingang'], 'fragebogen' => ['Fragebogen ausgefüllt', 'einladen'],
    'signatur' => ['Unterschrift offen', 'vorgaenge'], 'sono' => ['Befund fehlt', 'auftrag']];
foreach ($module as $m => [$text, $recht]) {
    [$c, $j, $roh] = $ruf($m, []);
    check($c === 200 && str_contains($j['zeilen'][0]['text'] ?? '', $text) && str_starts_with($j['zeilen'][0]['link'], "/$m/") && !preg_match('/4711|ustermann|1970/', json_encode($j['zeilen'])), "$m: offene Zeile ohne Patientendaten: $roh");
    check(($ruf($m, [], 'mitarbeiter', $recht)[1]['zeilen'] ?? []) !== [], "$m: Recht $recht genügt");
    [$c, $j, $roh] = $ruf($m, [], 'mitarbeiter', 'gibtsnicht');
    check(($j['zeilen'] ?? []) === [] && !isset($j['sms']) && !isset($j['anrufen']) && !isset($j['datenschutz']), "$m: ohne Recht nichts: $roh");
    check($ruf($m, [], marke: 'falsch')[0] === 403 && in_array($ruf($m, [], methode: 'GET')[0], [403, 405], true), "$m: nur POST mit CSRF-Marke");
    // Nie raten: anderes Geburtsdatum, anderer Vorname, nur Name
    foreach ([['nummer' => '', 'geburtsdatum' => '1970-04-02'] + MAX, ['nummer' => '', 'vorname' => 'Moritz'] + MAX, ['nummer' => '9999', 'vorname' => 'Mia', 'nachname' => 'Beispiel', 'geburtsdatum' => '1990-05-05']] as $p)
        check(($ruf($m, ['patient' => $p])[1]['zeilen'] ?? []) === [], "$m: fremder Patient");
    check($ruf($m, ['patient' => ['nummer' => '', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '']])[0] === 422, "$m: nur der Name genügt nicht");
    check(($ruf($m, ['patient' => ['nummer' => '', 'nachname' => 'Mustermann, Max', 'geburtsdatum' => '1970-04-01']])[1]['zeilen'] ?? []) !== [], "$m: ganzer Name in einem Feld");
}
// „In T2med übernehmen“ können nur Module mit eigenem Aufruf aus T2med; ohne passenden Merker oder Zugang schreibt keines etwas
foreach (array_keys($module) as $m) {
    $kann = in_array($m, ['telefon', 'fragebogen', 'signatur'], true);
    [, $j, $roh] = $ruf($m, []);
    check(($j['t2med'] ?? false) === $kann, "$m: kann nach T2med schreiben: $roh");
    [$c, $j, $roh] = $ruf($m, ['aktion' => 't2med-uebernehmen', 'feld' => 'email', 'kennung' => '0000000000000000', 'kontext' => 'ctx-fremd']);
    check($c === 422 && str_contains((string)$j['error'], $kann ? 'schon erledigt' : 'Unbekannter Schritt'), "$m: Schritt ohne passenden Wert: $roh");
}
// Übersicht des Patienten: Offenes und Verlauf je Modul, nur mit Recht, Links nur ins eigene Modul, kein Inhalt und keine Angaben zum Patienten
foreach (['kasse' => 'Rechnung 84,20 €', 'telefon' => 'Überweisung', 'dokumente' => 'Facharztbrief Kardiologie', 'fragebogen' => 'Aufnahmebogen', 'signatur' => 'Datenschutz', 'sono' => 'Sono Schilddrüse'] as $m => $titel) {
    [$c, $j, $roh] = $ruf($m, ['umfang' => 'uebersicht']);
    check($c === 200 && ($j['offen'] ?? []) !== [] && str_contains(implode('|', array_column($j['verlauf'] ?? [], 'titel')), $titel), "$m: Übersicht: $roh");
    foreach ([...$j['offen'], ...$j['verlauf']] as $z) check(($z['link'] === '' || str_starts_with($z['link'], "/$m/")) && $z['bereich'] !== '' && $z['zeit'] > 0 && !preg_match('/(?<!\d)4711(?!\d)|ustermann|(?<!\d)1970(?!\d)/', json_encode($z)), "$m: Zeile der Übersicht: " . json_encode($z, JSON_UNESCAPED_UNICODE));
    [, $j, $roh] = $ruf($m, ['umfang' => 'uebersicht'], 'mitarbeiter', 'gibtsnicht');
    check(($j['offen'] ?? []) === [] && ($j['verlauf'] ?? []) === [], "$m: ohne Recht keine Übersicht: $roh");
    check(!isset($ruf($m, [])[1]['verlauf']), "$m: die Karte bleibt schlank");
}
// Eigener Vorgang nicht noch einmal
$id = static fn(string $m, string $muster): string => preg_match($muster, $ruf($m, [])[1]['zeilen'][0]['link'], $t) ? $t[1] : '';
check($ruf('sono', ['vorgang' => $id('sono', '/id=(\d+)/')])[1]['zeilen'] === [] && $ruf('dokumente', ['vorgang' => $id('dokumente', '/id=(\d+)/')])[1]['zeilen'] === []
    && $ruf('telefon', ['vorgang' => $id('telefon', '/id=(.+)$/')])[1]['zeilen'] === [], 'geöffneter Vorgang fehlt');
check(str_starts_with($ruf('kasse', ['vorgang' => $id('kasse', '/rechnung=([a-f0-9]{32})/')])[1]['zeilen'][0]['text'], 'Noch 1 weitere Rechnung offen,'), 'Kasse: die andere Rechnung bleibt');
[, $j] = $ruf('kasse', []);
check($j['zeilen'][0]['kurz'] === '2 Rechnungen' && $j['zeilen'][0]['stufe'] === '' && $j['anzahl'] === 1 && $ruf('telefon', [])[1]['mehrzahl'] === 'Anliegen', 'kurzer Wortlaut; normal Offenes ohne Farbe');
// Telefon: Nummern und Texte nur mit Recht, SMS nur an die Nummer aus dem Verzeichnis
[, $j] = $ruf('telefon', []);
check(count($j['anrufen']) === 2 && $j['sms']['anzeige'] === '0151 23456789' && str_starts_with($j['sms']['texte'][0]['text'], 'Guten Tag, ') && !str_contains(json_encode($j['sms']['texte']), 'Mustermann') && !str_contains(json_encode($j['sms']['texte']), '{{'), 'Anrufen, SMS, Platzhalter gefüllt');
foreach (['waehlen', 'vorgaenge', 'patienten'] as $r) { $nur = $ruf('telefon', [], 'mitarbeiter', $r)[1]; check(!isset($nur['anrufen']) && !isset($nur['sms']) && !isset($nur['telefone']), "nur $r: keine Nummer aus dem Verzeichnis"); }
$nur = $ruf('telefon', [], 'mitarbeiter', 'waehlen,patienten')[1];
check(isset($nur['anrufen']) && !isset($nur['sms']), 'nur wählen');
$post = static fn(): int => count(array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$dir/module", FilesystemIterator::SKIP_DOTS)), false), static fn($f) => str_contains((string)@file_get_contents((string)$f), 'Probe der Karte')));
check($ruf('telefon', ['aktion' => 'sms', 'an' => '+4915199999999', 'text' => 'Probe der Karte'])[0] === 422 && $post() === 0, 'fremde Nummer abgelehnt');
check($ruf('telefon', ['aktion' => 'sms', 'an' => $j['sms']['kennung'], 'text' => 'Probe der Karte'], 'mitarbeiter', 'waehlen')[0] === 422 && $ruf('telefon', ['aktion' => 'sms', 'an' => $j['sms']['kennung'], 'text' => 'Probe der Karte'], 'mitarbeiter', 'vorgaenge')[0] === 422 && $post() === 0, 'ohne Recht keine SMS');
// Dieselbe Sendung noch einmal (Antwort verloren gegangen): Erfolg, aber keine zweite SMS; andere Kennung = neue SMS
$auftraege = static fn(): int => count(array_filter(glob("$dir/module/telefon-ausgang/*") ?: [], static fn($f) => str_contains((string)file_get_contents($f), 'Probe der Karte')));
$sms = ['aktion' => 'sms', 'an' => $j['sms']['kennung'], 'text' => 'Probe der Karte', 'sendung' => str_repeat('ab', 16)];
[$c, $s, $roh] = $ruf('telefon', $sms);
$eine = $auftraege();
check($c === 200 && $s['ok'] && $post() >= 1 && $eine >= 1, "SMS geht in den Ausgang: $roh");
[$c, $s, $roh] = $ruf('telefon', $sms);
check($c === 200 && $s['ok'] && $auftraege() === $eine, "zweimal gesendet, einmal verschickt: $roh");
check($ruf('telefon', ['sendung' => str_repeat('cd', 16)] + $sms)[0] === 200 && $auftraege() === 2 * $eine, 'neue Sendung');
check(!str_contains((string)@file_get_contents("$dir/module/telefon/karte-sms.json"), 'Probe') && !str_contains((string)@file_get_contents("$dir/module/telefon/karte-sms.json"), '23456789'), 'gemerkt sind nur Prüfwerte');
// Ohne Telefon am Platz: Auswahl für die Person, danach gewählt
[, $j] = $ruf('telefon', []);
if (isset($j['telefone'])) {
    check($j['telefone'] !== [] && $ruf('telefon', ['aktion' => 'telefon', 'telefon' => '99999'])[0] === 422 && $ruf('telefon', ['aktion' => 'telefon', 'telefon' => $j['telefone'][0]['nummer']], 'mitarbeiter', 'vorgaenge')[0] === 422, 'unbekanntes Telefon; ohne Recht');
    check($ruf('telefon', ['aktion' => 'telefon', 'telefon' => $j['telefone'][0]['nummer']])[0] === 200 && !isset($ruf('telefon', [])[1]['telefone']), 'Telefon gewählt');
} else check(false, 'Vorschau ohne zugeordnetes Telefon erwartet');
// Namensvetter mit gleichem Geburtsdatum im Verzeichnis: ohne Nummer keine Auskunft, mit Nummer nur Vorgänge mit derselben Nummer
$zwilling = static function (bool $an) use ($dir): void {
    $alt = Verzeichnis::$ordner; Verzeichnis::$ordner = "$dir/module/patienten"; Verzeichnis::zuruecksetzen();
    if ($an) Verzeichnis::speichern(0, ['nummer' => '98471', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970'], 'patient', 'Test');
    else Verzeichnis::entfernen((int)Verzeichnis::nachPatientennummer('98471')['rid']);
    Verzeichnis::$ordner = $alt; Verzeichnis::zuruecksetzen();
};
$zwilling(true);
foreach (array_keys($module) as $m) check(([$c, , $roh] = $ruf($m, ['patient' => ['nummer' => ''] + MAX]))[0] === 422, "$m $c $roh: zwei gleiche Patienten, ohne Nummer nichts");
check(($ruf('kasse', [])[1]['zeilen'] ?? []) === [] && ($ruf('kasse', ['patient' => ['nummer' => '98471'] + MAX])[1]['zeilen'] ?? []) === [], 'Kasse kennt nur Name und Geburtsdatum: bei Namensvettern keine Zeile');
check($ruf('signatur', [])[1]['zeilen'] !== [] && $ruf('signatur', ['patient' => ['nummer' => '98471'] + MAX])[1]['zeilen'] === [], 'mit Nummer nur dieselbe Nummer');
$zwilling(false);
// Ältere Datenschutzerklärung ohne Prüfwerte, ihr Vorgang ist schon gelöscht: über den früheren Schlüssel gefunden, sonst „prüfen“ statt „offen“
$sig = new PDO(implode('', ['sqlite:', (glob("$dir/module/signatur/*.sqlite") ?: glob("$dir/module/signatur/*.db"))[0]])); $sig->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sig->exec('BEGIN');
$alt = $sig->query("SELECT rowid AS id, schluessel, nummer_hash, person_hash, vorgang_id FROM einwilligungen WHERE original IN (SELECT id FROM vorlagen WHERE art = 'datenschutz')")->fetchAll(PDO::FETCH_ASSOC);
$sig->exec("UPDATE einwilligungen SET nummer_hash = '', person_hash = '', schluessel = 'h:" . hash('sha256', 'max mustermann|01.04.1970') . "'"); $sig->exec('COMMIT');
check($ruf('signatur', [])[1]['datenschutz']['stufe'] === 'ok' && $ruf('signatur', ['patient' => ['nummer' => '', 'vorname' => 'Moritz'] + MAX])[1]['datenschutz']['marke'] === 'Datenschutz offen', 'früherer Schlüssel aus Name und Geburtsdatum');
$sig->exec("UPDATE einwilligungen SET schluessel = 'p:unbekannt-1', nummer_hash = '', person_hash = ''");
$d = $ruf('signatur', [])[1]['datenschutz'];
check($d['marke'] === 'Datenschutz prüfen' && $d['stufe'] === 'warn' && !$d['widerrufen'], 'nicht zuzuordnen: prüfen, nie „keine Unterschrift bekannt“');
foreach ($alt as $z) $sig->prepare('UPDATE einwilligungen SET schluessel = ?, nummer_hash = ?, person_hash = ? WHERE rowid = ?')->execute([$z['schluessel'], $z['nummer_hash'], $z['person_hash'], $z['id']]);
// Signatur: Datenschutz mit Quelle und Widerruf
check($ruf('signatur', [])[1]['datenschutz']['stufe'] === 'ok' && $ruf('signatur', [])[1]['datenschutz']['quelle'] !== '', 'Datenschutz unterschrieben, mit Quelle');
check($ruf('signatur', ['aktion' => 'widerrufen'], 'mitarbeiter', 'vorlagen')[0] === 422, 'Widerruf nur mit Recht');
[$c, $s] = $ruf('signatur', ['aktion' => 'widerrufen']);
check($c === 200 && $s['datenschutz']['stufe'] !== 'ok' && $ruf('signatur', [])[1]['datenschutz']['stufe'] !== 'ok', 'Datenschutz widerrufen');
// Fragebogen: ältere Unterschrift als der Widerruf in der Signatur gilt nicht, eine neuere schon; ohne Unterschrift kein Feld
check(!isset($ruf('fragebogen', [])[1]['datenschutz']), 'Fragebogen ohne Datenschutz-Unterschrift');
$fbd = new PDO("sqlite:$dir/module/fragebogen/fragebogen.db"); $fbd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ein = $fbd->prepare('INSERT INTO datenschutz (einladung, nummer_hash, unterschrieben) VALUES (?, ?, ?)');
$ein->execute([str_repeat('V', 22), hash('sha256', 'nummer|4711'), time() - 3600]);
check($ruf('fragebogen', [])[1]['datenschutz']['marke'] === 'Datenschutz widerrufen', 'Widerruf der Signatur geht vor');
$ein->execute([str_repeat('W', 22), hash('sha256', 'nummer|4711'), time() + 5]);
$d = $ruf('fragebogen', [])[1]['datenschutz'];
check($d['stufe'] === 'ok' && $d['quelle'] === 'aus dem Fragebogen' && str_contains($d['text'], 'Gültig bis') && !preg_match('/4711|ustermann|1970/', json_encode(array_diff_key($d, ['zeit' => 0, 'ende' => 0]))), 'neuere Unterschrift im Fragebogen: ' . json_encode($d, JSON_UNESCAPED_UNICODE));
check(!isset($ruf('fragebogen', [], 'mitarbeiter', 'vorlagen')[1]['datenschutz']) && $ruf('fragebogen', ['aktion' => 'widerrufen'], 'mitarbeiter', 'einladen')[0] === 422, 'Rechte im Fragebogen');
check($ruf('sono', ['aktion' => 'widerrufen'])[0] === 422, 'unbekannter Schritt');
echo "Patientenkarte in Ordnung.\n";
