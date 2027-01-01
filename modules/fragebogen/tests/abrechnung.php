<?php
declare(strict_types=1);
// Einwilligung in die Abrechnung über die Verrechnungsstelle (src/Abrechnung.php): Erkennung, Unterschrift, bekannter Stand, Text für „Daten prüfen“ und
// die Signatur, Nachweis mit vollem Text. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use Praxisherz\Core\Verzeichnis as V;
use PraxisherzFragebogen\{Abrechnung, Bekannt, Boegen, Daten, Einladungen, Pad, Pdf, Sammelbogen, Scores, Speicher, Zentral};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-pvs-' . bin2hex(random_bytes(4));
foreach (['daten', 'patienten', 'spool', 'schl', 'austausch'] as $o) mkdir("$dir/$o", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten"; Scores::$musterOrdner = ''; Pad::$austausch = "$dir/austausch";
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/spool";
file_put_contents("$dir/schl/fragebogen.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('fragebogen', ['X' => '1'], "$dir/verb", "$dir/schl");
$basis = static function (callable $f) use ($dir): mixed {
    V::$ordner = "$dir/patienten"; V::$meldungen = "$dir/spool"; V::$nurLesen = false; V::$besitzerVon = static fn() => 'fragebogen'; V::zuruecksetzen();
    try { return $f(); } finally { V::$nurLesen = true; V::$besitzerVon = null; V::zuruecksetzen(); }
};
const MAX = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
$rid = $basis(static fn() => V::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01'], 'patient', 'Test'));
$stand = static fn(): array => $basis(static fn() => V::einwilligungen(V::eintrag($rid))['abrechnung']);
$post = static fn(): mixed => $basis(static fn() => V::meldungen(['fragebogen']));
$b = imagecreatetruecolor(60, 30); imageline($b, 2, 2, 55, 25, 0xffffff); ob_start(); imagepng($b); $bild = (string)ob_get_clean(); $png = 'data:image/png;base64,' . base64_encode($bild);

// ---- Der mitgelieferte Bogen mit einem eingetragenen (erfundenen) Text: ohne Zutun erkannt, Text wörtlich. Die Lücke darin prüft zusatz.php -----
$roh = json_decode((string)file_get_contents(dirname(__DIR__) . '/muster/privat.json'), true);
$finde = static function (array $x, string $id) use (&$finde): ?array { if (($x['id'] ?? '') === $id && isset($x['typ'])) return $x; foreach ($x as $y) if (is_array($y) && ($z = $finde($y, $id))) return $z; return null; };
[$rText, $rFrage] = [$finde($roh, 'pvsinfo'), $finde($roh, 'pvs')];
$privat = array_values(array_filter(Boegen::alle(), static fn($x) => $x['muster'] === 'privat'))[0];
$rText['text'] = "Sehr geehrte Patientin, sehr geehrter Patient,\n\ndie PVS Beispiel (erfunden), Musterstraße 1, 12345 Musterstadt, rechnet die Leistungen der Praxis ab.\n\nDafür gibt die Praxis Name, Anschrift, Geburtsdatum, Diagnosen und Leistungen weiter. "
    . 'Sie können Ihre Einwilligung jederzeit für die Zukunft widerrufen, schriftlich oder telefonisch.';
foreach ($privat['daten']['bausteine'] as &$x) if ($x['id'] === 'pvsinfo') $x['text'] = $rText['text'];
unset($x); Boegen::speichern($privat['id'], $privat['titel'], $privat['kurz'], $privat['aktiv'], $privat['daten'], 'Test'); $privat = Boegen::eins($privat['id']);
$bs = array_column($privat['daten']['bausteine'], null, 'id');
check(Abrechnung::zaehlt($bs['pvs']) && !isset($bs['pvs'][Abrechnung::FELD]) && array_keys(array_filter($bs, Abrechnung::zaehlt(...))) === ['pvs'], 'nur die Frage „pvs“ zählt, der Bogen bleibt unverändert');
$t = Abrechnung::text($privat);
check($t === ['titel' => $rText['frage'], 'text' => $rText['text'], 'frage' => $rFrage['frage']] && $bs['pvsinfo']['text'] === $rText['text'], 'Text wörtlich');
$ew = array_values(array_filter(Boegen::alle(), static fn($x) => $x['muster'] === 'einwilligung'))[0]['daten'];
$dazu = array_values(array_intersect_key($bs, ['pvsinfo' => 1, 'pvs' => 1, 'pvssign' => 1]));
check(Zentral::istEinwilligung($ew) && Zentral::istEinwilligung(['bausteine' => array_merge($ew['bausteine'], $dazu)] + $ew) && !Zentral::istEinwilligung($privat['daten']), 'Einwilligungsbogen auch mit diesen Bausteinen, Aufnahmebogen nicht');

// ---- Erkennung, abschaltbar, Antwortfrage ------------------------------------------------------------------------------------------------
$ja = static fn(string $f, ?bool $h = null): bool => Abrechnung::zaehlt(Boegen::pruefen(['bausteine' => [['id' => 'q', 'typ' => 'janein', 'frage' => $f] + ($h === null ? [] : [Abrechnung::FELD => $h])]])['bausteine'][0]);
check($ja('Ich willige in die Abrechnung über die PVS ein.') && $ja('Einwilligen? Die privatärztliche Verrechnungsstelle … ich willige ein') && !$ja('Kennen Sie die PVS?') && !$ja('Ich willige in E-Mails ein.') && !$ja('Ich willige in PVSX ein'), 'Wortlaut');
check(!$ja('Ich willige in die Abrechnung über die PVS ein.', false) && $ja('Einverstanden?', true), 'Haken geht vor');
$wahl = Boegen::pruefen(['bausteine' => [['id' => 'w', 'typ' => 'auswahl', 'frage' => 'Abrechnung?', 'optionen' => [['text' => 'Gern'], ['text' => 'Nein danke'], ['text' => 'Später']], Abrechnung::FELD => ['ja', 'nein', '']]]])['bausteine'][0];
check([Abrechnung::antwort($wahl, 0), Abrechnung::antwort($wahl, 1), Abrechnung::antwort($wahl, 2), Abrechnung::antwort($wahl, 'Text')] === ['ja', 'nein', '', ''], 'Auswahl: ' . json_encode($wahl));
check(!str_contains((string)json_encode(Boegen::fuerBriefkasten(['bausteine' => [$wahl]] + $privat['daten'])), Abrechnung::FELD), 'die Bedeutung geht nicht an den Briefkasten');

// ---- „Ja“ gilt nur mit der richtigen Unterschrift -------------------------------------------------------------------------------------------
$info = ['id' => 'i', 'typ' => 'info', 'frage' => 'Einwilligung', 'text' => "Die PVS Beispiel rechnet ab.\n\nZweiter **Absatz**."];
$frage = ['id' => 'q', 'typ' => 'janein', 'frage' => 'Ich willige in die Abrechnung über die PVS ein.'];
$bogen = static fn(array ...$x): array => Boegen::pruefen(['bausteine' => $x]);
$eigen = $bogen($info, $frage, ['id' => 's', 'typ' => 'unterschrift', 'frage' => 'Dazu', 'wenn' => ['id' => 'q', 'wert' => 'ja']], ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'Allgemein']);
$allg = $bogen($info, $frage, ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'Allgemein']);
$aus = static fn(array $bo, array $a, array $nur = []): string => Abrechnung::ausBogen($bo, ['antworten' => $a, 'bestaetigt' => $nur]);
check([$aus($eigen, ['q' => 'ja', 'u' => $png]), $aus($eigen, ['q' => 'ja', 's' => $png]), $aus($eigen, ['q' => 'nein']), $aus($eigen, ['u' => $png])] === ['', 'ja', 'nein', ''], 'eigene Unterschrift nötig');
check([$aus($allg, ['q' => 'ja']), $aus($allg, ['q' => 'ja', 'u' => $png]), $aus($allg, ['q' => 'ja', 'u' => 'data:image/png;base64,eA==']), $aus($allg, ['q' => 'ja', 'u' => $png], ['q'])] === ['', 'ja', '', ''], 'sonst die des Bogens; nur Bestätigtes meldet nichts');
// Eine Unterschrift, die erkennbar zu etwas anderem gehört, belegt die Verrechnungsstelle nicht
$fremd = $bogen($info, $frage, ['id' => 'r', 'typ' => 'janein', 'frage' => 'Rechnungen per E-Mail?'], ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'Unterschrift für den Versand per E-Mail', 'wenn' => ['id' => 'r', 'wert' => 'ja']]);
$ds = $bogen($info, $frage, ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'Unterschrift Datenschutz']);
$beides = $bogen($info, $frage, ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'Unterschrift zu Datenschutz und PVS']);
$v = ['id' => 'v', 'typ' => 'janein', 'frage' => 'Privat versichert?']; $nurV = ['wenn' => ['id' => 'v', 'wert' => 'ja']];
$gleich = $bogen($v, $info, $frage + $nurV, ['id' => 'u', 'typ' => 'unterschrift', 'frage' => 'Unterschrift'] + $nurV);
$a = ['q' => 'ja', 'r' => 'ja', 'v' => 'ja', 'u' => $png];
check([$aus($fremd, $a), $aus($ds, $a), $aus($beides, $a), $aus($gleich, $a)] === ['', '', 'ja', 'ja'], 'fremde Unterschrift zählt nicht');

// ---- Welcher Text gilt: nie ein fremder Hinweis, nie nur ein Teil ----------------------------------------------------------------------------
$text = static fn(array ...$x): ?array => Abrechnung::text(['daten' => $bogen(...$x)]);
$h = static fn(string $id, string $titel, string $t): array => ['id' => $id, 'typ' => 'info', 'frage' => $titel, 'text' => $t];
$karte = $h('k', 'Fast geschafft', 'Bitte bringen Sie Ihre Versichertenkarte mit.');
check($text($karte, $frage) === null && Bekannt::ohneEntfallenes($bogen($karte, $frage), [])['bausteine'][0]['id'] === 'k', 'ohne Hinweis zur Verrechnungsstelle kein Einwilligungstext');
check(Abrechnung::imNachweis($bogen($karte, $frage), ['antworten' => ['q' => 'ja']]) === ['k'], 'der Nachweis zeigt trotzdem, was davor stand');
$zwei = [$karte, $h('i1', 'Einwilligung und Entbindung', 'Ich entbinde die Praxis von der Schweigepflicht. TEIL1'), $h('i2', 'Abrechnung', 'Die PVS Beispiel rechnet ab. TEIL2'), $frage];
check($text(...$zwei) === ['titel' => 'Einwilligung und Entbindung', 'text' => "Ich entbinde die Praxis von der Schweigepflicht. TEIL1\n\nAbrechnung\n\nDie PVS Beispiel rechnet ab. TEIL2", 'frage' => $frage['frage']], 'Text über zwei Hinweise vollständig: ' . json_encode($text(...$zwei)));
check(Abrechnung::imNachweis($bogen(...$zwei), ['antworten' => ['q' => 'ja']]) === ['i1', 'i2'], 'auch im Nachweis beide');
$ausw = static fn(array $o, array $f): array => ['id' => 'w', 'typ' => 'auswahl', 'frage' => 'Abrechnung über die PVS', 'optionen' => array_map(static fn($t) => ['text' => $t], $o), Abrechnung::FELD => $f];
check($text($info, $ausw(['Ich willige nicht ein', 'Ich willige ein und entbinde von der Schweigepflicht'], ['nein', 'ja']))['frage'] === 'Abrechnung über die PVS: Ich willige ein und entbinde von der Schweigepflicht', 'Auswahl: Wortlaut der Antwort bleibt dabei');
check($text($info, $ausw(['Ja', 'Nein'], ['ja', 'nein']))['frage'] === 'Abrechnung über die PVS' && $text($info, $ausw(['Ganz', 'Nur Labor'], ['ja', 'ja'])) === null, 'Auswahl: schlichtes Ja; mehrdeutig = kein Text');

// ---- Ausgefüllt: Meldung ans Verzeichnis, PDF mit vollem Text --------------------------------------------------------------------------
$neu = static function (string $id, array $bo, array $antworten, array $f = []) use ($k): array {
    $f += ['id' => str_pad($id, 22, 'x'), 'bogen_id' => 999, 'titel' => 'Aufnahmebogen', 'bogen' => json_encode($bo), 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'schluessel' => 'x', 'geheim' => '', 'status' => 'ausgefuellt',
        'ausgefuellt' => time(), 'ablauf' => time() + 9999, 'erstellt' => time(), 'geaendert' => time(), 'geb_ok' => 1, 'antworten' => $k->verschluesseln((string)json_encode(['antworten' => $antworten]), 'antworten')];
    Speicher::pdo()->prepare('INSERT INTO einladungen (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
    return Einladungen::eins($f['id']);
};
$geht = static function (array $e) use ($k, $post): bool { $ok = Zentral::melden($e, Einladungen::antworten($k, $e)); $post(); return $ok; };
$geht($neu('ohne', $eigen, ['q' => 'ja', 'u' => $png]));
$geht($neu('fremd', $eigen, ['q' => 'ja', 's' => $png], ['name' => 'Eva Beispiel', 'nummer' => '99', 'geburtsdatum' => '1980-05-06']));
check($stand()['stand'] === '', 'ohne Unterschrift, unbekannt: nichts');
$e = $neu('alt', $eigen, ['q' => 'ja', 's' => $png], ['ausgefuellt' => time() - 86400 * 30]);
$geht($e);
check($stand()['stand'] === 'ja' && $stand()['schriftlich'] && abs($stand()['zeit'] - $e['ausgefuellt']) < 3, 'spät gemeldet mit der Zeit von damals: ' . json_encode($stand()));
$basis(static fn() => V::einwilligungSetzen($rid, 'nein', 'hand', 'Carla', null, 'abrechnung'));
$geht($e);
check($stand()['stand'] === 'nein', 'nie über einen neueren Stand');
$basis(static fn() => V::einwilligungSetzen($rid, '', 'hand', 'Carla', null, 'abrechnung'));
Speicher::pdo()->exec('DELETE FROM einladungen');
sleep(1);         // in derselben Sekunde gilt der Stand im Verzeichnis als neuer
$e = $neu('jetzt', $eigen, ['q' => 'ja', 's' => $png]);
$in = Einladungen::antworten($k, $e);
check(Zentral::wahl($e, $in)['einwilligung_abrechnung'] === 'ja' && !isset(Zentral::wahl($e, $in)['einwilligung']) && Zentral::melden($e, $in), 'nach dem Ausfüllen');
$m = (string)file_get_contents(glob("$dir/spool/*.json")[0]);
check(str_contains($m, '"einwilligung_abrechnung"') && !str_contains($m, 'Beispiel') && !str_contains($m, 'Absatz'), 'Meldung ohne den Text');
$post(); check($stand()['schriftlich'], 'im Verzeichnis');
$pdfText = static function (string $pdf) use ($dir): string { file_put_contents("$dir/p.pdf", $pdf); return (string)preg_replace('/\s+/u', ' ', (string)shell_exec('pdftotext -layout ' . escapeshellarg("$dir/p.pdf") . ' -')); };
$mitPdf = trim((string)shell_exec('command -v pdftotext')) !== '';
if ($mitPdf) check(str_contains($x = $pdfText(Pdf::fragebogen($e, $in, 'Praxis')), 'Die PVS Beispiel rechnet ab. Zweiter **Absatz**.') && str_contains($x, 'Ich willige in die Abrechnung über die PVS ein.'), 'PDF mit vollem Text: ' . $x);
if ($mitPdf) {
    $sonder = $bogen($h('i', 'Einwilligung', "Schutz\u{2011}Hinweis \u{2610} \u{2265} 5, Łukasz, \u{FB01}nden, \u{2212}3, Mu\u{308}ller, Ver\u{AD}sand PVS"), $frage);
    $x = $pdfText(Pdf::fragebogen(['bogen' => $sonder] + $e, ['antworten' => ['q' => 'ja']], 'Praxis'));
    check(str_contains($x, 'Schutz-Hinweis [ ] >= 5, Lukasz, finden, -3, Müller, Versand PVS'), 'Sonderzeichen lesbar: ' . $x);
}

// ---- Bekannt: nur der Zustand, Text und eigene Unterschrift entfallen -----------------------------------------------------------------------------
$auf = static fn(array $bo): array => array_column(Bekannt::setzen($bo, MAX)['bausteine'], null, 'id');
$x = $auf($eigen);
check($x['q']['bekannt'] === 'ja' && $x['i']['zu'] === 'q' && $x['s']['zu'] === 'q' && !isset($x['u']['zu']), 'Stand am Bogen: ' . json_encode($x));
$mit = Bekannt::setzen($eigen, MAX);
check(array_column(Bekannt::ohneEntfallenes($mit, ['antworten' => ['q' => 'ja'], 'bestaetigt' => ['q']])['bausteine'], 'id') === ['q', 'u'] && count(Bekannt::ohneEntfallenes($mit, ['antworten' => ['q' => 'ja']])['bausteine']) === 4, 'bestätigt: weder Text noch Unterschrift nötig; geändert: beides');
$z = array_column(Sammelbogen::bauen([['bogen_id' => 1, 'titel' => 'A', 'bogen' => $mit], ['bogen_id' => 2, 'titel' => 'B', 'bogen' => $mit]])['bogen']['bausteine'] ?? [], null, 'id');
foreach ($z as $y) if (isset($y['zu'])) check(isset($z[$y['zu']]) && $z[$y['zu']]['typ'] === 'janein', 'Sammelbogen: „zu“ zeigt auf die eigene Frage');
$basis(static fn() => V::einwilligungSetzen($rid, 'nein', 'hand', 'Carla', null, 'abrechnung'));
check(!isset($auf($eigen)['q']['bekannt']), '„Nein“ fragt normal');
$basis(static fn() => V::einwilligungSetzen($rid, 'ja', 'hand', 'Carla', null, 'abrechnung'));
check($auf($eigen)['q']['bekannt'] === 'ja', 'auch Papier (von Hand) genügt');

// ---- Text für „Daten prüfen“ und die Signatur ------------------------------------------------------------------------------------------------------
$datei = "$dir/austausch/" . Abrechnung::DATEI;
check(Abrechnung::quelle()['text'] === null && str_contains(Abrechnung::quelle()['grund'], 'ausgeschaltet'), 'Muster ist aus: sagt, was fehlt');
Abrechnung::bereitstellen(); check(!is_file($datei), 'keine Datei');
$i1 = Boegen::speichern(0, 'Anderer Bogen', '', true, $allg, 'anna');
Abrechnung::bereitstellen();
check(json_decode((string)file_get_contents($datei), true) === ['format' => 1, 'titel' => 'Einwilligung', 'text' => $info['text'], 'frage' => $frage['frage']] && (fileperms($datei) & 0777) === 0660, 'Text für die Signatur');
Boegen::einschalten((int)$privat['id'], true, 'anna');
check((int)Abrechnung::quelle()['bogen']['id'] === (int)$privat['id'], 'Aufnahmebogen für Privatpatienten bevorzugt: ' . Abrechnung::quelle()['bogen']['titel']);
Abrechnung::wahlSetzen($i1); check((int)Abrechnung::quelle()['bogen']['id'] === $i1, 'gewählt');
Boegen::einschalten($i1, false, 'anna'); check(Abrechnung::quelle()['text'] === null && str_contains(Abrechnung::quelle()['grund'], 'ausgeschaltet'), 'gewählter Bogen aus');
$i2 = Boegen::speichern(0, 'Ohne Text', '', true, $bogen($frage), 'anna');
try { Abrechnung::wahlSetzen($i2); check(false, 'ohne Text wählbar'); } catch (InvalidArgumentException) {}
Abrechnung::bereitstellen(); check(!is_file($datei), 'ohne Text verschwindet die Datei');
Abrechnung::wahlSetzen(0);

// ---- „Daten prüfen“ am Tablet: Auftrag und Nachweis --------------------------------------------------------------------------------------------------
$basis(static function () use ($rid) { V::versicherungSetzen($rid, 'privat', 'Test'); V::einwilligungSetzen($rid, '', 'hand', 'Carla', null, 'abrechnung'); });
$lang = ['titel' => 'Einwilligung', 'text' => trim(str_repeat("Erfundener Absatz der Verrechnungsstelle Beispiel mit einigen Wörtern dazu.\n\n", 130)) . "\n\nLetzter Satz.", 'frage' => 'Ich willige ein.'];
$a = PraxisherzDaten::auftrag(MAX, $lang);
$tab = json_decode((string)json_encode(Daten::fuerTablet($a)), true);
check($tab['abrechnung'] === ['name' => PraxisherzDaten::ABRECHNUNG] + $lang && $tab['unterschrift'], 'am Tablet der volle Text');
check(Daten::fuerTablet(PraxisherzDaten::auftrag(MAX))['abrechnung'] === null, 'ohne Text kein Punkt');
$nachweis = new ReflectionMethod(Daten::class, 'nachweis');
$antwort = PraxisherzDaten::pruefen($a, ['abrechnung' => 'ja'])['antwort'];
$nachweis->invoke(null, $k, ['geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'name' => 'Max Mustermann', 'platz' => ''] + $e, $a, $antwort, $png, time());
$n = Einladungen::eins((string)Speicher::pdo()->query("SELECT id FROM einladungen WHERE titel = 'Einwilligungen'")->fetchColumn());
$in = Einladungen::antworten($k, $n);
check(Abrechnung::ausBogen($n['bogen'], $in) === 'ja' && implode("\n\n", array_column(Abrechnung::texte($n['bogen']['bausteine'], 'pvs'), 'text')) === $lang['text'], 'Nachweis: Text ungekürzt, Ja, Unterschrift');
if ($mitPdf) check(substr_count($x = $pdfText(Pdf::fragebogen($n, $in, 'Praxis')), 'Erfundener Absatz') === 130 && str_contains($x, 'Letzter Satz.') && str_contains($x, 'Ich willige ein.'), 'Nachweis als PDF vollständig');
check(str_contains(json_encode($n['bogen'], JSON_UNESCAPED_UNICODE), 'Unterschrift – sie gilt für: ' . PraxisherzDaten::ABRECHNUNG), 'wofür die Unterschrift gilt');
if ($mitPdf) {
    // Wo auch immer der Text endet: Frage, „Ja“, Überschrift und Unterschrift stehen auf derselben, letzten Seite
    for ($i = 20; $i < 60; $i++) {
        $bo = $n['bogen']; $bo['bausteine'] = array_values(array_filter($bo['bausteine'], static fn($b) => $b['typ'] !== 'info'));
        array_unshift($bo['bausteine'], ['id' => 'pvsinfo', 'typ' => 'info', 'zu' => 'pvs', 'frage' => '', 'text' => trim(str_repeat("Zeile\n", $i))]);
        file_put_contents("$dir/p.pdf", Pdf::fragebogen(['bogen' => $bo] + $n, $in, 'Praxis'));
        $seiten = explode("\f", rtrim((string)shell_exec('pdftotext -layout ' . escapeshellarg("$dir/p.pdf") . ' -'), "\f"));
        $bilder = trim((string)shell_exec('pdfimages -list ' . escapeshellarg("$dir/p.pdf") . " | awk 'NR>2{print \$1}'"));
        check(str_contains(end($seiten), 'Ich willige ein.') && str_contains(end($seiten), 'sie gilt für') && $bilder === (string)count($seiten), "Unterschrift getrennt bei $i Zeilen");
    }
}
// Auch eine Frage, die samt Antworttext länger ist als sonst erlaubt, geht nicht verloren
$a['abrechnung']['frage'] = $weit = str_repeat('Ich willige ein. ', 25) . 'Ende';
$nachweis->invoke(null, $k, ['geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'name' => 'Max Mustermann', 'platz' => ''] + $e, $a, $antwort, $png, time());
check(str_contains((string)Speicher::pdo()->query("SELECT bogen FROM einladungen WHERE titel = 'Einwilligungen' ORDER BY rowid DESC")->fetchColumn(), $weit), 'lange Frage ungekürzt');
echo "Abrechnung über die PVS: in Ordnung.\n";
