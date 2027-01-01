<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie die Module auf dem Server
// Verträge mit Unterschrift (Vertrag.php): Leistung und Betrag am Baustein, Anzeige beim Patienten, Meldung an die Kasse. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzFragebogen\{Boegen, Einladungen, Pdf, Rechnungsversand, Sammelbogen, Speicher, Vertrag};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): void { try { $f(); } catch (InvalidArgumentException) { return; } fwrite(STDERR, "FEHLER: $msg\n"); exit(1); }

$dir = sys_get_temp_dir() . '/fb-vertrag-' . bin2hex(random_bytes(4));
mkdir("$dir/kasse", 0700, true); mkdir("$dir/daten", 0700);
Speicher::$data = "$dir/daten"; Rechnungsversand::$austausch = "$dir/kasse";
register_shutdown_function(static function () use ($dir): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
});
$A = ['id' => str_repeat('a', 32), 'name' => 'Reiseimpfung', 'code' => '5855']; $B = ['id' => str_repeat('b', 32), 'name' => 'Attest', 'code' => ''];
check(Vertrag::liste() === [], 'ohne Kasse leer');
file_put_contents("$dir/kasse/leistungen.json", json_encode(['format' => 1, 'leistungen' => [$A, $B, ['id' => 'x', 'name' => 'Falsch']]]));
check(Vertrag::liste() === [$A, $B], 'Liste geprüft');

// Baustein: Auswahl, Betrag, fremde Kennung aus einer Einfuhr, nur an der Unterschrift
$unter = ['id' => 'sign', 'typ' => 'unterschrift', 'frage' => 'Vertrag', 'hilfe' => 'Bitte unterschreiben', 'pflicht' => true];
$bogen = static fn(array $mehr, array $davor = ['id' => 'ja', 'typ' => 'janein', 'frage' => 'Ich wünsche die Impfung']): array => Boegen::pruefen(['einleitung' => '', 'bausteine' => [$davor, $mehr + $unter],
    'sprachen' => ['en' => ['titel' => 'Contract', 'einleitung' => '', 'bausteine' => ['ja' => ['frage' => 'I want it'], 'sign' => ['frage' => 'Contract', 'hilfe' => 'Please sign']]]]]);
$b = $bogen(['leistungen' => [['id' => str_repeat('d', 32)] + $A], 'betrag' => 4500]);
check($b['bausteine'][1]['leistungen'] === [$A] && $b['bausteine'][1]['betrag'] === 4500, 'gespeichert, Kennung über den Namen: ' . json_encode($b['bausteine'][1]));
check(!isset($bogen(['betrag' => 4500])['bausteine'][1]['betrag']), 'Betrag ohne Leistung entfällt');
check(!isset(Boegen::pruefen(['bausteine' => [['id' => 'x', 'typ' => 'text', 'frage' => 'F', 'leistungen' => [$A]]]])['bausteine'][0]['leistungen']), 'nur an der Unterschrift');
wirft(fn() => $bogen(['leistungen' => ['quatsch']]), 'ungültige Auswahl'); wirft(fn() => $bogen(['leistungen' => [$A], 'betrag' => 'viel']), 'ungültiger Betrag'); wirft(fn() => $bogen(['leistungen' => [$A], 'betrag' => -1]), 'negativer Betrag');

// Patient: Leistung und Betrag über dem Unterschriftenfeld, in jeder Sprache, auch nach zweimaligem Anwenden nur einmal; Kennungen bleiben in der Praxis
$p = Boegen::fuerPatient(Boegen::fuerPatient($b, '', null), 'w', 40);
check($p['bausteine'][1]['hilfe'] === 'Leistung: Reiseimpfung (GOÄ 5855) – 45,00 €. Bitte unterschreiben', 'Anzeige: ' . $p['bausteine'][1]['hilfe']);
check($p['sprachen']['en']['bausteine']['sign']['hilfe'] === 'Reiseimpfung (GOÄ 5855) – 45,00 €. Please sign', 'Sprachfassung: ' . json_encode($p['sprachen']));
$raus = json_encode(Boegen::fuerBriefkasten($p));
check(!str_contains($raus, $A['id']) && !str_contains($raus, '"betrag"') && !str_contains($raus, '"leistungen"'), 'Briefkasten bekommt keine Kennungen');

// Meldung an die Kasse
$bild = imagecreatetruecolor(200, 60); imagefilledrectangle($bild, 0, 0, 199, 59, 0xffffff); imageline($bild, 10, 40, 180, 20, 0); ob_start(); imagepng($bild); $png = 'data:image/png;base64,' . base64_encode((string)ob_get_clean());
$e = ['id' => str_repeat('E', 22), 'titel' => 'Reisemedizin', 'name' => 'Erika Beispiel', 'geburtsdatum' => '1970-04-01', 'nummer' => '0815', 'ausgefuellt' => 1790000000, 'geb_ok' => 1, 'bogen' => $p, 'fest' => '', 'punkte' => null, 'freigegeben_von' => ''];
$in = static fn(string $ja = 'ja', ?string $u = null): array => ['antworten' => ['ja' => $ja] + ['sign' => $u ?? $GLOBALS['png']]];
$lesen = static function () use ($dir): ?array { $f = glob("$dir/kasse/vertrag/*.json") ?: []; $d = $f ? json_decode((string)file_get_contents($f[0]), true) : null; foreach ($f as $x) unlink($x); return count($f) > 1 ? ['zu viele'] : $d; };
check(Vertrag::melden($e, $in()) && Vertrag::melden($e, $in()), 'gemeldet, zweimal dieselbe Datei');
check((fileperms((glob("$dir/kasse/vertrag/*.json") ?: [''])[0]) & 0777) === 0660, 'Rechte der Datei');
check(($d = $lesen()) === ['format' => 1, 'name' => 'Erika Beispiel', 'geburtsdatum' => '1970-04-01', 'nummer' => '815', 'am' => 1790000000, 'titel' => 'Reisemedizin', 'betrag' => 4500, 'leistungen' => [$A]], 'Meldung ohne Antworten: ' . json_encode($d));
$ohne = ['bogen' => Boegen::fuerPatient($bogen(['leistungen' => [$A, $B]]), '', null)] + $e;
check(Vertrag::melden($ohne, $in()) && $lesen()['betrag'] === null && Vertrag::text($ohne, $in()) === 'Reiseimpfung (GOÄ 5855), Attest (ohne Betrag)', 'ohne Betrag: ' . Vertrag::text($ohne, $in()));
foreach (['„Nein“ vor der Unterschrift' => [$e, $in('nein')], 'keine Unterschrift' => [$e, $in('ja', '')], 'kein Bild' => [$e, $in('ja', 'data:image/png;base64,AAAA')], 'falsches Geburtsdatum' => [['geb_ok' => 0] + $e, $in()],
    'ohne Geburtsdatum' => [['geburtsdatum' => ''] + $e, $in()], 'Bogen ohne Leistung' => [['bogen' => $bogen([])] + $e, $in()]] as $was => [$x, $y]) check(!Vertrag::melden($x, $y) && $lesen() === null, "$was: keine Meldung");
$wahl = Boegen::fuerPatient($bogen(['leistungen' => [$A]], ['id' => 'ja', 'typ' => 'auswahl', 'frage' => 'Impfung?', 'optionen' => [['text' => 'Ja, gerne'], ['text' => 'Nein']]]), '', null);
check(!Vertrag::melden(['bogen' => $wahl] + $e, ['antworten' => ['ja' => 1, 'sign' => $png]]) && Vertrag::melden(['bogen' => $wahl] + $e, ['antworten' => ['ja' => 0, 'sign' => $png]]), '„Nein“ als Auswahl');
check(strlen(Pdf::fragebogen($e, $in(), 'Praxis Dr. Beispiel')) > 1000, 'PDF');
// Zeitraum: Satz über dem Unterschriftenfeld in jeder Sprache, im PDF mit letztem Tag, Meldung mit Monaten
$bz = $bogen(['leistungen' => [$A], 'betrag' => 4500, 'gilt' => 12]);
check($bz['bausteine'][1]['gilt'] === 12 && !isset($b['bausteine'][1]['gilt']) && !isset($bogen(['gilt' => 12])['bausteine'][1]['gilt']) && !isset($bogen(['leistungen' => [$A], 'gilt' => 0])['bausteine'][1]['gilt']), 'gespeichert, nur mit Leistung; Vorgabe eine Behandlung');
foreach ([7, '12', true, -1, 1200] as $falsch) wirft(fn() => $bogen(['leistungen' => [$A], 'gilt' => $falsch]), 'unerlaubter Zeitraum ' . json_encode($falsch));
$pz = Boegen::fuerPatient(Boegen::fuerPatient($bz, '', null), 'w', 40);
check($pz['bausteine'][1]['hilfe'] === 'Leistung: Reiseimpfung (GOÄ 5855) – 45,00 €. Diese Vereinbarung gilt für alle Behandlungen bis 12 Monate nach der Unterschrift; der Betrag gilt je Behandlung. Bitte unterschreiben', 'Anzeige: ' . $pz['bausteine'][1]['hilfe']);
check($pz['sprachen']['en']['bausteine']['sign']['hilfe'] === 'Reiseimpfung (GOÄ 5855) – 45,00 €. This agreement applies to all treatments up to 12 months after signing; the amount applies to each treatment. Please sign', 'englisch: ' . $pz['sprachen']['en']['bausteine']['sign']['hilfe']);
check(!str_contains(json_encode(Boegen::fuerBriefkasten($pz)), '"gilt"'), 'Briefkasten kennt das Feld nicht');
check(array_diff(['de', ...array_keys(Boegen::SPRACHEN)], array_keys(Vertrag::ZEITRAUM)) === [], 'Satz in jeder Sprache');
foreach (array_keys(Vertrag::ZEITRAUM) as $s) foreach (Vertrag::MONATE as $m) {
    $t = Vertrag::zeitraum(['gilt' => $m] + $pz['bausteine'][1], $s);
    check(!str_contains($t, '#') && ($m === 1 || str_contains($t, (string)$m)) && $t !== Vertrag::zeitraum(['gilt' => $m, 'betrag' => 0] + $pz['bausteine'][1], $s), "Satz $s/$m: $t");
}
$ez = ['bogen' => $pz] + $e;
check(Vertrag::melden($ez, $in()) && ($d = $lesen())['monate'] === 12 && $d['betrag'] === 4500 && !isset($d['bis']), 'Meldung mit Zeitraum: ' . json_encode($d));
$ende = date('d.m.', 1790000000) . ((int)date('Y', 1790000000) + 1);
check(Vertrag::text($ez, $in()) === 'Reiseimpfung (GOÄ 5855) – 45,00 €, gilt für alle Behandlungen bis ' . $ende, 'Ansicht: ' . Vertrag::text($ez, $in()));
check(Vertrag::fuerPdf($pz['bausteine'][1], 1790000000) === "Leistung: Reiseimpfung (GOÄ 5855) – 45,00 €\nDiese Vereinbarung gilt für alle Behandlungen bis 12 Monate nach der Unterschrift; der Betrag gilt je Behandlung. Letzter Tag: $ende." && Vertrag::fuerPdf($p['bausteine'][1], 1790000000) === 'Leistung: Reiseimpfung (GOÄ 5855) – 45,00 €', 'PDF-Text');
check(Vertrag::bis(['gilt' => 1] + $pz['bausteine'][1], (int)strtotime('2027-01-31 12:00')) === '28.02.2027', 'Monatsende');
// Tag der Praxis, auch im Hintergrunddienst (PHP dort in UTC): nachts um 00:30 Uhr ausgefüllt, gleiche Rechnung wie die Kasse
foreach (['UTC', 'Europe/Berlin'] as $zone) {
    date_default_timezone_set($zone);
    foreach ([['2026-12-23 23:30', 12, '24.12.2027'], ['2027-06-30 22:15', 1, '01.08.2027'], ['2028-02-28 23:30', 12, '28.02.2029'], ['2027-04-29 22:30', 6, '30.10.2027']] as [$am, $m, $soll])
        check(Vertrag::bis(['gilt' => $m] + $pz['bausteine'][1], (int)strtotime($am . ' UTC')) === $soll, "letzter Tag $am in $zone");
}
file_put_contents("$dir/z.pdf", Pdf::fragebogen($ez, $in(), 'Praxis Dr. Beispiel'));
if (is_file('/usr/bin/pdftotext')) check(str_contains((string)preg_replace('/\s+/', ' ', (string)shell_exec('pdftotext ' . escapeshellarg("$dir/z.pdf") . ' -')), "Letzter Tag: $ende."), 'Zeitraum im PDF');
// Von Hand gelöscht, bevor er abgelegt war: Der Vertrag gilt an der Kasse nicht mehr; nach der Ablage bleibt er
$anlegen = static function (string $status) use ($e): void {
    $f = ['id' => $e['id'], 'bogen_id' => 1, 'titel' => $e['titel'], 'bogen' => json_encode($e['bogen']), 'pid' => '', 'name' => $e['name'], 'geburtsdatum' => $e['geburtsdatum'], 'telefon' => '', 'email' => '', 'schluessel' => 'x', 'geheim' => '', 'sms_hash' => '',
        'status' => $status, 'wege' => '', 'ablauf' => time(), 'erstellt' => time(), 'erstellt_von' => 'anna', 'ausgefuellt' => $e['ausgefuellt'], 'antworten' => 'x', 'geb_ok' => 1, 'geaendert' => time()];
    Speicher::pdo()->prepare('INSERT INTO einladungen (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
};
$anlegen('ausgefuellt'); Vertrag::melden($e, $in()); Einladungen::loeschen($e['id']);
check($lesen() === ['format' => 1, 'weg' => true], 'gelöscht vor der Ablage');
$anlegen('abgelegt'); Einladungen::loeschen($e['id']);
check($lesen() === null, 'gelöscht nach der Ablage: bleibt gültig');
// Sammelbogen: beim Abholen in seine Teile zerlegt, jeder Vertrag wird für sich gemeldet; mit falschem Geburtsdatum erst nach der Freigabe
mkdir("$dir/keys", 0700); file_put_contents("$dir/keys/fragebogen.key", bin2hex(random_bytes(32)));
PraxisherzPatienten::$ordner = "$dir/keine";
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verb", "$dir/keys");
$sb = Sammelbogen::bauen([['bogen_id' => 1, 'titel' => 'Impfung', 'bogen' => $bogen(['leistungen' => [$A], 'betrag' => 4500])], ['bogen_id' => 2, 'titel' => 'Attest', 'bogen' => $bogen(['leistungen' => [$B]])]]);
$antw = []; foreach ($sb['bogen']['bausteine'] as $x) $antw[$x['id']] = match ($x['typ']) { 'janein' => 'ja', 'unterschrift' => $png, default => null };
$aufteilen = new ReflectionMethod(Einladungen::class, 'aufteilen');
foreach ([1, 0] as $ok) {
    $anlegen('offen');
    $aufteilen->invoke(null, $k, Einladungen::eins($e['id']), $sb['teile'], ['antworten' => array_filter($antw)], $ok, 1790000000);
    $da = glob("$dir/kasse/vertrag/*.json") ?: [];
    check(count($da) === 2 * $ok, 'Sammelbogen, Geburtsdatum ' . $ok . ': ' . count($da));
    $titel = array_map(static fn(string $f): array => array_intersect_key((array)json_decode((string)file_get_contents($f), true), ['titel' => 1, 'betrag' => 1]), $da); sort($titel);
    check(!$ok || $titel === [['titel' => 'Attest', 'betrag' => null], ['titel' => 'Impfung', 'betrag' => 4500]], 'je Teil ein Vertrag: ' . json_encode($titel));
    foreach ($da as $f) unlink($f);
    Speicher::pdo()->exec('DELETE FROM einladungen');
}
Rechnungsversand::$austausch = "$dir/gibt-es-nicht";
Vertrag::zuruecknehmen($e);
check(!Vertrag::melden($e, $in()) && Vertrag::liste() === [] && !is_dir("$dir/gibt-es-nicht"), 'ohne Kasse geht nichts kaputt');
check(Boegen::pruefen($b)['bausteine'][1]['leistungen'] === [$A], 'ohne Kasse bleibt die Auswahl beim Speichern erhalten');
echo "Verträge mit Unterschrift im Fragebogen: ok\n";
