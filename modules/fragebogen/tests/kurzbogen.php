<?php
declare(strict_types=1);
// Kurzfragebögen vor Rückruf oder Termin: die sechs Muster, der Stopp-Hinweis beim Patienten (gleiche Regeln in briefkasten/public/formular.js), „Nichts davon“,
// eigener SMS-Text und kurze Gültigkeit, Auftrag vom Modul Telefon und Antwort zurück (src/Kurzbogen.php). Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzFragebogen\{Ansicht, Auswahl, Boegen, Einladungen, Fachbaustein, Kurzbogen, Kurzfassung, Muster, Postfach, Scores, Speicher, Warnzeichen};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$repo = dirname(__DIR__, 3);
$dir = sys_get_temp_dir() . '/fb-kurz-' . bin2hex(random_bytes(4));
foreach (['daten', 'schl', 'verb', 'ausgang', 'austausch', 'austausch/auftraege'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten"; Scores::$musterOrdner = ''; PraxisherzPatienten::$ordner = "$dir/keine"; Kurzbogen::$austausch = "$dir/austausch";
file_put_contents("$dir/schl/fragebogen.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verb/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]));
$k = new PraxisherzModul('fragebogen', ['X' => '1'], "$dir/verb", "$dir/schl");
$wirft = static function (callable $x): string { try { $x(); } catch (InvalidArgumentException $e) { return $e->getMessage(); } return ''; };

// ---- Muster ------------------------------------------------------------------------------------------------------------------------
const KURZ = ['kurzatem', 'kurzharn', 'kurzruecken', 'kurzmagen', 'kurzdruck', 'kurzandere'];
// Beim Patienten warnen nur diese Antworten, alle anderen Zeichen nur in der Praxis (Entscheidung des Arztes 24.12.2026)
const PATIENT = ['kurzatem' => ['Starke, plötzliche Luftnot', 'Starker Druck oder Schmerz in der Brust'], 'kurzharn' => ['Starke, plötzliche Luftnot'], 'kurzruecken' => [], 'kurzmagen' => ['Schmerzen in der Brust oder starke, plötzliche Luftnot'],
    'kurzdruck' => ['Starke Enge oder Schmerz in der Brust', 'Starke, plötzliche Luftnot'], 'kurzandere' => ['Starke, plötzliche Luftnot', 'Druck oder Schmerz in der Brust']];
const NUR_HINWEIS = ['Krebserkrankung, jetzt oder früher', 'Seit mehr als 2 Tagen keine Besserung'];
Boegen::musterAnlegen();
$da = array_column(Boegen::alle(), null, 'muster');
$alt = array_diff_key(Muster::alle(), array_flip(KURZ));
foreach (KURZ as $m) {
    $b = $da[$m] ?? null;
    check($b !== null && !$b['aktiv'] && Kurzbogen::ist($b['daten']) && $b['daten']['link_tage'] === 2 && Auswahl::kategorie($b) === 'Beschwerden' && Boegen::aussehen($b)['symbol'] !== Boegen::SYMBOL_VORGABE, "$m: ausgeschaltet, zwei Tage gültig, Kategorie und Symbol");
    check(str_contains($b['kurz'], 'fachliche Freigabe') && str_contains($b['daten']['einleitung'], '112') && str_contains($b['daten']['einleitung'], 'nicht sofort'), "$m: Freigabe und Notruf");
    $q = $b['daten']['bausteine'];
    check(count($q) >= 8 && count($q) <= 9 && array_column(array_slice($q, 0, 2), 'arzt') === ['warnzeichen', 'warnzeichen'] && $q[0]['pflicht'] && $q[1]['pflicht'], "$m: zuerst die Zeichen von jetzt, dann von heute");
    $bk = array_column(Boegen::fuerBriefkasten($b['daten'])['bausteine'], null, 'id');
    $beim = [];
    foreach ($q as $x) foreach ($x['optionen'] ?? [] as $i => $o) {
        if (in_array($i, $bk[$x['id']]['stopp']['bei'] ?? [], true)) { $beim[] = $o['text']; check($bk[$x['id']]['stopp']['art'] === '112', "$m: „{$o['text']}“ rät zu 112"); }
        if (($x['arzt'] ?? '') !== 'warnzeichen' || !isset($o['arzt'])) continue;
        // Jedes Zeichen steht in der Praxis unverändert als Warnzeichen da, rot und dringend – nur zwei sind bloß ein Hinweis
        $still = in_array($o['text'], NUR_HINWEIS, true);
        $inhalt = ['antworten' => [$x['id'] => $x['typ'] === 'mehrfach' ? [$i] : $i]];
        check((Kurzbogen::inhalt($b['daten'], $inhalt)['warn'] !== []) === !$still && Warnzeichen::stand($b['daten'], $inhalt) === ($still ? 0 : Warnzeichen::OFFEN), "$m: „{$o['text']}“ in der Praxis");
        check((($o['praxis'] ?? false) === true) === (!$still && !in_array($o['text'], PATIENT[$m], true)) && isset($o['still']) === $still, "$m: Stufe von „{$o['text']}“");
    }
    check($beim === PATIENT[$m] && !preg_match('/"(praxis|still|arzt)"/', (string)json_encode($bk)), "$m: beim Patienten warnt nur " . json_encode($beim, JSON_UNESCAPED_UNICODE));
    foreach ($q as $x) {
        check(($x['nur']['alter_min'] ?? 0) === 18, "$m/{$x['id']}: ab 18");
        foreach ($x['optionen'] ?? [] as $o) {
            check($o['text'] !== 'Nichts davon' || (($o['allein'] ?? false) && !isset($o['arzt'])), "$m/{$x['id']}: „Nichts davon“ steht allein und ist nie ein Zeichen");
            check(!preg_match('/Leben zu nehmen|Selbstt|Suizid/i', $x['frage'] . $o['text']), "$m: keine Frage nach Selbsttötungsgedanken");
        }
        if (in_array($x['id'], [$q[0]['id'], $q[1]['id']], true)) check(count(array_filter($x['optionen'], static fn($o) => $o['arzt'] ?? false)) === count($x['optionen']) - 1, "$m/{$x['id']}: jede Antwort außer der letzten");
    }
    foreach ([['w', 30], ['m', 30], ['w', 60]] as [$g, $a]) check(count(Boegen::fuerPatient($b['daten'], $g, $a)['bausteine']) <= 8, "$m: höchstens acht Fragen ($g, $a)");
    check(Boegen::fuerPatient($b['daten'], 'w', 12)['bausteine'] === [], "$m: nicht für Kinder");
    // Der bearbeitete Bogen (Editor, Export) behält die Angaben
    check(Boegen::pruefen($b['daten']) == $b['daten'], "$m: ein zweites Mal prüfen ändert nichts");
}
$frau = static fn(string $m, string $g, int $a): array => array_column(Boegen::fuerPatient($da[$m]['daten'], $g, $a)['bausteine'], 'id');
check(!in_array('hamann', $frau('kurzharn', 'w', 30), true) && in_array('haschw', $frau('kurzharn', 'w', 30), true) && !in_array('hafrau', $frau('kurzharn', 'm', 30), true) && !in_array('haschw', $frau('kurzharn', 'w', 60), true), 'Fragen nach Geschlecht und Alter');
$and = array_column($da['kurzandere']['daten']['bausteine'], 'frage', 'id');
// Wortlaut, Reihenfolge, Pflicht, Alter und Geschlecht, Zeichen und Stopp-Hinweis genau wie im fachlich vorgelegten Entwurf. Wer hier etwas ändert, braucht eine neue
// ärztliche Durchsicht – erst danach die Prüfwerte anpassen.
$fragen = ['kurzatem' => ['Haben Sie JETZT eines dieser Zeichen?', 'Trifft etwas davon auf Sie zu?', 'Seit wann haben Sie die Beschwerden?', 'Welche Beschwerden haben Sie?', 'Haben Sie Fieber?', 'Haben Sie eine dieser Erkrankungen oder rauchen Sie?', 'Sind Sie schwanger oder könnten Sie schwanger sein?', 'Was wünschen Sie sich von uns?'],
    'kurzharn' => ['Haben Sie JETZT eines dieser Zeichen?', 'Trifft etwas davon auf Sie zu?', 'Was haben Sie?', 'Seit wann haben Sie die Beschwerden?', 'Haben Sie neuen oder veränderten Ausfluss oder Juckreiz in der Scheide?', 'Haben Sie eines dieser Zeichen?', 'Sind Sie schwanger oder könnten Sie schwanger sein?', 'Trifft etwas davon zu?', 'Was wünschen Sie sich von uns?'],
    'kurzruecken' => ['Haben Sie eines dieser Zeichen NEU?', 'Trifft etwas davon auf Sie zu?', 'Seit wann haben Sie die Schmerzen?', 'Wo tut es weh?', 'Wie stark sind die Schmerzen im Moment?', 'Was geht gerade nicht?', 'Was spielt bei Ihnen eine Rolle?', 'Was wünschen Sie sich von uns?'],
    'kurzmagen' => ['Haben Sie JETZT eines dieser Zeichen?', 'Trifft etwas davon auf Sie zu?', 'Was haben Sie?', 'Seit wann haben Sie die Beschwerden?', 'Trifft etwas davon zu?', 'Haben Sie eine dieser Erkrankungen oder nehmen Sie solche Mittel?', 'Sind Sie schwanger oder könnten Sie schwanger sein?', 'Was wünschen Sie sich von uns?'],
    'kurzdruck' => ['Haben Sie JETZT oder hatten Sie heute eines dieser Zeichen?', 'Trifft etwas davon auf Sie zu?', 'Worum geht es?', 'Wie hoch war der obere Blutdruckwert zuletzt?', 'Wann kommt der Schwindel?', 'Was gilt bei Ihren Medikamenten?', 'Sind Sie schwanger oder könnten Sie schwanger sein?', 'Was wünschen Sie sich von uns?'],
    'kurzandere' => ['Haben Sie JETZT eines dieser Zeichen?', 'Trifft etwas davon auf Sie zu?', 'Worum geht es?', 'Beschreiben Sie es kurz, ein Satz genügt.', 'Seit wann besteht es?', 'Wie sehr schränkt es Sie ein?', 'Was wünschen Sie sich von uns?', 'Wann erreichen wir Sie am besten?']];
$werte = ['kurzatem' => 'b4da45cdb60de4d3', 'kurzharn' => 'b62f687f5a1d825d', 'kurzruecken' => '2e9eada05b81f4c7', 'kurzmagen' => 'b1fd245df3c64229', 'kurzdruck' => '56708081277985c6', 'kurzandere' => '61f15d732361b3bb'];
foreach (KURZ as $m) {
    $q = json_decode((string)file_get_contents("$repo/modules/fragebogen/muster/$m.json"), true)['daten']['bausteine'];
    check(array_column($q, 'frage') === $fragen[$m], "$m: Fragen im Wortlaut des Entwurfs");
    $t = array_map(static fn($x) => [$x['typ'], $x['frage'], $x['hilfe'] ?? '', $x['pflicht'] ?? false, $x['nur'], $x['arzt'] ?? '', $x['stopp'] ?? '', array_map(static fn($o) => [$o['text'], $o['arzt'] ?? false, $o['praxis'] ?? false, $o['still'] ?? false, $o['allein'] ?? false], $x['optionen'] ?? [])], $q);
    check(substr(hash('sha256', (string)json_encode($t, JSON_UNESCAPED_UNICODE)), 0, 16) === $werte[$m], "$m: Antworten, Pflicht und Zeichen wie im Entwurf");
}
check(in_array('Wann erreichen wir Sie am besten?', $and, true) && !in_array('Wie entwickelt es sich?', $and, true), 'Erreichbarkeit statt Verlauf');
check(!array_filter($alt, static fn($m) => !empty($m['kurzbogen'])), 'die übrigen Muster sind keine Kurzfragebögen');

// ---- Felder am Bogen ---------------------------------------------------------------------------------------------------------------
$roh = ['bausteine' => [
    ['id' => 'a', 'typ' => 'mehrfach', 'frage' => 'Zeichen?', 'arzt' => 'warnzeichen', 'stopp' => '112', 'optionen' => [['text' => 'Atemnot', 'arzt' => true], ['text' => 'Schnupfen'], ['text' => 'Nichts davon', 'allein' => true]]],
    ['id' => 'b', 'typ' => 'janein', 'frage' => 'Können Sie trinken?', 'arzt' => 'warnzeichen', 'arzt_nein' => true, 'stopp' => 'heute'],
    ['id' => 'c', 'typ' => 'auswahl', 'frage' => 'Wert?', 'stopp' => '112', 'optionen' => [['text' => 'hoch', 'allein' => true], ['text' => 'niedrig']]]], 'kurzbogen' => '1', 'link_tage' => '3'];
$b = Boegen::pruefen($roh);
check($b['kurzbogen'] === true && $b['link_tage'] === 3 && !isset($b['bausteine'][2]['stopp']) && !isset($b['bausteine'][2]['optionen'][0]['allein']), 'Stopp nur an Warnzeichen, „allein“ nur bei Mehrfachauswahl');
check(!isset(Boegen::pruefen(['link_tage' => 0, 'kurzbogen' => 'x'] + $roh)['link_tage']) && !isset(Boegen::pruefen(['kurzbogen' => 'x'] + $roh)['kurzbogen']), 'Unsinn fällt weg');
$bk = Boegen::fuerBriefkasten(Boegen::fuerPatient($b, '', 40));
check($bk['bausteine'][0]['stopp'] === ['art' => '112', 'bei' => [0]] && $bk['bausteine'][1]['stopp'] === ['art' => 'heute', 'bei' => ['nein']] && $bk['bausteine'][0]['optionen'] === [['text' => 'Atemnot'], ['text' => 'Schnupfen'], ['text' => 'Nichts davon', 'allein' => true]], 'Briefkasten: ' . json_encode($bk['bausteine']));
check(!str_contains((string)json_encode($bk), 'warnzeichen') && !isset($bk['kurzbogen']) && !str_contains((string)json_encode($bk), 'arzt'), 'sonst erfährt der Briefkasten nichts Neues');
// „Nichts davon“ neben einem Warnzeichen (älterer Briefkasten): Das Warnzeichen gilt
check(Boegen::antwortenPruefen($b, ['a' => [0, 2], 'b' => 'ja'])['a'] === [0] && Boegen::antwortenPruefen($b, ['a' => [2]])['a'] === [2], '„Nichts davon“ verdrängt nie ein Warnzeichen');
check(Kurzfassung::warnzeichen($b, ['antworten' => ['a' => [0], 'b' => 'nein']]) !== [], 'Warnzeichen');
// Stufen je Antwort: ohne Angabe Patient und Praxis, „praxis“ nur die Praxis (rot, dringend), „still“ nur ein Hinweis
foreach (['kurzruecken' => 'Krebserkrankung, jetzt oder früher', 'kurzmagen' => 'Seit mehr als 2 Tagen keine Besserung'] as $m => $text) {
    $s = $da[$m]['daten']['bausteine'][1];
    $i = array_search($text, array_column($s['optionen'], 'text'), true);
    $inhalt = ['antworten' => [$s['id'] => [$i]]];
    check(Kurzfassung::warnzeichen($da[$m]['daten'], $inhalt) === [] && str_contains(implode('', Kurzfassung::zeilen($da[$m]['daten'], $inhalt)['normal']), $text), "$m: in der Praxis ein Hinweis, kein Warnzeichen");
    check((Kurzbogen::inhalt($da[$m]['daten'], $inhalt)['zeilen'][0]['hinweis'] ?? false) === true, "$m: am Anliegen im Telefon farbig");
}
$an = $da['kurzandere']['daten'];
check(Kurzfassung::zeilen($an, ['antworten' => ['anjetzt' => [3]]])['gross'] === ['WARNZEICHEN: PLÖTZLICHE LÄHMUNG, SPRACH- ODER SEHSTÖRUNG'], 'Lähmung: in der Praxis oben in Großschrift');
check(Warnzeichen::stopp($an['bausteine'][0]) === ['art' => '112', 'bei' => [0, 2]] && Warnzeichen::stopp($an['bausteine'][1]) === null, 'beim Patienten nur Luftnot und Brustschmerz');
$st = static fn(array $o, string $arzt = 'warnzeichen'): array => Boegen::pruefen(['bausteine' => [['id' => 'a', 'typ' => 'mehrfach', 'frage' => 'Zeichen?', 'arzt' => $arzt, 'stopp' => '112', 'optionen' => [['text' => 'A', 'arzt' => true], ['text' => 'B'] + $o]]]])['bausteine'][0]['optionen'][1];
check($st(['arzt' => true, 'praxis' => true]) == ['text' => 'B', 'punkte' => 0, 'arzt' => true, 'praxis' => true] && $st(['arzt' => true, 'praxis' => true, 'still' => true]) == ['text' => 'B', 'punkte' => 0, 'arzt' => true, 'praxis' => true]
    && $st(['arzt' => true, 'still' => true]) == ['text' => 'B', 'punkte' => 0, 'arzt' => true, 'still' => true], 'höchstens eine Stufe, im Zweifel wird die Praxis gewarnt');
check(!isset($st(['praxis' => true])['praxis']) && !isset($st(['arzt' => true, 'praxis' => true], 'hinweis')['praxis']) && !isset($st(['arzt' => true, 'praxis' => 'ja'])['praxis']), 'nur an hervorgehobenen Antworten eines Warnzeichens');
$jn = ['bausteine' => [['id' => 'b', 'typ' => 'janein', 'frage' => 'Können Sie trinken?', 'arzt' => 'warnzeichen', 'arzt_nein' => true]]];
check(!isset(Boegen::fuerBriefkasten(Boegen::pruefen($jn))['bausteine'][0]['stopp']) && Kurzfassung::warnzeichen(Boegen::pruefen($jn), ['antworten' => ['b' => 'nein']]) !== [], 'Ja/Nein ohne Stopp-Hinweis warnt nur die Praxis');
// „Muster neu hinzufügen“ und die Datei (Export, Import) behalten die Stufen
Boegen::musterHinzufuegen('erika');
$kopie = array_values(array_filter(Boegen::alle(), static fn($x) => $x['titel'] === 'Kurzfragebogen: Anderes Anliegen (neues Muster)'))[0];
check($kopie['daten'] == $an && !$kopie['aktiv'], 'neues Muster mit denselben Stufen');
$datei = Boegen::speichern(0, 'Aus der Datei', '', false, json_decode((string)json_encode($an), true), 'erika');      // Export = die Daten des Bogens, Import = speichern
check(Boegen::eins($datei)['daten'] == $an, 'Export und Import behalten die Stufen');
Boegen::loeschen($datei);
foreach (Boegen::alle() as $x) if (str_ends_with($x['titel'], ' (neues Muster)')) Boegen::loeschen($x['id']);

// ---- Vorhandene Installation: Fassung 21 auf 22 ------------------------------------------------------------------------------------
/** Muster, wie es zuerst ausgeliefert war: frühere Texte zur Luftnot, Stopp-Hinweis bei jedem Zeichen. */
$frueher = static function (array $d): array {
    $heute = ['anheute', 'atheute', 'drheute', 'drwert', 'drschw', 'haheute', 'hamann', 'haschw', 'maheute', 'ruheute'];
    $alt = ['anjetzt' => 'Atemnot', 'atjetzt' => 'Atemnot in Ruhe oder beim Sprechen', 'drjetzt' => 'Atemnot', 'hajetzt' => 'Sehr schnelle Atmung oder Atemnot', 'majetzt' => 'Schmerzen in der Brust oder Atemnot'];
    foreach ($d['bausteine'] as &$b) {
        if (($b['arzt'] ?? '') !== 'warnzeichen') continue;
        $b['stopp'] = in_array($b['id'], $heute, true) ? 'heute' : '112';
        $b['optionen'] = array_values(array_filter($b['optionen'], static fn($o) => !str_contains($o['text'], 'ndere Luftnot')));
        foreach ($b['optionen'] as &$o) { unset($o['praxis']); if (str_contains($o['text'], 'plötzliche Luftnot')) $o['text'] = $alt[$b['id']]; }
        unset($o);
    }
    return $d;
};
$pdo = Speicher::pdo();
$setzen = $pdo->prepare('UPDATE boegen SET daten = ?, version = 1 WHERE id = ?');
$js = static fn(array $d): string => (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
foreach (KURZ as $m) { check($frueher($da[$m]['daten']) != $da[$m]['daten'], "$m: war einmal anders"); $setzen->execute([$js($frueher($da[$m]['daten'])), $da[$m]['id']]); }
// Kein Zeichen von früher fehlt in der Praxis: jedes steht noch da, rot; aus der Luftnot sind zwei geworden
foreach (KURZ as $m) {
    $jetzt = $da[$m]['daten'];
    foreach (array_column($frueher($jetzt)['bausteine'], null, 'id') as $id => $x) foreach ($x['optionen'] ?? [] as $o) if (isset($o['arzt'])) {
        $q = array_column($jetzt['bausteine'], null, 'id')[$id];
        $such = preg_match('/Atemnot( |$)/', $o['text']) && !str_contains($o['text'], 'leichter') ? ['/starke, plötzliche Luftnot/i', '/andere Luftnot/i'] : ['/^' . preg_quote($o['text'], '/') . '$/'];
        foreach ($such as $s) check(count(array_filter($q['optionen'], static fn($n) => isset($n['arzt']) && preg_match($s . 'u', $n['text']))) === 1, "$m: „{$o['text']}“ gibt es noch ($s)");
    }
}
check(count(array_filter($da['kurzharn']['daten']['bausteine'][0]['optionen'], static fn($o) => str_contains($o['text'], 'Sehr schnelle Atmung') && isset($o['praxis']))) === 1, 'Harnwege: sehr schnelle Atmung warnt die Praxis');
// Von der Praxis geändert: eine Antwort umformuliert, eine eigene dazu, eine nicht mehr hervorgehoben, eine nur noch Hinweis; dazu ein Entwurf und ein eigener Bogen mit gleicher Kennung
$eigen = $frueher($an);
$eigen['bausteine'][0]['optionen'][0]['text'] = 'Atemnot, die neu ist';
$eigen['bausteine'][0]['optionen'][3] = ['text' => 'Bewusstlos gewesen oder verwirrt', 'punkte' => 0];
$eigen['bausteine'][0]['optionen'][4]['still'] = true;
array_unshift($eigen['bausteine'][0]['optionen'], ['text' => 'Eigenes Zeichen', 'punkte' => 0, 'arzt' => true]);
$e1 = Boegen::speichern(0, 'Eigener Kurzbogen', '', true, $eigen, 'erika');
$e2 = Boegen::speichern(0, 'Kein Kurzbogen', '', true, ['kurzbogen' => ''] + $frueher($an), 'erika');
$pdo->prepare('INSERT INTO entwuerfe (bogen_id, stand, daten, geaendert) VALUES (?, 3, ?, 0)')->execute([$da['kurzdruck']['id'], $js(['titel' => 'Entwurf', 'kurz' => '', 'aktiv' => false, 'daten' => ['kurzbogen' => '1'] + $frueher($da['kurzdruck']['daten'])])]);
$pdo->exec("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, schluessel, geheim, ablauf, erstellt, geaendert) VALUES ('altebogeneinladung0001', 1, 'x', '" . str_replace("'", "''", $js($frueher($an))) . "', 'Max Mustermann', '1970-04-01', 'x', 'x', 0, 0, 0)");
$vorher = $pdo->query("SELECT bogen FROM einladungen")->fetchColumn();
// Eigene Folgefragen und eine Übersetzung zählen die Antworten durch: Sie rücken mit, wenn aus „Atemnot“ zwei Antworten werden
$folge = $frueher($an);
foreach ([0, 1, 6] as $i) array_splice($folge['bausteine'], 1 + $i, 0, [['id' => "zu$i", 'typ' => 'text', 'frage' => "Mehr zu $i?", 'wenn' => ['id' => 'anjetzt', 'wert' => $i]]]);
$folge['sprachen']['en'] = ['bausteine' => ['anjetzt' => ['optionen' => ['Shortness of breath', 'Chest pain', 'Palsy', 'Fainted', 'Bleeding', 'Swelling', 'None']]]];
$folge['bausteine'] = array_values($folge['bausteine']);
$e3 = Boegen::speichern(0, 'Mit Folgefragen', '', true, $folge, 'erika');
$hinweisNur = $frueher($an);
$hinweisNur['bausteine'][0]['optionen'][0]['still'] = true;
$e4 = Boegen::speichern(0, 'Atemnot nur als Hinweis', '', true, $hinweisNur, 'erika');
$andere = $pdo->query("SELECT daten FROM boegen WHERE muster NOT LIKE 'kurz%' AND id NOT IN ($e1, $e3, $e4) ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
$umstellen = static function (): PDO { Speicher::pdo()->exec('PRAGMA user_version = 21'); Speicher::zuruecksetzen(); return Speicher::pdo(); };
$pdo = $umstellen();
foreach (KURZ as $m) { $x = Boegen::eins($da[$m]['id']); check($x['daten'] == $da[$m]['daten'] && $x['version'] === 2 && !$x['aktiv'], "$m: nach dem Update wie das neue Muster"); }
$x = Boegen::eins($e1)['daten']['bausteine'];
check(array_map(static fn($o) => [$o['text'], $o['arzt'] ?? false, $o['praxis'] ?? false, $o['still'] ?? false], array_slice($x[0]['optionen'], 0, 6)) === [['Eigenes Zeichen', true, false, false], ['Atemnot, die neu ist', true, false, false], ['Druck oder Schmerz in der Brust', true, false, false],
    ['Plötzliche Lähmung, Sprach- oder Sehstörung', true, true, false], ['Bewusstlos gewesen oder verwirrt', false, false, false], ['Starke Blutung', true, false, true]] && $x[0]['stopp'] === '112' && !isset($x[1]['stopp']), 'Eigenes bleibt: ' . $js($x[0]['optionen']));
check($pdo->query("SELECT daten FROM boegen WHERE muster NOT LIKE 'kurz%' AND id NOT IN ($e1, $e3, $e4) ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) === $andere, 'andere Bögen unverändert');
$x = Boegen::eins($e3)['daten'];
$opt = array_column($x['bausteine'][0]['optionen'], 'text');
check(array_map(static fn($n) => $opt[array_column($x['bausteine'], null, 'id')["zu$n"]['wenn']['wert']], [0, 1, 6]) === ['Starke, plötzliche Luftnot', 'Druck oder Schmerz in der Brust', 'Nichts davon'], 'Folgefragen hängen an derselben Antwort: ' . $js($x['bausteine']));
check(array_combine($opt, $x['sprachen']['en']['bausteine']['anjetzt']['optionen']) == ['Starke, plötzliche Luftnot' => 'Shortness of breath', 'Andere Luftnot' => '', 'Druck oder Schmerz in der Brust' => 'Chest pain', 'Plötzliche Lähmung, Sprach- oder Sehstörung' => 'Palsy',
    'Bewusstlos gewesen oder verwirrt' => 'Fainted', 'Starke Blutung' => 'Bleeding', 'Schwellung von Gesicht oder Zunge' => 'Swelling', 'Nichts davon' => 'None'], 'Übersetzungen bleiben bei ihrer Antwort: ' . $js($x['sprachen']));
check(Boegen::pruefen($x) == $x && Boegen::eins($e3)['aktiv'], 'der umgestellte Bogen lässt sich unverändert speichern und bleibt eingeschaltet');
check(array_map(static fn($o) => [$o['text'], $o['praxis'] ?? false, $o['still'] ?? false], array_slice(Boegen::eins($e4)['daten']['bausteine'][0]['optionen'], 0, 2)) === [['Starke, plötzliche Luftnot', false, true], ['Andere Luftnot', false, true]], '„nur Hinweis“ der Praxis gilt für beide');
$x = $pdo->query('SELECT stand, daten FROM entwuerfe')->fetch();
check((int)$x['stand'] === 4 && ($d = json_decode($x['daten'], true)['daten'])['bausteine'] == $da['kurzdruck']['daten']['bausteine'] && $d['kurzbogen'] === '1', 'auch der Entwurf, sonst käme beim Übernehmen das Alte zurück');
check($pdo->query('SELECT bogen FROM einladungen')->fetchColumn() === $vorher, 'laufende Einladungen bleiben, wie sie sind');
$v = $pdo->query('SELECT SUM(version) FROM boegen')->fetchColumn();
$pdo = $umstellen();
check($pdo->query('SELECT SUM(version) FROM boegen')->fetchColumn() === $v, 'ein zweites Mal ändert nichts');
$pdo->exec('DELETE FROM entwuerfe'); $pdo->exec('DELETE FROM einladungen');
foreach ([$e1, $e2, $e3, $e4] as $x) Boegen::loeschen($x);
unset($pdo, $setzen);

// ---- Gleiche Regeln in formular.js -------------------------------------------------------------------------------------------------
$js = 'const f = require(process.argv[1]), b = JSON.parse(process.argv[2]), [a, j, c] = b.bausteine; const o = {'
    . 'art: [f.stoppArt(a, [0]), f.stoppArt(a, [1]), f.stoppArt(a, [2]), f.stoppArt(a, undefined), f.stoppArt(j, "nein"), f.stoppArt(j, "ja"), f.stoppArt(c, 0), f.stoppArt({stopp: {art: "x", bei: [0]}}, 0)],'
    . 'tipp: [f.mehrfachTipp(a, [0, 1], 2), f.mehrfachTipp(a, [2], 0), f.mehrfachTipp(a, [0], 1), f.mehrfachTipp(a, [0, 1], 0), f.mehrfachTipp(a, [2], "+")],'
    . 'ganz: [f.stoppGesamt(b, {a: [0], b: "nein"}), f.stoppGesamt(b, {a: [2], b: "nein"}), f.stoppGesamt(b, {a: [2], b: "ja"})],'
    . 'woerter: Object.keys(f.WOERTER).map(s => ["st_112", "st_112_knopf", "st_heute", "st_heute_knopf", "st_tablet"].every(w => f.WOERTER[s][w]) && f.WOERTER[s].st_112.includes("112") && f.WOERTER[s].st_heute.includes("116117")),'
    . 'de: [f.t("st_112"), f.t("st_heute")]}; f.anredeSetzen({anrede: "du"}); o.du = f.t("st_heute"); process.stdout.write(JSON.stringify(o));';
$o = json_decode((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg("$repo/briefkasten/public/formular.js") . ' ' . escapeshellarg((string)json_encode($bk))), true);
check($o['art'] === ['112', '', '', '', 'heute', '', '', ''], 'Stopp bei: ' . json_encode($o['art'] ?? null));
check($o['tipp'] === [[2], [0], [0, 1], [1], ['+']], '„Nichts davon“: ' . json_encode($o['tipp']));
check($o['ganz'] === ['112', 'heute', ''], 'der dringendste Hinweis zählt');
check(count($o['woerter']) === 11 && !in_array(false, $o['woerter'], true) && $o['de'] === ['Bitte nicht weiter ausfüllen. Rufen Sie jetzt 112 an.', 'Bitte rufen Sie noch heute in der Praxis an. Außerhalb der Sprechzeit: 116117.'] && str_contains($o['du'], 'ruf noch heute'), 'Wortlaut in allen Sprachen');

// ---- Angebot an das Telefon --------------------------------------------------------------------------------------------------------
$liste = static fn(): array => (array)json_decode((string)@file_get_contents("$dir/austausch/kurzboegen.json"), true);
Kurzbogen::bereitstellen($k);
check($liste()['boegen'] === [], 'ohne Briefkasten kein Angebot');
Postfach::einrichten($k, 'https://fragebogen.example.org', str_repeat('ab', 32));
Kurzbogen::bereitstellen($k);
check($liste()['boegen'] === [], 'ausgeschaltete Muster werden nie angeboten');
Boegen::einschalten($da['kurzatem']['id'], true, 'erika');
// Älterer Briefkasten: Er kennt den sofortigen Hinweis nicht – dann wird nichts angeboten, und auch von Hand geht nichts hinaus
$zeile = static function () use ($da): string { $h = (new ReflectionMethod(Ansicht::class, 'vorlagen'))->invoke(null, '', []); return (string)strstr((string)strstr($h, '<b>' . $da['kurzatem']['titel']), '</li>', true); };
foreach (['', '0.1.0-beta.9', '0.1.0-beta.28'] as $f) {
    Speicher::setzen('bk_version', $f);
    Kurzbogen::bereitstellen($k);
    check($liste()['boegen'] === [] && str_contains($wirft(fn() => Einladungen::anlegen($k, $da['kurzatem']['id'], ['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'telefon' => '+4915100000001'], false, 'erika')), 'Bitte zuerst den Briefkasten aktualisieren'), "Briefkasten „{$f}“ ist zu alt");
    check(str_contains($zeile(), 'Briefkasten zu alt'), 'steht am eingeschalteten Bogen');
}
check(Fachbaustein::sperre($da['kurzruecken']['daten']) === '', 'ohne Hinweis beim Patienten genügt auch ein älterer');
Speicher::setzen('bk_version', Fachbaustein::AB_STOPP);
check(!str_contains($zeile(), 'Briefkasten zu alt'), 'danach nicht mehr');
Boegen::einschalten($da['kurzatem']['id'], false, 'erika');
Boegen::einschalten($da['kurzruecken']['id'], true, 'erika');
Boegen::einschalten($da['checkup']['id'], true, 'erika');
Kurzbogen::bereitstellen($k);
$l = $liste();
check($l['boegen'] === [['id' => $da['kurzruecken']['id'], 'titel' => 'Rückenschmerzen', 'symbol' => 'knochen', 'ab' => 18]] && strlen((string)base64_decode($l['schluessel'])) === 32 && (fileperms("$dir/austausch/kurzboegen.json") & 0777) === 0660, 'nur eingeschaltete Kurzbögen: ' . json_encode($l));
Kurzbogen::bereitstellen($k, time() + 60);
check($liste()['zeit'] === $l['zeit'], 'unverändert nicht jede Minute neu');
Kurzbogen::bereitstellen($k, time() + 700);
check($liste()['zeit'] > $l['zeit'] && $liste()['schluessel'] === $l['schluessel'], 'nach zehn Minuten aufgefrischt, gleicher Schlüssel');
$geheim = base64_encode(sodium_crypto_box_secretkey((string)base64_decode($k->entschluesseln(Speicher::wert('kurz_geheim'), 'kurzbogen'))));
check(strlen($geheim) === 44 && !str_contains((string)file_get_contents("$dir/daten/fragebogen.db") . @file_get_contents("$dir/daten/fragebogen.db-wal"), $geheim) && !str_contains((string)json_encode($liste()), $geheim), 'geheimer Teil nur verschlüsselt gespeichert, nie im Austausch');

// ---- Auftrag verschicken -----------------------------------------------------------------------------------------------------------
$rsa = openssl_pkey_new(['private_key_bits' => 2048]);
file_put_contents("$dir/austausch/telefon-schluessel.pem", openssl_pkey_get_details($rsa)['key']);
const ANLIEGEN = '20261224_090000_web-0123456789ab';
$auftrag = static function (array $p = [], array $aussen = []) use ($dir, $l, $da): string {
    $a = bin2hex(random_bytes(16));
    $p += ['auftrag' => $a, 'anliegen' => ANLIEGEN, 'bogen' => $da['kurzruecken']['id'], 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'geschlecht' => 'm', 'telefon' => '+4915100000001', 'wer' => 'carla'];
    file_put_contents("$dir/austausch/auftraege/$a.json", json_encode($aussen + ['format' => 1, 'anliegen' => ANLIEGEN, 'ab' => time() - 1, 'box' => base64_encode(sodium_crypto_box_seal((string)json_encode($p), (string)base64_decode($l['schluessel'])))]));
    return $a;
};
$post = static function () use ($dir, $rsa): array {
    $o = [];
    foreach (glob("$dir/austausch/antworten/*.json.enc") ?: [] as $f) {
        $d = json_decode((string)file_get_contents($f), true);
        openssl_private_decrypt((string)base64_decode($d['ek']), $s, $rsa, OPENSSL_PKCS1_OAEP_PADDING);
        $klar = openssl_decrypt((string)base64_decode($d['ct']), 'aes-256-gcm', $s, OPENSSL_RAW_DATA, (string)base64_decode($d['iv']), (string)base64_decode($d['tag']), 'praxisherz-vorgang-v2');
        $o[] = json_decode((string)$klar, true);
        unlink($f);
    }
    return $o;
};
$sms = static function () use ($dir): array { $o = []; foreach (glob("$dir/ausgang/*.json") ?: [] as $f) { $o[basename($f, '.json')] = json_decode((string)file_get_contents($f), true); } return $o; };
$a1 = $auftrag([], ['ab' => time() + 15]);
check(Kurzbogen::auftraege($k, 'Praxis Beispiel') === 0 && is_file("$dir/austausch/auftraege/$a1.json") && !$sms(), 'solange „Rückgängig“ dasteht, geht nichts hinaus');
check(Kurzbogen::auftraege($k, 'Praxis Beispiel', time() + 20) === 1 && !glob("$dir/austausch/auftraege/*"), 'danach genau einmal');
$s = array_values($sms());
$e = Speicher::pdo()->query('SELECT * FROM einladungen')->fetchAll();
check(count($s) === 1 && $s[0]['an'] === '+4915100000001' && preg_match('~^Praxis Beispiel: Bitte beantworten Sie vor unserem Rückruf kurz einige Fragen \(1 Minute\): https://fragebogen\.example\.org/f/[\w-]{22}#[\w-]{22} Im Notfall 112\.$~u', $s[0]['text']) === 1 && !str_contains($s[0]['text'], 'Rücken'), 'eigener Text ohne die Beschwerde: ' . ($s[0]['text'] ?? ''));
check(count($e) === 1 && $e[0]['erstellt_von'] === 'carla' && $e[0]['nummer'] === '4711' && abs((int)$e[0]['ablauf'] - (int)$e[0]['erstellt'] - 2 * 86400) <= 1, 'Einladung gilt zwei Tage');
check(Einladungen::welche(Einladungen::eins($e[0]['id'])) === 'den Kurzfragebogen', 'auch in der E-Mail nicht die Beschwerde');
check(Kurzbogen::auftraege($k, 'Praxis Beispiel', time() + 80) === 0 && count($sms()) === 1 && Kurzbogen::melden($k) === 0 && !$post(), 'nie ein zweites Mal, solange nichts da ist keine Meldung');
check(!str_contains(Speicher::wert('kurz_anliegen'), 'Muster') && str_contains(Speicher::wert('kurz_anliegen'), $a1), 'gemerkt sind nur Kennungen');

// ---- Antwort zurück ----------------------------------------------------------------------------------------------------------------
$uebernehmen = new ReflectionMethod(Einladungen::class, 'uebernehmen');
$fuelle = static function (string $id, array $antworten, string $geb = '1970-04-01') use ($uebernehmen, $k): void { $uebernehmen->invoke(null, $k, Einladungen::eins($id), ['id' => $id, 'antworten' => $antworten, 'geburtsdatum' => $geb], time()); };
$ganz = ['rujetzt' => [0], 'ruheute' => [7], 'ruseit' => 0, 'ruwo' => [0, 4], 'rustark' => 8, 'rualltag' => 2, 'ruwunsch' => [0]];
$fuelle($e[0]['id'], $ganz, '1971-04-01');
check(Kurzbogen::melden($k) === 1, 'Meldung');
$p = $post();
check(count($p) === 1 && $p[0]['stand'] === 'pruefen' && $p[0]['achtung'] === true && $p[0]['auftrag'] === $a1 && !isset($p[0]['zeilen']) && !str_contains((string)json_encode($p[0], JSON_UNESCAPED_UNICODE), 'Taubes'), 'falsches Geburtsdatum: Warnung, aber keine Antworten: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
check(Kurzbogen::melden($k) === 0, 'nur einmal');
Einladungen::freigeben($e[0]['id'], 'erika');
check(Kurzbogen::melden($k) === 1, 'nach der Freigabe');
$p = $post()[0];
check($p['stand'] === 'da' && $p['anliegen'] === ANLIEGEN && $p['titel'] === 'Rückenschmerzen' && $p['einladung'] === $e[0]['id'] && $p['warn'] === ['Taubes Gefühl am Gesäß, After oder im Genitalbereich'], 'Warnzeichen: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
$z = array_column($p['zeilen'], null, 'frage');
check($z['Heute abklären']['text'] === 'Nichts davon' && $z['Schmerz (0–10)']['text'] !== '' && ($z['Ort']['hinweis'] ?? false) === true && !isset($z['Seit']['hinweis']) && count($p['zeilen']) === 7, 'alle Antworten, Hinweise markiert: ' . json_encode($p['zeilen'], JSON_UNESCAPED_UNICODE));
check(Speicher::wert('kurz_anliegen') === '{}' && Kurzbogen::melden($k) === 0, 'danach vergessen');

// ---- Was schiefgehen kann -----------------------------------------------------------------------------------------------------------
$fehler = static function (string $a, int $jetzt = 0) use ($k, $post): array { Kurzbogen::auftraege($k, 'Praxis Beispiel', $jetzt ?: null); $p = $post(); check(count($p) === 1 && $p[0]['auftrag'] === $a && $p[0]['stand'] === 'fehler', 'Fehler gemeldet: ' . json_encode($p, JSON_UNESCAPED_UNICODE)); return $p[0]; };
check(str_contains($fehler($auftrag(), time() + 8000)['grund'], 'zu alt'), 'verspätet geht nichts mehr hinaus');
check(str_contains($fehler($auftrag(['bogen' => $da['checkup']['id']]))['grund'], 'nicht mehr eingeschaltet'), 'nur Kurzbögen');
check(str_contains($fehler($auftrag(['geburtsdatum' => date('Y-m-d', time() - 10 * 365 * 86400)]))['grund'], 'keine Fragen'), 'nicht an Kinder');
check(str_contains($fehler($auftrag(['anliegen' => '20261224_090000_web-ffffffffffff']))['grund'], 'nicht lesen'), 'Umschlag passt nicht zum Anliegen');
check(str_contains($fehler($auftrag(['telefon' => '08651 123456']))['grund'], 'Handynummer'), 'Festnetz');
check(count($sms()) === 1, 'in keinem dieser Fälle eine SMS');
$offen = (int)Speicher::pdo()->query("SELECT COUNT(*) FROM einladungen WHERE status IN ('neu', 'offen')")->fetchColumn();
check($offen === 0, 'und keine offene Einladung');
// Abgebrochen nach dem Beanspruchen: nie noch einmal schicken
$h = $auftrag();
rename("$dir/austausch/auftraege/$h.json", "$dir/austausch/auftraege/$h.nehme");
check(Kurzbogen::auftraege($k, 'P') === 0 && !$post(), 'läuft vielleicht noch');
check(str_contains($fehler($h, time() + 400)['grund'], 'abgebrochen') && !glob("$dir/austausch/auftraege/*") && count($sms()) === 1, 'gemeldet statt doppelt geschickt');
// Der Versand der SMS scheitert: Einladung zurückziehen und melden
$a2 = $auftrag();
Kurzbogen::auftraege($k, 'Praxis Beispiel');
$job = array_key_last($sms());
$neu = (string)Speicher::pdo()->query("SELECT id FROM einladungen WHERE status = 'neu'")->fetchColumn();
foreach ($sms() as $j => $x) if (str_contains($x['text'], $neu)) { unlink("$dir/ausgang/$j.json"); file_put_contents("$dir/ausgang/$j.ergebnis", json_encode(['stand' => 'fehler', 'meldung' => 'Nummer unbekannt'])); }
check(Kurzbogen::melden($k) === 1 && ($p = $post()[0])['stand'] === 'fehler' && $p['auftrag'] === $a2 && str_contains($p['grund'], 'Nummer unbekannt') && Einladungen::eins($neu)['status'] === 'zurueckgezogen', 'SMS gescheitert');
// Abgelaufen, danach doch noch angekommen
$a3 = $auftrag();
Kurzbogen::auftraege($k, 'Praxis Beispiel');
$neu = (string)Speicher::pdo()->query("SELECT id FROM einladungen WHERE status = 'neu'")->fetchColumn();
Einladungen::aufraeumen(time() + 3 * 86400);
check(Kurzbogen::melden($k) === 1 && $post()[0]['stand'] === 'abgelaufen' && Kurzbogen::melden($k) === 0, 'nicht ausgefüllt');
$fuelle($neu, ['rujetzt' => [5], 'ruheute' => [7]] + $ganz);
check(Kurzbogen::melden($k) === 1 && ($p = $post()[0])['stand'] === 'da' && $p['warn'] === [], 'kommt die Antwort doch noch, geht sie ans Anliegen');
// Ohne Schlüssel des Telefons bleibt die Meldung liegen
$a4 = $auftrag();
Kurzbogen::auftraege($k, 'Praxis Beispiel');
$neu = (string)Speicher::pdo()->query("SELECT id FROM einladungen WHERE status = 'neu'")->fetchColumn();
rename("$dir/austausch/telefon-schluessel.pem", "$dir/weg.pem");
Einladungen::zurueckziehen($neu);
check(Kurzbogen::melden($k) === 0 && str_contains(Speicher::wert('kurz_anliegen'), $a4), 'nichts verloren');
rename("$dir/weg.pem", "$dir/austausch/telefon-schluessel.pem");
check(Kurzbogen::melden($k) === 1 && $post()[0]['stand'] === 'zurueck', 'zurückgezogen');
foreach (glob("$dir/austausch/{,*/}*", GLOB_BRACE) ?: [] as $f) if (is_file($f)) check(!str_contains((string)file_get_contents($f), 'Muster'), 'kein Klartext im Austauschordner: ' . basename($f));

// ---- Derselbe Weg für den Kalender: eigener Ordner, alle eingeschalteten Bögen, Antworten als sealed box ------------------------------------
mkdir("$dir/kalender/auftraege", 0770, true); Kurzbogen::$kalender = "$dir/kalender";
$paar = sodium_crypto_box_keypair(); file_put_contents("$dir/kalender/antwort-schluessel", base64_encode(sodium_crypto_box_publickey($paar)));
Boegen::einschalten((int)$da["checkup"]["id"], true, "Test");
Kurzbogen::fuerKalender(static fn() => Kurzbogen::bereitstellen($k));
$l = json_decode((string)file_get_contents("$dir/kalender/kurzboegen.json"), true);
check(in_array((int)$da['checkup']['id'], array_column($l['boegen'], 'id'), true) && !in_array((int)$da['checkup']['id'], array_column(Kurzbogen::liste(), 'id'), true), 'für den Kalender alle eingeschalteten Bögen, für das Telefon nur die kurzen');
$a5 = bin2hex(random_bytes(16)); $termin = bin2hex(random_bytes(16));
file_put_contents("$dir/kalender/auftraege/$a5.json", json_encode(['format' => 1, 'anliegen' => $termin, 'ab' => time(), 'box' => base64_encode(sodium_crypto_box_seal((string)json_encode(['auftrag' => $a5, 'anliegen' => $termin, 'bogen' => (int)$da['checkup']['id'], 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '', 'geschlecht' => '', 'telefon' => '+491712345678', 'wer' => 'Carla']), base64_decode($l['schluessel'])))]));
$vorher = Speicher::wert('kurz_anliegen');
check(Kurzbogen::fuerKalender(static fn(): int => Kurzbogen::auftraege($k, 'Praxis Beispiel')) === 1 && Speicher::wert('kurz_anliegen') === $vorher && str_contains(Speicher::wert('termin_anliegen'), $a5), 'verschickt, eigene Merkliste');
Einladungen::zurueckziehen((string)Speicher::pdo()->query("SELECT id FROM einladungen WHERE status = 'neu'")->fetchColumn());
check(Kurzbogen::melden($k) === 0 && Kurzbogen::fuerKalender(static fn(): int => Kurzbogen::melden($k)) === 1, 'gemeldet nur dem Kalender');
$f = glob("$dir/kalender/antworten/$a5-*.json.enc"); $x = json_decode((string)sodium_crypto_box_seal_open((string)base64_decode((string)file_get_contents($f[0])), $paar), true);
check(count($f) === 1 && $x['stand'] === 'zurueck' && $x['anliegen'] === $termin && Kurzbogen::$austausch === "$dir/austausch", 'Antwort lesbar nur für den Kalender');
echo "Kurzfragebögen ok\n";
