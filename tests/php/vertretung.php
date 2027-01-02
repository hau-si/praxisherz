<?php
declare(strict_types=1);
// Vertretungspatient: im Verzeichnis markieren und zurücknehmen, Recall ruht, Marke an der Karte, Meldung aus dem Modul Auswertung. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Kontaktliste, Recall, Request, Symbole, Verzeichnis, Web, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env(); $dir = tmpdir();
foreach (['patienten', 'eingang', 'aus', 'meld', 'sono', 'dok', 'ausw'] as $d) mkdir("$dir/$d");
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$meldungen = "$dir/eingang"; Verzeichnis::zuruecksetzen();
Recall::$ausgang = "$dir/aus"; Recall::$meldungen = "$dir/meld"; Recall::$tagesstand = "$dir/tag.json"; Recall::$sono = "$dir/sono"; Recall::$dokumente = "$dir/dok"; Recall::$auswertung = "$dir/ausw";
$pat = static fn(string $nr, string $vor): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => 'Beispiel', 'geburt' => '01.02.1970', 'tel' => ['0170 11111' . $nr]], 'patient', 'Test');
$eva = $pat('0011', 'Eva'); $ben = $pat('12', 'Ben'); foreach ([$eva, $ben] as $r) Verzeichnis::einwilligungSetzen($r, 'ja', 'muendlich', 'Test', null, 'erinnerung');
$e = static fn(int $rid): array => Verzeichnis::eintrag($rid);
$verlauf = static fn(int $rid): array => array_values(array_filter(Verzeichnis::verlauf($rid), static fn(array $z): bool => str_contains((string)$z['text'], 'ertretungspatient')));

// ---- Eigenes Kennzeichen: nicht „nicht mehr bei uns“, nicht der HZV-Stand
check(!Verzeichnis::vertretung($e($eva)) && Verzeichnis::ohneAngebot($e($eva)) === '', 'erst einmal ein eigener Patient');
check(!str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/core/php/VerzeichnisAbgleich.php'), 'vertretungSetzen'), 'der HZV-Stand aus T2med setzt das Kennzeichen nie');
check(Verzeichnis::vertretungSetzen($eva, true, 'Carla') && Verzeichnis::vertretung($e($eva)) && Verzeichnis::vertretung(['rid' => $eva]) && (string)$e($eva)['weg'] === '' && Verzeichnis::ohneAngebot(['rid' => $eva]) === 'vertretung', 'gesetzt');
$g = $e($eva)['geaendert']; check(!Verzeichnis::vertretungSetzen($eva, true, 'Dora') && $e($eva)['geaendert'] === $g && count($verlauf($eva)) === 1, 'noch einmal: nichts geschrieben');
check($verlauf($eva)[0]['wer'] === 'Carla' && $verlauf($eva)[0]['text'] === 'Als Vertretungspatient markiert', 'Verlauf: ' . json_encode($verlauf($eva)));
try { Verzeichnis::vertretungSetzen(999, true, 'x'); check(false, 'unbekannt'); } catch (InvalidArgumentException) { }
// Bearbeiten und T2med lassen es stehen
Verzeichnis::speichern($eva, ['nummer' => '0011', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '01.02.1970', 'tel' => ['0170 1111199'], 'weg_da' => '1'], 'patient', 'Test');
check(Verzeichnis::vertretung($e($eva)), 'Bearbeiten ändert es nicht');
(new PDO('sqlite:' . Verzeichnis::datei()))->exec("UPDATE patienten SET quelle = 't2med', hand = 0"); $csv = "Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (privat)\r\n0011;Eva;Beispiel-Neu;01.02.1970;0170 1111111\r\n12;Ben;Beispiel;01.02.1970;0170 1111112\r\n";
Verzeichnis::importAblegen($csv); Verzeichnis::abgleich(true, 't2med');
check($e($eva)['nachname'] === 'Beispiel-Neu' && Verzeichnis::vertretung($e($eva)) && !Verzeichnis::vertretung($e($ben)), 'erneut eingelesen: bleibt');

// ---- Recall: nichts Neues, Vorhandenes ruht und ist danach wieder da
Verzeichnis::vertretungSetzen($eva, false, 'Carla'); $r = new Recall($env->db, new Zeiten($env->db), $dir, ['name' => 'Praxis Beispiel', 'telefon' => '030 1234500', 'signatur' => 'Ihr Praxisteam']); $heute = Zeiten::lang(Zeiten::heute());
foreach ([$eva, $ben] as $p) $r->vormerken($p, 2, $heute, 'Carla'); $vor = static fn(): array => array_column($r->liste(2, 'faellig'), 'vorname');
check(count($vor()) === 2 && count($r->faelligVon([$eva])) > 0 && $r->fuerPatient($eva) !== [], 'beide fällig');
Verzeichnis::vertretungSetzen($eva, true, 'Carla'); $zahl = (int)(new PDO("sqlite:$dir/recall.sqlite"))->query("SELECT COUNT(*) FROM posten WHERE rid = $eva")->fetchColumn();
check($vor() === ['Ben'] && $r->faelligVon([$eva]) === [] && $r->fuerPatient($eva) === [] && $r->passtZu($eva) === [] && $r->zahlen()[2]['faellig'] === 1 && $zahl === 1, 'ruht, auch „hier auch fällig“ am Hausbesuch, und bleibt gespeichert');
try { $r->vormerken($eva, 1, $heute, 'Carla'); check(false, 'hätte scheitern müssen'); } catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'Vertretungspatient'), $x->getMessage()); }
$k = bin2hex(random_bytes(8)); file_put_contents("$dir/ausw/recall-auswahl-$k.json", json_encode(['format' => 1, 'kennung' => $k, 'ziel' => 'recall', 'anlass' => 3, 'wer' => 'Carla', 'zeit' => time(), 'nummern' => ['11']]));
check($r->auswahlMeldungen() === 0 && $r->auswahlStand()[0]['zahlen'] === ['weg' => 1], 'auch aus einer alten Liste der Auswertung nicht');
Verzeichnis::vertretungSetzen($eva, false, 'Carla'); check(count($vor()) === 2 && $r->fuerPatient($eva) !== [], 'zurückgenommen: wieder da'); check($verlauf($eva)[0]['text'] === 'Vertretungspatient zurückgenommen', 'Verlauf beim Zurücknehmen');

// Steht er schon auf der Warteliste, geht er gleich herunter: weder „geht von selbst hinaus“ noch in den Zahlen; wer weiter drauf steht, bleibt
$warten = static fn(): array => array_column($r->heuteVonSelbst(), 'vorname'); $pdo = new PDO("sqlite:$dir/recall.sqlite"); $pdo->exec("UPDATE posten SET stand = 'warte', frei = " . (time() + 7200)); check(count($warten()) === 2 && $r->wartend() === 2, 'beide auf der Tagesliste');
Verzeichnis::vertretungSetzen($eva, true, 'Carla'); check($r->ruhen() === 1 && $warten() === ['Ben'] && $r->wartend() === 1 && $r->zahlen()[2]['warte'] === 1 && $r->ruhen() === 0, 'gleich herunter');
Verzeichnis::vertretungSetzen($eva, false, 'Carla'); check($vor() === ['Eva'] && $r->wartend() === 1, 'zurückgenommen: wieder fällig, geht aber nicht von selbst zurück auf die Liste'); $pdo->exec("UPDATE posten SET stand = 'offen', frei = 0");
// Auf „Für den nächsten Kontakt“ übernommen: Der Punkt aus dem Recall ruht mit, eigene Punkte bleiben
$l = new Kontaktliste($env->db, $dir); $l->dazu($eva, ['text' => 'Grippeimpfung', 'modul' => 'recall', 'kennung' => '1', 'faellig' => Zeiten::heute()], 'Carla'); $l->dazu($eva, ['text' => 'Blutdruckbuch mitbringen', 'faellig' => Zeiten::heute()], 'Carla');
$punkte = static fn(): array => array_column($l->punkte($eva), 'text'); $zahl = static function () use ($l, $eva, $env): array { $l->merken(); return [$l->offen($eva), count($l->ueberfaellig()), Kontaktliste::stand($env->db)]; }; check(count($punkte()) === 2 && $zahl() === [2, 2, 2], 'beide da');
Verzeichnis::vertretungSetzen($eva, true, 'Carla'); check($punkte() === ['Blutdruckbuch mitbringen'] && $zahl() === [1, 1, 1], 'Punkt aus dem Recall ruht: ' . json_encode([$punkte(), $zahl()]));
Verzeichnis::vertretungSetzen($eva, false, 'Carla'); check(count($punkte()) === 2 && $zahl() === [2, 2, 2], 'und ist wieder da');
// Mehrere zugleich: ein Eintrag im Verlauf
$n = count($verlauf($ben)); $los = microtime(true) + 1; $code = 'require ' . var_export(dirname(__DIR__, 2) . '/core/php/Verzeichnis.php', true) . '; Praxisherz\\Core\\Verzeichnis::$ordner = ' . var_export("$dir/patienten", true) . "; Praxisherz\\Core\\Verzeichnis::eintrag($ben); while (microtime(true) < $los) usleep(200); Praxisherz\\Core\\Verzeichnis::vertretungSetzen($ben, true, 'Dora');";
$alle = []; for ($i = 0; $i < 8; $i++) $alle[] = proc_open([PHP_BINARY, '-r', $code], [], $rohre); foreach ($alle as $p) check(proc_close($p) === 0, 'zugleich ohne Fehler'); check(Verzeichnis::vertretung($e($ben)) && count($verlauf($ben)) === $n + 1, 'acht Klicks, ein Eintrag: ' . (count($verlauf($ben)) - $n));
// Einlesen mit „fehlende entfernen“: Der markierte Patient bleibt, die anderen gehen
$pat('13', 'Uta'); (new PDO('sqlite:' . Verzeichnis::datei()))->exec("UPDATE patienten SET quelle = 't2med', hand = 0"); Verzeichnis::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (privat)\r\n0011;Eva;Beispiel-Neu;01.02.1970;0170 1111111\r\n");
$a = Verzeichnis::abgleich(true, 't2med', true); check($a['fehlen'] === 1 && Verzeichnis::nachPatientennummer('13') === null && $e($ben) && Verzeichnis::vertretung($e($ben)), 'fehlt in der Liste: markiert bleibt: ' . json_encode($a['fehlende'])); Verzeichnis::vertretungSetzen($ben, false, 'Carla');

// ---- Meldung aus dem Modul Auswertung
$melden = static function (array $m, string $von = 'auswertung') use ($dir): array {
    Verzeichnis::$besitzerVon = static fn(): string => $von; file_put_contents("$dir/eingang/" . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json', json_encode(['format' => 1] + $m)); return Verzeichnis::meldungen(['auswertung', 'telefon']);
};
$p = ['nummer' => '12', 'vorname' => 'Ben', 'nachname' => 'Beispiel', 'geburtsdatum' => '1970-02-01']; $m = ['patient' => $p, 'nur_nummer' => true, 'vertretung' => true, 'wer' => 'Dora'];
foreach ([[$m, 'telefon'], [['nur_nummer' => false] + $m, 'auswertung'], [['vertretung' => 1] + $m, 'auswertung'], [['patient' => ['geburtsdatum' => '1980-02-01'] + $p] + $m, 'auswertung'], [['patient' => ['nummer' => '99'] + $p] + $m, 'auswertung']] as $i => [$x, $von]) { $melden($x, $von); check(!Verzeichnis::vertretung($e($ben)), "Meldung $i wird abgelehnt"); }
check(Verzeichnis::nachPatientennummer('99') === null, 'legt niemanden an');
$melden($m); check(Verzeichnis::vertretung($e($ben)) && $verlauf($ben)[0]['wer'] === 'Dora (auswertung)' && glob("$dir/eingang/*") === [], 'übernommen: ' . json_encode($verlauf($ben)));
$melden(['vertretung' => false] + $m); check(!Verzeichnis::vertretung($e($ben)), 'und zurückgenommen');

// ---- Oberfläche: Übersicht, Liste, Karte; nur mit dem Recht auf das Verzeichnis und mit CSRF
[$a] = admin_browser($env); $env->user('bert'); $b = new Browser($env); $b->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$adr = Praxisherz\Core\PatientenSeite::uebersichtAdresse($ben); $h = $a->get($adr)->body;
check(preg_match('~<form[^>]*method="post"[^>]*>(?:(?!</form>).)*value="vertretung"(?:(?!</form>).)*name="an" value="1"(?:(?!</form>).)*data-frage="Als Vertretung markieren\?"~s', $h) === 1 && !str_contains($h, 'Zurücknehmen</button>'), 'Knopf mit Rückfrage');
$s = $b->post('/verwaltung/patienten', ['aktion' => 'vertretung', 'rid' => (string)$ben, 'an' => '1'])->status; check($s === 403 && !Verzeichnis::vertretung($e($ben)), "ohne Recht nicht: $s");
$s = $a->post('/verwaltung/patienten', ['aktion' => 'vertretung', 'rid' => (string)$ben, 'an' => 'x']); check(!Verzeichnis::vertretung($e($ben)), 'ungültige Auswahl');
$s = $a->post('/verwaltung/patienten', ['aktion' => 'vertretung', 'rid' => (string)$ben, 'an' => '1']); check($s->status === 303 && Verzeichnis::vertretung($e($ben)), 'gesetzt über die Seite'); check(str_contains($h, 'data-hilfe="Der Patient gehört zu einer anderen Praxis'), 'Was es bewirkt, steht vorher hinter dem „?“');
$h = $a->get($adr)->body; check(str_contains($h, '<strong>Vertretungspatient.</strong>') && str_contains($h, Symbole::VERTRETUNG) && !str_contains($h, 'data-frage="Als Vertretung') && preg_match('~name="an" value="0">(?:(?!</form>).)*Zurücknehmen~s', $h) === 1, 'Hinweis und Zurücknehmen ohne Rückfrage');
$h = $a->get('/verwaltung/patienten?filter=vertretung')->body; check(str_contains($h, '<span class="tag warn">Vertretung</span>') && str_contains($h, 'Vertretung 1</a>') && str_contains($h, 'Ben') && !str_contains($h, 'Beispiel-Neu'), 'Filter und Marke in der Liste');
check(str_contains($a->get("/verwaltung/patienten?id=$ben")->body, 'Ist als Vertretungspatient markiert.'), 'Verweis beim Bearbeiten');
$karte = static fn(): array => array_column(json_decode($a->defaultWeb()->handle(new Request('POST', '/patienten/karte', [], [], [Auth::COOKIE => $a->cookie], ['host' => $a->host, 'origin' => 'https://' . $a->host, 'user-agent' => 'Test', 'content-type' => 'application/json'], $a->ip,
    json_encode(['modul' => 'kasse', 'csrf' => Web::moduleCsrf($a->csrf, 'kasse'), 'patient' => $p])))->body, true)['verzeichnis']['lage'] ?? [], null, 'kurz');
check(($karte()['Vertretung']['stufe'] ?? '') === 'warn', 'Marke an der Patientenkarte in den Modulen: ' . json_encode($karte()));
$a->post('/verwaltung/patienten', ['aktion' => 'vertretung', 'rid' => (string)$ben, 'an' => '0']); check(!Verzeichnis::vertretung($e($ben)) && !isset($karte()['Vertretung']), 'zurückgenommen');

// ---- HZV bei anderem Arzt (Fassung 16): nur mit der Marke, von Hand, geht mit ihr zurück
Verzeichnis::$quartal = '2026-4'; $hzv = static fn(): string => Verzeichnis::vertretungHzv($e($ben))[0]; $knopf = static fn(string $w, ?string $war = null): object => $a->post('/verwaltung/patienten', ['aktion' => 'vertretung', 'rid' => (string)$ben, 'an' => 'hzv', 'hzv' => $w, 'war' => $war ?? $hzv()]);
try { Verzeichnis::vertretungHzvSetzen($ben, 'TK_HZV', 'x'); check(false, 'ohne Marke'); } catch (InvalidArgumentException $x) { check(str_contains($x->getMessage(), 'zuerst als Vertretungspatient'), $x->getMessage()); }
Verzeichnis::vertretungSetzen($ben, true, 'Carla'); try { Verzeichnis::vertretungHzvSetzen($ben, 'GIBTS_NICHT', 'x'); check(false, 'Vertrag unbekannt'); } catch (InvalidArgumentException) { } check($hzv() === '', 'noch nichts angegeben, nie Pflicht');
$z = new Zeiten($env->db); $land = $z->feiertage()['land']; check(!str_contains($a->get($adr)->body, 'HZV bei anderem Arzt'), 'ohne Bundesland mit Verträgen keine Auswahl: ' . $land);
$z->feiertageSpeichern('BY', [], [], false, false); $h = $a->get($adr)->body; check(str_contains($h, 'HZV bei anderem Arzt?') && str_contains($h, 'name="hzv" value="nein"') && str_contains($h, 'name="hzv" value="LKK_BY_HZV"') && !str_contains($h, 'AOK_BW_HZV') && !str_contains($h, 'weiß nicht'), 'Auswahl der Verträge des Landes');
check($knopf('TK_HZV')->status === 303 && $hzv() === 'TK_HZV' && Verzeichnis::vertretungHzv(['rid' => $ben]) === ['TK_HZV', '2026-4'] && Verzeichnis::verlauf($ben)[0]['text'] === 'HZV bei anderem Arzt: Techniker (TK)', 'ein Klick: ' . json_encode(Verzeichnis::verlauf($ben)[0]));
$h = $a->get($adr)->body; check(str_contains($h, '<strong>Techniker (TK)</strong> (von Hand ab 4/2026)') && str_contains($h, 'name="war" value="TK_HZV"') && str_contains($h, 'value="TK_HZV" aria-pressed="true"') && str_contains($h, 'weiß nicht') && !str_contains($h, 'laut T2med'), 'steht da und lässt sich ändern');
check(isset($karte()['Vertretung, HZV']) && !isset($karte()['Vertretung']) && str_contains($karte()['Vertretung, HZV']['text'], 'Techniker (TK)') && str_contains($karte()['Vertretung, HZV']['text'], 'HZV-Vertretung'), 'eine Marke an der Karte: ' . json_encode($karte()));
$h = $a->get('/verwaltung/patienten?filter=vertretung')->body; check(str_contains($h, '<span class="tag warn">Vertretung</span>') && !str_contains($h, 'Vertretung, HZV'), 'in der Liste überall dieselbe Marke'); $knopf('nein', ''); check($hzv() === 'TK_HZV', 'alte Seite: jemand hat inzwischen etwas angegeben');
foreach ([['war' => 'TK_HZV'], ['hzv' => 'nein']] as $x) { $a->post('/verwaltung/patienten', ['aktion' => 'vertretung', 'rid' => (string)$ben, 'an' => 'hzv'] + $x); check($hzv() === 'TK_HZV', 'fehlendes Feld löscht nichts: ' . json_encode($x)); }
$knopf('falsch'); check($hzv() === 'TK_HZV', 'Ungültiges ändert nichts'); $s = $b->post('/verwaltung/patienten', ['aktion' => 'vertretung', 'rid' => (string)$ben, 'an' => 'hzv', 'hzv' => 'nein'])->status; check($s === 403 && $hzv() === 'TK_HZV', 'ohne Recht nicht');
$knopf('nein'); check($hzv() === 'nein' && isset($karte()['Vertretung']), '„nein“: nur Vertretung'); $knopf(''); check($hzv() === '', 'zurückgenommen');
// Meldung aus der Auswertung
$m = ['patient' => $p, 'nur_nummer' => true, 'vertretung_hzv' => 'AOK_BY_HZV', 'wer' => 'Dora']; foreach ([[$m, 'telefon'], [['nur_nummer' => false] + $m, 'auswertung'], [['vertretung_hzv' => 'X'] + $m, 'auswertung'], [['vertretung_hzv' => true] + $m, 'auswertung']] as [$x, $von]) { $melden($x, $von); check($hzv() === '', 'abgelehnt: ' . json_encode([$von, $x['vertretung_hzv']])); }
foreach (['2027-1', '2025-3', '2026-5', '', 1] as $x) { $melden(['vertretung_hzv_ab' => $x] + $m); check($hzv() === '', 'Quartal abgelehnt: ' . json_encode($x)); } $melden(['vertretung_hzv_ab' => '2026-3'] + $m); check(Verzeichnis::vertretungHzv($e($ben)) === ['AOK_BY_HZV', '2026-3'], 'Angabe zum vorigen Quartal'); $melden($m); check(Verzeichnis::vertretungHzv($e($ben)) === ['AOK_BY_HZV', '2026-4'] && Verzeichnis::verlauf($ben)[0]['wer'] === 'Dora (auswertung)', 'übernommen');
Verzeichnis::vertretungSetzen($ben, false, 'Carla'); check($hzv() === '' && $e($ben)['vertretung_hzv'] === '' && $e($ben)['vertretung_hzv_ab'] === '', 'Marke zurück nimmt die Angabe mit'); $melden($m); check($hzv() === '' && !Verzeichnis::vertretung($e($ben)), 'ohne Marke setzt eine Meldung nichts');
// Hand gegen T2med: Reihenfolge und was dasteht. Von einem Quartal zum nächsten
$t2 = static function (string $stand, string $name, string $q) use ($env, $ben): void { (new Praxisherz\Core\Hausbesuche($env->db, new Zeiten($env->db), $env->config->dataDir))->daten()->ausSicherung([$ben => ['hzv_stand' => $stand, 'hzv_name' => $name, 'hzv_quartal' => $q]], 'T2med-Sicherung'); };
$steht = static function () use ($a, $adr): string { preg_match('~<div class="ph-vertr-hzv">.*?(?:</summary>|</p>)~s', $a->get($adr)->body, $x); return trim((string)preg_replace('/\s+/', ' ', strip_tags($x[0] ?? ''))); };
foreach ([['', '', '2026-4', '', '', false], ['nein', '2026-4', '2026-4', '', '', true], ['nein', '2026-4', '2026-3', '', '', false], ['TK_HZV', '2026-4', '2026-4', '2026-4', '', true], ['TK_HZV', '2026-4', '2027-1', '2027-1', '', false], ['TK_HZV', '2026-4', '2027-1', '', '', true], ['TK_HZV', '2026-4', '2027-1', '', '2026-4', false], ['TK_HZV', '2027-1', '2027-1', '', '2026-4', true]] as $i => [$w, $ab, $q, $l, $eigen, $soll]) check(Symbole::handZaehlt($w, $ab, $q, $l, $eigen) === $soll, "Reihenfolge $i");
Verzeichnis::vertretungSetzen($ben, true, 'Carla'); $t2('vertretung', 'AOK_BY_HZV', '2026-4'); check($steht() === 'HZV bei anderem Arzt: AOK Bayern (laut T2med) Ändern', 'nur T2med: ' . $steht());
$knopf('TK_HZV'); check($steht() === 'HZV bei anderem Arzt: Techniker (TK) (von Hand ab 4/2026; laut T2med: AOK Bayern) Ändern', 'Abweichung steht da: ' . $steht()); check(str_contains($karte()['Vertretung, HZV']['text'] ?? '', 'Techniker'), 'Karte: Hand');
Verzeichnis::$quartal = '2027-1'; $t2('vertretung', 'AOK_BY_HZV', '2027-1'); check($steht() === 'HZV bei anderem Arzt: AOK Bayern (laut T2med; von Hand 4/2026: Techniker (TK)) Ändern' && str_contains($karte()['Vertretung, HZV']['text'] ?? '', 'AOK Bayern'), 'neues Quartal: T2med geht vor: ' . $steht());
$knopf('TK_HZV'); check(Verzeichnis::vertretungHzv($e($ben)) === ['TK_HZV', '2027-1'] && str_starts_with($steht(), 'HZV bei anderem Arzt: Techniker'), 'dieselbe Antwort noch einmal gilt ab jetzt'); $n = count(Verzeichnis::verlauf($ben)); $knopf('TK_HZV'); check(count(Verzeichnis::verlauf($ben)) === $n, 'ohne Neues kein Eintrag');
$t2('aktiv', 'AOK_BY_HZV', '2027-1'); $h = $a->get($adr)->body; check(str_contains($h, 'Laut T2med ist er aber bei Ihnen in der HZV (AOK Bayern). Kommt er noch zur Vertretung?') && str_contains($h, 'Zurücknehmen') && $steht() === 'HZV bei anderem Arzt: Techniker (TK) (von Hand ab 1/2027, gilt hier nicht) Ändern' && isset($karte()['Vertretung']) && !isset($karte()['Vertretung, HZV']), 'inzwischen hier eingeschrieben: T2med geht vor, gefragt wird trotzdem: ' . $steht());
$t2('', '', ''); Verzeichnis::vertretungSetzen($ben, false, 'Carla'); Verzeichnis::$quartal = '2026-4';
// Ein Verzeichnis der Fassung 15 wird umgestellt, die Marken bleiben
Verzeichnis::vertretungSetzen($ben, true, 'Carla'); $d = new PDO('sqlite:' . Verzeichnis::datei()); $d->exec('ALTER TABLE patienten DROP COLUMN vertretung_hzv'); $d->exec('ALTER TABLE patienten DROP COLUMN vertretung_hzv_ab'); $d->exec('PRAGMA user_version = 15'); unset($d); Verzeichnis::zuruecksetzen();
Verzeichnis::vertretungHzvSetzen($ben, 'nein', 'Carla'); check($hzv() === 'nein' && Verzeichnis::vertretung($e($ben)) && (int)(new PDO('sqlite:' . Verzeichnis::datei()))->query('PRAGMA user_version')->fetchColumn() === Verzeichnis::FASSUNG, 'umgestellt');
// Jeder Vertrag jedes Landes hat einen Namen und darf angegeben werden; gilt ein Vertrag in mehreren Ländern, heißt er überall gleich (hzvName unten)
check(!array_diff(array_keys(Verzeichnis::HZV_VERTRAEGE), array_keys(Praxisherz\Core\Feiertage::LAENDER)), 'Land unbekannt');
foreach (Verzeichnis::HZV_VERTRAEGE as $l => $x) check(count($x) === count(array_unique($x)), "$l: zwei Verträge mit demselben Namen");
foreach (Verzeichnis::HZV_VERTRAEGE as $l => $x) foreach ($x as $v => $n) check(Verzeichnis::hzvName($v . '_S3') === $n && Verzeichnis::hzvGueltig($v), "$l: $v");
check(Verzeichnis::hzvName('GIBT_ES_NICHT') === 'GIBT_ES_NICHT' && !Verzeichnis::hzvGueltig('GIBT_ES_NICHT'), 'unbekannter Vertrag');
// Die Verträge selbst liegen nicht im Repository: Der erfundene Satz darf nur bekannte Kennungen haben, der echte (PRAXISHERZ_ZUSATZ) genau diese
$vertraege = static function (string $o, string $l): array { $x = array_map('basename', glob("$o/hzv/$l/*", GLOB_ONLYDIR) ?: []); sort($x); return $x; }; $zusatz = rtrim((string)getenv('PRAXISHERZ_ZUSATZ'), '/') . '/pakete';
$x = $vertraege(dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel/pakete', 'BY'); check($x !== [] && !array_diff($x, array_keys(Verzeichnis::HZV_VERTRAEGE['BY'])), 'Beispiel: bekannte Verträge');
if (is_dir("$zusatz/hzv")) foreach (array_keys(Verzeichnis::HZV_VERTRAEGE) as $l) { $y = array_keys(Verzeichnis::HZV_VERTRAEGE[$l]); sort($y); check($vertraege($zusatz, $l) === $y, "$l: dieselben Verträge wie in der Auswertung"); }
else echo "echte HZV-Verträge: übersprungen (PRAXISHERZ_ZUSATZ fehlt)\n";
echo "vertretung ok\n";
