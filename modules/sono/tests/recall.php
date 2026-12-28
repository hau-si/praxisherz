<?php
declare(strict_types=1);
// Modul Sono: vereinbarte Kontrolle aus dem Procedere → Meldung an den Recall der Basis. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
foreach (['Zeiten', 'RecallAblauf', 'Recall'] as $x) require_once dirname(__DIR__, 3) . '/core/php/' . $x . '.php';
use PraxisherzSono\{Ansicht, Bausteine, Fhir, Recall, Speicher, Studien, Tirads, Uebertragung, Weiter};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
date_default_timezone_set('Europe/Berlin');
$dir = sys_get_temp_dir() . '/sono-recall-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'aus'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/sono.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/sono.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/aus"]]));
Speicher::$data = "$dir/daten";
$k = $GLOBALS['sono_test_modul'] = new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Dr.%20med.%20Erika%20Beispiel'], "$dir/verbindungen", "$dir/schluessel");
$fhir = new Fhir([]);

// ---- Erkennen: einfach und streng ----
foreach ([
    'Kontrolle Sono Schilddrüse in 6 Monaten' => '2027-06-15', 'Kontrolle in 6 Wochen' => '2027-01-26', 'Kontrolle in 1 Jahr' => '2027-12-15', 'Kontrolle in einem Jahr' => '2027-12-15', 'Kontrolle in einem halben Jahr' => '2027-06-15',
    'Verlaufskontrolle Leberherd in ca. drei Monaten' => '2027-03-15', 'Ultraschallkontrolle in 2 Jahren' => '2028-12-15', 'Sono-Kontrolle spätestens in 12 Monaten' => '2027-12-15', 'Kontrolle in 3-5 Jahren' => '2029-12-15', 'Kontrolle in 3 bis 6 Monaten' => '2027-03-15',
    'Kontrolle Sono Abdomen in 12 Monaten; Kontrolle Niere in 3 Monaten' => '2027-03-15', 'Kontrolle Labor in 2 Wochen und Kontrolle Sono in 6 Monaten' => '2027-06-15', 'Überweisung MRT. Kontrolle in 3 Monaten' => '2027-03-15',
    'Struma nicht bekannt, Kontrolle in 6 Monaten' => '2027-06-15',
    '' => '', 'Kontrolle bei Beschwerden' => '', 'Keine Kontrolle nötig' => '', 'Keine Kontrolle in 6 Monaten nötig' => '', 'Kontrolle in 6 Monaten nicht nötig' => '', 'Kontrolle nicht vor Ablauf in 6 Monaten' => '', 'Laborkontrolle in 4 Wochen' => '',
    'Kontrolle Leberwerte in 4 Wochen' => '', 'Kontrolle beim Hausarzt in 4 Wochen' => '', 'Kontrolle MRT in 3 Monaten' => '', 'Wieder da in 6 Monaten' => '', 'Kontrolle in 0 Monaten' => '', 'Kontrolle in 90 Jahren' => '',
    // Fachwort vor „Kontrolle“ oder nach dem Zeitraum
    'TSH-Kontrolle in 6 Wochen' => '', 'TSH-Kontrolle in 6 Wochen, Kontrolle Sono Schilddrüse in 12 Monaten' => '2027-12-15', 'MRT-Kontrolle in 3 Monaten' => '', 'Labor-Kontrolle in 4 Wochen' => '', 'Blutdruck Kontrolle in 2 Wochen' => '',
    'Koloskopie-Kontrolle in 5 Jahren' => '', 'Kontrolle in 6 Wochen (Labor)' => '', 'Kontrolle in 4 Wochen beim Hausarzt' => '', 'Urologische Kontrolle in 6 Monaten' => '', 'Sono-Verlaufskontrolle in 6 Monaten' => '2027-06-15',
    'Kontrolle Sono und TSH in 6 Monaten' => '2027-06-15', 'Kontrolle in 6 Monaten und Labor in 4 Wochen' => '2027-06-15', 'Überweisung zum Urologen und Kontrolle in 3 Monaten' => '2027-03-15', 'Sonografie-Kontrolle in 6 Monaten' => '2027-06-15',
    // Zeitraum aus einem anderen Zusammenhang, nur im Bedarfsfall
    'Kontrolle bei Beschwerden, Impfung in 6 Monaten' => '', 'Kontrolle bei Bedarf, OP in 6 Wochen geplant' => '', 'Kontrolle bei Beschwerden, Vorstellung Chirurgie in 2 Wochen' => '', 'Kontrolle des Knotens, der in 6 Monaten gewachsen ist' => '',
    'Kontrolle bei Beschwerden Impfung in 6 Monaten' => '', 'Kontrolle ggf. in 6 Monaten' => '', 'Kontrolle in 6 Monaten nur bei Beschwerden' => '', 'Kontrolle in 6 Monaten bei Bedarf' => '',
    'Kontrolle in 6 Monaten, bei Beschwerden früher' => '2027-06-15', 'Kontrolle in 6 Monaten bei Beschwerden früher' => '2027-06-15', 'Kontrolle in 6 Monaten oder bei Beschwerden' => '2027-06-15',
    // Verneinung: nur, wenn sie zur Kontrolle gehört
    'Kontrolle in 6 Monaten kann entfallen' => '', 'Von einer Kontrolle in 6 Monaten kann abgesehen werden' => '', 'Auf eine Kontrolle in 6 Monaten kann verzichtet werden' => '', 'Keine routinemäßige erneute sonographische Kontrolle in 6 Monaten' => '',
    'Kontrolle in 6 Monaten bei unveränderter Größe des Knotens nicht mehr nötig' => '', 'Keine Punktion - Kontrolle in 6 Monaten' => '2027-06-15', 'Keine Punktion – Kontrolle in 6 Monaten' => '2027-06-15', 'Nicht nüchtern zur Kontrolle in 6 Monaten' => '2027-06-15',
    'Kontrolle in 12 Monaten nicht vergessen' => '2027-12-15', 'Kontrolle Sono - in 6 Monaten' => '2027-06-15', 'Kontrolle in 3 - 5 Jahren' => '2029-12-15', '- Kontrolle in 6 Monaten' => '2027-06-15',
    'Keine Kontrolle des Schilddrüsenknotens nötig' => '', 'Kontrolle in  Monaten' => '', 'Kontrolle in 6' => '', 'Kontrolle in 3 Tagen' => '',
] as $text => $soll) check(Recall::erkennen($text, '2026-12-15') === $soll, "„{$text}“: " . Recall::erkennen($text, '2026-12-15'));
// Organ der eigenen Untersuchungsart vor dem Bindestrich = Ultraschall; ein Laborwert nie
foreach ([['schilddruese', 'Schilddrüsen-Kontrolle in 6 Monaten', 1], ['schilddruese', 'Schilddrüsenkontrolle in 6 Monaten', 1], ['abdomen', 'Bauch-Kontrolle in 6 Monaten', 1], ['abdomen', 'Leber-Kontrolle in 6 Monaten', 1], ['urogenital', 'Nieren-Kontrolle in 6 Monaten', 1],
    ['aorta', 'Aorten-Kontrolle in 6 Monaten', 1], ['frei', 'Bauch-Kontrolle in 6 Monaten', 1], ['schilddruese', 'Bauch-Kontrolle in 6 Monaten', 0], ['schilddruese', 'TSH-Kontrolle in 6 Monaten', 0], ['frei', 'TSH-Kontrolle in 6 Monaten', 0],
    ['schilddruese', 'TSH-Schilddrüsen-Kontrolle in 6 Monaten', 0], ['schilddruese', 'Schilddrüsen-Kontrolle (Labor) in 6 Monaten', 0], ['schilddruese', 'Keine Schilddrüsen-Kontrolle in 6 Monaten nötig', 0], ['abdomen', 'Leberwerte-Kontrolle in 6 Monaten', 0],
    ['abdomen', 'Darm-Kontrolle in 6 Monaten', 0], ['schilddruese', 'Schilddrüsen-Kontrolle beim Hausarzt in 6 Monaten', 0]] as [$art, $text, $ja]) check(Recall::erkennen($text, '2026-12-15', $art) === ($ja ? '2027-06-15' : ''), "$art: $text");
// Blasen: Abstand setzen und tauschen, nie doppelt, der übrige Text bleibt
foreach ([['', 'm6', 'Kontrolle Sono Schilddrüse in 6 Monaten'], ['Diät', 'w6', 'Diät; Kontrolle Sono Schilddrüse in 6 Wochen'], ['Diät; Schilddrüsen-Kontrolle in 6 Monaten, bei Beschwerden früher; TSH', 'm24', 'Diät; Schilddrüsen-Kontrolle in 2 Jahren, bei Beschwerden früher; TSH'],
    ['Kontrolle Sono Schilddrüse in 3–5 Jahren, Überweisung zur Feinnadelpunktion anbieten', 'm12', 'Kontrolle Sono Schilddrüse in 12 Monaten, Überweisung zur Feinnadelpunktion anbieten'], ['Kontrolle in einem halben Jahr', 'm3', 'Kontrolle in 3 Monaten'],
    ['Kontrolle Sono Schilddrüse in 3 Monaten; Kontrolle Sono Schilddrüse in 12 Monaten; Diät', 'm6', 'Kontrolle Sono Schilddrüse in 6 Monaten; Diät'], ['TSH-Kontrolle in 6 Wochen', 'm3', 'TSH-Kontrolle in 6 Wochen; Kontrolle Sono Schilddrüse in 3 Monaten'],
    ['Keine Kontrolle des Schilddrüsenknotens nötig', 'm12', 'Kontrolle Sono Schilddrüse in 12 Monaten'], ['Kontrolle', 'm12', 'Kontrolle Sono Schilddrüse in 12 Monaten'], ['Keine Kontrolle vor der Operation', 'm3', 'Keine Kontrolle vor der Operation; Kontrolle Sono Schilddrüse in 3 Monaten'],
    ['Kontrolle Sono Schilddrüse in 6 Monaten', 'keine', ''], ['Diät; Kontrolle in 6 Monaten, bei Beschwerden früher; TSH', 'keine', 'Diät; TSH'], ['Überweisung zum Urologen und Kontrolle in 3 Monaten; Diät', 'keine', 'Überweisung zum Urologen; Diät'],
    ['Kontrolle in 6 Monaten und Labor in 4 Wochen', 'keine', 'Labor in 4 Wochen'], ['Kontrolle in 6 Monaten oder bei Beschwerden', 'keine', ''], ['Keine Punktion – Kontrolle in 6 Monaten', 'keine', 'Keine Punktion'], ['Überweisung MRT. Kontrolle in 6 Monaten. Diät', 'keine', 'Überweisung MRT. Diät'],
    ['Kontrolle Sono Schilddrüse in 3–5 Jahren, Überweisung zur Feinnadelpunktion anbieten', 'keine', 'Überweisung zur Feinnadelpunktion anbieten'], ['TSH-Kontrolle in 6 Wochen; Kontrolle in 3 Monaten; Kontrolle in 1 Jahr', 'keine', 'TSH-Kontrolle in 6 Wochen']] as [$alt, $w, $soll])
    check(Recall::abstandSetzen($alt, 'schilddruese', $w, '2026-12-15', 'Kontrolle Sono Schilddrüse') === $soll, "„{$alt}“ + $w: " . Recall::abstandSetzen($alt, 'schilddruese', $w, '2026-12-15', 'Kontrolle Sono Schilddrüse'));
check(array_map(static fn($a) => Recall::abstandText($a), Recall::ABSTAENDE) === ['6 Wochen', '3 Monate', '6 Monate', '12 Monate', '2 Jahre'], 'Beschriftung');
$v = Recall::vorschlaege('abdomen', ['Kontrolle Leberherd in 3 Monaten', 'Kontrolle Abdomen in 18 Monaten', 'Kontrolle Abdomen in 1 Jahr', 'Kontrolle Labor in 3 Monaten', 'MRT Leber']);
check($v === ['stamm' => 'Kontrolle Abdomen', 'abstaende' => ['w6', 'm3', 'm6', 'm12', 'm18', 'm24'], 'rest' => ['Kontrolle Leberherd in 3 Monaten', 'Kontrolle Labor in 3 Monaten', 'MRT Leber']], 'Vorschläge der Praxis zusammengeführt: ' . json_encode($v, JSON_UNESCAPED_UNICODE));
foreach (Bausteine::ARTEN as $art => $x) { $v = Recall::vorschlaege($art, Bausteine::procedereVorgabe($art)); check($v['rest'] === [] && $v['abstaende'] === Recall::ABSTAENDE && Recall::erkennen($v['stamm'] . ' in 6 Monaten', '2026-12-15', $art) !== '', "Vorgabe $art steht in den Blasen"); }
check(Recall::erkennen('Kontrolle in 6 Monaten', '2026-08-31') === '2027-02-28', 'Monatsende');
foreach ([[3, 5, 'J'], [1, 1, 'J'], [6, 12, 'M']] as $i) check(Recall::erkennen('Kontrolle Sono Schilddrüse in ' . Tirads::abstand($i) . ', Überweisung zur Feinnadelpunktion anbieten', '2026-12-15') === ['2029-12-15', '2027-12-15', '2027-06-15'][[3 => 0, 1 => 1, 6 => 2][$i[0]]], 'TIRADS: ' . Tirads::abstand($i));
foreach (Bausteine::ARTEN as $art => $x) foreach (Bausteine::vorlage($art)['procedere'] as $p) if (preg_match('/^Kontrolle .* in \d/u', $p)) check(Recall::erkennen($p, '2026-12-15') !== '', "Vorschlag „{$p}“");
check(Recall::NAMEN === \Praxisherz\Core\Recall::SONO_ARTEN && array_keys(Recall::NAMEN) === array_keys(Bausteine::ARTEN), 'Namen gleich in Basis und Sono, für jede Art');
check(Recall::name('schilddruese') === 'Ultraschallkontrolle Schilddrüse' && Recall::name('frei') === 'Ultraschallkontrolle', 'Name für Patienten');

// ---- Zeile im Befund und Meldung beim Abschluss ----
$heute = date('Y-m-d');
$neu = static function (string $art = 'schilddruese', string $nummer = '7001', int $vor = 0) use ($k): int {
    $id = Studien::anlegen(['name' => 'Pia Beispiel', 'geburtsdatum' => '01.02.1970', 'nummer' => $nummer], $art, 0, 'hand', 'anna');
    Speicher::pdo()->prepare("UPDATE studien SET status = 'bilder', bilder_zeit = ? WHERE id = ?")->execute([time() - $vor * 86400, $id]);
    return $id;
};
$felder = static function (int $id) use ($k): array {   // Formularfelder der Zeile, wie der Browser sie schickt
    $s = Studien::eins($id); $z = Recall::zeile($k, $s, Studien::befund($k, $s)); $f = [];
    preg_match_all('/<input[^>]*>/', $z, $m);
    foreach ($m[0] as $i) { preg_match('/name="([^"]+)"/', $i, $n); preg_match('/value="([^"]*)"/', $i, $w); if (!str_contains($i, 'checkbox') || str_contains($i, ' checked')) $f[$n[1]] = $w[1]; }
    return $f;
};
$speichern = static function (int $id, string $procedere, array $f) use ($k): string {
    $s = Studien::eins($id); $b = Studien::befund($k, $s);
    Studien::befundSpeichern($k, $id, ['procedere' => $procedere, 'recall' => Recall::ausFormular($f)] + $b, 'anna');
    $s = Studien::eins($id);
    return Recall::zeile($k, $s, Studien::befund($k, $s));
};
$basis = new ReflectionMethod(\Praxisherz\Core\Recall::class, 'sonoLesen');
$meldungen = static function () use ($dir, $basis): array { $o = []; foreach (glob("$dir/aus/recall-*.json") as $f) { check($basis->invoke(null, $f, time()) !== null, 'die Basis nimmt die Meldung an'); $o[] = json_decode((string)file_get_contents($f), true) + ['datei' => basename($f), 'rechte' => fileperms($f) & 0777]; unlink($f); } return $o; };
$ab = static fn(int $id) => Uebertragung::abschliessen($k, $fhir, $id, 'Dr. Beispiel', false);

$a = $neu();
check($felder($a) === ['recall_wahl' => ''], 'ohne Kontrolle keine Zeile');
$z = $speichern($a, 'Kontrolle Sono Schilddrüse in 6 Monaten', $felder($a));
$in6 = Recall::erkennen('Kontrolle in 6 Monaten', $heute); $in12 = Recall::erkennen('Kontrolle in 12 Monaten', $heute);
check(str_contains($z, 'Recall: Ultraschallkontrolle Schilddrüse, ') && str_contains($z, 'value="' . $in6 . '"') && str_contains($z, ' checked') && !str_contains($z, 'style='), 'Zeile mit vorgewähltem Haken: ' . $z);
$f = $felder($a);
check(str_contains($speichern($a, 'Kontrolle Sono Schilddrüse in 12 Monaten', $f), 'value="' . $in12 . '"'), 'folgt dem Procedere');
$f = ['recall_tag' => $eigen = date('Y-m-d', strtotime('+200 days'))] + $felder($a);
check(str_contains($speichern($a, 'Kontrolle Sono Schilddrüse in 12 Monaten', $f), 'value="' . $eigen . '"') && str_contains($speichern($a, 'Kontrolle Sono Schilddrüse in 12 Monaten; Diät', $felder($a)), 'value="' . $eigen . '"'), 'eigener Termin bleibt');
check(str_contains($speichern($a, 'Kontrolle Sono Schilddrüse in 6 Monaten', $felder($a)), 'value="' . $in6 . '"'), 'neuer Abstand: wieder der Termin aus dem Procedere');
check(str_contains($speichern($a, 'Kontrolle Sono Schilddrüse in 6 Monaten', ['recall_tag' => '2020-01-01'] + $felder($a)), 'value="' . $in6 . '"'), 'Termin vor der Untersuchung gilt nicht');
$f = $felder($a); unset($f['recall']);
check(!str_contains($speichern($a, 'Kontrolle Sono Schilddrüse in 6 Monaten', $f), ' checked'), 'abgewählt');
check($speichern($a, 'Kontrolle Sono Schilddrüse in  Monaten', $felder($a)) === '<input type="hidden" name="recall_wahl" value="0">' && !str_contains($speichern($a, 'Kontrolle Sono Schilddrüse in 12 Monaten', $felder($a)), ' checked'), 'beim Umschreiben des Abstands bleibt der Haken weg');
// Klick auf eine Blase: eigener Termin gilt danach nicht mehr, der abgewählte Haken bleibt; zu langer Text ändert nichts
$an = static function (int $id, string $w, array $mehr = []) use ($k): array { Studien::befundSpeichern($k, $id, $mehr + Studien::befund($k, Studien::eins($id)), 'anna', null, ['abstand' => $w]); return Studien::befund($k, Studien::eins($id)); };
$b = $an($a, 'm6', ['recall' => ['wahl' => '0', 'tag' => $eigen, 'zu' => $in12]]);
check($b['procedere'] === 'Kontrolle Sono Schilddrüse in 6 Monaten' && $b['recall'] === ['wahl' => '0', 'tag' => '', 'zu' => ''], 'getauscht: ' . json_encode($b['recall']));
$z = Recall::feld($k, Studien::eins($a), $b);
check(str_contains($z, 'value="m6" class="vg-chip on" aria-pressed="true">6 Monate<') && str_contains($z, 'value="' . $in6 . '"') && str_contains($z, '>keine Kontrolle<') && substr_count($z, ' on"') === 1 && !str_contains($z, 'style='), 'Blase und Termin: ' . $z);
$b = $an($a, 'm6', ['recall' => ['wahl' => '0', 'tag' => $eigen, 'zu' => $in6]]); check($b['recall']['tag'] === '' && $b['procedere'] === 'Kontrolle Sono Schilddrüse in 6 Monaten', 'noch einmal: wieder der Termin aus dem Abstand');
$lang = str_repeat('x', Bausteine::PROCEDERE_MAX - 10);
check($an($a, 'm3', ['procedere' => $lang])['procedere'] === $lang && str_contains(Studien::$hinweis, 'Procedere ist voll'), 'zu lang: bleibt mit Hinweis');
check($an($a, 'm99', ['procedere' => 'Diät'])['procedere'] === 'Diät', 'unbekannter Abstand');
$z = Recall::feld($k, Studien::eins($a), $an($a, 'keine'));
check(substr_count($z, 'class="vg-chip"') === 5 && !str_contains($z, 'keine Kontrolle') && !str_contains($z, 'name="recall"'), 'ohne Kontrolle nur die Blasen');
$ab($a);
check(Recall::melden($k, $a) === '' && $meldungen() === [] && str_contains(Recall::anzeige($k, Studien::eins($a), Studien::befund($k, Studien::eins($a))), 'nicht für den Recall vorgemerkt') === false, 'ohne Kontrolle: keine Meldung, kein Hinweis');
Uebertragung::oeffnen($a); $b = $an($a, 'm12'); $ab($a);
check(Recall::melden($k, $a) === '' && $meldungen() === [] && str_contains(Recall::anzeige($k, Studien::eins($a), $b), 'nicht für den Recall vorgemerkt'), 'abgewählt: keine Meldung');
Uebertragung::oeffnen($a);
$speichern($a, 'Kontrolle Sono Schilddrüse in 6 Monaten', ['recall' => '1'] + $felder($a));
$ab($a); $satz = Recall::melden($k, $a); $m = $meldungen();
check(count($m) === 1 && preg_match('/^[0-9a-f]{16}$/D', $m[0]['kennung']) === 1 && $m[0]['datei'] === 'recall-' . $m[0]['kennung'] . '.json' && $m[0]['rechte'] === 0660
    && array_diff_key($m[0], ['kennung' => 1, 'zeit' => 1, 'datei' => 1, 'rechte' => 1]) === ['format' => 1, 'nummer' => '7001', 'geburt' => '1970-02-01', 'art' => 'schilddruese', 'untersucht' => $heute, 'termin' => $in6], 'Meldung: ' . json_encode($m));
check($satz === 'Die Kontrolle ist für den Recall vorgemerkt.' && !str_contains($satz, 'Schilddrüse'), 'Satz für die Adresse ohne Untersuchung');
$s = Studien::eins($a);
check(str_contains(Ansicht::fertig($s, Bausteine::text($s['art'], Studien::befund($k, $s)), true, Recall::anzeige($k, $s, Studien::befund($k, $s))), 'Für den Recall vorgemerkt: Ultraschallkontrolle Schilddrüse, ' . Studien::datumText($in6)), 'steht an der abgeschlossenen Untersuchung');
// Wieder öffnen und anders abschließen: dieselbe Kennung
Uebertragung::oeffnen($a); $speichern($a, 'Kontrolle Sono Schilddrüse in 12 Monaten', $felder($a)); $ab($a); Recall::melden($k, $a); $n = $meldungen();
check($n[0]['kennung'] === $m[0]['kennung'] && $n[0]['termin'] === $in12, 'ersetzt den eigenen Eintrag');
Uebertragung::oeffnen($a); $speichern($a, '', $felder($a)); $ab($a); Recall::melden($k, $a); $n = $meldungen();
check($n[0]['kennung'] === $m[0]['kennung'] && $n[0]['termin'] === '', 'keine Kontrolle mehr: zurückgezogen');
Uebertragung::oeffnen($a); $speichern($a, 'Kontrolle in 6 Monaten', $felder($a)); $ab($a); Recall::melden($k, $a); $meldungen();
// Spätere Untersuchung derselben Art ohne Kontrolle meldet sich, andere Art und anderer Patient nicht
Speicher::pdo()->exec('UPDATE studien SET bilder_zeit = bilder_zeit - 864000, erstellt = erstellt - 864000 WHERE id = ' . $a);
foreach ([$neu('abdomen'), $neu('schilddruese', '7009')] as $x) { $ab($x); check(Recall::melden($k, $x) === '' && $meldungen() === [], 'nichts zu melden'); }
$b = $neu('schilddruese', '007001'); $ab($b); Recall::melden($k, $b); $n = $meldungen();
check(count($n) === 1 && $n[0]['termin'] === '' && $n[0]['kennung'] !== $m[0]['kennung'], 'spätere Untersuchung erledigt die alte Kontrolle');
// Die frühere noch einmal öffnen: die spätere Untersuchung zählt
Uebertragung::oeffnen($a); $s = Studien::eins($a);
check(str_contains(Recall::zeile($k, $s, Studien::befund($k, $s)), 'spätere Untersuchung'), 'Grund: spätere Untersuchung');
$ab($a);
// Ohne Patientennummer: kurzer Grund statt der Zeile
$c = $neu('echo', ''); $z = $speichern($c, 'Kontrolle in 12 Monaten', $felder($c));
check(str_contains($z, 'die Patientennummer fehlt') && !str_contains($z, 'checkbox'), 'Grund: ' . $z);
$ab($c); check(Recall::melden($k, $c) === '' && $meldungen() === [], 'ohne Nummer keine Meldung');
// Schalter aus: leerer Haken, ein Klick genügt
Recall::einstellen(false);
$d = $neu('aorta'); $z = $speichern($d, 'Kontrolle in 12 Monaten', $felder($d));
check(str_contains($z, 'Bauchschlagader') && str_contains($z, 'checkbox') && !str_contains($z, ' checked'), 'aus: leerer Haken');
$ab($d); check(Recall::melden($k, $d) === '' && $meldungen() === [], 'aus: von selbst wird nichts vorgemerkt');
Uebertragung::oeffnen($d); $speichern($d, 'Kontrolle in 12 Monaten', ['recall' => '1'] + $felder($d)); $ab($d); Recall::melden($k, $d);
check(($meldungen()[0]['termin'] ?? '') === $in12, 'aus, aber angeklickt: vorgemerkt');
Recall::einstellen(true);
// Ordner fehlt: gemerkt und nachgeholt; Löschen zieht die Kontrolle zurück, auch wenn der Ordner gerade fehlt
$e = $neu('venen'); $speichern($e, 'Kontrolle in 3 Wochen', $felder($e)); $ab($e);
rename("$dir/aus", "$dir/weg");
check(str_contains(Recall::melden($k, $e), 'noch nicht') && (int)Studien::eins($e)['recall_offen'] === 1, 'nicht geschrieben: gemerkt');
rename("$dir/weg", "$dir/aus"); Recall::nachholen($k); $m = $meldungen();
check(count($m) === 1 && $m[0]['art'] === 'venen' && (int)Studien::eins($e)['recall_offen'] === 0, 'nachgeholt');
$kenn = $m[0]['kennung'];
rename("$dir/aus", "$dir/weg");
check(str_contains(Recall::loeschen($k, $e), 'steht noch im Recall') && !Studien::eins($e), 'gelöscht, Rückzug nicht geschrieben: wird gesagt');
Recall::nachholen($k); rename("$dir/weg", "$dir/aus"); Recall::nachholen($k); $m = $meldungen(); Recall::nachholen($k);
check(array_diff_key($m[0] ?? [], ['datei' => 1, 'rechte' => 1]) === ['format' => 1, 'kennung' => $kenn, 'geloescht' => true] && count($m) === 1 && $meldungen() === [], 'Rückzug nachgeholt, nur mit der Kennung: ' . json_encode($m));
// Spätere Untersuchung gelöscht bzw. ihre Art berichtigt: die Kontrolle der früheren gilt wieder
$e1 = $neu('venen', '7010', 30); $speichern($e1, 'Kontrolle in 6 Monaten', $felder($e1)); $ab($e1); Recall::melden($k, $e1); $m1 = $meldungen()[0];
$e2 = $neu('venen', '7010'); $ab($e2); Recall::melden($k, $e2); $m2 = $meldungen()[0]; check($m2['termin'] === '', 'spätere ohne Kontrolle');
check(Recall::loeschen($k, $e2) === '', 'nichts vorgemerkt gewesen'); $m = array_column($meldungen(), null, 'kennung');
check(count($m) === 2 && ($m[$m2['kennung']]['geloescht'] ?? false) === true && $m[$m1['kennung']]['termin'] === $m1['termin'] && $m[$m1['kennung']]['art'] === 'venen', 'gelöscht: frühere noch einmal gemeldet: ' . json_encode($m));
$e2 = $neu('venen', '7010'); $speichern($e2, 'Kontrolle in 12 Monaten', $felder($e2)); $ab($e2); Recall::melden($k, $e2); $m2 = $meldungen()[0];
Uebertragung::oeffnen($e2); Studien::artSetzen($e2, 'carotis'); $ab($e2); Recall::melden($k, $e2); $m = array_column($meldungen(), null, 'kennung');
check(count($m) === 2 && $m[$m2['kennung']]['art'] === 'carotis' && $m[$m1['kennung']]['termin'] === $m1['termin'], 'Art berichtigt: frühere noch einmal gemeldet: ' . json_encode($m));
Uebertragung::oeffnen($e2); $ab($e2); Recall::melden($k, $e2); check(count($meldungen()) === 1, 'danach nicht noch einmal');
// „Kontrolltermin geben“ und „An die Kasse“: nur mit Kalender bzw. Kasse, nie Patient oder Befund in der Adresse
$menue = static fn(array $ids): PraxisherzModul => new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => array_fill_keys(array_keys($ids), 'x'), 'ids' => $ids]))], "$dir/verbindungen", "$dir/schluessel");
$alle = $menue(['/kalender/' => 'kalender', '/kasse/' => 'kasse']);
$w = $neu('schilddruese', '7020'); $speichern($w, 'Kontrolle in 6 Monaten', $felder($w)); check(Weiter::knoepfe($alle, Studien::eins($w)) === '', 'erst nach dem Abschluss');
$ab($w); Recall::melden($k, $w); $m = $meldungen()[0]; $s = Studien::eins($w); $html = Weiter::knoepfe($alle, $s);
check(str_contains($html, 'href="/kalender/vergeben?recall=sono%3A' . $m['kennung'] . '&amp;fuer=sono-schilddruese&amp;wunsch=' . $m['termin'] . '"') && !str_contains($html, (string)$s['nachname']) && !str_contains($html, '7020') && !str_contains($html, '/kasse/'), 'Kontrolltermin: ' . $html);
check(Weiter::knoepfe($k, $s) === '' && Weiter::termin($alle, ['geburtsdatum' => ''] + $s) === '' && Weiter::termin($alle, ['quelle' => 'import'] + $s) === '', 'ohne Kalender oder ohne eindeutigen Patienten kein Knopf');
Uebertragung::oeffnen($w); $speichern($w, 'Kontrolle in 2 Jahren', $felder($w)); $ab($w); Recall::melden($k, $w); $meldungen(); check(Weiter::termin($alle, Studien::eins($w)) === '', 'zu weit im Voraus: Der Recall erinnert');
Weiter::$austausch = "$dir/kasse"; mkdir("$dir/kasse"); $l1 = str_repeat('1', 32); $l2 = str_repeat('2', 32);
check(Weiter::auswahl([]) === '', 'ohne Kasse keine Auswahl');
file_put_contents("$dir/kasse/leistungen.json", json_encode(['format' => 1, 'leistungen' => [['id' => $l1, 'name' => 'Attest', 'code' => ''], ['id' => $l2, 'name' => 'Ultraschall <Schilddrüse>', 'code' => '417'], ['id' => 'x', 'name' => 'kaputt', 'code' => '']]]));
check(Weiter::liste() === [$l1 => 'Attest', $l2 => 'Ultraschall <Schilddrüse> (GOÄ 417)'] && Weiter::kasse($alle, $s) === '', 'nichts hinterlegt: kein Knopf');
$v = Bausteine::vorlage('schilddruese'); $form = ['titel' => $v['titel'], 'normal' => $v['normal'], 'organ' => array_map(static fn($o) => ['id' => $o['id'], 'name' => $o['name'], 'nur' => $o['nur'], 'text' => Bausteine::alsText($o)], $v['organe'])];
Bausteine::speichern('schilddruese', $form + ['selbst_da' => '1', 'selbst' => [$l2, str_repeat('3', 32), '../x']], 'Test');
$html = Weiter::kasse($alle, $s); check(str_contains($html, 'href="/kasse/?leistung=' . $l2 . '"') && str_contains($html, 'Ultraschall &lt;Schilddrüse&gt;') && Weiter::kasse($k, $s) === '' && Weiter::kasse($alle, ['art' => 'venen'] + $s) === '', 'An die Kasse, Gelöschtes fehlt: ' . $html);
check(strpos($a = Weiter::auswahl(Bausteine::vorlage('schilddruese')['selbst']), $l2) < strpos($a, $l1) && substr_count($a, ' checked') === 1, 'Gewähltes zuerst');
Bausteine::speichern('schilddruese', $form, 'Test'); check(Bausteine::vorlage('schilddruese')['selbst'][0] === $l2, 'ohne die Auswahl auf der Seite bleibt sie');
Bausteine::zuruecksetzen('schilddruese');
// Vertretungspatient (Verzeichnis der Basis): keine Kontrolle für den Recall; schon Gemeldetes bleibt stehen (es ruht in der Basis)
putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); mkdir("$dir/patienten", 0700); $vz = Praxisherz\Core\Verzeichnis::class; $vz::$ordner = "$dir/patienten"; $vz::$nurLesen = false; $vz::zuruecksetzen();
$vt = $neu('schilddruese', '7030'); $z = Studien::eins($vt); $rid = $vz::speichern(0, ['nummer' => '7030', 'vorname' => $z['vorname'], 'nachname' => $z['nachname'], 'geburt' => date('d.m.Y', strtotime((string)$z['geburtsdatum'])), 'tel' => []], 'patient', 'Test');
$speichern($vt, 'Kontrolle in 6 Monaten', $felder($vt)); $ab($vt); Recall::melden($k, $vt); $m = $meldungen(); check(count($m) === 1 && !Recall::vertretung(Studien::eins($vt)), 'ohne Marke: vorgemerkt');
$vz::zuruecksetzen(); $vz::$nurLesen = false; $vz::vertretungSetzen($rid, true, 'Test'); check(Recall::vertretung(Studien::eins($vt)), 'als Vertretungspatient erkannt');
check(Recall::melden($k, $vt) === '' && $meldungen() === [], 'schon Gemeldetes: nicht zurückgezogen, nicht erneut gemeldet');
$vu = $neu('venen', '7030'); check(str_contains($speichern($vu, 'Kontrolle in 6 Monaten', $felder($vu)), 'nur zur Vertretung hier'), 'Hinweis statt Haken');
$ab($vu); Recall::melden($k, $vu); check(!array_filter($meldungen(), static fn($x) => ($x['termin'] ?? '') !== ''), 'Vertretungspatient: nichts vorgemerkt');
// Berichtigt, während die Marke steht: Das muss hin, sonst gälte nach dem Zurücknehmen der alte Termin
$auf = static fn() => Uebertragung::oeffnen($vt); $auf(); $h = $speichern($vt, 'Kontrolle in 12 Monaten', $felder($vt)); check(str_contains($h, 'nur zur Vertretung'), 'weiter Hinweis'); $ab($vt);
check(Recall::melden($k, $vt) === '' && count($n = $meldungen()) === 1 && $n[0]['kennung'] === $m[0]['kennung'] && $n[0]['termin'] > $m[0]['termin'], 'anderer Abstand: berichtigt, ohne „ist vorgemerkt“: ' . json_encode($n));
check(Recall::melden($k, $vt) === '' && $meldungen() === [], 'danach nichts mehr'); $auf(); $speichern($vt, 'Keine Kontrolle nötig', $felder($vt)); $ab($vt);
check(Recall::melden($k, $vt) === '' && count($n = $meldungen()) === 1 && $n[0]['termin'] === '' && Recall::vereinbart(Studien::eins($vt)) === null, 'keine Kontrolle mehr nötig: zurückgezogen');
// Eigenes Datum: Speichern bei stehender Marke verliert es nicht
$b = ['procedere' => 'Kontrolle in 6 Monaten', 'recall' => ['wahl' => '', 'tag' => '', 'zu' => '']]; $auto = Recall::lage($k, Studien::eins($vt), $b)['auto']; $eigen = date('Y-m-d', strtotime($auto . ' 12:00:00 +10 days')); $b['recall'] = ['wahl' => '', 'tag' => $eigen, 'zu' => $auto];
preg_match_all('~name="(recall\w*)" value="([^"]*)"~', Recall::zeile($k, Studien::eins($vt), $b), $x); $f = Recall::ausFormular(array_combine($x[1], $x[2])); check($f === $b['recall'], 'eigenes Datum bleibt: ' . json_encode($f));
$vz::zuruecksetzen(); $vz::$nurLesen = false; $vz::vertretungSetzen($rid, false, 'Test'); check(!Recall::vertretung(Studien::eins($vu)), 'zurückgenommen');
putenv('PRAXISHERZ_PATIENTEN_ORDNER');
// Ohne Verbindung (ältere Basis): Grund, keine Meldung
file_put_contents("$dir/verbindungen/sono.json", '{}');
$g = $neu('carotis'); check(str_contains($speichern($g, 'Kontrolle in 6 Monaten', $felder($g)), 'Verbindung'), 'ohne Verbindung');
$ab($g); check(Recall::melden($k, $g) === '', 'ohne Verbindung keine Meldung');
echo "Sono: Kontrolle für den Recall in Ordnung\n";
