<?php
declare(strict_types=1);
// Modul personal: Verbandbuch – Pflichtangaben, Verschlüsselung, wer was sieht, Nachtrag statt Änderung, Schritte, Löschen nach fünf Jahren. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzPersonal\{Ansicht, Auskunft, Personal, Speicher, Verbandbuch as V, VerbandbuchAnsicht, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
date_default_timezone_set('Europe/Berlin');
$dir = sys_get_temp_dir() . '/personal-vb-' . bin2hex(random_bytes(4));
mkdir("$dir/schluessel", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
file_put_contents("$dir/schluessel/personal.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('personal', ['PRAXISHERZ_BENUTZER' => 'erika'], "$dir/verbindungen", "$dir/schluessel");
V::$zu = static fn(string $t): string => $k->verschluesseln($t, 'verbandbuch');
V::$auf = static fn(string $t): string => $k->entschluesseln($t, 'verbandbuch');
$um = static function (string $t): void { Zeiten::$jetzt = (int)strtotime($t); };
$um('2026-12-23 11:00');
$pdo = Speicher::pdo();
check((int)$pdo->query('PRAGMA user_version')->fetchColumn() === 28, 'Schema 28');
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$ben = ['login' => 'ben', 'name' => 'Ben Beispiel'];
$ma = Personal::speichern(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'eintritt' => '2020-03-01'], ['anna', 'ben', 'erika'], $erika);
$weg = Personal::speichern(0, ['vorname' => 'Gerda', 'nachname' => 'Test', 'art' => 'mfa', 'eintritt' => '2015-01-01', 'austritt' => '2020-01-31'], [], $erika);
$konten = [$anna + ['rechte' => []], $ben + ['rechte' => []], $erika + ['rechte' => []], ['login' => 'terminal', 'name' => 'Terminal', 'rechte' => ['terminal']]];
$personen = V::personen($konten);
check($personen === ["ma:$ma" => 'Anna Muster', 'k:ben' => 'Ben Beispiel', 'k:erika' => 'Dr. med. Erika Beispiel'], 'Personen: Akte vor Konto, ohne Ausgetretene und ohne das Konto des Terminals');
check(V::ich('anna') === "ma:$ma" && V::ich('ben') === 'k:ben', 'eigene Person');

// ---- Vorgabe der Schritte ----
check(array_keys(V::VORGABE) === array_keys(V::ARTEN), 'jede Unfallart hat Vorgaben');
foreach (V::ARTEN as $art => [, $symbol]) {
    check(PraxisherzModul::symbol($symbol) !== PraxisherzModul::symbol('gibtsnicht'), "Symbol $symbol gibt es");
    foreach (V::schritte($art) as $s) check(!preg_match('/\b(Blut|PEP|desinfizier|spül|Medikament|impf|Tablette)/iu', $s['text']) && mb_strlen($s['text']) <= V::TEXT_MAX, 'Vorgabe ohne medizinische Anweisung: ' . $s['text']);
}

// ---- Pflichtangaben ----
$d = static fn(array $mehr = []): array => $mehr + ['art' => 'nadel', 'marke' => bin2hex(random_bytes(16)), 'wem' => "ma:$ma", 'tag' => '2026-12-23', 'um' => '10:50', 'hilfe_um' => '10:55', 'ort' => 'Laborraum', 'hergang' => 'Kanüle im vollen Abwurf', 'verletzung' => 'Stich in den Zeigefinger',
    'hilfe' => 'Wunde versorgt', 'helfer' => 'k:erika', 'zeugen' => '', 'liste' => array_combine(array_keys(V::ARTEN), array_map(V::listenMarke(...), array_keys(V::ARTEN)))];
foreach ([['art', '', 'was passiert ist'], ['art', ['x'], 'was passiert ist'], ['wem', '', 'wem es passiert ist'], ['wem', "ma:$weg", 'wem es passiert ist'], ['wem', '-', 'wem es passiert ist'], ['tag', '', 'Tag fehlt'], ['um', '', 'Uhrzeit'], ['um', '25:00', 'Uhrzeit'], ['hilfe_um', '', 'Erste Hilfe um'], ['ort', '', 'wo es passiert ist'],
    ['ort', '-', 'wo es passiert ist'], ['hergang', ' ', 'Wie ist es passiert'], ['verletzung', '', 'Welche Verletzung'], ['hilfe', '', 'Was wurde getan'], ['helfer', '', 'wer geholfen hat'], ['marke', 'x', 'neu laden'],
    ['tag', '2026-12-24', 'Zukunft'], ['um', '11:30', 'Zukunft'], ['hilfe_um', '11:30', 'Zukunft'], ['hilfe_um', '10:40', 'vor dem Unfall'], ['tag', '2021-12-22', 'fünf Jahre'], ['liste', ['nadel' => 'alt'], 'gerade geändert'],
    ['t', ['nadel' => [3 => '2026-12-01']], 'vor dem Unfall']] as [$feld, $wert, $teil]) check(fehler(fn() => V::eintragen($d([$feld => $wert]), $personen, $anna), $teil), "Prüfung „{$feld}“: $teil");
check(V::alle() === [], 'nichts gespeichert');

// ---- Speichern: alles verschlüsselt ----
$f = $d(['s' => ['nadel' => [0 => '1'], 'sturz' => [1 => '1']], 't' => ['nadel' => [3 => '2027-01-12']], 'zeugen' => 'Ben Beispiel']);
$id = V::eintragen($f, $personen, $anna);
check(V::eintragen($f, $personen, $anna) === $id && count(V::alle()) === 1, 'Doppelklick legt keinen zweiten Eintrag an');
$um('2026-12-23 11:05');
check(V::eintragen($f, $personen, $anna) === $id, 'auch Minuten später nicht');
$roh = implode('', array_map(static fn(string $x): string => (string)@file_get_contents($x), glob("$dir/daten/personal.db*")));
foreach (['Kanüle', 'Zeigefinger', 'Laborraum', 'nadel":', '10:50'] as $wort) check(!str_contains($roh, $wort), "„{$wort}“ steht nicht lesbar in der Datei");
$z = $pdo->query('SELECT * FROM verbandbuch')->fetch();
check(array_keys($z) === ['id', 'marke', 'erstellt', 'inhalt'] && $z['erstellt'] === (int)strtotime('2026-12-23 11:00'), 'offen stehen nur Nummer, Zufallsmarke und Zeit');
$e = V::lesen($id, $anna, false);
check($e['name'] === 'Anna Muster' && $e['helfer'] === 'Dr. med. Erika Beispiel' && $e['von']['name'] === 'Anna Muster' && $e['zeugen'] === 'Ben Beispiel' && $e['schritte'][0]['erledigt']['name'] === 'Anna Muster'
    && $e['schritte'][1]['erledigt'] === null && $e['schritte'][3]['wann'] === '2027-01-12' && $e['offen'] === 5, 'Angaben und Schritte');
check(!str_contains(json_encode($pdo->query('SELECT * FROM verlauf')->fetchAll()), 'erband'), 'nichts im Verlauf der Akte');

// ---- Wer sieht was ----
check(count(V::sichtbar($anna, false)) === 1 && V::sichtbar($ben, false) === [] && count(V::sichtbar($ben, true)) === 1, 'eigene Einträge bzw. alle mit Recht');
foreach ([$id, 999] as $nr) check(fehler(fn() => V::lesen($nr, $ben, false), 'gibt es hier nicht'), 'fremde und fehlende Nummer gleich beantwortet');
foreach ([fn() => V::nachtrag($id, 'x', $ben, false), fn() => V::abhaken($id, 1, true, $ben, false), fn() => V::tagSetzen($id, 4, '2027-02-01', $ben, false)] as $x) check(fehler($x, 'gibt es hier nicht'), 'Fremde ändern nichts');
$b = V::eintragen($d(['wem' => 'k:ben', 'art' => 'sturz', 'um' => '09:00', 'ort' => '-', 'ort_name' => 'Kellertreppe']), $personen, $anna);
check(count(V::sichtbar($anna, false)) === 1 && V::sichtbar($ben, false)[0]['id'] === $b, 'für andere eingetragen: sichtbar nur für die betroffene Person');
check(V::sichtbar(['login' => 'ben', 'name' => 'Berta Neu'], false) === [], 'neu vergebener Anmeldename sieht nichts von früher');
// Wer Akten pflegt, hängt ein anderes Konto an die Akte: Es sieht die Einträge von früher trotzdem nicht; mit dem alten Konto geht es wieder
$umhaengen = static fn(string $login) => Personal::speichern($ma, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => $login, 'eintritt' => '2020-03-01'], ['anna', 'ben', 'erika'], $erika);
$umhaengen('erika');
check(V::sichtbar($erika, false) === [] && fehler(fn() => V::lesen($id, $erika, false), 'gibt es hier nicht') && V::faellig($erika, false) === 0, 'umgehängtes Konto sieht keine fremden Einträge');
$umhaengen('');
$ohne = V::eintragen($d(['um' => '06:30', 'hilfe_um' => '06:35', 'helfer' => "ma:$ma"]), V::personen([]), $erika);
$umhaengen('erika');
check(V::sichtbar($erika, false) === [], 'auch nicht, wenn die Akte beim Eintragen kein Konto hatte');
$umhaengen('anna');
check(array_column(V::sichtbar($anna, false), 'id') === [$id, $ohne], 'eigenes Konto sieht wieder alles, auch den Eintrag aus der Zeit ohne Konto (gleicher Name)');
$pdo->exec("DELETE FROM verbandbuch WHERE id = $ohne");
$gast = V::eintragen($d(['wem' => '-', 'wem_name' => 'Max Mustermann', 'art' => 'anderes', 'um' => '08:00', 'helfer' => '-', 'helfer_name' => 'Eva Beispiel']), $personen, $anna);
check(V::eintrag($gast)['name'] === 'Max Mustermann' && V::eintrag($gast)['helfer'] === 'Eva Beispiel' && count(V::sichtbar($anna, false)) === 1, 'Person ohne Konto');
$neu = V::eintragen($d(['marke' => $f['marke'], 'um' => '07:00', 'hilfe_um' => '07:05']), $personen, $anna);
check($neu !== $id && count(V::sichtbar($anna, false)) === 2, 'mit „Zurück“ neu ausgefüllt: eigener Eintrag, nichts geht verloren');

// ---- Rückgängig gleich nach dem Eintragen ----
check(fehler(fn() => V::zuruecknehmen($neu, 'ben', 12), 'nicht mehr') && fehler(fn() => V::zuruecknehmen($neu, 'anna', 0), 'nicht mehr'), 'nur selbst und nur, wenn eingeschaltet');
check(V::zuruecknehmen($neu, 'anna', 12)['um'] === '07:00' && V::eintrag($neu) === null, 'zurückgenommen, Angaben fürs Formular');
$mitHaken = V::eintragen($d(['um' => '07:00', 'hilfe_um' => '07:05']), $personen, $anna);
V::abhaken($mitHaken, 0, true, $anna, false);
$mitNachtrag = V::eintragen($d(['um' => '06:00', 'hilfe_um' => '06:05']), $personen, $anna);
V::nachtrag($mitNachtrag, 'Ergänzung', $erika, true);
check(fehler(fn() => V::zuruecknehmen($mitHaken, 'anna', 12), 'Nachtrag') && fehler(fn() => V::zuruecknehmen($mitNachtrag, 'anna', 12), 'Nachtrag'), 'nicht mehr, sobald jemand abgehakt oder ergänzt hat');
$pdo->exec("DELETE FROM verbandbuch WHERE id IN ($mitHaken, $mitNachtrag)");
$um('2026-12-23 11:06');
check(fehler(fn() => V::zuruecknehmen($id, 'anna', 12), 'Nachtrag'), 'nach den Sekunden nicht mehr');

// ---- Nie ändern, nur ergänzen ----
$vorher = $pdo->query("SELECT inhalt FROM verbandbuch WHERE id = $id")->fetchColumn();
V::nachtrag($id, 'Finger ist geschwollen.', $anna, false);
V::nachtrag($id, 'Finger ist geschwollen.', $anna, false);
V::nachtrag($id, 'Meldung liegt im Ordner.', $erika, true);
V::abhaken($id, 1, true, $erika, true);
V::abhaken($id, 1, true, $anna, false);
V::abhaken($id, 0, false, $anna, false);
V::tagSetzen($id, 4, '2027-03-23', $anna, false);
check(fehler(fn() => V::nachtrag($id, ' ', $anna, false), 'schreiben') && fehler(fn() => V::tagSetzen($id, 1, '2027-03-23', $anna, false), 'nicht') && fehler(fn() => V::tagSetzen($id, 4, '2026-12-01', $anna, false), 'vor dem Unfall') && fehler(fn() => V::abhaken($id, 9, true, $anna, false), 'nicht'), 'Eingaben geprüft');
$e = V::lesen($id, $anna, false);
check(array_column($e['nachtraege'], 'name') === ['Anna Muster', 'Dr. med. Erika Beispiel'] && $e['nachtraege'][0]['zeit'] === Zeiten::$jetzt, 'Nachträge mit Name und Zeit, Doppelklick einmal');
$um('2027-02-23 11:06');
V::nachtrag($id, 'Meldung liegt im Ordner.', $erika, true);
check(count(V::lesen($id, $anna, false)['nachtraege']) === 3, 'derselbe Wortlaut Wochen später geht nicht verloren');
$um('2026-12-23 11:06');
check($e['schritte'][1]['erledigt']['name'] === 'Dr. med. Erika Beispiel' && $e['schritte'][0]['erledigt'] === null && $e['schritte'][0]['wieder']['name'] === 'Anna Muster' && $e['schritte'][4]['wann'] === '2027-03-23', 'Schritte mit Name, wieder geöffnet, Tag');
check($pdo->query("SELECT inhalt FROM verbandbuch WHERE id = $id")->fetchColumn() === $vorher, 'der Eintrag selbst bleibt Zeichen für Zeichen gleich');
check(!str_contains(implode('', $pdo->query('SELECT inhalt FROM verbandbuch_zusatz')->fetchAll(PDO::FETCH_COLUMN)), 'geschwollen'), 'Nachträge verschlüsselt');
check(array_filter(get_class_methods(V::class), static fn(string $m): bool => (bool)preg_match('/aendern|loeschen/i', $m)) === [], 'kein Weg zum Ändern oder Löschen');

// ---- Hinweis: nur Fälliges, ohne Inhalt ----
Ansicht::$r['verbandbuch'] = false;
VerbandbuchAnsicht::$wer = $anna;
$h = VerbandbuchAnsicht::hinweise();
check(count($h) === 1 && $h[0]['zahl'] === 1 && !preg_match('/Anna|Nadel|Stich|kontrolle|Labor/u', json_encode($h, JSON_UNESCAPED_UNICODE)), 'Hinweis ohne Name, Art und Schritt');
VerbandbuchAnsicht::$wer = ['login' => 'neu', 'name' => 'Neu'];
check(VerbandbuchAnsicht::hinweise() === [], 'andere sehen keinen Hinweis');
foreach ([0, 2, 5] as $s) V::abhaken($id, $s, true, $anna, false);
check(V::faellig($anna, false) === 0 && V::lesen($id, $anna, false)['offen'] === 2, 'Nachkontrollen mit Tag erinnern noch nicht');
$um('2027-01-12 08:00');
check(V::faellig($anna, false) === 1, 'am Tag der Nachkontrolle wieder');

// ---- Schritte der Praxis ----
V::schritteSpeichern('nadel', ['text' => ['Praxisleitung informiert', '', 'Betriebsarzt angerufen'], 'nummer' => ['', '', '01234 000020'], 'tag' => ['', '1', '1']]);
check(V::schritte('nadel') === [['text' => 'Praxisleitung informiert', 'nummer' => '', 'tag' => false], ['text' => 'Betriebsarzt angerufen', 'nummer' => '01234 000020', 'tag' => true]] && !V::eigeneSchritte('sturz') && count(V::lesen($id, $anna, false)['schritte']) === 6, 'eigene Schritte, alte Einträge behalten ihre');
check(fehler(fn() => V::schritteSpeichern('nadel', ['text' => ['a'], 'nummer' => ['javascript:x']]), 'Ziffern') && fehler(fn() => V::schritteSpeichern('nadel', ['text' => array_fill(0, 11, 'x')]), 'Höchstens') && fehler(fn() => V::schritteSpeichern('x', []), 'Unfallart'), 'Schritte geprüft');
V::schritteSpeichern('nadel', ['text' => ['']]);
check(V::schritte('nadel') === [], 'alle Schritte entfernt');
// Jemand anderes speichert in derselben Zeit eine andere Unfallart (diese Anfrage hat die Einstellung schon gelesen): nichts geht verloren
$zweite = new PDO("sqlite:$dir/daten/personal.db");
V::schritte('sturz');
$zweite->exec("UPDATE einstellungen SET wert = '" . json_encode(['nadel' => [], 'sturz' => [['text' => 'Von nebenan', 'nummer' => '', 'tag' => false]]]) . "' WHERE name = 'verband_schritte'");
V::schritteSpeichern('auge', ['text' => ['Praxisleitung informiert']]);
check(V::schritte('sturz')[0]['text'] === 'Von nebenan' && count(V::schritte('auge')) === 1 && V::schritte('nadel') === [], 'gleichzeitig gespeicherte Unfallarten bleiben beide');
foreach (['sturz', 'auge'] as $art) V::schritteSpeichern($art, [], true);
V::schritteSpeichern('nadel', [], true);
check(count(V::schritte('nadel')) === 6 && Speicher::einstellung('verband_schritte', '') === '', 'Vorgabe wiederhergestellt');

// ---- Fünf Jahre (je Jahr 366 Tage, nie früher als nach dem Kalender) ----
check(V::bis(V::eintrag($id)) === '2031-12-27' && str_contains(json_encode(Auskunft::sammeln(), JSON_UNESCAPED_UNICODE), '"Verbandbuch","nach":"5 Jahren"'), 'Frist fünf Jahre, in der Übersicht der Löschfristen');
foreach (['2031-12-27 11:01', '2031-12-27 23:59:59'] as $t) { $um($t); check(V::aufraeumen() === 0 && V::eintrag($id) !== null, "am genannten letzten Tag bis Mitternacht da: $t"); }
$um('2031-12-28 00:00');
check(V::eintrag($id) === null, 'danach sofort unsichtbar');
check(V::aufraeumen() === 3 && (int)$pdo->query("SELECT COUNT(*) FROM verbandbuch_zusatz WHERE eintrag = $id")->fetchColumn() === 0 && (int)$pdo->query('SELECT COUNT(*) FROM verbandbuch')->fetchColumn() === 0, 'gelöscht samt Nachträgen');
// Schalttag, Zeitumstellung, Sekunden um Mitternacht: Der genannte Tag ist immer genau der letzte, an dem der Eintrag noch da ist
foreach (['2028-02-29 13:00' => '2033-02-28', '2027-02-28 23:59:59' => '2032-02-28', '2027-03-01 00:00' => '2032-03-01', '2026-10-25 02:30' => '2031-10-25', '2027-03-28 03:00' => '2032-03-28'] as $wann => $fuenf) {
    $bis = V::bis(['erstellt' => strtotime($wann)]);
    check($bis >= $fuenf, "$wann: nie vor $fuenf");
    $pdo->prepare('INSERT INTO verbandbuch (marke, erstellt, inhalt) VALUES (?, ?, ?)')->execute([$wann, strtotime($wann), 'x']);
    $um("$bis 23:59:59");
    check(V::aufraeumen() === 0, "$wann: bis $bis da");
    Zeiten::$jetzt++;
    check(V::aufraeumen() === 1, "$wann: am Tag nach $bis gelöscht");
}
$um('2026-12-23 12:00');
// Sturz am Abend, Erste Hilfe am nächsten Morgen: geht, mit Datum in Ansicht und Druck (Tag weit genug zurück)
$abend = date('Y-m-d', strtotime(\PraxisherzPersonal\Zeiten::heute() . ' 12:00 -3 days'));
$x = V::eintrag(V::eintragen($d(['tag' => $abend, 'um' => '17:50', 'hilfe_um' => '08:00', 'wem' => '-', 'wem_name' => 'Gast Beispiel', 'helfer' => '-', 'helfer_name' => 'Eva Beispiel']), V::personen([]), $erika));
check(V::hilfeZeit($x) === '08:00 Uhr am ' . date('d.m.Y', strtotime($abend . ' 12:00 +1 day')) && V::hilfeZeit(['hilfe_um' => '18:00'] + $x) === '18:00 Uhr', 'Erste Hilfe am nächsten Tag');
$pdo->exec('DELETE FROM verbandbuch');
$b = V::eintragen($d(['wem' => 'k:ben', 'art' => 'sturz', 'um' => '09:00']), $personen, $anna);
$gast = V::eintragen($d(['wem' => '-', 'wem_name' => 'Max Mustermann', 'um' => '08:00']), $personen, $anna);
Personal::loeschen($ma, $erika);
$c = V::eintragen($d(['wem' => 'k:ben', 'um' => '08:30', 'hilfe_um' => '08:31']), V::personen($konten), $ben);
V::$auf = static fn(string $t): string => throw new RuntimeException('Schlüssel');
check(V::alle() === [] && V::$unlesbar === 3, 'falscher Schlüssel: gezählt statt Absturz');
$um('2032-01-01 08:00');
check(V::aufraeumen() === 3, 'Löschen braucht keinen Schlüssel');

echo "Modul personal – Verbandbuch: OK\n";
