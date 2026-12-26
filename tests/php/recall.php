<?php
declare(strict_types=1);
// Recall (Praxis → Recall): Vormerken, Liste aus T2med, Einwilligung, gedrosselte Warteliste, Abbestellen, Seite mit Rechten. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Groups, Recall, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = tmpdir();
foreach (['patienten', 'aus', 'meld', 'sono', 'dok', 'alt'] as $d) mkdir("$dir/$d");
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::zuruecksetzen();
Recall::$ausgang = "$dir/aus"; Recall::$meldungen = "$dir/meld"; Recall::$tagesstand = "$dir/tag.json"; Recall::$sono = "$dir/sono"; Recall::$dokumente = "$dir/dok"; Recall::$auswertung = "$dir/ausw";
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
check(!preg_match('/Grippe|Impf|Eva|Beispiel,/', $j['betreff'] . $j['text']) && !str_contains($j['text'], '{{') && !str_contains($j['text'], 'Online buchen') && !str_contains($j['text'], 'Worum') && !str_contains($j['text'], "\n\n\n") && str_contains($j['text'], '030 1234500'), 'ohne „So steht es in der Nachricht“: neutraler Text ohne leere Zeilen: ' . $j['text']);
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
$wirft(fn() => $r->einstellungenSpeichern(['mail' => '{{abbestellen}} {{name}}'] + $gut), 'name');
foreach (['sms' => "{{praxis}}: Bitte melden wegen {{anlass}}, Tel. 1. Abmelden: {{abbestellen}}", 'mail' => "Guten Tag\nTel. {{ praxis_telefon }} – {{abbestellen}}"] as $w => $t2) $wirft(fn() => $r->einstellungenSpeichern([$w => $t2] + $gut), 'eigene Zeile');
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
// ---- Vorlauf und „So steht es in der Nachricht“ -------------------------------------------------------------------------------
check((int)$an[3]['vorlauf'] === 4 && $an[3]['text'] === 'Ultraschallkontrolle' && $an[3]['quelle'] === 'sono' && (int)$an[1]['vorlauf'] === 0 && $an[1]['text'] === '' && Recall::wann($an[3]) === 'nach Eintrag, 4 Wochen vorher', 'Sono-Kontrolle: 4 Wochen vorher');
$wirft(fn() => $r->anlassSpeichern(1, ['vorlauf' => '27'] + $an[1]), 'Vorlauf');
$wirft(fn() => $r->anlassSpeichern(1, ['text' => '{{signatur}}'] + $an[1]), 'Nachricht');
$worum = static fn(array ...$x): string => Recall::worum(array_map(static fn($y) => ['atext' => $y[0], 'zusatz' => $y[1] ?? ''], $x));
check($worum(['Ultraschallkontrolle', 'schilddruese']) === 'Ultraschallkontrolle Schilddrüse' && $worum(['Ultraschallkontrolle', 'frei:0123456789abcdef']) === 'Ultraschallkontrolle' && $worum(['']) === ''
    && $worum(['Ultraschallkontrolle', 'abdomen'], [''], ['Impfung'], ['Ultraschallkontrolle', 'schilddruese']) === 'Ultraschallkontrolle (Bauch, Schilddrüse), Impfung', 'worum es geht');

// ---- Kontrollen aus Sono: in der Datei, die auch die Seite benutzt ----------------------------------------------------
$datei = $env->config->dataDir . '/recall.sqlite';
(new PDO("sqlite:$datei"))->exec('DELETE FROM posten');
$r = new Recall($env->db, new Zeiten($env->db), $env->config->dataDir, ['name' => 'Praxis Beispiel', 'telefon' => '030 1234500', 'signatur' => 'Ihr Praxisteam']);
$pia = $pat('7001', 'Pia', 'pia@example.org', '0170 7000001'); $ja($pia);
$tag = static fn(int $n): string => Zeiten::plus(Zeiten::heute(), $n);
$k = static fn(int $n): string => sprintf('%016x', $n);
$melde = static function (int $n, string $art, string $untersucht, string $termin, array $mehr = []) use ($dir, $k): string {
    file_put_contents($f = "$dir/sono/recall-{$k($n)}.json", json_encode($mehr + ['format' => 1, 'kennung' => $k($n), 'nummer' => '007001', 'geburt' => '1970-02-01', 'art' => $art, 'untersucht' => $untersucht, 'termin' => $termin, 'zeit' => time()]));
    return $f;
};
$po = static fn(int $rid): array => array_column((new PDO("sqlite:$datei"))->query("SELECT zusatz, stand || ' ' || faellig AS s FROM posten WHERE rid = $rid ORDER BY id")->fetchAll(PDO::FETCH_ASSOC), 's', 'zusatz');
$melde(1, 'abdomen', $tag(-1), $tag(29)); $melde(2, 'schilddruese', $tag(-1), $tag(20)); $melde(3, 'frei', $tag(-1), $tag(300));
check(Recall::sonoWartet() && $r->lauf()['aus Sono vorgemerkt'] === 3 && !Recall::sonoWartet(), 'übernommen, Dateien weg');
check($po($pia) === ['abdomen' => 'offen ' . $tag(29), 'schilddruese' => 'offen ' . $tag(20), 'frei:' . $k(3) => 'offen ' . $tag(300)], 'Bauch und Schilddrüse nebeneinander: ' . json_encode($po($pia)));
check(array_column($r->liste(3, 'faellig'), 'zusatz') === ['schilddruese'] && count(array_filter($r->liste(3, 'spaeter'), static fn($x) => $x['rid'] == $pia)) === 2, '20 Tage vorher fällig, 29 Tage vorher noch nicht');
$z = $r->zahlen()[3]; check($z['faellig'] === 1, 'Karte rechnet mit demselben Vorlauf: ' . json_encode($z));
$melde(1, 'abdomen', $tag(-1), $tag(27)); $r->lauf();
check($po($pia)['abdomen'] === 'offen ' . $tag(27) && count($po($pia)) === 3 && $r->zahlen()[3]['faellig'] === 2, 'dieselbe Untersuchung ersetzt ihren Eintrag');
$melde(1, 'abdomen', $tag(-1), $tag(27)); check($r->lauf()['aus Sono vorgemerkt'] === 0, 'noch einmal gemeldet: nichts doppelt');
// Beide in einer Nachricht, mit Untersuchung, ohne Namen; Betreff neutral
$p = $b->get('/verwaltung/recall?anlass=3');
check(str_contains($p->body, 'Schilddrüse') && str_contains($p->body, 'Termin ' . Zeiten::lang($tag(20))) && str_contains($b->get('/verwaltung/recall?anlass=3&gruppe=spaeter')->body, 'Erinnerung ab ' . Zeiten::lang($tag(300 - 28))), 'Liste zeigt den Termin der Kontrolle');
foreach (glob("$dir/aus/*") as $f) unlink($f);
$pdo = new PDO("sqlite:$datei"); $pdo->exec("UPDATE posten SET stand = 'offen' WHERE stand IN ('warte', 'unterwegs')"); $pdo->exec('UPDATE posten SET uebergeben = 0');
$ja($pia, ''); $r->anhalten(false); check($r->schicken(3, 'x') === 0, 'ohne Ja kommt auch die Sono-Kontrolle nicht in die Warteliste'); $ja($pia);
check($r->schicken(3, 'Carla') === 2 && $r->wartend() === 1, 'zwei Kontrollen, eine Nachricht');
// Das Organ steht nur in der Nachricht, wenn ein Admin es eingeschaltet hat (Praxis → Texte und Signatur, „Was Nachrichten nennen dürfen“)
$probe = $r->sms('https://briefkasten.example.org/a/x', $r->einstellungen(), [['atext' => 'Ultraschallkontrolle', 'zusatz' => 'schilddruese'], ['atext' => 'Ultraschallkontrolle', 'zusatz' => 'abdomen']]);
check(str_contains($probe, "Worum es geht: Ultraschallkontrolle\n") && !preg_match('/Schilddr|Bauch/', $probe), 'Vorgabe: ohne Organ: ' . $probe);
(new \Praxisherz\Core\Texte($env->db))->nennenSetzen('erinnerung', true, true, 'Erika Admin');
$t = $jetzt + 20 * 86400; $bk($t);          // Montag, 11.01.2027
check($r->lauf($t)['uebergeben'] === 1, 'übergeben: ' . $r->hindernis($t));
$j = json_decode((string)file_get_contents(glob("$dir/aus/*.json")[0]), true);
check(str_contains($j['text'], 'Worum es geht: Ultraschallkontrolle (Schilddrüse, Bauch)') || str_contains($j['text'], 'Worum es geht: Ultraschallkontrolle (Bauch, Schilddrüse)'), 'beide genannt: ' . $j['text']);
check($j['betreff'] === Recall::VORGABE['betreff'] && !preg_match('/Pia|Beispiel,/', $j['text']), 'Betreff neutral, kein Name');
// Solange die Nachricht unterwegs ist, wartet die spätere Untersuchung; danach erledigt sie die alte Erinnerung
$f = $melde(4, 'abdomen', $tag(0), $tag(180)); $r->lauf($t + 5);
$wartet = glob("$dir/sono/*"); check(count($wartet) === 1 && Recall::sonoWartet(), 'unterwegs: später noch einmal');
$ergebnis(glob("$dir/aus/*.json")[0], 'gesendet'); $r->lauf($t + 60);
check($r->sonoMeldungen() === 1 && glob("$dir/sono/*") === [] && $pdo->query("SELECT stand FROM posten WHERE quelle = '{$k(1)}'")->fetchColumn() === 'erledigt' && $po($pia)['abdomen'] === 'offen ' . $tag(180) && str_starts_with($po($pia)['schilddruese'], 'gesendet'), 'spätere Untersuchung derselben Art: alte erledigt, nächste vorgemerkt');
$melde(1, 'abdomen', $tag(-1), $tag(40)); $r->lauf();
check($po($pia)['abdomen'] === 'offen ' . $tag(180), 'frühere Untersuchung noch einmal abgeschlossen: die spätere zählt');
$melde(5, 'schilddruese', $tag(0), ''); $melde(4, 'abdomen', $tag(0), ''); $r->lauf();
check($po($pia) == ['abdomen' => 'erledigt ' . $tag(27), 'schilddruese' => 'erledigt ' . $tag(20), 'frei:' . $k(3) => 'offen ' . $tag(300)], 'ohne neue Kontrolle: erledigt bzw. zurückgezogen: ' . json_encode($po($pia)));
// Nicht im Verzeichnis: warten, dann zählen; nie jemanden anlegen
$n0 = Verzeichnis::stand()['patienten'];
$melde(6, 'echo', $tag(0), $tag(90), ['nummer' => '7002']); $melde(7, 'echo', $tag(0), $tag(90), ['geburt' => '1971-02-01']); $melde(8, 'echo', $tag(0), '', ['nummer' => '7003']); $r->lauf();
check(count($r->sonoOffen()) === 2 && array_sum(array_column($r->sonoOffen(), 'verfallen')) === 0 && count(glob("$dir/sono/*")) === 2, 'anderes Geburtsdatum und unbekannte Nummer warten');
check(str_contains($b->get('/verwaltung/recall')->body, '2 Kontrollen aus Sono warten') && str_contains($b->get('/verwaltung/recall')->body, 'Nr. 7002'), 'auf der Seite zu sehen');
$ole = Verzeichnis::speichern(0, ['nummer' => '7002', 'vorname' => 'Ole', 'nachname' => 'Beispiel', 'geburt' => '01.02.1970', 'email' => 'ole@example.org', 'tel' => ['']], 'patient', 'Test');
check($r->lauf()['aus Sono vorgemerkt'] === 1 && $po($ole)['echo'] === 'offen ' . $tag(90) && Verzeichnis::stand()['patienten'] === $n0 + 1, 'sobald er dort steht, vorgemerkt');
$r->lauf(time() + Recall::SONO_WARTEN + 60);
check(array_column($r->sonoOffen(), 'verfallen') === [1] && glob("$dir/sono/*") === [], 'wartet nicht ewig');
check(str_contains($b->get('/verwaltung/recall')->body, 'nicht vorgemerkt') && $b->post('/verwaltung/recall', ['aktion' => 'sono-gesehen'])->status === 303 && $r->sonoOffen() === [], 'gesehen');
// Ungültiges verfällt, ohne etwas anzulegen
foreach ([['format' => 2], ['kennung' => $k(99)], ['nummer' => '7001; DROP'], ['geburt' => '1970-02-30'], ['art' => 'unbekannt'], ['art' => ['x']], ['termin' => $tag(-5)], ['untersucht' => $tag(9)], ['zeit' => 'x']] as $i => $falsch) $melde(20 + $i, 'aorta', $tag(0), $tag(90), $falsch);
file_put_contents("$dir/sono/recall-xx.json", '{}'); symlink('/etc/passwd', "$dir/sono/recall-{$k(50)}.json"); $r->lauf();
check(glob("$dir/sono/*") === [] && count($po($pia)) === 3 && count($r->sonoOffen()) === 11 && is_file('/etc/passwd'), 'Ungültiges verworfen: ' . count($r->sonoOffen()));
$r->sonoGesehen();
check(!str_contains((string)file_get_contents("$dir/patienten/patienten.sqlite"), 'Ultraschall') && !str_contains((string)file_get_contents("$dir/patienten/patienten.sqlite"), 'schilddruese'), 'nichts davon im Patientenverzeichnis');
// Anlass bearbeiten: Vorlauf und Text in der Nachricht
$p = $b->get('/verwaltung/recall?bearbeiten=3')->body;
check(str_contains($p, 'So steht es in der Nachricht') && str_contains($p, 'value="Ultraschallkontrolle"') && str_contains($p, 'name="vorlauf" type="number" min="0" max="26" value="4"') && !str_contains($p, 'nie in der Nachricht'), 'Formular des Anlasses');
check($b->post('/verwaltung/recall', ['aktion' => 'anlass', 'id' => '1', 'name' => 'Grippeimpfung', 'art' => 'monat', 'monat' => '10', 'symbol' => 'spritze', 'vorlauf' => '2', 'text' => 'Grippeimpfung'])->status === 303 && (int)$r->anlaesse()[1]['vorlauf'] === 2 && $r->anlaesse()[1]['text'] === 'Grippeimpfung', 'gespeichert');
check(str_contains($b->get('/verwaltung/recall?ansicht=einstellungen')->body, 'Worum es geht: Ultraschallkontrolle Schilddrüse'), 'Probe zeigt den Anlass');
// Gelöschter Anlass kommt mit der nächsten Kontrolle zurück
$r->anlassLoeschen(3); $melde(9, 'venen', $tag(0), ''); $r->lauf(); check(!in_array('sono', array_column($r->anlaesse(), 'quelle'), true), 'ohne Kontrolle bleibt er weg');
$melde(9, 'venen', $tag(0), $tag(90)); $r->lauf(); $s = array_values(array_filter($r->anlaesse(), static fn($a) => $a['quelle'] === 'sono'));
check(count($s) === 1 && (int)$s[0]['vorlauf'] === 4 && $s[0]['text'] === 'Ultraschallkontrolle', 'Anlass wieder da');
// SMS: der längste Anlass passt, sonst entfällt er statt abzuschneiden
check($r->smsLaenge($r->einstellungen()) <= Recall::SMS_MAX, 'Vorgabe der SMS passt mit Anlass: ' . $r->smsLaenge($r->einstellungen()));
$lang = ['sms' => str_repeat('a', 210) . "\nWorum: {{anlass}}\n{{abbestellen}}"] + $r->einstellungen(); $link = 'https://' . str_repeat('x', 65);
$alle = array_map(static fn($z) => ['atext' => 'Ultraschallkontrolle', 'zusatz' => $z], ['abdomen', 'schilddruese']);
check(!str_contains($r->sms($link, $lang, $alle), 'Worum') && mb_strlen($r->sms($link, $lang, $alle)) <= Recall::SMS_MAX, 'zu lang: ohne Anlass');
$lang['sms'] = str_repeat('a', 202) . "\nWorum: {{anlass}}\n{{abbestellen}}";
check(str_contains($r->sms($link, $lang, $alle), 'Ultraschallkontrolle Bauch u. a.'), 'etwas zu lang: u. a.: ' . $r->sms($link, $lang, $alle));

// ---- Sono: ersetzen, zurückziehen, wiederkommen ------------------------------------------------------------------------------
$pdo->exec('DELETE FROM posten'); $nr = 100;
$lauf = static function () use ($r): void { $r->sonoMeldungen(); };
$alle = static fn(int $n): array => $pdo->query("SELECT zusatz || ' ' || stand || ' ' || faellig FROM posten WHERE quelle = '{$k($n)}' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
$weg = static fn(int $n) => file_put_contents("$dir/sono/recall-{$k($n)}.json", json_encode(['format' => 1, 'kennung' => $k($n), 'geloescht' => true]));
$leer = static function () use ($pdo): void { $pdo->exec('DELETE FROM posten'); };
// Art berichtigt, mit und ohne neue Kontrolle
$melde(1, 'abdomen', $tag(-1), $tag(180)); $lauf(); $melde(1, 'schilddruese', $tag(-1), $tag(180)); $lauf();
check($alle(1) === ['schilddruese offen ' . $tag(180)], 'andere Art: alter Eintrag weg: ' . json_encode($alle(1)));
$melde(1, 'abdomen', $tag(-1), ''); $lauf(); check($alle(1) === [], 'andere Art ohne Kontrolle: nichts bleibt');
// Termin nach einer verschickten Erinnerung geändert und zurückgeändert
$melde(2, 'abdomen', $tag(-1), $tag(20)); $lauf(); $pdo->exec("UPDATE posten SET stand = 'gesendet', gesendet = 5, kennung = 'abc'");
$melde(2, 'abdomen', $tag(-1), $tag(365)); $lauf(); check($alle(2) === ['abdomen erledigt ' . $tag(20), 'abdomen offen ' . $tag(365)], 'verschickt, neuer Termin: ' . json_encode($alle(2)));
$melde(2, 'abdomen', $tag(-1), $tag(20)); $lauf(); check($alle(2) === ['abdomen gesendet ' . $tag(20)], 'zurückgeändert: ' . json_encode($alle(2)));
// Nach gescheitertem Versand zurückgezogen und wieder vereinbart; von der Praxis Erledigtes kommt nicht wieder
$leer(); $melde(3, 'abdomen', $tag(-1), $tag(180)); $lauf(); $pdo->exec("UPDATE posten SET kennung = 'abd', fehler = 'x'");
$melde(3, 'abdomen', $tag(-1), ''); $lauf(); check($alle(3) === ['abdomen erledigt ' . $tag(180)], 'zurückgezogen');
$melde(3, 'abdomen', $tag(-1), $tag(180)); check($r->sonoMeldungen() === 1 && $alle(3) === ['abdomen offen ' . $tag(180)], 'wieder vereinbart: wieder offen');
$r->schritt((int)$pdo->query('SELECT id FROM posten')->fetchColumn(), 'erledigt', 'Carla'); $melde(3, 'abdomen', $tag(-1), $tag(180)); $lauf(); check($alle(3) === ['abdomen erledigt ' . $tag(180)], 'von der Praxis erledigt bleibt erledigt');
// Spätere Untersuchung versehentlich abgeschlossen und gelöscht: die frühere Kontrolle gilt wieder (beides in einem Lauf), auch wenn die spätere schon einmal hinausging
foreach (['', 'abe'] as $kn) {
    $leer(); $melde(4, 'abdomen', $tag(-30), $tag(180)); $lauf(); $melde(5, 'abdomen', $tag(0), $tag(300)); $lauf(); $pdo->exec("UPDATE posten SET kennung = '$kn' WHERE quelle = '{$k(5)}'");
    check($alle(4) === ['abdomen erledigt ' . $tag(180)] && $alle(5) === ['abdomen offen ' . $tag(300)], 'spätere erledigt die frühere');
    $weg(5); $melde(4, 'abdomen', $tag(-30), $tag(180)); $lauf();
    check($alle(4) === ['abdomen offen ' . $tag(180)] && $alle(5) === ($kn === '' ? [] : ['abdomen erledigt ' . $tag(300)]) && glob("$dir/sono/*") === [], 'gelöscht: die frühere gilt wieder: ' . json_encode([$alle(4), $alle(5)]));
}
// Geburtsdatum im Verzeichnis inzwischen anders: zurückgezogen wird trotzdem, und bei einer neuen Meldung wartet auch der alte Eintrag
$leer(); $geb = static fn(string $g) => Verzeichnis::speichern($pia, ['nummer' => '7001', 'vorname' => 'Pia', 'nachname' => 'Beispiel', 'geburt' => $g, 'email' => 'pia@example.org', 'tel' => ['0170 7000001']], 'patient', 'Test');
$melde(6, 'abdomen', $tag(-1), $tag(20)); $melde(7, 'echo', $tag(-1), $tag(20)); $melde(8, 'venen', $tag(-1), $tag(20)); $lauf(); $geb('11.02.1970');
$melde(6, 'abdomen', $tag(-1), ''); $weg(7); $melde(8, 'venen', $tag(-1), $tag(20)); $lauf();
check([$alle(6), $alle(7), $alle(8)] === [[], [], []] && count($r->sonoOffen()) === 1 && $r->schicken((int)$s[0]['id'], 'x') === 0, 'Rückzug über die Kennung, Ungeklärtes ist nicht schickbar');
$geb('01.02.1970'); $lauf(); check($alle(8) === ['venen offen ' . $tag(20)] && $r->sonoOffen() === [], 'wieder zugeordnet');
$pdo->exec("UPDATE posten SET stand = 'unterwegs', kennung = 'abf'"); $weg(8); $lauf(); check(count(glob("$dir/sono/*")) === 1, 'Rückzug wartet, solange die Nachricht unterwegs ist');
// Liegt schon eine neuere Meldung derselben Untersuchung da, zählt sie; eine liegen gebliebene Arbeitsdatei wird nachgeholt
$pdo->exec("UPDATE posten SET stand = 'offen'"); $melde(8, 'venen', $tag(-1), $tag(20)); $lauf(); check($alle(8) === ['venen offen ' . $tag(20)] && glob("$dir/sono/*") === [], 'die neuere Meldung zählt');
rename($weg(8) ? "$dir/sono/recall-{$k(8)}.json" : '', "$dir/sono/recall-{$k(8)}.arbeit"); check(Recall::sonoWartet(), 'Arbeitsdatei zählt als wartend'); $lauf(); check($alle(8) === ['venen erledigt ' . $tag(20)] && !Recall::sonoWartet(), 'Arbeitsdatei nachgeholt');
$sperre = fopen($env->config->dataDir . '/recall-sono.lock', 'c'); flock($sperre, LOCK_EX); $melde(9, 'echo', $tag(0), $tag(90)); $lauf(); check(count(glob("$dir/sono/*.json")) === 1, 'Seite und Dienst nicht gleichzeitig'); fclose($sperre); $lauf(); check($alle(9) !== [], 'danach');
// Der Ordner gehört dem Modul: Pipe und Ordner mit passendem Namen halten nichts auf und zählen nicht immer wieder
posix_mkfifo("$dir/sono/recall-{$k(70)}.json", 0600); mkdir("$dir/sono/recall-{$k(71)}.json"); posix_mkfifo("$dir/sono/recall-{$k(72)}.arbeit", 0600); file_put_contents("$dir/sono/recall-{$k(73)}.json", 'x');
for ($i = 0; $i < 3; $i++) { $lauf(); if ($i < 2) file_put_contents("$dir/sono/recall-{$k(73)}.json", 'x'); }
check(count($r->sonoOffen()) === 1 && !(new ReflectionMethod(Recall::class, 'sonoLesen'))->invoke(null, "$dir/sono/recall-{$k(72)}.arbeit", time()), 'dieselbe unbrauchbare Datei zählt einmal: ' . count($r->sonoOffen()));
unlink("$dir/sono/recall-{$k(70)}.json"); rmdir("$dir/sono/recall-{$k(71)}.json"); unlink("$dir/sono/recall-{$k(72)}.arbeit"); $r->sonoGesehen();
// Sono-Kontrolle erledigt: Den nächsten Termin bestimmt die nächste Untersuchung, auch wenn der Anlass einen Rhythmus hat
$leer(); $sid = (int)$s[0]['id']; $r->anlassSpeichern($sid, ['name' => 'Sono-Kontrolle', 'art' => 'abstand', 'abstand' => '12', 'symbol' => 'sono-abdomen']); $melde(80, 'echo', $tag(0), $tag(90)); $lauf();
check($r->schritt((int)$pdo->query('SELECT id FROM posten')->fetchColumn(), 'erledigt', 'Carla') === 'Erledigt.', 'kein nächster Termin aus dem Rhythmus');
// Datum beim Vormerken: mit Vorlauf ist es der Termin
$p = $b->get('/verwaltung/recall?neu=1&rid=' . $pia . '&anlass=' . $sid)->body; check(str_contains($p, '<span data-rc-titel>Termin (Erinnerung 4 Wochen vorher)</span>') && str_contains($p, 'data-titel="Fällig ab"'), 'Beschriftung folgt dem Vorlauf');
// Eigener Text aus früherer Zeit, dem ohne Anlass der Link fehlt: angehalten statt leer verschickt
$leer(); foreach (glob("$dir/aus/*") as $f) unlink($f); $vor = (string)$env->db->setting('recall.einst'); $env->db->store('recall.einst', json_encode(['mail' => 'Wegen {{anlass}}: {{abbestellen}}']));
$r->vormerken($pia, 4, $heute, 'x'); $r->schicken(4, 'x'); $r->anhalten(false); $bk($t + 864000 * 7);
check($r->lauf($t + 864000 * 7)['uebergeben'] === 0 && glob("$dir/aus/*") === [] && str_contains($r->angehalten(), 'Abbestellen') && $r->wartend() === 1, 'nie ohne Abmeldelink: ' . $r->hindernis($t + 864000 * 7));
$r->anhalten(false); $env->db->store('recall.einst', $vor); $leer();

// ---- Erledigt zurücknehmen -------------------------------------------------------------------------------------------------------
$eins = static fn(string $sql): mixed => $pdo->query($sql)->fetchColumn();
$leer(); $r->vormerken($pia, 2, $heute, 'Carla'); $eid = (int)$eins('SELECT id FROM posten');
$r->schritt($eid, 'erledigt', 'Carla'); check((int)$eins('SELECT COUNT(*) FROM posten') === 2, 'nächster Termin angelegt');
$r->schritt($eid, 'offen', 'Carla'); check($eins("SELECT group_concat(stand || erledigt) FROM posten") === 'offen0', 'zurückgenommen, nächster Termin weg');
$wirft(fn() => $r->schritt($eid, 'offen', 'Carla'), 'nicht erledigt');
$r->schritt($eid, 'erledigt', 'Carla'); $r->schritt((int)$eins("SELECT id FROM posten WHERE stand = 'offen'"), 'spaeter', 'Carla', Zeiten::lang($tag(400)));
$wirft(fn() => $r->schritt($eid, 'offen', 'Carla'), 'schon wieder etwas vorgemerkt'); check((int)$eins('SELECT COUNT(*) FROM posten') === 2, 'von Hand verschobener Termin bleibt, nichts halb zurückgenommen');
$leer(); $r->vormerken($pia, 4, $heute, 'Carla'); $eid = (int)$eins('SELECT id FROM posten'); $r->schritt($eid, 'angerufen', 'Carla'); $r->schritt($eid, 'erledigt', 'Carla'); $r->schritt($eid, 'offen', 'Carla');
check($eins('SELECT stand FROM posten') === 'gesendet' && str_contains($r->fuerPatient($pia)[0]['text'], 'angerufen am '), 'nach einem Anruf wieder „geschickt“');
$r->schritt($eid, 'erledigt', 'Carla'); check(str_contains($b->get('/verwaltung/recall?gruppe=erledigt')->body, 'Doch nicht erledigt') && $b->post('/verwaltung/recall', ['aktion' => 'schritt', 'id' => (string)$eid, 'was' => 'offen', 'gruppe' => 'erledigt'])->status === 303 && $eins('SELECT stand FROM posten') === 'gesendet', 'auch auf der Seite');

$leer(); $r->vormerken($pia, 4, $heute, 'Carla'); $eid = (int)$eins('SELECT id FROM posten'); $pdo->exec("UPDATE posten SET fehler = 'Adresse gibt es nicht'"); $r->schritt($eid, 'erledigt', 'Carla'); $r->schritt($eid, 'offen', 'Carla');
check($eins('SELECT stand || fehler FROM posten') === 'offenAdresse gibt es nicht', 'nicht zugestellt bleibt nach dem Zurücknehmen „bitte anrufen“');
// Doppelter Klick oder zweiter PC an der Karte: nichts geschieht zweimal, kein zweiter nächster Termin
$leer(); $r->vormerken($pia, 2, $heute, 'Carla'); $eid = (int)$eins('SELECT id FROM posten');
check($r->schrittFuer($pia, $eid, 'erledigt', 'Carla')[1] && $r->schrittFuer($pia, $eid, 'erledigt', 'Anna') === ['Das war schon erledigt.', false] && (int)$eins('SELECT COUNT(*) FROM posten') === 2, 'zweimal erledigt');
check($r->schrittFuer($pia, $eid, 'offen', 'Carla')[1] && !$r->schrittFuer($pia, $eid, 'offen', 'Anna')[1] && (int)$eins('SELECT COUNT(*) FROM posten') === 1, 'zweimal zurückgenommen');

// ---- Kontrollen aus Arztbriefen (Dokumente) -------------------------------------------------------------------------------------
$leer();
$brief = static function (int $n, array $mehr = []) use ($dir, $k, $tag): void {
    file_put_contents("$dir/dok/recall-{$k($n)}.json", json_encode($mehr + ['format' => 1, 'kennung' => $k($n), 'nummer' => '7001', 'geburt' => '1970-02-01', 'anlass' => 0, 'termin' => $tag(180), 'zeit' => time()]));
};
$dateien = static fn(): array => glob("$dir/dok/recall-*") ?: [];
$liste = static fn(): array => json_decode((string)file_get_contents("$dir/dok/erinnerung-anlaesse.json"), true)['anlaesse'];
$r->lauf(); check($liste()[0] === ['id' => 0, 'name' => 'Kontrolltermin', 'vorlauf' => 2, 'wann' => 'einmal'] && count($liste()) === count($r->anlaesse()) + 1 && (fileperms("$dir/dok/erinnerung-anlaesse.json") & 0777) === 0644, 'Anlässe für Dokumente, vorn der Kontrolltermin');
check(!preg_match('/Pia|7001/', (string)file_get_contents("$dir/dok/erinnerung-anlaesse.json")), 'darin keine Patienten');
$brief(1); check($r->lauf()['aus Dokumente vorgemerkt'] === 1 && $dateien() === [], 'übernommen');
$x = $pdo->query('SELECT x.*, a.name, a.vorlauf FROM posten x JOIN anlaesse a ON a.id = x.anlass')->fetchAll(PDO::FETCH_ASSOC);
check(count($x) === 1 && $x[0]['name'] === 'Kontrolltermin' && $x[0]['stand'] === 'offen' && $x[0]['faellig'] === $tag(180) && (int)$x[0]['rid'] === $pia && $x[0]['zusatz'] === 'brief:' . $k(1), 'vorgemerkt, nichts verschickt: ' . json_encode($x));
$r->lauf(); check($liste()[0]['id'] === (int)$x[0]['anlass'], 'Kontrolltermin hat jetzt seine Kennung');
$r->vormerken($pia, 2, $tag(30), 'Carla'); $brief(2, ['anlass' => 2, 'termin' => $tag(60)]); $brief(1); check($r->briefMeldungen() === 1 && (int)$eins('SELECT COUNT(*) FROM posten') === 3 && $eins("SELECT faellig FROM posten WHERE anlass = 2 AND zusatz = ''") === $tag(30), 'jede steht für sich: der Eintrag der Praxis bleibt, dieselbe Meldung zählt einmal');
check((int)$eins("SELECT COUNT(*) FROM posten WHERE stand <> 'offen'") === 0 && $r->wartend() === 0, 'nie von selbst in die Warteliste');
// Wiederkehrender Anlass: erledigt läuft im Rhythmus weiter
$bid = (int)$eins("SELECT id FROM posten WHERE quelle = 'brief:{$k(2)}'"); $pdo->exec("DELETE FROM posten WHERE anlass = 2 AND zusatz = ''");
check(str_contains($r->schritt($bid, 'erledigt', 'Carla'), 'Nächste Erinnerung') && $eins("SELECT zusatz || quelle || stand FROM posten WHERE anlass = 2 AND id <> $bid") === 'offen', 'nächster Termin ist ein gewöhnlicher Eintrag');
$r->schritt($bid, 'offen', 'Carla'); check((int)$eins('SELECT COUNT(*) FROM posten WHERE anlass = 2') === 1, 'und wieder zurück');
// Zurückgenommen in Dokumente: genau diese; unterwegs wartet es; schon geschickt bleibt als erledigt stehen (Link zum Abbestellen)
$wegB = static fn(int $n) => file_put_contents("$dir/dok/recall-{$k($n)}.json", json_encode(['format' => 1, 'kennung' => $k($n), 'geloescht' => true]));
$wegB(1); $r->briefMeldungen(); check($eins('SELECT group_concat(quelle) FROM posten') === 'brief:' . $k(2) && $dateien() === [], 'zurückgenommen');
$pdo->exec("UPDATE posten SET stand = 'unterwegs', kennung = 'xyz'"); $wegB(2); $r->briefMeldungen(); check(count($dateien()) === 1, 'wartet, solange sie verschickt wird');
$pdo->exec("UPDATE posten SET stand = 'gesendet', gesendet = 1"); $r->briefMeldungen(); check($eins('SELECT stand FROM posten') === 'erledigt' && $dateien() === [], 'geschickt: erledigt statt gelöscht');
// Nur sicher zugeordnet; Ungültiges nie
$leer(); $brief(5, ['geburt' => '1971-02-01']); $brief(6, ['nummer' => '7999']); $r->briefMeldungen();
check((int)$eins('SELECT COUNT(*) FROM posten') === 0 && count($r->sonoOffen('brief')) === 2 && $r->sonoOffen() === [] && str_contains($b->get('/verwaltung/recall')->body, '2 Kontrollen aus Dokumente warten'), 'Patient nicht sicher: wartet und steht auf der Seite');
$r->sonoMeldungen(); check(count($r->sonoOffen('brief')) === 2, 'Sono räumt die Zeilen aus Dokumente nicht weg');
$r->briefMeldungen(time() + Recall::SONO_WARTEN + 60); check($dateien() === [] && array_unique(array_column($r->sonoOffen('brief'), 'verfallen')) === [1], 'wartet nicht ewig');
$b->post('/verwaltung/recall', ['aktion' => 'sono-gesehen', 'woher' => 'brief']); check($r->sonoOffen('brief') === [], 'gesehen');
foreach ([['format' => 2], ['kennung' => $k(99)], ['nummer' => "7001'"], ['geburt' => ''], ['termin' => $tag(-9)], ['termin' => ''], ['termin' => $tag(9000)], ['anlass' => '2'], ['zeit' => 'x']] as $i => $falsch) $brief(20 + $i, $falsch);
symlink('/etc/passwd', "$dir/dok/recall-{$k(40)}.json"); $r->briefMeldungen(); check((int)$eins('SELECT COUNT(*) FROM posten') === 0 && $dateien() === [], 'Ungültiges verworfen'); $r->sonoGesehen('brief');
$brief(7, ['anlass' => 987]); $r->briefMeldungen(); check($eins('SELECT a.name FROM posten x JOIN anlaesse a ON a.id = x.anlass') === 'Kontrolltermin', 'gelöschter Anlass: neutral');
check(!str_contains((string)file_get_contents("$dir/patienten/patienten.sqlite"), 'Kontrolltermin'), 'nichts davon im Patientenverzeichnis');
$nid = $r->anlassSpeichern(0, ['name' => 'Schilddrüse Labor', 'art' => 'abstand', 'abstand' => '6', 'symbol' => 'tropfen']); check(in_array('Schilddrüse Labor', array_column($liste(), 'name'), true), 'neuer Anlass gleich in der Auswahl');
$r->anlassLoeschen($nid); check(!in_array('Schilddrüse Labor', array_column($liste(), 'name'), true), 'gelöschter gleich weg'); $leer();

// ---- Umstellen einer Datei der ersten Fassung: Einträge bleiben, alte Vorgabetexte werden neu, geänderte bleiben ---------------
$alt = new PDO("sqlite:$dir/alt/recall.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$alt->exec("CREATE TABLE anlaesse (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, symbol TEXT NOT NULL, art TEXT NOT NULL, monat INTEGER NOT NULL DEFAULT 0, abstand INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE posten (id INTEGER PRIMARY KEY AUTOINCREMENT, rid INTEGER NOT NULL, anlass INTEGER NOT NULL, faellig TEXT NOT NULL, stand TEXT NOT NULL DEFAULT 'offen', weg TEXT NOT NULL DEFAULT '', kennung TEXT NOT NULL DEFAULT '',
    uebergeben INTEGER NOT NULL DEFAULT 0, gesendet INTEGER NOT NULL DEFAULT 0, erledigt INTEGER NOT NULL DEFAULT 0, fehler TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', erstellt INTEGER NOT NULL);
    CREATE UNIQUE INDEX posten_offen ON posten (rid, anlass) WHERE stand IN ('offen', 'warte', 'unterwegs'); CREATE TABLE abbestellt (kennung TEXT PRIMARY KEY, rid INTEGER NOT NULL, zeit INTEGER NOT NULL, vorher TEXT NOT NULL);
    INSERT INTO anlaesse (name, symbol, art, monat, abstand) VALUES ('Grippeimpfung', 'spritze', 'monat', 10, 0), ('Check-up', 'checkliste', 'abstand', 0, 36), ('Ultraschall', 'sono-abdomen', 'eintrag', 0, 0);
    INSERT INTO posten (rid, anlass, faellig, erstellt) VALUES ($pia, 1, '2027-10-01', 1), ($pia, 3, '2027-05-01', 1); PRAGMA user_version = 1;");
$altMail = "Guten Tag,\n\nwir möchten Sie an einen Termin in unserer Praxis erinnern. Bitte melden Sie sich bei uns.\n\nTelefon: {{praxis_telefon}}\nOnline buchen: {{termin}}\n\n{{signatur}}\n\nKeine Erinnerungen mehr? Ein Klick genügt:\n{{abbestellen}}";
$env->db->store('recall.einst', json_encode(['mail' => $altMail, 'sms' => 'Eigener Text {{abbestellen}}', 'je_stunde' => 12]));
$r2 = new Recall($env->db, new Zeiten($env->db), "$dir/alt", ['name' => 'P', 'telefon' => '', 'signatur' => 'S']);
$a2 = $r2->anlaesse();
check(count($r2->liste(0, 'spaeter')) === 2 && (int)$a2[1]['vorlauf'] === 0 && (int)$a2[3]['vorlauf'] === 4 && $a2[3]['quelle'] === 'sono' && $a2[3]['name'] === 'Ultraschall', 'umgestellt, Einträge und eigener Name bleiben');
check($r2->einstellungen()['mail'] === Recall::VORGABE['mail'] && $r2->einstellungen()['sms'] === 'Eigener Text {{abbestellen}}' && $r2->einstellungen()['je_stunde'] === 12, 'nur unveränderte Texte sind neu');
$melde(60, 'abdomen', $tag(0), $tag(90)); check($r2->lauf()['aus Sono vorgemerkt'] === 1 && $r2->zahlen()[3]['spaeter'] === 2, 'Sono-Eintrag neben dem Eintrag von Hand');

// Eigener Rhythmus am mitgelieferten Anlass; umbenannt für etwas anderes: nichts ungefragt in die Nachricht
foreach ([['Sono-Kontrolle', 'abstand', 12, 4, 'Ultraschallkontrolle', 'sono'], ['Darmspiegelung', 'eintrag', 0, 0, '', '']] as $i => [$name, $art, $abst, $vl, $txt, $q]) {
    mkdir("$dir/alt$i"); $alt = new PDO("sqlite:$dir/alt$i/recall.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach ((new PDO("sqlite:$dir/alt/recall.sqlite"))->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name IN ('posten', 'abbestellt', 'anlaesse')")->fetchAll(PDO::FETCH_COLUMN) as $sql) $alt->exec((string)preg_replace("/, (?:vorlauf INTEGER NOT NULL DEFAULT 0|(?:text|zusatz|quelle|stichtag|geschlecht|terminart|nach|marke|an|termin_k|termin_url|termin_m|termin_tag|vorher|fuer|abstand|abstand_von|letzte|untersucht) TEXT NOT NULL DEFAULT ''|(?:auto|nachfassen|ab_alter|versuch|frei|hand|termin_zeit|termin_ab) INTEGER NOT NULL DEFAULT 0)/", '', $sql));
    $alt->exec("INSERT INTO anlaesse (id, name, symbol, art, abstand) VALUES (3, '$name', 'sono-abdomen', '$art', $abst); PRAGMA user_version = 1");
    $r3 = new Recall($env->db, new Zeiten($env->db), "$dir/alt$i"); $a3 = $r3->anlaesse()[3];
    check([(int)$a3['vorlauf'], $a3['text'], $a3['quelle'], $a3['name'], $a3['art']] === [$vl, $txt, $q, $name, $art], "umgestellt: $name: " . json_encode($a3));
    $melde(90, 'abdomen', $tag(0), $tag(20)); $r3->sonoMeldungen(); $n3 = array_values(array_filter($r3->anlaesse(), static fn($x) => $x['quelle'] === 'sono'));
    check(count($n3) === 1 && $n3[0]['name'] === 'Sono-Kontrolle' && $r3->zahlen()[$n3[0]['id']]['faellig'] === 1, "Sono-Kontrolle fällig neben $name");
}

// ---- Nummer oder Adresse eines Heims beim Patienten: geht nie hinaus, steht mit Grund unter „Bitte anrufen“ und zählt nicht als gescheiterter Versand ----
$r->anhalten(false); $pdo->exec('DELETE FROM posten'); foreach (glob("$dir/aus/*") as $f) unlink($f);
Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '0171 4445556', 'fax' => '', 'email_fest' => 'station@example.org', 'kim' => ''], 'fest', 'Test');
$tn = Verzeichnis::speichern(0, ['nummer' => '901', 'vorname' => 'Tina', 'nachname' => 'Heim', 'geburt' => '01.02.1940', 'email' => 'station@example.org', 'tel' => ['030 1112220']], 'patient', 'Test');
$ole = Verzeichnis::speichern(0, ['nummer' => '902', 'vorname' => 'Ole', 'nachname' => 'Heim', 'geburt' => '01.02.1941', 'tel' => ['0171 4445556']], 'patient', 'Test');
$uwe = Verzeichnis::speichern(0, ['nummer' => '903', 'vorname' => 'Uwe', 'nachname' => 'Geteilt', 'geburt' => '01.02.1942', 'tel' => ['0170 5556667']], 'patient', 'Test');
$aus = Verzeichnis::auskunftSpeichern($uwe, 0, ['name' => 'Tanja Beispiel', 'art' => 'ehe', 'telefon' => '0170 5556667', 'umfang' => 'alles'], 'Test');
foreach ([$tn, $ole, $uwe] as $x) { $ja($x); $r->vormerken($x, 4, $heute, 'Carla'); }
$t = (int)strtotime('2026-12-22 10:00:00') + 86400 * 28; $bk($t);
check($r->schicken(4, 'Carla') === 1 && $r->uebersprungen === 2 && $r->wartend() === 1 && $r->zahlen()[4]['anrufen'] === 2, 'nur die geteilte Nummer kommt in die Warteliste');
$g = array_column($r->liste(4, 'anrufen'), 'fehler', 'vorname');
check(str_contains($g['Tina'], 'Die E-Mail-Adresse gehört SH Beispiel') && str_contains($g['Ole'], 'Die Handynummer gehört SH Beispiel') && !preg_match('/Tina|Ole|0171|station@/', implode($g)), 'Grund ohne Patient und Nummer');
$h = $b->get('/verwaltung/recall?anlass=4&gruppe=anrufen')->body;
check(str_contains($h, 'Nicht verschickt: Die Handynummer gehört SH Beispiel') && str_contains($h, '/verwaltung/patienten?id=' . $ole . '#fremd'), 'sichtbar gemeldet, mit Link zum Patienten im Verzeichnis');
check($r->lauf($t)['uebergeben'] === 1 && count(glob("$dir/aus/*.json")) === 1, 'geteilte Nummer: geht hinaus');
// Erst nach dem Einreihen geändert: Der Dienst prüft beim Verschicken noch einmal
$pdo->exec('DELETE FROM posten'); foreach (glob("$dir/aus/*") as $f) unlink($f); $r->vormerken($uwe, 4, $heute, 'Carla'); $r->schicken(4, 'Carla'); Verzeichnis::auskunftWiderrufen($uwe, $aus, 'Test', '');
$r->vormerken($eva, 4, $heute, 'Carla'); $r->schicken(4, 'Carla'); $t += 86400; $bk($t);
check($r->lauf($t)['uebergeben'] === 1 && $r->liste(4, 'anrufen')[0]['vorname'] === 'Uwe' && str_contains($r->liste(4, 'anrufen')[0]['fehler'], 'die Auskunft entzogen') && $r->angehalten() === '' && (string)$env->db->setting('recall.fehler') !== '1', 'widerrufen: übersprungen, der Nächste ist dran');

$env->users->setRoles($cid, []);
$c2 = new Browser($env); $c2->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']); $c2->get('/konto');
check($c2->get('/verwaltung/recall')->status === 403 && !str_contains($c2->get('/konto')->body, '/verwaltung/recall'), 'ohne Recht');
// ---- Auswahl aus der Auswertung: Patienten anhaken, in den Recall oder auf die Anrufliste
$leer(); mkdir("$dir/ausw"); $r->anlaesseMelden(); check(is_file("$dir/ausw/erinnerung-anlaesse.json"), 'Anlässe auch für die Auswertung');
$auswahl = static function (int $n, string $ziel, array $nummern, array $mehr = []) use ($dir, $k, $r): int {
    file_put_contents("$dir/ausw/recall-auswahl-{$k($n)}.json", json_encode($mehr + ['format' => 1, 'kennung' => $k($n), 'ziel' => $ziel, 'anlass' => 2, 'wer' => 'Carla', 'zeit' => time(), 'nummern' => $nummern])); return $r->auswahlMeldungen();
};
check($auswahl(1, 'recall', ['7001', '999999']) === 1 && $eins("SELECT quelle || stand || wer FROM posten WHERE rid = $pia") === 'offenCarla' && glob("$dir/ausw/recall-auswahl-*") === [] && $r->wartend() === 0, 'vorgemerkt, nichts verschickt');
check($r->auswahlStand()[0]['zahlen'] === ['neu' => 1, 'fehlen' => 1] && $auswahl(2, 'anruf', ['7001']) === 0 && $r->auswahlStand()[0]['zahlen'] === ['schon' => 1], 'nichts doppelt');
$pdo->exec("UPDATE posten SET stand = 'gesendet', gesendet = " . (time() - 86400)); check($auswahl(3, 'recall', ['7001']) === 0 && $r->auswahlStand()[0]['zahlen'] === ['kuerzlich' => 1], 'vor Kurzem gefragt');
$leer(); check($auswahl(4, 'anruf', ['7001']) === 1 && array_column($r->liste(2, 'anrufen'), 'rid') == [$pia] && $r->liste(2, 'faellig') === [] && $r->schicken(2, 'Carla') === 0, 'Anrufliste: nur anrufen, nie eine Nachricht');
$leer(); check($auswahl(5, 'recall', ['7001'], ['zeit' => 1]) === 0 && $auswahl(6, 'x', ['7001']) === 0 && $auswahl(7, 'recall', ['7001; x']) === 0 && $auswahl(8, 'recall', ['7001'], ['anlass' => 999]) === 0 && glob("$dir/ausw/recall-auswahl-*") === [], 'Ungültiges verworfen');
$weg = static fn(bool $an) => (new PDO('sqlite:' . Verzeichnis::datei()))->exec("UPDATE patienten SET weg = '" . ($an ? 'pin' : '') . "' WHERE rid = $pia");
$weg(true); check($auswahl(9, 'recall', ['7001']) === 0 && $r->auswahlStand()[0]['zahlen'] === ['weg' => 1], 'nicht mehr bei uns: nicht vorgemerkt');
$weg(false); $auswahl(10, 'recall', ['7001']); $weg(true); check($r->liste(0, 'faellig') === [] && $r->liste(0, 'anrufen') === [] && $r->liste(0, 'ohne') === [] && $r->faelligVon([$pia]) === [] && $r->fuerPatient($pia) === [], 'auch schon Vorgemerktes ruht'); $weg(false);
echo "recall ok\n";
