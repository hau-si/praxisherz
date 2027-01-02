<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Dokumente, Fax-Ausgang: Entwürfe, Empfänger und Sperren, Senden über den Austauschordner (Telefonanlage nachgestellt), Stand,
// Berichte, erneut senden, abbrechen, Telefonbuch, Faxdrucker, Ordner „Fax-Ausgang“, Aufräumen, E-Mail bei neuem Fax. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Faxen, Speicher, Verarbeitung};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
foreach (['/usr/bin/gs', '/usr/bin/qpdf'] as $p) if (!is_executable($p)) { echo "dokumente: Fax übersprungen ($p fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-fax-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'nachrichten'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/austausch";
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$brief = dk_text_pdf([['Befundanforderung', 'Patient: Mustermann, Max, geb. 01.04.1970'], ['Seite 2']]);

/** Nachgestellter Fax-Dienst der Telefonanlage: schließt einen Auftrag mit Bericht ab (wie lib/kfx/faxdienst.py). */
function dienst_fertig(string $ax, string $job, bool $ok, string $grund, array $versuche = [], bool $ohneDokument = false): void {
    $quelle = is_dir("$ax/processing/$job") ? "$ax/processing/$job" : "$ax/queue/$job";
    $j = json_decode((string)file_get_contents("$quelle/job.json"), true);
    $j['status'] = $ok ? 'OK' : 'FAILED';
    $j['versuche'] = $versuche;
    $j['result'] = ['reason' => $grund, 'pages' => 2, 'faxpages_sent' => $ok ? 2 : 0, 'faxerror' => $ok ? 'No error' : 'T30_ERR_PHASEB'];
    $ziel = $ax . ($ok ? '/sendeberichte' : '/sendefehler/berichte');
    foreach ([$ziel, $ax . ($ok ? '/sendeberichte' : '/sendefehler') . '/eingang'] as $d) if (!is_dir($d)) mkdir($d, 0770, true);
    $stamm = preg_replace('/\.pdf$/', '', $j['source']['filename_original']) . '__' . $job;
    copy("$quelle/doc.pdf", ($ok ? "$ax/sendeberichte/eingang" : "$ax/sendefehler/eingang") . "/$stamm.pdf");
    // Bericht der Telefonanlage: eine Berichtsseite, dahinter das gefaxte Dokument ($ohneDokument: es war dort nicht lesbar)
    file_put_contents("$quelle/seite.pdf", dk_text_pdf([[$ok ? 'Sendebericht' : 'Fax nicht gesendet', 'Auftrag ' . $job]]));
    file_put_contents("$ziel/{$stamm}__" . ($ok ? 'OK' : 'FAILED') . '.pdf', PraxisherzDokumente\Verarbeitung::zusammen(["$quelle/seite.pdf", ...($ohneDokument ? [] : ["$quelle/doc.pdf"])]));
    file_put_contents("$ziel/$stamm.json", json_encode($j));
    foreach (glob("$quelle/{,.}*", GLOB_BRACE) as $f) if (is_file($f)) unlink($f);
    rmdir($quelle);
}

// --- Nummern, Sperren, Empfänger ---
check(Faxen::nummer('030 / 987-6543') === '49309876543' && Faxen::nummer('+49 30 9876543') === '49309876543' && Faxen::nummer('0033 1 23456789') === '33123456789' && Faxen::nummer('12') === '', 'Nummern in der Form der Telefonanlage');
check(Faxen::anzeige('49309876543') === '0309876543' && Faxen::anzeige('33123456789') === '+33123456789', 'Anzeige');
check(Faxen::gesperrt('49900123456') !== '' && Faxen::gesperrt('4919012345') !== '' && Faxen::gesperrt('49309876543') === '' && Faxen::gesperrt('33123456789') !== '', 'Sonderrufnummern und Ausland gesperrt');
Speicher::setzen('fax_ausland', '1');
check(Faxen::gesperrt('33123456789') === '' && Faxen::gesperrt('49137123456') !== '', 'Ausland erlaubt, Sonderrufnummern bleiben gesperrt');
Speicher::setzen('fax_ausland', '');
$e = Faxen::empfaenger([['name' => 'Labor Beispiel', 'nummer' => '030 9876543'], ['name' => '', 'nummer' => ''], ['name' => '040 1234567', 'nummer' => ''], ['name' => 'Doppelt', 'nummer' => '+49 30 9876543']]);
check($e === [['name' => 'Labor Beispiel', 'nummer' => '49309876543'], ['name' => '0401234567', 'nummer' => '49401234567']], 'Empfänger geprüft, Nummer im Namensfeld, nichts doppelt');
wirft(fn() => Faxen::empfaenger([]), 'ohne Empfänger');
check(str_contains(wirft(fn() => Faxen::empfaenger([['name' => 'Teuer', 'nummer' => '0900 123456']]), 'gesperrt'), 'gesperrt'), 'gesperrte Nummer wird abgelehnt');

// --- Telefonbuch ---
check(Faxen::kontakte() === [] && Faxen::kontakte('labor') === [], 'ohne Verzeichnis keine Empfänger');
$weg = fn(int $rid, int $bid, string $name, string $fax, array $m = []): array => $m + ['rid' => $rid, 'bid' => $bid, 'pos' => 0, 'name' => $name, 'kurz' => '', 'symbol' => '', 'gruppe' => '', 'bereich' => '', 'bereich_kurz' => '', 'bereich_symbol' => '',
    'telefon' => '', 'fax' => $fax, 'email' => '', 'kim' => '', 'notiz' => '', 'benennung' => $name];
$buch = [$weg(3, 31, 'Labor Beispiel', '030 9876543', ['symbol' => 'labor', 'notiz' => 'Befunde']), $weg(2, 21, 'Apotheke ohne Fax', '', ['telefon' => '030 1112233']), $weg(4, 41, 'Seniorenheim Am Beispielpark', '030 5550100')];
Faxen::$wege = function (string $q) use (&$buch): array { return array_values(array_filter($buch, fn($w) => $q === '' || str_contains(mb_strtolower($w['name']), mb_strtolower($q)))); };
Faxen::favoritSetzen('030 5550100', true);
check(array_column(Faxen::kontakte(), 'name') === ['Seniorenheim Am Beispielpark', 'Labor Beispiel'] && count(Faxen::kontakte('beispielpark')) === 1 && Faxen::kontakte('xyz') === [], 'Empfänger aus dem Verzeichnis: nur mit Faxnummer, Favoriten zuerst, Suche');
check(Faxen::kontakte('apotheke') === [] && Faxen::kontakt(21) === null && Faxen::kontakt(31)['name'] === 'Labor Beispiel', 'Eintrag ohne Faxnummer steht nie zur Auswahl');
check(Faxen::empfaenger([['name' => 'labor beispiel', 'nummer' => '']])[0]['nummer'] === '49309876543', 'nur der Name: Nummer aus dem Verzeichnis');
PraxisherzPatienten::$meldungen = "$dir/patienten-spool";
mkdir(PraxisherzPatienten::$meldungen, 0770);

// --- Entwurf, Senden ohne Telefonanlage ---
$id = Faxen::entwurf($brief, 'upload', 'Befundanforderung.pdf', 'Anna Muster');
$f = Faxen::eins($id);
check($f['status'] === 'entwurf' && (int)$f['seiten'] === 2 && $f['titel'] === 'Befundanforderung' && is_file(Faxen::pfad($f)), 'Entwurf angelegt');
wirft(fn() => Faxen::entwurf('kein PDF', 'upload', 'x'), 'nur PDF');
check(str_starts_with(Faxen::seitenbild($f, 2), "\x89PNG"), 'Seitenbild');
wirft(fn() => Faxen::seitenbild($f, 3), 'Seite 3 gibt es nicht');
check(!Faxen::bereit() && str_contains(wirft(fn() => Faxen::senden($id, [['name' => 'Labor Beispiel', 'nummer' => '']], [], $anna), 'ohne Anlage'), 'Telefon'), 'ohne Modul Telefon wird nicht gesendet');
check(Faxen::eins($id)['status'] === 'entwurf', 'Entwurf bleibt');

// --- Senden: Auftrag im Format der Telefonanlage ---
mkdir("$dir/austausch", 0770);
$n = Faxen::senden($id, [['name' => 'Labor Beispiel', 'nummer' => ''], ['name' => 'Praxis Dr. Muster', 'nummer' => '040 1234567']], [], $anna, true);
$offen = Faxen::liste('offen');
check($n === 2 && count($offen) === 2 && array_unique(array_column($offen, 'status')) === ['wartet'], 'zwei Empfänger: zwei Faxe unterwegs');
$f = Faxen::eins($id);
$job = $f['job'];
$j = json_decode((string)file_get_contents("$dir/austausch/queue/$job/job.json"), true);
check(preg_match('/^JOB-\d{8}-\d{6}-[a-z0-9]{6}$/', $job) === 1 && $j['job_id'] === $job && $j['status'] === 'queued' && $j['recipient'] === ['name' => 'Labor Beispiel', 'number' => '49309876543']
    && $j['praxisherz']['benutzer'] === 'anna' && $j['source']['filename_original'] === "fax-$id.pdf", 'Auftrag: ' . json_encode($j));
check(Verarbeitung::text("$dir/austausch/queue/$job/doc.pdf") === Verarbeitung::text(Faxen::pfad($f)) && !glob("$dir/austausch/staging/*"), 'Dokument übergeben, nichts bleibt im Aufbau');
check((fileperms("$dir/austausch/queue/$job") & 0777) === 0770 && (fileperms("$dir/austausch/queue/$job/job.json") & 0777) === 0660, 'Rechte für die Telefonanlage');
check(!str_contains((string)file_get_contents("$dir/austausch/queue/$job/job.json"), 'Mustermann'), 'kein Inhalt des Dokuments im Auftrag');
$gemeldet = array_map(fn($f) => json_decode((string)file_get_contents($f), true)['fest'], glob(PraxisherzPatienten::$meldungen . '/*.json') ?: []);
check(count($gemeldet) === 1 && str_contains($gemeldet[0]['name'], 'Dr. Muster') && $gemeldet[0]['fax'] === '0401234567', 'neuer Empfänger geht ans Verzeichnis, bekannter nicht: ' . json_encode($gemeldet));
check(Faxen::buchMelden() === 0, 'nicht gleich noch einmal gemeldet');
Faxen::merken('Anderer Name', '040 1234567');
check(Faxen::wartend() === ['Praxis Dr. Muster'], 'wartender Eintrag wird nicht überschrieben (Notiz und Telefonnummer blieben sonst nicht erhalten)');
Speicher::pdo()->exec('UPDATE fax_melden SET gemeldet = gemeldet - 3601');
check(Faxen::buchMelden() === 1, 'noch nicht im Verzeichnis: nach einer Stunde noch einmal gemeldet');
$buch[] = $weg(5, 51, $gemeldet[0]['name'], '040 1234567');
Faxen::buchMelden();
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM fax_melden')->fetchColumn() === 0 && Faxen::kontakte('Dr. Muster')[0]['nummer'] === '49401234567', 'im Verzeichnis angekommen: nichts wartet mehr');
// Früheres Fax-Telefonbuch, schon einmal übergeben: im Verzeichnis gelöscht oder berichtigt kommt es nie von selbst zurück
$alt = Speicher::pdo()->prepare('INSERT INTO fax_melden (nummer, name, notiz, gemeldet) VALUES (?, ?, ?, -1)');
foreach ([['4930599001', 'Radiologie Beispiel', 'Dr. Test'], ['4930599002', 'Labor Alt', ''], [Faxen::kontakte()[0]['nummer'], 'Steht noch da', '']] as $z) $alt->execute($z);
check(Faxen::buchMelden() === 0 && Faxen::wartend() === [] && array_column(Faxen::entfallen(), 'name') === ['Labor Alt', 'Radiologie Beispiel'], 'früher Übergebenes wird nur gezeigt: ' . json_encode(Faxen::entfallen()));
Faxen::entfallenSetzen('4930599002', false);
Faxen::entfallenSetzen('4930599001', true);
$letzte = array_map(fn($f) => json_decode((string)file_get_contents($f), true)['fest'], glob(PraxisherzPatienten::$meldungen . '/*.json') ?: []);
check(Faxen::entfallen() === [] && Faxen::wartend() === ['Radiologie Beispiel'] && in_array('Dr. Test', array_column($letzte, 'notiz'), true), 'auf Knopfdruck wieder ins Verzeichnis bzw. endgültig weg');
$stand = fn() => Speicher::pdo()->query('SELECT nummer, name, gemeldet FROM fax_melden ORDER BY nummer')->fetchAll(PDO::FETCH_NUM);
check(count($stand()) === 1, 'was im Verzeichnis steht, ist erledigt: ' . json_encode($stand()));
Speicher::pdo()->exec("UPDATE fax_melden SET gemeldet = -1");
Faxen::merken('Radiologie Neu', '030 599001');
check(count($stand()) === 1 && $stand()[0][1] === 'Radiologie Neu' && $stand()[0][2] > 0 && Faxen::entfallen() === [], '„Empfänger merken“ holt einen früheren Eintrag ausdrücklich zurück: ' . json_encode($stand()));
Speicher::pdo()->exec('DELETE FROM fax_melden');
check(Faxen::zuletzt()[0]['nummer'] !== '' && count(Faxen::zuletzt()) === 2, 'zuletzt gewählt');
wirft(fn() => Faxen::senden($id, [['name' => 'x', 'nummer' => '030 111111']], [], $anna), 'unterwegs: nicht noch einmal');
wirft(fn() => Faxen::loeschen($id), 'unterwegs: nicht löschen');

// --- Stand vom Dienst: Versuch gescheitert, wartet auf den nächsten ---
$j['status'] = 'retry';
$j['retry'] = ['next_try_at' => date('c', time() + 180)];
$j['versuche'] = [['nr' => 1, 'zeit' => date('c'), 'grund' => 'BUSY', 'ecm' => 'yes', 'rate' => 9600, 'faxerror' => '', 'dialstatus' => 'BUSY', 'seiten' => 0]];
file_put_contents("$dir/austausch/queue/$job/job.json", json_encode($j));
check(Faxen::abgleichen() === 0, 'noch nichts fertig');
$f = Faxen::eins($id);
check($f['stand'] === 'retry' && abs((int)$f['naechster'] - time() - 180) < 5 && Faxen::versuche($f)[0]['grund'] === 'BUSY', 'Stand und Versuche übernommen');

// --- Abbrechen: Bitte steht im Auftrag ---
$zwei = (int)array_values(array_filter($offen, fn($x) => (int)$x['id'] !== $id))[0]['id'];
Faxen::abbrechen($zwei, 'Anna Muster');
$job2 = Faxen::eins($zwei)['job'];
check(json_decode((string)file_get_contents("$dir/austausch/queue/$job2/job.json"), true)['cancel']['requested'] === true && Faxen::eins($zwei)['stand'] === 'abbruch', 'Abbruch verlangt');
dienst_fertig("$dir/austausch", $job2, false, 'cancelled');
// --- Fehlerbericht und Sendebericht ---
dienst_fertig("$dir/austausch", $job, false, 'FAX', [['nr' => 1, 'zeit' => date('c'), 'grund' => 'BUSY', 'ecm' => 'yes', 'rate' => 9600], ['nr' => 2, 'zeit' => date('c'), 'grund' => 'FAX', 'ecm' => 'yes', 'rate' => 9600, 'faxerror' => 'T30_ERR_PHASEB']]);
check(Faxen::abgleichen() === 2, 'zwei Berichte abgeholt');
$f = Faxen::eins($id);
check($f['status'] === 'fehler' && $f['grund'] === 'FAX' && $f['fehlertext'] === 'T30_ERR_PHASEB' && count(Faxen::versuche($f)) === 2 && is_file(Faxen::berichtPfad($f)), 'Fehlerbericht übernommen');
check(Faxen::eins($zwei)['status'] === 'abgebrochen', 'abgebrochenes Fax');
$rest = array_merge(glob("$dir/austausch/sendefehler/berichte/*") ?: [], glob("$dir/austausch/sendefehler/eingang/*") ?: [], glob("$dir/austausch/queue/*") ?: []);
check($rest === [], 'im Austauschordner bleibt nichts liegen: ' . implode(', ', $rest));
check(Faxen::hinweise('/dokumente')[0]['zahl'] === 1 && Faxen::zahlen()['fehler'] === 1 && Faxen::zahlen()['fertig'] === 1, 'Hinweis und Zahlen');

Faxen::erneut($id, $anna);
$f = Faxen::eins($id);
check($f['status'] === 'wartet' && $f['job'] !== $job && !is_file(Faxen::berichtPfad($f)) && $f['versuche'] === '', 'erneut gesendet: neuer Auftrag, alter Bericht weg');
dienst_fertig("$dir/austausch", $f['job'], true, 'OK', [['nr' => 1, 'zeit' => date('c'), 'grund' => 'OK', 'ecm' => 'yes', 'rate' => 14400, 'seiten' => 2]]);
check(Faxen::abgleichen() === 1, 'Sendebericht abgeholt');
$f = Faxen::eins($id);
check($f['status'] === 'gesendet' && (int)$f['gesendet_seiten'] === 2 && is_file(Faxen::berichtPfad($f)) && !glob("$dir/austausch/sendeberichte/*.{json,pdf}", GLOB_BRACE) && !glob("$dir/austausch/sendeberichte/eingang/*"), 'gesendet');
check(count(Faxen::verlauf($f)) === 2 && array_column(Faxen::liste('gesendet'), 'status') === ['gesendet', 'abgebrochen'] || count(Faxen::liste('gesendet')) === 2, 'Verlauf und Liste „Gesendet“');

// Bericht: nur die Berichtsseite liegt auf der Platte, beim Öffnen steht das gefaxte Dokument wieder ganz dahinter
$alsText = static function (?string $pdf) use ($dir): array { file_put_contents("$dir/ansehen.pdf", (string)$pdf); return [Verarbeitung::seitenZahl("$dir/ansehen.pdf"), Verarbeitung::text("$dir/ansehen.pdf")]; };
[$n, $t] = $alsText(Faxen::bericht($f));
check(Verarbeitung::seitenZahl(Faxen::berichtPfad($f)) === 1 && Verarbeitung::seitenZahl(Faxen::pfad($f)) === 2, 'nur die Berichtsseite gespeichert, das Fax vollständig daneben');
check($n === 3 && preg_match('/Sendebericht.*Auftrag ' . $f['job'] . '.*Befundanforderung.*Mustermann.*Seite 2/s', $t) === 1, "Bericht mit dem ganzen Dokument: $n Seiten, " . json_encode($t));
// Passt die Seitenzahl nicht zusammen, bleibt der Bericht, wie die Telefonanlage ihn geliefert hat
$merken = new ReflectionMethod(Faxen::class, 'berichtMerken');
$echt = (string)file_get_contents(Faxen::berichtPfad($f));
file_put_contents("$dir/anders.pdf", dk_text_pdf([['Sendebericht'], ['Anderes Dokument'], ['Blatt B'], ['Blatt C']]));
$merken->invoke(null, $f, "$dir/anders.pdf");
check(Verarbeitung::seitenZahl(Faxen::berichtPfad($f)) === 4 && $alsText(Faxen::bericht($f))[0] === 4 && str_contains($alsText(Faxen::bericht($f))[1], 'Anderes Dokument'), 'im Zweifel bleibt der ganze Bericht');
rename(Faxen::pfad($f), "$dir/weg.pdf");
$merken->invoke(null, $f, "$dir/anders.pdf");
file_put_contents("$dir/eine.pdf", $echt);
check(Verarbeitung::seitenZahl(Faxen::berichtPfad($f)) === 4, 'fehlt das Fax, bleibt der ganze Bericht');
copy("$dir/eine.pdf", Faxen::berichtPfad($f));
check(Faxen::bericht($f) === $echt, 'fehlt das Fax beim Öffnen, kommt wenigstens die Berichtsseite');
rename("$dir/weg.pdf", Faxen::pfad($f));
check(Faxen::bericht(['datei' => 'nichtda.pdf'] + $f) === null, 'ohne Bericht nichts');

// --- Rundfax: jede Zeile hat ihren Dateinamen, das PDF belegt nur einmal Platz ---
Faxen::$wege = null;
$rund = Faxen::entwurf($brief, 'upload', 'Rundfax.pdf', 'Anna Muster');
check(Faxen::senden($rund, [['name' => 'Eins', 'nummer' => '030 2220001'], ['name' => 'Zwei', 'nummer' => '030 2220002'], ['name' => 'Drei', 'nummer' => '030 2220003']], [], $anna) === 3, 'an drei Empfänger');
$r = Speicher::pdo()->query("SELECT * FROM faxe WHERE nummer LIKE '493022200%' ORDER BY id")->fetchAll();
clearstatcache();
check(count(array_unique(array_column($r, 'datei'))) === 3 && count(array_unique(array_map(fn($x) => fileinode(Faxen::pfad($x)), $r))) === 1, 'drei Namen, eine Datei');
foreach ($r as $i => $x) dienst_fertig("$dir/austausch", $x['job'], false, $i === 0 ? 'FAX' : 'BUSY');
check(Faxen::abgleichen() === 3, 'drei Berichte');
// Eines noch einmal mit einem weiteren Dokument: Die anderen beiden zeigen weiter, was an sie ging
Faxen::alsEntwurf((int)$r[0]['id'], 'Anna Muster');
$dazu = Faxen::entwurf(dk_text_pdf([['Nachtrag']]), 'upload', 'Nachtrag.pdf', 'Anna Muster');
$x = Faxen::eins((int)$r[0]['id']);
Faxen::$austausch = "$dir/keine-anlage";
wirft(fn() => Faxen::senden((int)$x['id'], [['name' => 'Eins', 'nummer' => '030 2220001']], [$dazu], $anna), 'ohne Telefonanlage');
Faxen::$austausch = "$dir/austausch";
check(Verarbeitung::seitenZahl(Faxen::pfad($x)) === 2, 'nichts verändert');
Faxen::senden((int)$x['id'], [['name' => 'Eins', 'nummer' => '030 2220001']], [$dazu], $anna);
clearstatcache();
check(array_map(fn($y) => Verarbeitung::seitenZahl(Faxen::pfad($y)), $r) === [3, 2, 2] && $alsText(Faxen::bericht(Faxen::eins((int)$r[1]['id'])))[0] === 3, 'die anderen Faxe bleiben, wie sie waren');
dienst_fertig("$dir/austausch", Faxen::eins((int)$r[0]['id'])['job'], true, 'OK');
Faxen::abgleichen();
check($alsText(Faxen::bericht(Faxen::eins((int)$r[0]['id'])))[0] === 4, 'neuer Bericht mit dem Nachtrag');
// Eines löschen: Das PDF der anderen bleibt
Faxen::loeschen((int)$r[1]['id']);
check(!is_file(Faxen::pfad($r[1])) && Verarbeitung::seitenZahl(Faxen::pfad($r[2])) === 2 && is_file(Faxen::berichtPfad($r[2])), 'gelöscht wird nur der eine Name');
foreach ([0, 2] as $i) Faxen::loeschen((int)$r[$i]['id']);
Faxen::$wege = function (string $q) use (&$buch): array { return array_values(array_filter($buch, fn($w) => $q === '' || str_contains(mb_strtolower($w['name']), mb_strtolower($q)))); };

// --- Empfänger ändern, Auftrag verloren ---
Faxen::alsEntwurf($zwei, 'Anna Muster');
check(Faxen::eins($zwei)['status'] === 'entwurf', 'abgebrochenes Fax wieder Entwurf');
Faxen::senden($zwei, [['name' => 'Praxis Dr. Muster', 'nummer' => '040 1234567']], [], $anna);
$job3 = Faxen::eins($zwei)['job'];
foreach (glob("$dir/austausch/queue/$job3/*") as $x) unlink($x);
rmdir("$dir/austausch/queue/$job3");
check(Faxen::abgleichen() === 0 && Faxen::eins($zwei)['status'] === 'wartet', 'kurz nicht auffindbar: abwarten');
check(Faxen::abgleichen(time() + Faxen::VERLOREN_NACH + 5) === 1 && Faxen::eins($zwei)['grund'] === 'VERLOREN', 'Auftrag verschwunden: Fehler statt ewig „unterwegs“');

// --- Anhängen: zwei Entwürfe als ein Fax ---
$a = Faxen::entwurf($brief, 'upload', 'Anschreiben', 'Anna Muster');
$b = Faxen::entwurf(dk_text_pdf([['Anlage']]), 'upload', 'Anlage', 'Anna Muster');
Faxen::senden($a, [['name' => 'Labor Beispiel', 'nummer' => '']], [$b, $a, 99999], $anna);
check((int)Faxen::eins($a)['seiten'] === 3 && Faxen::eins($b) === null, 'Anhang hinten angefügt, eigener Entwurf weg');
check(Verarbeitung::seitenZahl("$dir/austausch/queue/" . Faxen::eins($a)['job'] . '/doc.pdf') === 3, 'drei Seiten an die Telefonanlage');

// --- Faxdrucker ---
check(array_column(Faxen::drucker(), 'name') === ['vFax'], 'Vorgabe: ein Drucker');
Faxen::druckerSpeichern([['name' => 'vFax'], ['name' => 'vFaxLabor', 'bezeichnung' => 'Labor Beispiel', 'nummer' => '030 9876543', 'sofort' => '1'], ['name' => '']]);
check(json_decode((string)file_get_contents("$dir/daten/drucker.json"), true) === ['drucker' => [['name' => 'vFax'], ['name' => 'vFaxLabor']]] && (fileperms("$dir/daten/drucker.json") & 0777) === 0644, 'drucker.json für die Basis');
wirft(fn() => Faxen::druckerSpeichern([['name' => 'Kasse']]), 'Name muss mit vFax beginnen');
wirft(fn() => Faxen::druckerSpeichern([['name' => 'vFax'], ['name' => 'vfax']]), 'doppelt');
wirft(fn() => Faxen::druckerSpeichern([]), 'mindestens einer');
$d1 = Faxen::druckAblegen('vFax', $brief, 'Arztbrief.pdf');
$d2 = Faxen::druckAblegen('vFaxLabor', $brief, 'Laborauftrag');
wirft(fn() => Faxen::druckAblegen('vFaxFremd', $brief, 'x'), 'unbekannter Drucker');
check(Faxen::eins($d1)['nummer'] === '' && Faxen::eins($d2)['nummer'] === '49309876543' && Faxen::eins($d2)['name'] === 'Labor Beispiel' && (int)Faxen::eins($d2)['sofort'] === 1, 'Drucker mit fester Nummer belegt vor');
check(Faxen::sofortSenden() === 1 && Faxen::eins($d2)['status'] === 'wartet' && Faxen::eins($d1)['status'] === 'entwurf', '„sofort“ sendet ohne Klick');
// Der Druckauftrag als eigener Prozess (wie vom virtuellen Drucker der Basis gestartet)
file_put_contents("$dir/auftrag.pdf", $brief);
$p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', dirname(__DIR__) . '/lib/druckauftrag.php', 'vFax', "$dir/auftrag.pdf"], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
    ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'IPP_JOB_NAME' => 'Rezeptanforderung', 'PATH' => '/usr/bin:/bin']);
fclose($pipes[0]); stream_get_contents($pipes[1]); $err = (string)stream_get_contents($pipes[2]);
check(proc_close($p) === 0 && str_contains($err, 'INFO:'), 'Druckauftrag: ' . $err);
Speicher::zuruecksetzen();
$neu = Faxen::liste('offen', 'Rezeptanforderung')[0] ?? ['titel' => '', 'quelle' => '', 'herkunft' => ''];
check($neu['titel'] === 'Rezeptanforderung' && $neu['quelle'] === 'drucker' && $neu['herkunft'] === 'vFax', 'Druckauftrag liegt als Entwurf im Ausgang');

// --- Ordner „Fax-Ausgang“ ---
mkdir("$dir/daten/faxablage", 0700, true);
file_put_contents("$dir/daten/faxablage/Überweisung.pdf", $brief);
file_put_contents("$dir/daten/faxablage/kaputt.pdf", 'nichts');
file_put_contents("$dir/daten/faxablage/frisch.pdf", $brief);
foreach (['Überweisung.pdf', 'kaputt.pdf'] as $x) touch("$dir/daten/faxablage/$x", time() - 60);
check(Faxen::ordnerHolen() === 1 && glob("$dir/daten/faxablage/*") === ["$dir/daten/faxablage/frisch.pdf"], 'Ordner übernommen, Frisches bleibt, Unlesbares weg');
check(Faxen::liste('offen', 'Überweisung')[0]['quelle'] === 'ordner', 'Entwurf aus dem Ordner');

// --- Aufräumen ---
$vorher = count(Faxen::liste('offen')) + count(Faxen::liste('gesendet'));
check(Faxen::aufraeumen(time() + 5 * 86400) === 0, 'nichts zu alt');
$entwuerfe = count(array_filter(Faxen::liste('offen'), fn($x) => $x['status'] === 'entwurf'));
check(Faxen::aufraeumen(time() + 31 * 86400) === $entwuerfe && $entwuerfe >= 2, 'alte Entwürfe weg');
check(Faxen::aufraeumen(time() + 91 * 86400) === 2 && Faxen::eins($id) === null, 'fertige Faxe nach 90 Tagen weg');
Speicher::setzen('fax_tage', '0');
check(count(glob("$dir/daten/ausgang/*.pdf")) === count(Faxen::liste('offen')), 'keine verwaisten Dateien');

// --- Einstellungen, E-Mail bei neuem Fax ---
Speicher::setzen('fax_tage', '30');
wirft(fn() => Faxen::einstellungenSpeichern(['fax_mail' => 'keine adresse']), 'Adresse ungültig');
Faxen::einstellungenSpeichern(['fax_ausland' => '1', 'fax_mail' => 'anmeldung@example.org; praxis@example.org']);
check(Faxen::mailAdressen() === ['anmeldung@example.org', 'praxis@example.org'] && Speicher::wert('fax_ausland') === '1' && Speicher::wert('fax_tage') === '30', 'Einstellungen gespeichert, die Löschfrist bleibt');
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => '', 'PRAXISHERZ_PRAXIS' => rawurlencode((string)json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))], "$dir/verbindungen", "$dir/schluessel");
check(Faxen::eingangMelden($k, 2) === false && Faxen::mailStand($k)['stand'] === 'fehler', 'E-Mail nicht eingerichtet: Fehler wird gemerkt');
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => false, 'mail' => true]]));
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => '', 'PRAXISHERZ_PRAXIS' => rawurlencode((string)json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))], "$dir/verbindungen", "$dir/schluessel");
check(Faxen::eingangMelden($k, 2) === true, 'E-Mail abgelegt');
$auftrag = glob("$dir/nachrichten/*.json");
$mail = json_decode((string)file_get_contents($auftrag[0] ?? ''), true);
check(is_array($mail) && str_contains(json_encode($mail, JSON_UNESCAPED_UNICODE), '2 neue Faxe') && !str_contains(json_encode($mail), '0309876543'), 'E-Mail nennt nur die Anzahl');


// ---- Verzeichnis der Praxis: Bereiche, KIM-Adresse, Favoriten (bleiben hier, nach Faxnummer) ------------
Faxen::$wege = fn(string $q) => [
    ['rid' => 3, 'bid' => 31, 'pos' => 0, 'name' => 'Labor Beispiel', 'kurz' => '', 'symbol' => 'labor', 'gruppe' => 'Labor', 'bereich' => '', 'bereich_kurz' => '', 'bereich_symbol' => '',
        'telefon' => '030 9876500', 'fax' => '030 9876543', 'email' => '', 'kim' => 'labor@kim.example.org', 'notiz' => '', 'benennung' => 'Labor Beispiel'],
    ['rid' => 4, 'bid' => 41, 'pos' => 1, 'name' => 'Seniorenheim Beispielpark', 'kurz' => '', 'symbol' => 'sanitaetshaus', 'gruppe' => '', 'bereich' => 'Wohnbereich 1', 'bereich_kurz' => 'WB 1', 'bereich_symbol' => '1',
        'telefon' => '', 'fax' => '030 7770001', 'email' => '', 'kim' => '', 'notiz' => '', 'benennung' => 'Seniorenheim Beispielpark WB 1'],
    ['rid' => 5, 'bid' => 51, 'pos' => 0, 'name' => 'Nur Telefon', 'kurz' => '', 'symbol' => '', 'gruppe' => '', 'bereich' => '', 'bereich_kurz' => '', 'bereich_symbol' => '',
        'telefon' => '030 1', 'fax' => '', 'email' => '', 'kim' => '', 'notiz' => '', 'benennung' => 'Nur Telefon']];
$liste = Faxen::kontakte();
$nachNr = array_column($liste, null, 'nummer');
check(isset($nachNr['49309876543']) && $nachNr['49309876543']['kim'] === 'labor@kim.example.org' && $nachNr['49307770001']['name'] === 'Seniorenheim Beispielpark · Wohnbereich 1'
    && $nachNr['49307770001']['symbol'] === 'sanitaetshaus' && !isset($nachNr['49301']), 'Empfänger aus dem Verzeichnis, nur mit Faxnummer: ' . json_encode(array_keys($nachNr)));
Faxen::favoritSetzen('030 7770001', true);
check((int)array_column(Faxen::kontakte(), 'favorit', 'nummer')['49307770001'] === 1 && Faxen::kontakt(41)['benennung'] === 'Seniorenheim Beispielpark WB 1', 'Favorit für einen Eintrag aus dem Verzeichnis');
Faxen::favoritSetzen('030 7770001', false);
check((int)array_column(Faxen::kontakte(), 'favorit', 'nummer')['49307770001'] === 0, 'Favorit zurückgenommen');
// Symbol der Einrichtung mit Stockwerk, auch am Absender (Faxnummer, KIM-Adresse, sonst genau der Name)
$sym = static fn(array $d): string => PraxisherzDokumente\FaxAnsicht::kontaktSymbol(Faxen::vonWem($d + ['quelle' => 'scan', 'herkunft' => '', 'absender' => '']) ?? []);
check(str_contains($s = PraxisherzDokumente\FaxAnsicht::kontaktSymbol($nachNr['49307770001']), 'title="Sanitätshaus"') && str_contains($s, 'title="Stockwerk 1">1</span>'), "Symbol und Stockwerk: $s");
check($sym(['quelle' => 'fax', 'herkunft' => '0307770001']) === $s && $sym(['absender' => 'seniorenheim beispielpark · Wohnbereich 1']) === $s, 'am Absender');
check(str_contains($sym(['quelle' => 'kim', 'herkunft' => 'labor@kim.example.org']), 'title="Labor"') && $sym(['absender' => 'Unbekannt']) === '' && $sym([]) === '', 'KIM-Absender; Unbekannte ohne Symbol');
check(Faxen::empfaenger([['name' => 'Seniorenheim Beispielpark · Wohnbereich 1', 'nummer' => '']])[0]['nummer'] === '49307770001', 'Empfänger nur mit Namen: Nummer aus dem Verzeichnis');
Faxen::$wege = null;

// ---- Weg „Per KIM“ (Wunsch des Nutzers 19.12.2026): PDF über das KIM-Clientmodul senden; hier mit nachgestelltem Sendeprogramm ----------
use PraxisherzDokumente\{Kim, Post};
check(!Kim::bereit(), 'ohne KIM-Postfach kein Weg KIM');
$pf = '0a0b0c0d';
$kimFach = ['id' => $pf, 'art' => 'kim', 'adresse' => 'praxis@beispiel.kim.telematik', 'fachdienst' => 'pop.beispiel.kim.telematik:995', 'mandant' => 'M1', 'client' => 'C1', 'platz' => 'A1', 'host' => '192.0.2.10', 'port' => 995, 'sicher' => 'ohne'];
$GLOBALS['dk_test_modul'] = $k;
dk_postfaecher("$dir/verbindungen/dokumente.json", [$kimFach]);
check(!Kim::bereit() && (int)Post::eins($pf)['smtp_port'] === 0, 'KIM-Postfach ohne SMTP-Angaben: nur abrufen');
dk_postfaecher("$dir/verbindungen/dokumente.json", [['smtp_port' => 465, 'smtp_fachdienst' => 'smtp.beispiel.kim.telematik:465'] + $kimFach]);
check(Kim::bereit() && Post::kimSendefach()['adresse'] === 'praxis@beispiel.kim.telematik', 'KIM-Postfach mit SMTP-Angaben: Senden möglich');
$stub = "$dir/kim-stub.py";
file_put_contents($stub, "import json, sys\na = json.load(sys.stdin)\nopen(sys.argv[1], 'w').write(json.dumps(a))\nprint(json.dumps({'ok': False, 'fehler': 'Der Empfänger wurde abgelehnt (KIM-Adresse prüfen).'} if 'abgelehnt' in a['an'] else {'ok': True, 'kennung': '<abc@beispiel.kim.telematik>'}))\n");
Post::$programm = ['/usr/bin/python3', '-I', '-B', $stub, "$dir/kim-auftrag.json"];
Faxen::$wege = fn(string $q) => [['rid' => 9, 'bid' => 91, 'pos' => 1, 'name' => 'Seniorenheim Beispiel', 'kurz' => 'APH Beispiel', 'symbol' => 'pflegeheim', 'gruppe' => '', 'bereich' => 'Wohnbereich 1', 'bereich_kurz' => 'WB 1',
    'bereich_symbol' => 'EG', 'telefon' => '', 'fax' => '', 'email' => '', 'kim' => 'wb-1@heim.kim.telematik', 'notiz' => '', 'benennung' => 'APH Beispiel WB 1']];
check(Kim::empfaenger() === [['name' => 'Seniorenheim Beispiel · Wohnbereich 1', 'kim' => 'wb-1@heim.kim.telematik', 'symbol' => 'pflegeheim']], 'Empfänger mit KIM-Adresse aus dem Verzeichnis');
$kf = Faxen::entwurf((string)file_get_contents(Faxen::pfad(Faxen::eins((int)Speicher::pdo()->query('SELECT id FROM faxe ORDER BY id LIMIT 1')->fetchColumn()))), 'upload', 'Befund für das Heim', 'Anna Muster');
PraxisherzDokumente\Patientenpost::wegSetzen($kf, 'kim', 'Anna Muster');
check(Faxen::eins($kf)['weg'] === 'kim', 'Entwurf auf dem Weg KIM');
check(str_contains(wirft(fn() => Kim::senden($kf, $k, ['name' => 'Anna Muster']), 'ohne Empfänger'), 'Empfänger mit KIM-Adresse'), 'ohne Empfänger nicht senden');
check(str_contains(wirft(fn() => Kim::setzen($kf, ['an' => 'heim@example.org'], 'Anna Muster'), 'keine KIM-Adresse'), 'keine KIM-Adresse'), 'gewöhnliche E-Mail-Adresse abgelehnt');
Kim::setzen($kf, ['an' => 'Seniorenheim Beispiel · Wohnbereich 1', 'betreff' => '', 'text' => ''], 'Anna Muster');
$kd = Kim::daten(Faxen::eins($kf));
check($kd['an'] === 'wb-1@heim.kim.telematik' && $kd['name'] === 'Seniorenheim Beispiel · Wohnbereich 1' && Faxen::eins($kf)['name'] === $kd['name'], 'Empfänger aus dem Verzeichnis gewählt: ' . json_encode($kd));
Kim::senden($kf, $k, ['name' => 'Anna Muster'], 'Praxis Dr. med. Erika Beispiel');
$ka = json_decode((string)file_get_contents("$dir/kim-auftrag.json"), true);
check(Faxen::eins($kf)['status'] === 'gesendet' && Kim::daten(Faxen::eins($kf))['kennung'] === '<abc@beispiel.kim.telematik>', 'per KIM gesendet');
check($ka['modus'] === 'senden' && $ka['port'] === 465 && $ka['host'] === '192.0.2.10' && $ka['von'] === 'praxis@beispiel.kim.telematik' && $ka['an'] === 'wb-1@heim.kim.telematik'
    && $ka['nutzer'] === 'praxis@beispiel.kim.telematik#smtp.beispiel.kim.telematik:465#M1#C1#A1' && $ka['dienst'] === Post::KIM_DIENST && is_file($ka['dateien'][0]['datei']) && count($ka['dateien']) === 1
    && $ka['betreff'] === 'Dokument von Praxis Dr. med. Erika Beispiel' && !str_contains($ka['betreff'] . $ka['text'], 'Befund für das Heim'), 'Auftrag an das Sendeprogramm: ' . json_encode($ka));
// Ablehnung: Eintrag steht als Fehler da und lässt sich als Entwurf erneut senden
$kf2 = Faxen::entwurf((string)file_get_contents(Faxen::pfad(Faxen::eins($kf))), 'upload', 'Zweites Dokument', 'Anna Muster');
PraxisherzDokumente\Patientenpost::wegSetzen($kf2, 'kim', 'Anna Muster');
Kim::setzen($kf2, ['an' => 'abgelehnt@heim.kim.telematik', 'betreff' => 'Rückfrage', 'text' => 'Bitte um Rückruf.'], 'Anna Muster');
check(str_contains(wirft(fn() => Kim::senden($kf2, $k, ['name' => 'Anna Muster']), 'abgelehnter Empfänger'), 'Empfänger wurde abgelehnt') && Faxen::eins($kf2)['status'] === 'fehler' && Faxen::eins($kf2)['grund'] === 'KIM', 'Ablehnung bleibt als Fehler stehen');
Kim::nochmal($kf2, 'Anna Muster');
check(Faxen::eins($kf2)['status'] === 'entwurf' && Kim::daten(Faxen::eins($kf2))['betreff'] === 'Rückfrage', 'zurück zu den Entwürfen, Angaben bleiben');
$GLOBALS['dk_test_modul'] = $k;
$seite = PraxisherzDokumente\FaxAnsicht::ausgang('', ['id' => (string)$kf2], $k);
check(str_contains($seite, 'value="kim-senden"') && str_contains($seite, 'list="kim-buch"') && str_contains($seite, 'wb-1@heim.kim.telematik') && str_contains($seite, 'value="Rückfrage"')
    && str_contains($seite, 'data-frage="Per KIM senden?"') && str_contains($seite, 'Per KIM</span>') && str_contains($seite, 'name="weg" value="fax"'), 'Ansicht Entwurf per KIM');
$seite = PraxisherzDokumente\FaxAnsicht::ausgang('', ['bereich' => 'gesendet', 'id' => (string)$kf], $k);
check(str_contains($seite, 'An das KIM-Clientmodul übergeben') && str_contains($seite, 'wb-1@heim.kim.telematik') && str_contains($seite, '<small>KIM · '), 'Ansicht gesendet per KIM');
// Unzustellbar-Meldung im KIM-Postfach: Der Eintrag wird rot und offen, sein erledigtes Dokument geht wieder auf; eine fremde Meldung ändert nichts
$kdok = PraxisherzDokumente\Dokumente::anlegen('scan', (string)file_get_contents(Faxen::pfad(Faxen::eins($kf))) . "\n%kim", 'Scan', time());
PraxisherzDokumente\Dokumente::setzen($kdok, ['status' => 'erledigt', 'erledigt' => time()]);
Speicher::pdo()->prepare('UPDATE faxe SET dokument = ? WHERE id = ?')->execute([$kdok, $kf]);
check(Kim::kennungen() === ['<abc@beispiel.kim.telematik>'], 'Message-IDs für das Abrufprogramm');
check(Kim::unzustellbar(['kennung' => '<fremd@x>', 'an' => 'wb-1@heim.kim.telematik', 'code' => '5.1.1'], time()) === 0 && Kim::unzustellbar(['kennung' => '', 'an' => 'andere@heim.kim.telematik'], time()) === 0
    && Kim::unzustellbar(['kennung' => '', 'an' => 'wb-1@heim.kim.telematik'], time() - 86400) === 0, 'fremde oder ältere Meldung');
file_put_contents($stub, "import json, sys\na = json.load(sys.stdin)\nopen(sys.argv[1], 'w').write(json.dumps(a))\nn = [{'kennung': 'u1', 'stand': 'leer', 'zeit': 0, 'unzustellbar': {'kennung': '<abc@beispiel.kim.telematik>', 'an': '', 'code': '5.1.1'}}]\nprint(json.dumps({'ok': True, 'alle': ['u1'], 'nachrichten': n, 'geloescht': []}))\n");
$fach = Post::eins($pf);
Speicher::setzen('post_stand', (string)json_encode([$pf => ['erst' => false]]));
Post::abruf(['erst' => false] + $fach, $k);
$f = Faxen::eins($kf);
check(json_decode((string)file_get_contents("$dir/kim-auftrag.json"), true)['gesendet'] === ['<abc@beispiel.kim.telematik>'] && $f['status'] === 'fehler' && $f['fehlertext'] === 'Diese KIM-Adresse gibt es nicht (mehr).'
    && PraxisherzDokumente\Dokumente::eins($kdok)['status'] === 'offen' && str_contains(implode('|', array_column(PraxisherzDokumente\Dokumente::verlauf($kdok), 'text')), 'nicht zugestellt'), 'Unzustellbar-Meldung zugeordnet: ' . json_encode([$f['status'], $f['fehlertext']], JSON_UNESCAPED_UNICODE));
$seite = PraxisherzDokumente\FaxAnsicht::ausgang('', ['id' => (string)$kf], $k);
check(substr_count($seite, 'Nicht zugestellt') === 2 && str_contains($seite, 'value="kim-nochmal"') && in_array('1 Sendung kam nicht an', array_column(Faxen::hinweise('/dokumente'), 'titel'), true), 'rot im Ausgang, mit „Ändern und erneut senden“: ' . json_encode(array_column(Faxen::hinweise('/dokumente'), 'titel')));
// Ohne Message-ID und mehrere Nachrichten an denselben Empfänger: alle rot, mit Bitte nachzusehen
Speicher::pdo()->exec("UPDATE faxe SET status = 'gesendet', grund = '', auftrag_zeit = " . (time() - 60) . " WHERE id = $kf");
Speicher::pdo()->prepare("UPDATE faxe SET status = 'gesendet', auftrag_zeit = ?, kim = ? WHERE id = ?")->execute([time() - 50, json_encode(['an' => 'wb-1@heim.kim.telematik', 'kennung' => '<zwei@beispiel.kim.telematik>']), $kf2]);
check(Kim::unzustellbar(['kennung' => '', 'an' => 'WB-1@heim.kim.telematik', 'code' => '5.2.2'], time()) === 2 && str_contains((string)Faxen::eins($kf2)['fehlertext'], 'nicht, welche es war') && Kim::kennungen() === [], 'mehrere möglich: alle rot');
Kim::nochmal($kf2, 'Anna Muster');
// ---- KIM-Nachricht nur mit Text: schreiben, senden, ins Verzeichnis, genau einmal ---------------------------------------
$antworte = static function (string $py) use ($stub): void { file_put_contents($stub, "import json, sys, os\na = json.load(sys.stdin)\nopen(sys.argv[1], 'w').write(json.dumps(a))\n$py\n"); };
$antworte("print(json.dumps({'ok': True, 'kennung': '<text@beispiel.kim.telematik>'}))");
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$seite = PraxisherzDokumente\FaxAnsicht::ausgang('', ['kim' => 'neu'], $k);
check(str_contains($seite, 'value="kim-neu"') && str_contains($seite, 'name="schluessel"') && str_contains($seite, 'name="buchname"') && str_contains($seite, 'name="text" rows="14"') && str_contains($seite, 'Per KIM senden</button>')
    && !str_contains($seite, 'data-dk-stand=') && str_contains($seite, 'href="/dokumente/ausgang?kim=neu"'), 'Seite zum Schreiben, lädt sich nicht von selbst neu');
$s1 = bin2hex(random_bytes(16));
[$kt, $neu, $fehler] = Kim::neu(['an' => 'dr.neu@praxis.kim.telematik', 'betreff' => 'Kurze Frage', 'text' => "Guten Tag,\nbitte um Rückruf.", 'buchname' => 'Praxis Neu'], $s1, 'Anna Muster');
check($neu && $fehler === '' && Faxen::eins($kt)['weg'] === 'kim' && Faxen::eins($kt)['name'] === 'Praxis Neu' && (int)Faxen::eins($kt)['seiten'] === 0, 'Textnachricht als Entwurf');
check(array_slice(Kim::neu(['an' => 'x@y.kim.telematik', 'text' => 'zweimal'], $s1, 'Anna Muster'), 0, 2) === [$kt, false] && str_contains(Kim::daten(Faxen::eins($kt))['text'], 'Rückruf'), 'doppelter Klick: derselbe Eintrag, unverändert');
check(str_contains(wirft(fn() => PraxisherzDokumente\Patientenpost::wegSetzen($kt, 'fax', 'Anna Muster'), 'Text per Fax'), 'nur per KIM'), 'ohne Dokument nie auf Fax');
$seite = PraxisherzDokumente\FaxAnsicht::ausgang('', ['id' => (string)$kt], $k);
check(str_contains($seite, 'value="kim-senden"') && !str_contains($seite, 'name="weg"') && str_contains($seite, "Nur\u{a0}Text") && str_contains($seite, 'bitte um Rückruf.'), 'Entwurf: Formular ohne Umschalter');
Kim::setzen($kt, ['an' => 'Praxis Neu', 'betreff' => 'Kurze Frage', 'text' => 'Bitte um Rückruf.'], 'Anna Muster');
check(Kim::daten(Faxen::eins($kt))['an'] === 'dr.neu@praxis.kim.telematik', 'Name gilt schon, bevor das Verzeichnis den Eintrag hat');
Kim::senden($kt, $k, $anna, 'Praxis Beispiel');
$ka = json_decode((string)file_get_contents("$dir/kim-auftrag.json"), true);
check($ka['dateien'] === [] && $ka['an'] === 'dr.neu@praxis.kim.telematik' && $ka['betreff'] === 'Kurze Frage' && $ka['text'] === 'Bitte um Rückruf.' && Faxen::eins($kt)['status'] === 'gesendet', 'gesendet ohne Datei');
check(str_contains(wirft(fn() => Kim::senden($kt, $k, $anna), 'noch einmal'), 'schon gesendet'), 'nie zweimal');
check(str_contains(PraxisherzDokumente\FaxAnsicht::ausgang('', ['bereich' => 'gesendet', 'id' => (string)$kt], $k), 'Bitte um Rückruf.'), 'gesendeter Text bleibt lesbar');
// Falsche Adresse: nichts Geschriebenes geht verloren; leerer Text wird nicht gesendet
[$kx, , $fehler] = Kim::neu(['an' => 'heim@example.org', 'betreff' => '', 'text' => 'Langer Text'], bin2hex(random_bytes(16)), 'Anna Muster');
check(str_contains($fehler, 'keine KIM-Adresse') && Kim::daten(Faxen::eins($kx))['text'] === 'Langer Text', 'Text bleibt als Entwurf');
Kim::setzen($kx, ['an' => 'dr.neu@praxis.kim.telematik', 'text' => ''], 'Anna Muster');
check(str_contains(wirft(fn() => Kim::senden($kx, $k, $anna), 'ohne Text'), 'Text schreiben') && Faxen::eins($kx)['status'] === 'entwurf', 'ohne Text kein Versand');
// Ungeklärter Ausgang: eigener Stand, erneut nur mit Rückfrage; abgebrochener Versand ebenso
Kim::setzen($kx, ['an' => 'dr.neu@praxis.kim.telematik', 'text' => 'Noch ein Text'], 'Anna Muster');
$antworte("print(json.dumps({'ok': False, 'unklar': True, 'fehler': 'Ob sie hinausging, ist ungeklärt.'}))");
wirft(fn() => Kim::senden($kx, $k, $anna), 'ungeklärt');
$seite = PraxisherzDokumente\FaxAnsicht::ausgang('', ['id' => (string)$kx], $k);
check(Faxen::eins($kx)['grund'] === 'KIMUNKLAR' && str_contains($seite, 'Ausgang ungeklärt') && str_contains($seite, 'data-frage="Beim Empfänger nachgefragt?'), 'ungeklärt: Rückfrage vor dem zweiten Mal');
Kim::nochmal($kx, 'Anna Muster');
Speicher::pdo()->exec("UPDATE faxe SET status = 'wartet', stand = 'kim', auftrag_zeit = " . (time() - 60) . " WHERE id = $kx");
Faxen::abgleichen();
check(Faxen::eins($kx)['status'] === 'wartet' && str_contains(wirft(fn() => Faxen::loeschen($kx), 'löschen'), 'KIM-Nachricht wird gerade'), 'läuft noch');
Faxen::abgleichen(time() + 700);
check(Faxen::eins($kx)['grund'] === 'KIMUNKLAR', 'abgebrochener Versand: ungeklärt, nie von selbst wiederholt');
// Verzeichnis: neue Adresse mit Namen wird gemeldet, bekannte oder namenlose nicht
check(!Kim::insVerzeichnis('wb-1@heim.kim.telematik', 'Anderer Name') && !Kim::insVerzeichnis('dr.neu@praxis.kim.telematik', ' '), 'bekannte Adresse oder ohne Namen: keine Meldung');
$altMeldungen = PraxisherzPatienten::$meldungen;
@mkdir("$dir/kim-meldungen");
PraxisherzPatienten::$meldungen = "$dir/kim-meldungen";
check(Kim::insVerzeichnis('dr.neu@praxis.kim.telematik', 'Praxis Neu'), 'neue Adresse gemeldet');
$fest = json_decode((string)file_get_contents((glob("$dir/kim-meldungen/*.json") ?: [''])[0]), true)['fest'] ?? [];
check($fest === ['name' => 'Praxis Neu', 'kim' => 'dr.neu@praxis.kim.telematik'], 'Meldung: nur Name und KIM-Adresse');
PraxisherzPatienten::$meldungen = $altMeldungen;
foreach ([$kt, $kx] as $x) Faxen::loeschen($x);
PraxisherzDokumente\Patientenpost::wegSetzen($kf2, 'fax', 'Anna Muster');
check(Faxen::eins($kf2)['weg'] === 'fax', 'Weg zurück auf Fax');
Post::$programm = null;
Faxen::$wege = null;
echo "dokumente: Fax-Ausgang ok\n";
