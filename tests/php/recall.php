<?php
declare(strict_types=1);
// Recall (Praxis → Recall): Vormerken, Liste aus T2med, Einwilligung, gedrosselte Warteliste, Abbestellen, Seite mit Rechten. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Groups, Recall, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = tmpdir();
foreach (['patienten', 'aus', 'meld'] as $d) mkdir("$dir/$d");
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::zuruecksetzen();
Recall::$ausgang = "$dir/aus"; Recall::$meldungen = "$dir/meld"; Recall::$tagesstand = "$dir/tag.json";
$wirft = static function (callable $f, string $text): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return; } check(false, "ohne Fehler: $text"); };

$pat = static fn(string $nr, string $vor, string $mail = '', string $tel = ''): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => 'Beispiel', 'geburt' => '01.02.1970', 'email' => $mail, 'tel' => [$tel]], 'patient', 'Test');
$eva = $pat('1', 'Eva', 'eva@example.org', '0170 1111111');
$ben = $pat('2', 'Ben', '', '0170 2222222');
$udo = $pat('3', 'Udo', '', '030 1234567');
$ina = $pat('4', 'Ina', 'ina@example.org');
$kai = $pat('5', 'Kai', 'kai@example.org');
$ja = static fn(int $rid, string $stand = 'ja') => Verzeichnis::einwilligungSetzen($rid, $stand, 'muendlich', 'Test', null, 'erinnerung');
foreach ([$eva, $ben, $udo] as $r) $ja($r);
$ja($kai, 'nein');

$r = new Recall($env->db, new Zeiten($env->db), $dir, ['name' => 'Praxis Beispiel', 'telefon' => '030 1234500', 'signatur' => 'Ihr Praxisteam']);
check((fileperms("$dir/recall.sqlite") & 0777) === 0600, 'eigene Datei nur für die Basis');
$an = $r->anlaesse();
check(count($an) === 5 && Recall::rhythmus($an[1]) === 'jedes Jahr im Oktober' && Recall::rhythmus($an[2]) === 'alle 3 Jahre' && Recall::rhythmus($an[5]) === 'alle 10 Jahre', 'mitgelieferte Anlässe');

// Termine
check(Recall::termin($an[1], '2026-12-23') === '2026-12-23' && Recall::termin($an[1], '2026-03-01') === '2026-10-01', 'fällig ab bei „jedes Jahr im Oktober“');
foreach (['2026-10-14' => '2027-10-01', '2027-01-10' => '2027-10-01', '2026-09-20' => '2027-10-01'] as $tag => $soll) check(Recall::termin($an[1], $tag, true) === $soll, "nächster Herbst nach $tag");
check(Recall::termin(['art' => 'abstand', 'abstand' => 6] + $an[2], '2026-08-31', true) === '2027-02-28' && Recall::termin($an[4], '2026-08-31', true) === '', 'Monatsende, einmalig');

// Vormerken: Lage aus dem Verzeichnis
$heute = Zeiten::lang(Zeiten::heute());
foreach ([$eva, $ben, $udo, $ina, $kai] as $p) $r->vormerken($p, 1, $heute, 'Carla');
$r->vormerken($eva, 1, $heute, 'Carla');
$r->vormerken($eva, 2, '01.01.' . ((int)date('Y') + 2), 'Carla');
$z = $r->zahlen();
check($z[1] === ['faellig' => 2, 'spaeter' => 0, 'ohne' => 1, 'nein' => 1, 'anrufen' => 1, 'warte' => 0, 'geschickt' => 0, 'erledigt' => 0] && $z[2]['spaeter'] === 1, 'Zahlen: ' . json_encode($z));
check(array_column($r->liste(1, 'faellig'), 'lage', 'vorname') == ['Eva' => 'mail', 'Ben' => 'sms'], 'E-Mail vor SMS');
$wirft(fn() => $r->vormerken($eva, 1, '32.01.2027', 'x'), 'Datum');
$wirft(fn() => $r->vormerken(999, 1, $heute, 'x'), 'nicht mehr');

// Warteliste: ohne Briefkasten nichts, dann langsam
$jetzt = (int)strtotime('2026-12-22 10:00:00');          // Dienstag
$bk = static fn(int $zeit, bool $kann = true) => file_put_contents("$dir/meld/recall-briefkasten.json", json_encode(['format' => 1, 'url' => 'https://bogen.example.org', 'abbestellen' => $kann, 'zeit' => $zeit]));
check($r->schicken(1, 'Carla') === 2 && $r->wartend() === 2, 'nur Fällige mit Ja');
check(array_sum($r->lauf($jetzt)) === 0 && str_contains($r->hindernis($jetzt), 'Abbestellen'), 'ohne Briefkasten geht nichts hinaus');
$bk($jetzt - 3600); check($r->lauf($jetzt)['uebergeben'] === 0 && str_contains($r->hindernis($jetzt), 'nicht erreichbar'), 'veralteter Stand');
$bk($jetzt, false); check($r->lauf($jetzt)['uebergeben'] === 0, 'zu alter Briefkasten');
$bk($jetzt);
foreach (['2026-12-22 07:30:00', '2026-12-22 19:00:00', '2026-12-20 10:00:00'] as $zu) { $t = (int)strtotime($zu); $bk($t); check($r->lauf($t)['uebergeben'] === 0 && str_contains($r->hindernis($t), 'Praxistagen'), "nicht um $zu"); }
$bk($jetzt);
check($r->fertig($jetzt) === $jetzt + 360, 'zwei Nachrichten bei 20 je Stunde: 6 Minuten');
check($r->lauf($jetzt)['uebergeben'] === 1 && $r->lauf($jetzt + 60)['uebergeben'] === 0 && $r->lauf($jetzt + 120)['uebergeben'] === 0, 'eine alle drei Minuten');
$jobs = glob("$dir/aus/*.json");
$j = json_decode((string)file_get_contents($jobs[0]), true);
check(count($jobs) === 1 && $j['art'] === 'mail' && $j['an'] === ['eva@example.org'] && preg_match('#^https://bogen\.example\.org/a/([A-Za-z0-9_-]{22})$#D', $j['abbestellen'], $m) === 1 && str_contains($j['text'], $j['abbestellen']), 'Auftrag: ' . json_encode($j));
check(!preg_match('/Grippe|Impf|Eva|Beispiel,/', $j['betreff'] . $j['text']) && !str_contains($j['text'], '{{') && !str_contains($j['text'], 'Online buchen') && str_contains($j['text'], '030 1234500'), 'neutraler Text ohne leere Zeilen: ' . $j['text']);
check(!str_contains(basename($jobs[0]), $m[1]) && (fileperms($jobs[0]) & 0777) === 0660, 'Dateiname verrät die Kennung nicht');
$evaK = $m[1];
$ergebnis = static function (string $f, string $stand, string $meldung = '') use ($jetzt): void { unlink($f); file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode(['stand' => $stand, 'meldung' => $meldung, 'zeit' => $jetzt + 30])); };
$ergebnis($jobs[0], 'gesendet');

// Widerruf vor dem Versand: Ben ist an der Reihe, hat aber inzwischen abgelehnt
$ja($ben, 'nein');
$o = $r->lauf($jetzt + 180);
check($o['gesendet'] === 1 && $o['uebergeben'] === 0 && !glob("$dir/aus/*") && $r->wartend() === 0 && $r->zahlen()[1]['nein'] === 2, 'kurz vor dem Versand noch einmal geprüft: ' . json_encode($o));
$ja($ben);

// Tagesgrenze: die anderen E-Mails der Praxis zählen mit
$r->schicken(1, 'Carla');
file_put_contents("$dir/tag.json", json_encode(['tag' => '2026-12-22', 'mail' => 200]));
check($r->lauf($jetzt + 600)['uebergeben'] === 0 && str_contains($r->hindernis($jetzt + 600), 'Grenze'), 'Tagesgrenze mit allen E-Mails');
check($r->fertig($jetzt + 600) === (int)strtotime('2026-12-23 08:03:00'), 'fertig am nächsten Tag: ' . date('c', $r->fertig($jetzt + 600)));
file_put_contents("$dir/tag.json", json_encode(['tag' => '2026-12-21', 'mail' => 200]));
$r->anhalten(true);
check($r->lauf($jetzt + 600)['uebergeben'] === 0, 'angehalten');
$r->anhalten(false);
check($r->lauf($jetzt + 600)['uebergeben'] === 1, 'weiter');
$f = glob("$dir/aus/*.json")[0]; $j = json_decode((string)file_get_contents($f), true);
check($j['art'] === 'sms' && $j['an'] === '+491702222222' && mb_strlen($j['text']) <= Recall::SMS_MAX, 'SMS: ' . json_encode($j));
$wirft(fn() => $r->schritt((int)$r->liste(1, 'warte')[0]['id'], 'erledigt', 'x'), 'gerade verschickt');
$ergebnis($f, 'fehler', 'Empfänger unbekannt');
check($r->lauf($jetzt + 660)['fehler'] === 1 && $r->zahlen()[1]['anrufen'] === 2 && $r->liste(1, 'anrufen')[0]['fehler'] === 'Empfänger unbekannt', 'nicht zustellbar: bitte anrufen');

// Abbestellen mit einem Klick, „War ein Versehen“, fremde Kennung
$r->schritt((int)$r->liste(2, 'spaeter')[0]['id'], 'spaeter', 'Carla', $heute);
$r->schicken(2, 'Carla');
$ab = static fn(string $k, string $stand) => file_put_contents("$dir/meld/recall-abbestellt-$k.json", json_encode(['format' => 1, 'kennung' => $k, 'stand' => $stand, 'zeit' => 1]));
$ab($evaK, 'weg'); $ab(str_repeat('x', 22), 'weg');
$t = $jetzt + 700; $bk($t);
check($r->lauf($t)['abbestellt'] === 1 && glob("$dir/meld/recall-abbestellt-*") === [] && $r->wartend() === 0, 'abbestellt: Offenes gestoppt, Dateien weg');
$e = Verzeichnis::eintrag($eva);
check($e['einw_erinnerung'] === 'nein' && $e['einw_erinnerung_quelle'] === 'abbestellt' && $e['einw'] === '', 'nur „Erinnerungen“ steht auf Nein');
$ab($evaK, 'doch'); $r->lauf($t + 60);
$e = Verzeichnis::eintrag($eva);
check($e['einw_erinnerung'] === 'ja' && $e['einw_erinnerung_quelle'] === 'muendlich', 'Versehen: früherer Stand zurück');
$ab($evaK, 'weg'); $r->lauf($t + 120); $ja($eva, 'nein'); $ab($evaK, 'doch'); $r->lauf($t + 180);
check(Verzeichnis::eintrag($eva)['einw_erinnerung'] === 'nein', 'was die Praxis danach eingetragen hat, bleibt');
$ja($eva);

// Drei Fehlschläge nacheinander halten die Warteliste an
foreach (range(1, 3) as $i) { $env->db->store('recall.fehler', (string)($i - 1)); }
$r->schicken(2, 'Carla');
$t = $jetzt + 7200; $bk($t);
check($r->lauf($t)['uebergeben'] === 1, 'übergeben');
$ergebnis(glob("$dir/aus/*.json")[0], 'fehler', 'Tageslimit erreicht'); $r->lauf($t + 60);
check(str_contains($r->angehalten(), 'Tageslimit erreicht'), 'von selbst angehalten: ' . $r->angehalten());
$r->anhalten(false);

// Erledigt plant den nächsten Termin
$id = (int)$r->liste(1, 'geschickt')[0]['id'];
check(str_contains($r->schritt($id, 'erledigt', 'Carla'), 'Nächste Erinnerung ab 01.10.') && $r->zahlen()[1]['erledigt'] === 1 && $r->zahlen()[1]['spaeter'] === 1, 'nächster Herbst');

// Liste aus T2med
$csv = "Patientennummer;Geburtsdatum\n1;01.02.1970\n2;01.02.1971\n3;01.02.1970\n4;01.02.1970\n5;01.02.1970\n99;01.02.1970\n";
Verzeichnis::importAblegen($csv, 'recall');
$v = $r->ausListe(3);
check([$v['zeilen'], $v['mail'], $v['sms'], $v['anrufen'], $v['ohne'], $v['nein'], $v['andere'], $v['fehlen']] === [6, 1, 0, 1, 1, 1, 1, 1], 'Vorschau: ' . json_encode($v));
check($r->ausListe(1)['schon'] === 4, 'schon vorgemerkt');
$wirft(fn() => Verzeichnis::abgleich(), 'keine Liste');
$r->ausListe(3, true, $heute, 'Carla');
check($r->zahlen()[3]['faellig'] === 1 && $r->zahlen()[3]['ohne'] === 1 && !Verzeichnis::importOffen() && Verzeichnis::stand()['patienten'] === 5, 'vorgemerkt, niemand angelegt');
$ja($ina); check($r->zahlen()[3]['faellig'] === 2, 'mit dem Ja rückt der Patient nach');
Verzeichnis::entfernen($ina); $r->lauf($t + 120);
check($r->zahlen()[3]['faellig'] === 1 && (int)(new PDO("sqlite:$dir/recall.sqlite"))->query("SELECT COUNT(*) FROM posten WHERE rid = $ina")->fetchColumn() === 0, 'im Verzeichnis gelöscht: Einträge weg');

// Einstellungen und Anlässe
$gut = array_map('strval', Recall::VORGABE);
$wirft(fn() => $r->einstellungenSpeichern(['sms' => 'ohne Link'] + $gut), 'abbestellen');
$wirft(fn() => $r->einstellungenSpeichern(['je_stunde' => '0'] + $gut), 'Je Stunde');
$wirft(fn() => $r->einstellungenSpeichern(['mail' => '{{abbestellen}} {{anlass}}'] + $gut), 'anlass');
$wirft(fn() => $r->einstellungenSpeichern(['termin' => 'http://example.org'] + $gut), 'https');
$r->einstellungenSpeichern(['je_stunde' => '30', 'termin' => 'https://termin.example.org/buchen'] + $gut);
check($r->einstellungen()['je_stunde'] === 30 && str_contains($r->text($r->einstellungen()['mail'], 'L'), 'Online buchen: https://termin.example.org/buchen'), 'gespeichert, Terminlink im Text');
$wirft(fn() => $r->anlassSpeichern(0, ['name' => 'grippeimpfung', 'art' => 'einmalig']), 'schon');
$neu = $r->anlassSpeichern(0, ['name' => 'Kontrolle', 'art' => 'abstand', 'abstand' => '6', 'symbol' => 'herz']);
$r->anlassLoeschen($neu); check(count($r->anlaesse()) === 5, 'Anlass angelegt und gelöscht');

// ---- Seite: Recht „core:recall“ (MFA vorgewählt) ------------------------------------------------------------------------------
check(in_array('core:recall', (new Groups($env->db, $env->modules))->get('MFA')['rechte'], true), 'MFA mit Recht Recall');
[$cid] = $env->user('carla'); $env->users->setRoles($cid, ['MFA']);
$b = new Browser($env);
$b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$b->get('/konto');
$p = $b->get('/verwaltung/recall');
check($p->status === 200 && str_contains($p->body, 'Grippeimpfung') && str_contains($p->body, 'href="/verwaltung/recall"') && str_contains($p->body, 'nichts fällig'), 'Startseite ' . $p->status);
check($b->post('/verwaltung/recall', ['aktion' => 'vormerken', 'rid' => (string)$eva, 'anlass' => '1', 'faellig' => $heute])->status === 303, 'vormerken');
$p = $b->get('/verwaltung/recall');
check(str_contains($p->body, '1 schicken') && preg_match('#href="/verwaltung/recall".*?badge[^>]*>1<#s', $p->body) === 1, 'Karte und Zahl in der Seitenleiste');
$p = $b->get('/verwaltung/recall?anlass=1');
check(str_contains($p->body, 'Beispiel, Eva') && str_contains($p->body, 'data-loeschen') && !str_contains($p->body, 'eva@example.org'), 'Liste');
check($b->post('/verwaltung/recall', ['aktion' => 'schicken', 'anlass' => '1'])->status === 303 && str_contains($s = $b->get('/verwaltung/recall')->body, '1 Nachricht wartet') && str_contains($s, 'Anhalten'), 'Warteliste');
$b->post('/verwaltung/recall', ['aktion' => 'anhalten']); check(str_contains($b->get('/verwaltung/recall')->body, 'Weiter verschicken'), 'angehalten');
foreach (['?ansicht=einlesen', '?ansicht=verlauf', '?ansicht=einstellungen', '?neu=1&q=Eva', '?neu=1&rid=' . $eva, '?bearbeiten=1', '?bearbeiten=neu', '?gruppe=anrufen', '?anlass=1&gruppe=ohne'] as $q) check($b->get('/verwaltung/recall' . $q)->status === 200, "Seite $q");
// Was fehlt, steht mit dem Weg dorthin da: Zustimmung und Nummer im Verzeichnis nur mit dem Recht darauf, Briefkasten und Tablet nur für Admins
$ohne = $b->get('/verwaltung/recall?anlass=1&gruppe=ohne')->body;
$verz = '/verwaltung/patienten?id=';
check(str_contains($ohne, 'Beim nächsten Besuch fragen') && str_contains($ohne, 'mündlich über die Einwilligungen') && !str_contains($ohne, 'Tablet einrichten'), 'Satz zu denen ohne Antwort');
check(str_contains($b->get('/verwaltung/recall?neu=1&rid=' . $kai)->body, 'href="' . $verz . $kai . '#einwilligungen">Ändern</a>') && str_contains($b->get('/verwaltung/recall?neu=1&rid=' . $kai)->body, 'uebersicht'), 'Name und Zustimmung verlinkt');
check(str_contains($b->get('/verwaltung/recall?neu=1')->body, 'data-rc-suche="' . Praxisherz\Core\Web::moduleCsrf($b->csrf, 'core') . '"'), 'Suche beim Tippen');
$seite = static function (bool $tel, bool $verz, bool $admin, bool $bogen, bool $geraet) use ($r): array {
    $s = new Praxisherz\Core\RecallSeite($r, 'marke', $tel, $verz, $admin, $bogen, $geraet);
    $zeile = new ReflectionMethod($s, 'zeile'); $weg = new ReflectionMethod($s, 'briefkastenWeg');
    return [static fn(array $x, string $g) => (string)$zeile->invoke($s, $x, $g, 1), static fn() => (string)$weg->invoke($s), $s];
};
$x = ['rid' => $eva] + $r->liste(1, 'erledigt')[0];
$leer = ['rid' => 999] + $x;
[$z1] = $seite(true, true, false, true, true); [$z2] = $seite(false, false, false, false, false);
check(str_contains($z1($x, 'anrufen'), 'data-rc-anrufen="') && !str_contains($z1($x, 'anrufen'), 'waehlen='), 'Anrufen wählt sofort, keine Nummer in der Adresse: ' . $z1($x, 'anrufen'));
check(!str_contains($z2($x, 'anrufen'), 'data-rc-anrufen') && str_contains($z2($x, 'anrufen'), 'Tel. '), 'ohne Recht zum Wählen nur die Nummer');
check(str_contains($z1($leer, 'anrufen'), 'Keine Telefonnummer') && str_contains($z1($leer, 'anrufen'), '#vz-handy') && !str_contains($z2($leer, 'anrufen'), '#vz-handy'), 'ohne Nummer: Eintragen nur mit Recht');
check(str_contains($z1($x, 'ohne'), '#einwilligungen') && !str_contains($z2($x, 'ohne'), '#einwilligungen'), 'Zustimmung je Zeile');
$r->anhalten(false); rename("$dir/meld/recall-briefkasten.json", "$dir/bk.json");
[, $w1] = $seite(false, false, true, true, false); [, $w2] = $seite(false, false, true, false, false); [, $w3] = $seite(false, false, false, true, false);
check(str_contains($w1(), '/fragebogen/einstellungen#briefkasten') && str_contains($w2(), '/verwaltung/module#m-fragebogen') && !str_contains($w2(), '#briefkasten') && str_contains($w3(), 'Admin fragen') && !str_contains($w3(), '<a'), 'Briefkasten fehlt: ' . $w1() . $w2() . $w3());
rename("$dir/bk.json", "$dir/meld/recall-briefkasten.json");
check($w1() === '', 'mit Briefkasten kein Weg dorthin');
$x = $b->req('POST', '/verwaltung/recall/einlesen?von=0&gesamt=5', [], ['x-praxisherz-csrf' => $b->csrf, 'content-type' => 'application/octet-stream']);
check($x->status === 422 && str_contains($x->body, 'leer') && $b->req('POST', '/verwaltung/recall/einlesen?von=0&gesamt=5')->status === 403, 'Hochladen erreicht das Einlesen, nur mit CSRF');
Verzeichnis::importTeil($csv, 0, strlen($csv), null, 'recall');
for ($i = 0; $i < 3; $i++) $x = $b->req('POST', '/verwaltung/recall/einlesen/lesen', [], ['x-praxisherz-csrf' => $b->csrf]);
check(str_contains($x->body, 'bereit'), 'gelesen: ' . $x->body);
$p = $b->get('/verwaltung/recall?ansicht=einlesen&anlass=4');
check(str_contains($p->body, 'noch nicht gefragt') || str_contains($p->body, 'vormerken</button>'), 'Vorschau auf der Seite');
check(!str_contains($b->get('/verwaltung/patienten?ansicht=pruefen')->body, 'import-anwenden'), 'Verzeichnis bietet die Recall-Liste nicht zum Einlesen an');
check($b->post('/verwaltung/recall', ['aktion' => 'import', 'anlass' => '4', 'faellig' => $heute])->status === 303, 'übernommen');
$f = $b->post('/verwaltung/recall', ['aktion' => 'einstellungen', 'mail' => 'kein Link'] + $gut);
check($f->status === 422 && str_contains($f->body, 'kein Link') && str_contains($f->body, 'abbestellen'), 'Fehler: Eingabe bleibt');
$env->users->setRoles($cid, []);
$c2 = new Browser($env); $c2->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']); $c2->get('/konto');
check($c2->get('/verwaltung/recall')->status === 403 && !str_contains($c2->get('/konto')->body, '/verwaltung/recall'), 'ohne Recht');
echo "recall ok\n";
