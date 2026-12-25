<?php
declare(strict_types=1);
// Modul Dokumente, „Befund mitteilen“ und „Merkblatt geben“: feste Texte ohne Name und Befund, nur mit Einwilligung, erst nach dem Vidieren, ein Klick nur einmal,
// „Rückgängig“, Knopf beim Vidieren, gescheiterter Versand; Merkblätter hochladen, Favoriten, E-Mail, SMS mit Link, Drucken. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
use PraxisherzDokumente\{Akte, Ansicht, Dokumente, Merkblatt, MerkblattAnsicht, Mitteilen, MitteilenAnsicht, Patientenpost, Rueck, Speicher, Vidierknoepfe};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
date_default_timezone_set('Europe/Berlin');
$dir = sys_get_temp_dir() . '/dokumente-mitteilen-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'fax', 'ausgang'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
$verb = static fn(array $mehr = []) => file_put_contents("$dir/verbindungen/dokumente.json", json_encode($mehr + ['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]));
$verb();
file_put_contents("$dir/drucker.json", json_encode(['warteschlangen' => [['name' => 'Buero', 'description' => 'Drucker', 'state' => 'idle'], ['name' => 'Bon', 'description' => 'Bondrucker', 'state' => 'idle']]]));
Speicher::$data = "$dir/daten";
PraxisherzDokumente\Faxen::$austausch = "$dir/fax";
$gedruckt = [];
$lp = static function (array $args, string $daten) use (&$gedruckt): array { $gedruckt[] = [$args, $daten]; return ['code' => 0, 'output' => 'request id is Buero-1 (1 file(s))']; };
$modul = static fn(string $drucker = 'Buero', string $bon = ''): PraxisherzModul => new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_NAME' => 'Dr.%20Erika%20Beispiel', 'PRAXISHERZ_ROLLE' => 'admin',
    'PRAXISHERZ_PRAXIS' => rawurlencode((string)json_encode(['name' => 'Praxis Dr. Beispiel', 'contact' => 'Tel. 01234 56789'])), 'PRAXISHERZ_DRUCKER' => rawurlencode((string)json_encode(['buero' => $drucker, 'bon' => $bon])),
    'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/fragebogen/' => 'Fragebogen', '/telefon/' => 'Telefon']]))],
    "$dir/verbindungen", "$dir/schluessel", "$dir/drucker.json", $lp);
$k = $GLOBALS['dk_test_modul'] = $modul();
$pdo = Speicher::pdo();
$erika = ['login' => 'erika', 'name' => 'Dr. Erika Beispiel'];
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$eintrag = ['rid' => 1, 'art' => 'patient', 'nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0151 23456789', 'email' => 'max@example.org', 'telefone' => ['030 1234580'], 'einw' => 'ja',
    'einw_quelle' => 'fragebogen', 'einw_sms' => 'ja', 'dokumente' => ''];
$da = $eintrag;
Patientenpost::$verzeichnis = static function () use (&$da): ?array { return $da; };
$neu = static function (array $mehr = []) use ($pdo): int {
    $pdo->prepare("INSERT INTO dokumente (quelle, datei, eingang, status, seiten, art, absender, betreff, p_vorname, p_nachname, p_geb, p_nummer, p_stand) VALUES ('fax', 'x.pdf', ?, 'offen', 1, 'labor', 'Labor Beispiel', 'TSH erhöht', 'Max', 'Mustermann', '1970-04-01', '4711', 'gefunden')")->execute([time()]);
    $id = (int)$pdo->lastInsertId();
    if ($mehr) Dokumente::setzen($id, $mehr);
    return $id;
};
$auftraege = static fn(): array => array_map(static fn(string $f): array => json_decode((string)file_get_contents($f), true) + ['datei' => $f], glob("$dir/ausgang/*.json") ?: []);
$leeren = static function () use ($dir): void { foreach (glob("$dir/ausgang/*") ?: [] as $f) unlink($f); };
$fertig = static function (bool $gut) use ($dir): void { foreach (glob("$dir/ausgang/*.json") ?: [] as $f) { file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode(['stand' => $gut ? 'gesendet' : 'fehler', 'meldung' => $gut ? '' : 'Nummer nicht erreichbar', 'zeit' => time()])); unlink($f); } };
$marke = static fn(int $id): string => Akte::patientMarke(Dokumente::eins($id));

// ---- Texte ----------------------------------------------------------------------------------------------------------------------------
foreach (array_keys(Mitteilen::TEXTE) as $t) {
    $x = Mitteilen::text($k, $t);
    check(str_contains($x, 'Praxis Dr. Beispiel') && !str_contains($x, '{{') && !preg_match('/Mustermann|Max|TSH|Labor/u', $x) && mb_strlen($x) <= 320, "Text $t: ohne Name und Befund");
}

// ---- Wer darf wann ---------------------------------------------------------------------------------------------------------------------
$a = $neu();
check(str_contains(wirft(static fn() => Mitteilen::senden($k, $a, 'termin', 'sms', $anna, false, $marke($a), ['n' . Mitteilen::letzte($a)], 10), 'vor dem Vidieren'), 'gesehen hat'), 'Anmeldung erst nach dem Vidieren');
check($auftraege() === [], 'nichts verschickt');
$n1 = Mitteilen::senden($k, $a, 'termin', 'sms', $erika, true, $marke($a), ['n' . Mitteilen::letzte($a)], 10);
$n2 = Mitteilen::senden($k, $a, 'termin', 'sms', $erika, true, $marke($a), ['n' . Mitteilen::letzte($a)], 10);
$auf = $auftraege();
check($n1 === $n2 && count($auf) === 1 && $auf[0]['an'] === '+4915123456789' && $auf[0]['text'] === Mitteilen::text($k, 'termin'), 'doppelter Klick: eine SMS');
check(!str_contains(json_encode($pdo->query('SELECT * FROM mitteilungen')->fetchAll()), '15123456789'), 'gespeichert wird keine Nummer');
wirft(static fn() => Mitteilen::zurueck($k, $n1, $anna), 'nur die eigene Nachricht');
Mitteilen::zurueck($k, $n1, $erika);
check($auftraege() === [] && Mitteilen::liste(Dokumente::eins($a)) === [], 'Rückgängig: nichts geht hinaus');
Dokumente::vidieren($a, '', $erika);
$n = Mitteilen::senden($k, $a, 'anrufen', 'mail', $anna, false, $marke($a), ['n' . Mitteilen::letzte($a)], 10);
$auf = $auftraege();
check($auf[0]['betreff'] === Mitteilen::BETREFF && str_contains($auf[0]['text'], 'rufen Sie uns') && str_contains($auf[0]['text'], 'Mit freundlichen Grüßen') && !str_contains(json_encode($auf, JSON_UNESCAPED_UNICODE), 'Mustermann'), 'nach dem Vidieren darf die Anmeldung; E-Mail mit neutralem Betreff und Signatur');
check(str_contains(Akte::vorschlag(Dokumente::eins($a)), 'Nachricht an den Patienten angeordnet') && !str_contains(Akte::vorschlag(Dokumente::eins($a)), 'Patient informiert'), 'solange sie unterwegs ist, behauptet die Akte nichts');
$fertig(true);
Mitteilen::abgleichen($k);
Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'fax' => true, 'admin' => false]; Ansicht::$login = 'anna'; Ansicht::$csrf = 'x';
check(str_contains(strip_tags(MitteilenAnsicht::stand(Dokumente::eins($a), $k)), 'Mitgeteilt heute') && str_contains(Akte::vorschlag(Dokumente::eins($a)), 'Patient informiert am ' . date('d.m.Y') . ' per E-Mail: Bitte anrufen'), 'Stand am Dokument und im Vorschlag für die Akte');
wirft(static fn() => Mitteilen::zurueck($k, $n, $anna), 'verschickt ist verschickt');
wirft(static fn() => Mitteilen::senden($k, $a, 'bereit', 'sms', $anna, false, 'anderer', ['n' . Mitteilen::letzte($a)], 10), 'Patient inzwischen geändert');
foreach (['art' => 'anfrage', 'quelle' => 'mail', 'status' => 'papierkorb', 'p_nachname' => ''] as $f => $w) check(!Mitteilen::passt([$f => $w] + ($f === 'p_nachname' ? ['p_nummer' => ''] : []) + Dokumente::eins($a)), "kein „Mitteilen“ bei $f = $w");

// Zweiter PC: Seite von vor der Nachricht; dieselbe Nachricht noch einmal nur nach Rückfrage; Rückfragen gelten nur, wenn die Seite sie gezeigt hat
$pdo->exec('UPDATE mitteilungen SET zeit = zeit - 300');
$leeren();
check(str_contains(wirft(static fn() => Mitteilen::senden($k, $a, 'unauffaellig', 'sms', $erika, true, $marke($a), ['n0'], 10), 'veraltete Seite'), 'inzwischen schon eine Nachricht') && $auftraege() === [], 'veraltete Seite schickt keine zweite Nachricht');
$feld = (string)MitteilenAnsicht::feld(Dokumente::eins($a), $k);
check(substr_count($feld, 'data-frage="Schon geschickt. Noch einmal?"') === 2 && str_contains($feld, 'name="gezeigt" value="n' . Mitteilen::letzte($a) . '"'), 'schon Geschicktes fragt nach (je Weg einmal), sonst nichts');
check(MitteilenAnsicht::vidierKnopf(Dokumente::eins($a), ['id' => 'x', 'text' => 'Anrufen', 'art' => 'm_anrufen'], '') === '' && MitteilenAnsicht::vidierKnopf(Dokumente::eins($a), Vidierknoepfe::eins('mttermin'), '') !== '', 'beim Vidieren kein Knopf für schon Geschicktes');

// ---- Einwilligung ------------------------------------------------------------------------------------------------------------------------
$leeren();
$b = $neu(['vidiert_zeit' => time(), 'status' => 'vidiert']);
$da = ['einw_sms' => ''] + $eintrag;
check(Mitteilen::lage($k, Dokumente::eins($b))['weg'] === 'mail' && str_contains(wirft(static fn() => Mitteilen::senden($k, $b, 'termin', 'sms', $anna, false, $marke($b), ['n' . Mitteilen::letzte($b), 'gefragt'], 10), 'SMS ohne Einwilligung'), 'Einwilligung'), 'ohne Einwilligung keine SMS, auch nicht mit Bestätigung');
$da = ['einw_sms' => 'nein', 'einw' => ''] + $eintrag;
$l = Mitteilen::lage($k, Dokumente::eins($b));
$feld = (string)MitteilenAnsicht::feld(Dokumente::eins($b), $k);
check($l['weg'] === '' && !$l['bogen'] && str_contains($feld, 'Patient anrufen') && !str_contains($feld, 'mitteilen-bogen') && !str_contains($feld, 'value="termin"'), 'SMS abgelehnt: anrufen, kein Fragebogen');
$da = ['einw_sms' => '', 'einw' => ''] + $eintrag;
$feld = (string)MitteilenAnsicht::feld(Dokumente::eins($b), $k);
check(str_contains($feld, 'Fragebogen zur Einwilligung schicken') && str_contains($feld, 'Patient anrufen') && !str_contains($feld, 'value="termin"'), 'Einwilligung fehlt: anrufen oder Fragebogen');
$ohneTelefon = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$feld = (string)MitteilenAnsicht::feld(Dokumente::eins($b), $ohneTelefon);
check(str_contains($feld, 'href="tel:0301234580"') && !str_contains($feld, 'data-dk-anrufen') && !str_contains($feld, 'mitteilen-bogen'), 'ohne Modul Telefon wählt das Gerät, ohne Modul Fragebogen kein Bogen');
$da = ['einw_sms' => '', 'einw_quelle' => 'muendlich'] + $eintrag;
wirft(static fn() => Mitteilen::senden($k, $b, 'termin', 'mail', $anna, false, $marke($b), ['n' . Mitteilen::letzte($b)], 10), 'nur mündlich: Rückfrage nötig');
check(Mitteilen::beimVidieren($k, Dokumente::eins($b), 'm_termin') === null && str_contains((string)MitteilenAnsicht::feld(Dokumente::eins($b), $k), 'data-frage="Nur mündlich zugestimmt. Senden?"'), 'nur mündlich: Rückfrage, nie über den Knopf beim Vidieren');
$da = null;
check(!Mitteilen::lage($k, Dokumente::eins($b))['sicher'] && $auftraege() === [], 'Patient nicht im Verzeichnis: nichts');
$da = $eintrag;

// ---- Knopf beim Vidieren --------------------------------------------------------------------------------------------------------------------
Ansicht::$r = ['eingang' => false, 'vidieren' => true, 'fax' => false, 'admin' => false]; Ansicht::$login = 'erika';
$c = $neu(['status' => 'arzt', 'arzt' => 'erika']);
$dc = Dokumente::eins($c);
$knopf = Vidierknoepfe::eins('mttermin');
$html = MitteilenAnsicht::vidierKnopf($dc, $knopf, '');
check(str_contains($html, 'Patient informieren: Termin') && str_contains($html, dk_h(Mitteilen::text($k, 'termin'))) && preg_match('/value="([^"]+)"/', $html, $m) === 1, 'der Text steht vor dem Klick auf dem Knopf');
check(Mitteilen::gedrueckt($k, $dc, $m[1]) === ['text' => 'termin', 'weg' => 'sms'] && Mitteilen::gedrueckt($k, $dc, 'mttermin||' . Mitteilen::marke($dc)) === null && Mitteilen::gedrueckt($k, $dc, 'termin') === null, 'verschickt nur, was der Knopf gezeigt hat');
wirft(static fn() => Mitteilen::gedrueckt($k, $dc, 'mttermin|sms|falsch'), 'anderer Patient');
[$stand, $aufg, $nr] = Rueck::gesperrt(static function () use ($k, $c, $dc, $erika, $marke): array {
    $s = Rueck::stand([$c]);
    return [$s, Dokumente::vidierenMitAufgaben($c, '', [], false, $erika, [], 'mttermin', true), Mitteilen::inSperre($k, $c, 'termin', 'sms', $erika, true, $marke($c), ['n' . Mitteilen::letzte($c)], 10)];
});
$rg = Rueck::merken('gesehen', $stand, $erika, '/dokumente/', $aufg, '', $nr);
check(Dokumente::eins($c)['status'] === 'vidiert' && $aufg === [] && count($auftraege()) === 1, 'Gesehen und Nachricht in einem Klick, keine Aufgabe');
Rueck::zurueck($rg, $erika);
check(Dokumente::eins($c)['status'] === 'arzt' && $auftraege() === [], 'Rückgängig nimmt beides zurück');
$da = ['einw_sms' => '', 'einw' => ''] + $eintrag;
check(str_contains(MitteilenAnsicht::vidierKnopf($dc, $knopf, ''), 'Patient anrufen: Bitte Termin vereinbaren'), 'ohne Einwilligung sagt der Knopf, dass es eine Aufgabe wird');
$aufg = Dokumente::vidierenMitAufgaben($c, '', [], false, $erika, [], 'mttermin', false);
check(count($aufg) === 1 && str_contains(Dokumente::aufgaben($c)[0]['text'], 'Patient anrufen') && $auftraege() === [], 'Aufgabe statt Nachricht');
$da = $eintrag;
$e = $neu(['status' => 'arzt', 'arzt' => 'erika', 'dringend' => 1]);
check(MitteilenAnsicht::vidierKnopf(Dokumente::eins($e), Vidierknoepfe::eins('mtunauff'), '') === '' && MitteilenAnsicht::vidierKnopf(Dokumente::eins($e), $knopf, '') !== '', 'dringend: kein Knopf „unauffällig“');
wirft(static fn() => Mitteilen::senden($k, $e, 'unauffaellig', 'sms', $erika, true, $marke($e), ['n' . Mitteilen::letzte($e)], 10), 'dringend und „unauffällig“ nur mit Rückfrage');
Vidierknoepfe::speichern(['kennung' => ['anrufen'], 'text' => ['Patient anrufen'], 'art' => ['aufgabe'], 'frist' => [''], 'einheit' => ['tage']]);
check(count(Vidierknoepfe::alle()) === 1, 'einmal gespeichert: gelöschte Knöpfe kommen nicht wieder');

// ---- Gescheitert ------------------------------------------------------------------------------------------------------------------------------
$leeren();
$f = $neu(['vidiert_zeit' => time(), 'status' => 'vidiert']);
Mitteilen::senden($k, $f, 'bereit', 'sms', $anna, false, $marke($f), ['n' . Mitteilen::letzte($f)], 0);
Dokumente::erledigen($f, 'Anna Muster');
$fertig(false);
Mitteilen::abgleichen($k);
check(Dokumente::eins($f)['status'] === 'vidiert' && Mitteilen::gescheitert() === [$f], 'nicht verschickt: das Dokument ist wieder offen');
$h = json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false], 'anna', '/dokumente'), JSON_UNESCAPED_UNICODE);
check(str_contains($h, 'nicht verschickt') && !str_contains($h, 'Mustermann'), 'Hinweis auf der Startseite, ohne Namen');
Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'fax' => true, 'admin' => false];
check(str_contains(MitteilenAnsicht::stand(Dokumente::eins($f), $k), 'nicht bekommen'), 'Fehler steht am Dokument');
Mitteilen::abhaken($f, $anna);
check(Mitteilen::gescheitert() === [], 'anders erreicht: Hinweis weg');

// ---- Merkblätter ----------------------------------------------------------------------------------------------------------------------------------
$leeren();
check(Merkblatt::karte($k, 'anna', $eintrag) === [] && str_contains(MerkblattAnsicht::seite('', [], $k), 'Noch keine Merkblätter'), 'mitgeliefert wird keines');
wirft(static fn() => Merkblatt::hochladen('<html>' . str_repeat('x', 200), 'x.pdf', 0, $anna), 'nur PDF');
$pdf = dk_text_pdf([['Ruecken']]);
$r1 = Merkblatt::hochladen($pdf, 'Rücken_übungen.pdf', 0, $anna);
$r2 = Merkblatt::hochladen(dk_text_pdf([['Blut'], ['Seite 2']]), 'Blutabnahme.pdf', 0, $anna);
check(Merkblatt::eins($r1)['name'] === 'Rücken übungen' && (int)Merkblatt::eins($r2)['seiten'] === 2, 'Name aus dem Dateinamen, Seiten gezählt');
wirft(static fn() => Merkblatt::hochladen($pdf, 'noch einmal.pdf', 0, $anna), 'dieselbe Datei nur einmal');
foreach (['http://example.org/x', 'javascript:alert(1)', 'https://example.org/' . str_repeat('a', 200), 'https://user@example.org/x y'] as $falsch) wirft(static fn() => Merkblatt::speichern($r1, 'R', '', $falsch, $anna), "Link $falsch");
Merkblatt::speichern($r1, 'Rückenübungen', 'Rücken, Kreuz', 'https://www.example.org/ruecken', $anna);
Merkblatt::favorit($r1, 'anna', true);
check(str_contains(MerkblattAnsicht::seite('', ['m' => (string)$r1], $k), 'Die Adresse steht lesbar in der SMS.'), 'Hinweis am Link');
check((int)Merkblatt::alle('anna')[0]['id'] === $r1 && (int)Merkblatt::alle('ben')[0]['id'] === $r2, 'Favoriten je Person');
$karte = Merkblatt::karte($k, 'anna', $eintrag)['merkblaetter'];
check($karte['druck'] && $karte['liste'][0]['link'] && !$karte['liste'][1]['link'] && $karte['mail']['an'] === 'max@example.org' && $karte['mail']['frage'] === '', 'Feld der Patientenkarte');
$e1 = Merkblatt::ausgeben($k, $eintrag, ['merkblatt' => $r1, 'weg' => 'mail'], $anna);
Merkblatt::ausgeben($k, $eintrag, ['merkblatt' => $r1, 'weg' => 'mail'], $anna);
$auf = $auftraege();
check(count($auf) === 1 && $auf[0]['betreff'] === 'Informationen Ihrer Praxis' && !preg_match('/Rücken|Mustermann/u', json_encode($auf, JSON_UNESCAPED_UNICODE)) && is_array($e1) && $e1['rueckgaengig']['aktion'] === 'merkblatt-zurueck', 'E-Mail einmal, neutral, mit Rückgängig');
check(count(glob("$dir/ausgang/*.anhang") ?: []) === 1, 'PDF als Anhang');
wirft(static fn() => Merkblatt::zurueck($k, ['kennung' => $e1['rueckgaengig']['kennung']], $erika), 'nur die eigene');
Merkblatt::zurueck($k, ['kennung' => $e1['rueckgaengig']['kennung']], $anna);
check($auftraege() === [], 'zurückgenommen');
wirft(static fn() => Merkblatt::ausgeben($k, $eintrag, ['merkblatt' => $r2, 'weg' => 'sms'], $anna), 'SMS nur mit Link');
Merkblatt::ausgeben($k, $eintrag, ['merkblatt' => $r1, 'weg' => 'sms'], $anna);
check(str_contains($auftraege()[0]['text'], 'https://www.example.org/ruecken') && !str_contains($auftraege()[0]['text'], 'Rückenübungen'), 'SMS mit Link');
$fertig(false);
Merkblatt::abgleichen($k);
check(count(Merkblatt::gescheitert()) === 1 && str_contains(MerkblattAnsicht::seite('', [], $k), 'ging nicht hinaus'), 'gescheitert: steht auf der Seite');
$da = ['einw' => 'nein', 'einw_sms' => ''] + $eintrag;
wirft(static fn() => Merkblatt::ausgeben($k, $eintrag, ['merkblatt' => $r1, 'weg' => 'mail', 'gefragt' => true], $anna), 'E-Mail abgelehnt');
wirft(static fn() => Merkblatt::ausgeben($k, $eintrag, ['merkblatt' => $r1, 'weg' => 'sms'], $anna), 'SMS nicht gefragt: Rückfrage');
Merkblatt::ausgeben($k, $eintrag, ['merkblatt' => $r1, 'weg' => 'druck'], $anna);
Merkblatt::drucken($k, $r1, $anna);
check(count($gedruckt) === 1 && $gedruckt[0][1] === $pdf && !str_contains(implode(' ', $gedruckt[0][0]), 'Ruecken'), 'gedruckt, doppelter Klick nur einmal');
check(Merkblatt::drucker($modul('')) === '' && str_contains(wirft(static fn() => Merkblatt::drucken($modul(''), $r2, $anna), 'ohne Drucker'), 'Bürodrucker'), 'ohne Bürodrucker klare Meldung');
// Zwei Praxisdrucker: Meldung und Karte nennen den Drucker dieses PCs; gibt es ihn nicht mehr, kommt eine Meldung und nichts druckt woanders
$zwei = static fn(string $d): PraxisherzModul => new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_DRUCKER' => rawurlencode((string)json_encode(['buero' => $d, 'mehrere' => ['buero'], 'alle' => ['buero' => 'Buero']]))],
    "$dir/verbindungen", "$dir/schluessel", "$dir/drucker.json", $lp);
$vorher = count($gedruckt);
check(Merkblatt::karte($zwei('Buero'), 'erika', [])['merkblaetter']['druck_am'] === 'auf „Buero“' && Merkblatt::karte($modul(), 'erika', [])['merkblaetter']['druck_am'] === '', 'Name des Druckers in der Karte');
check(str_contains(wirft(static fn() => Merkblatt::drucken($zwei('Weg-2'), $r2, ['login' => 'carla', 'name' => 'Carla Muster']), 'entfernter Drucker'), '„Weg-2“') && count($gedruckt) === $vorher, 'entfernter Drucker: Meldung statt Druck woanders');

// QR-Code: am Bildschirm und auf dem Bondrucker, nur mit Link
$karte = Merkblatt::karte($k, 'anna', $eintrag)['merkblaetter'];
check(!$karte['bon'] && str_ends_with($karte['liste'][0]['qr'], "/merkblaetter/qr/$r1") && $karte['liste'][1]['qr'] === '', 'Karte: QR-Code nur mit Link');
wirft(static fn() => Merkblatt::ausgeben($k, $eintrag, ['merkblatt' => $r1, 'weg' => 'bon'], $anna), 'ohne Bondrucker');
$kb = $modul('Buero', 'Bon');
wirft(static fn() => Merkblatt::ausgeben($kb, $eintrag, ['merkblatt' => $r2, 'weg' => 'bon'], $anna), 'Bon nur mit Link');
$gedruckt = [];
Merkblatt::ausgeben($kb, $eintrag, ['merkblatt' => $r1, 'weg' => 'bon'], $anna);
Merkblatt::bon($kb, $r1, $anna);
check(count($gedruckt) === 1 && in_array('raw', $gedruckt[0][0], true) && str_contains($gedruckt[0][1], mb_convert_encoding("R\u{fc}cken", 'CP850', 'UTF-8')) && str_contains($gedruckt[0][1], "\x1d\x76\x30\x00")
    && str_contains($gedruckt[0][1], 'www.example.org') && !str_contains($gedruckt[0][1], 'Mustermann'), 'QR-Bon einmal, ohne Namen des Patienten: ' . json_encode($gedruckt[0][0] ?? null));
$alt = Merkblatt::pfad(Merkblatt::eins($r1));
Merkblatt::hochladen(dk_text_pdf([['Ruecken neu']]), 'x.pdf', $r1, $anna);
check(!is_file($alt) && Merkblatt::eins($r1)['name'] === 'Rückenübungen' && is_file($neuPfad = Merkblatt::pfad(Merkblatt::eins($r1))), 'neue Fassung ersetzt die Datei');
Merkblatt::loeschen($r1);
check(!is_file($neuPfad) && count(Merkblatt::alle('anna')) === 1, 'gelöscht');

// ---- Nummer des Heims oder einer Auskunftsperson: nie still dorthin -------------------------------------------------------------------------------
spl_autoload_register(static function (string $c): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = dirname(__DIR__, 3) . '/core/php/' . substr($c, 16) . '.php')) require_once $f; });
mkdir("$dir/patienten", 0700);
$v = \Praxisherz\Core\Verzeichnis::class;
$v::$ordner = "$dir/patienten";
PraxisherzPatienten::$ordner = "$dir/patienten";
$v::$nurLesen = false; $v::zuruecksetzen();
$heim = $v::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '', 'email_fest' => 'station@example.org', 'kim' => '', 'anschrift' => ''], 'fest', 'Test');
$wb = $v::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich 1', 'kurz' => 'WB 1', 'telefon' => '0171 4445556', 'fax' => ''], 'Test');
$eva = $v::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'tel' => ['0171 4445556'], 'email' => 'station@example.org'], 'patient', 'Test');
$v::heimSetzen($eva, $heim, $wb, '12', 'Test');
$v::auskunftSpeichern($eva, 0, ['name' => 'Tanja Beispiel', 'art' => 'kind', 'telefon' => '0151 23456789', 'umfang' => 'alles'], 'Test');
$leeren();
$da = ['rid' => $eva, 'handy' => '', 'telefone' => ['0171 4445556'], 'email' => 'station@example.org'] + $eintrag;
Speicher::setzen('vidier_knoepfe', ''); Speicher::setzen('vidier_mitteilen', '');
$h = $neu(['status' => 'arzt', 'arzt' => 'erika']);
$l = Mitteilen::lage($k, Dokumente::eins($h));
check($l['weg'] === '' && str_contains($l['sms']['grund'], 'SH Beispiel') && str_contains($l['mail']['grund'], 'SH Beispiel') && !$l['bogen'], 'Heimbewohner: weder SMS noch E-Mail an das Heim: ' . json_encode($l, JSON_UNESCAPED_UNICODE));
wirft(static fn() => Mitteilen::senden($k, $h, 'termin', 'sms', $erika, true, $marke($h), ['n0', 'gefragt', 'dringend'], 0), 'auch nicht mit bestätigter Rückfrage');
$vk = MitteilenAnsicht::vidierKnopf(Dokumente::eins($h), Vidierknoepfe::eins('mttermin'), '');
check(str_contains($vk, 'Patient anrufen: Bitte Termin vereinbaren') && str_contains($vk, 'Die Handynummer gehört SH Beispiel'), 'beim Vidieren wird daraus die Aufgabe');
$mw = Merkblatt::wege($k, $da);
check($mw['mail']['an'] === '' && $mw['sms']['an'] === '' && str_contains($mw['sms']['grund'], 'SH Beispiel'), 'Merkblatt: nicht an das Heim');
$da = ['rid' => $eva] + $eintrag;
$l = Mitteilen::lage($k, Dokumente::eins($h));
check($l['weg'] === 'sms' && str_contains($l['sms']['frage'], 'Tanja Beispiel') && Mitteilen::beimVidieren($k, Dokumente::eins($h), 'm_termin') === null, 'gemeinsame Nummer mit der Tochter: Rückfrage, nie über den Knopf beim Vidieren');
check(str_contains(wirft(static fn() => Mitteilen::senden($k, $h, 'termin', 'sms', $erika, true, $marke($h), ['n0'], 0), 'Rückfrage fehlt'), 'Tanja Beispiel') && $auftraege() === [], 'nichts ging still hinaus');
check(str_contains(Merkblatt::wege($k, $da)['sms']['frage'], 'Tanja Beispiel') && Merkblatt::wege($k, $da)['mail']['frage'] === '', 'Merkblatt fragt ebenso');
// Nummer und Adresse nur aus einem Fragebogen, im Team noch nicht bestätigt: Befund und Merkblatt gehen nie ohne Rückfrage dorthin
$z = 'Praxisherz\\Core\\Verzeichnis'; require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
mkdir("$dir/vz"); Patientenpost::$verzeichnis = null; $leeren();
$alsBasis = static function (callable $f) use ($z, $dir): void { $z::$ordner = "$dir/vz"; $z::$nurLesen = false; $z::zuruecksetzen(); $f($z); $z::zuruecksetzen(); PraxisherzPatienten::$ordner = "$dir/vz"; };
$max = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
$alsBasis(static function (string $v) use ($max): void {
    $v::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'nummer' => '4711'], 'patient', 'Test');
    check($v::melden(['format' => 1, 'patient' => $max, 'handy' => '+4915123456789', 'email' => 'max@example.org', 'einwilligung' => 'ja', 'einwilligung_sms' => 'ja'], 'fragebogen') === 'ok', 'aus dem Fragebogen');
});
$n = $neu(); $l = Mitteilen::lage($k, Dokumente::eins($n));
check($l['sms']['frage'] === 'Nummer noch nicht bestätigt. Senden?' && $l['mail']['frage'] === 'Adresse noch nicht bestätigt. Senden?' && Mitteilen::beimVidieren($k, Dokumente::eins($n), 'm_termin') === null, 'unbestätigt: Rückfrage, nie über den Knopf beim Vidieren: ' . json_encode($l, JSON_UNESCAPED_UNICODE));
check(str_contains(wirft(static fn() => Mitteilen::senden($k, $n, 'termin', 'sms', $erika, true, $marke($n), ['n0'], 0), 'Rückfrage fehlt'), 'noch nicht bestätigt') && $auftraege() === [], 'unbestätigt: nichts ging still hinaus');
$w = Merkblatt::wege($k, $max);
check($w['sms']['frage'] === 'Nummer noch nicht bestätigt. Senden?' && $w['mail']['frage'] === 'Adresse noch nicht bestätigt. Senden?', 'Merkblatt fragt ebenso');
$alsBasis(static function (string $v) use ($max): void { check($v::melden(['format' => 1, 'patient' => $max, 'handy' => '+4915123456789', 'email' => 'max@example.org', 'kontakt_bestaetigt' => true], 'telefon') === 'ok', 'vom Team bestätigt'); });
$l = Mitteilen::lage($k, Dokumente::eins($n)); $w = Merkblatt::wege($k, $max);
check([$l['sms']['frage'], $l['mail']['frage'], $w['sms']['frage'], $w['mail']['frage']] === ['', '', '', ''], 'bestätigt: ohne Rückfrage: ' . json_encode([$l, $w], JSON_UNESCAPED_UNICODE));
echo "dokumente: Befund mitteilen und Merkblätter ok\n";
