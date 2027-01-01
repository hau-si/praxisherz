<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul tasks: Abläufe (Schritte nacheinander, Durchgänge, Rechnung mit Vorschlägen, Fälligkeit je Schritt, mitgelieferter Ablauf). Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzTasks\{Ablaeufe, Aufgaben, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/tasks-ablauf-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = $dir;
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$ben = ['login' => 'ben', 'name' => 'Ben Beispiel'];
$impf = (int)array_values(array_filter(Aufgaben::funktionen(), fn($f) => $f['name'] === 'Impfmanagement'))[0]['id'];

// Mitgelieferter Ablauf: einmal angelegt, der Funktion Impfmanagement zugeordnet, Beginn = letzter 01.12.
Ablaeufe::musterAnlegen('2026-11-15');
$l = Ablaeufe::liste();
check(array_column($l, 'muster') === ['grippe', 'eu-abkommen', 'pflegeheim-erstkontakt', 'pflegeheim-verlauf', 'hausbesuch-team'] && $l[0]['muster'] === 'grippe' && $l[0]['art'] === 'funktion' && (int)$l[0]['ziel'] === $impf && (int)$l[0]['aktiv'] === 1 && $l[0]['start'] === '2025-12-01', 'Grippe-Ablauf angelegt');
$g = $l[0];
$gs = Ablaeufe::schritte((int)$g['id']);
check(array_column($gs, 'art') === ['zahl', 'zahl', 'rechnung', 'link', 'text', 'haken'] && $gs[2]['quellen'] === $gs[0]['id'] . ',' . $gs[1]['id'] && $gs[2]['vorschlaege'] === '0;+5 %;+10 %'
    && (int)$gs[2]['runden'] === 10 && $gs[5]['faellig'] === 'datum:08-01:1' && $gs[3]['link'] === '', 'Schritte des Grippe-Ablaufs');
// EU-Abkommen: für alle, eingeschaltet, bei Bedarf mit Patientennummer; Texte passen in die Felder
$eu = $l[1];
$es = Ablaeufe::schritte((int)$eu['id']);
check($eu['titel'] === 'EU-Abkommen (EHIC)' && $eu['art'] === 'alle' && $eu['intervall'] === 'bedarf' && (int)$eu['aktiv'] === 1 && (int)$eu['mit_nummer'] === 1 && (int)$eu['loesch_tage'] === 30 && $eu['start'] === '', 'EU-Abkommen angelegt');
check(count($es) === 9 && array_unique(array_column($es, 'art')) === ['haken'] && str_contains($es[4]['hinweis'], 'IK 108310400'), 'Schritte des EU-Abkommens');
// Pflegeheim: zwei Abläufe mit denselben Regeln wie beim EU-Abkommen, Punkte statt Euro
$pfText = static fn(array $a, array $schritte): string => $a['hinweis'] . ' ' . implode(' ', array_map(static fn($s) => $s['titel'] . ' ' . $s['hinweis'], $schritte));
$pf = [];
foreach ([['Pflegeheim: Erstkontakt im Quartal', 15, '„Verlauf im selben Quartal“', 'je Patient einmal'], ['Pflegeheim: Verlauf im selben Quartal', 13, '„Erstkontakt im Quartal“', 'Bei jedem weiteren Besuch']] as $i => [$titel, $n, $anderer, $wann]) {
    $a = $l[2 + $i];
    $s = Ablaeufe::schritte((int)$a['id']);
    check($a['titel'] === $titel && $a['art'] === 'alle' && $a['intervall'] === 'bedarf' && (int)$a['aktiv'] === 1 && (int)$a['mit_nummer'] === 1 && (int)$a['loesch_tage'] === 30 && $a['start'] === '', "$titel angelegt");
    foreach (['Nur Kassenpatienten ohne HZV', 'Stand EBM 1/2027', 'in Punkten', '„Unklar“ bitte mit der KV klären', '„Nicht neben“ steht im EBM ohne Zeitraum', $anderer, $wann] as $x) check(str_contains($a['hinweis'], $x), "$titel, Hinweis: $x");
    check(count($s) === $n && array_values(array_unique(array_column($s, 'art'))) === ['haken'] && !array_filter($s, fn($x) => (string)$x['faellig'] !== '' || $x['hinweis'] === ''), "$titel: nur Haken, jeder mit Hinweis");
    check(!array_filter($s, fn($x) => preg_match('/^(Erstkontakt|Verlauf):/', $x['titel'])), "$titel: Schritte ohne Vorsilbe");
    $t = $pfText($a, $s);
    check(!preg_match('/€|\bEuro\b|\d,\d/u', $t), "$titel: keine Eurobeträge");
    check(str_contains($t, 'nach den Regeln Ihrer KV') && str_contains($t, 'Praxis → Hausbesuche') && str_contains($t, 'auch auf anderem Stockwerk') && preg_match('/[Bb]is zur Klärung (mit Ihrer KV )?01413/', $t) === 1, "$titel: Weg nach der KV, Vorgabe 01413");
    $pf[$i] = ['s' => $s, 't' => $t];
}
check(substr_count($pf[0]['t'], 'Unklar:') === 3 && substr_count($pf[1]['t'], 'Unklar:') === 3, 'Pflegeheim: nicht sicher Belegtes markiert');
// Punkte am EBM 1/2027 der KBV abgelesen (erstellt am 22.12.2026); bei einem neuen EBM hier und in beiden Mustern prüfen
$hat = static function (int $i, array $worte) use (&$pf): void { foreach ($worte as $x) check(str_contains($pf[$i]['t'], $x), ['Erstkontakt', 'Verlauf'][$i] . ": $x"); };
$hat(0, ['18–53: 114 Punkte, 54–74: 148, ab 75: 200', '356 Punkte, ab 54 Jahren 403', '01410 (212 Punkte)', '01415 (546 Punkte)', '01411 (469 Punkte)', '01412 (626)', '01413 (106 Punkte)', '37113 (106)', '37102 (125 Punkte)',
    '37105 (275)', '37100 (125)', 'Quartal danach: 88230, nur bei intensivem Bedarf 03110', 'weitere Patienten derselben Runde: 01413', 'höchstens zweimal im Quartal', 'Kontakt in drei von vier Quartalen',
    'Dringend und sofort nach Bestellung', 'Nicht im Notfall oder Bereitschaftsdienst', 'wann und von wem bestellt, Grund der Dringlichkeit, Uhrzeit']);
$hat(1, ['01410 (212 Punkte)', '01415 (546)', '01413 (106)', '01411 (469 Punkte)', '01412 (626)', '37113 (106 Punkte)', '37102 (125)', 'wenn 37100, 37102 und 37105 im Quartal noch fehlen', 'im Bereitschaftsdienst 01418', 'nach § 119b SGB V', 'sonst erst 03360', 'NäPa oder MFA zählen nicht', 'Zweiter Besuch am selben Tag: Uhrzeit',
    'Steht schon 03000 oder 03100: nicht noch einmal', 'den Ablauf „Hausbesuch durch NäPa, VERAH oder MFA“ starten', 'wann und von wem bestellt, Grund der Dringlichkeit, Uhrzeit']);
// Palliativ und 01411/01412 lauten in beiden Abläufen gleich
foreach ([0, 1] as $i) $hat($i, ['03372 (124 Punkte je volle 15 Minuten, bis 620 am Tag)', '03373 (124 je Besuch)', 'Nicht bei SAPV-Vollversorgung', '37305/37306 möglich, das sperrt im Quartal 37100–37120', 'Mo–Fr 19–22 Uhr; Sa, So, Feiertag, 24.12., 31.12. 7–19 Uhr']);
foreach ([[0, '03030', '77 Punkte'], [0, '03220', '130 Punkte'], [0, '03360', '113 Punkte'], [0, '03230', '128 Punkte'], [1, '03221', '40 Punkte, einmal im Quartal; schon abgerechnet: abhaken.'],
    [1, '03362', '174 Punkte, einmal im Quartal; schon abgerechnet: abhaken.'], [1, '03230', '128 Punkte'], [1, '37120', '86 Punkte'], [0, 'Ersterhebung 03370', '341 Punkte, einmal in vier Quartalen'], [1, 'Ersterhebung 03370', '341 Punkte, einmal in vier Quartalen']] as [$i, $z, $x])
    check(count(array_filter($pf[$i]['s'], fn($s) => str_contains($s['titel'], $z) && str_starts_with($s['hinweis'], $x))) === 1, "Pflegeheim: $z mit $x");
// 03360 und 03362 mit allen Ausschlüssen des EBM; Ziffern der NäPa/MFA stehen nur im Ablauf für Besuche ohne Arzt
$hat(0, ['Nicht neben 03100, 03370–03373, 30984, 37300, 37302, 37305, 37306, 37711, 37800, im Quartal nicht 01613, 03242']);
$hat(1, ['Nicht neben 03100, 03370–03373, 30984, 37300, 37302, 37305, 37306, 37711, im Quartal nicht 01630, 03222, 37802']);
check(!preg_match('/0306[2-5]|38[12]0[0-9]/', $pf[0]['t'] . $pf[1]['t']), 'Pflegeheim: Ziffern der NäPa nur im eigenen Ablauf');
// Besuch ohne Arzt: ein Ablauf für NäPa, VERAH und MFA, mit und ohne HZV
$hb = $l[4];
$hs = Ablaeufe::schritte((int)$hb['id']);
$ht = $pfText($hb, $hs);
check($hb['titel'] === 'Hausbesuch durch NäPa, VERAH oder MFA' && str_contains(Ablaeufe::MUSTER['pflegeheim-verlauf']['schritte'][11]['hinweis'], '„' . $hb['titel'] . '“') && $hb['art'] === 'alle' && $hb['intervall'] === 'bedarf'
    && (int)$hb['aktiv'] === 1 && (int)$hb['mit_nummer'] === 1 && (int)$hb['loesch_tage'] === 30 && $hb['start'] === '', 'Hausbesuch ohne Arzt angelegt, der Verlauf verweist auf ihn');
check(count($hs) === 10 && array_values(array_unique(array_column($hs, 'art'))) === ['haken'] && !array_filter($hs, fn($x) => (string)$x['faellig'] !== '' || $x['hinweis'] === ''), 'Hausbesuch ohne Arzt: nur Haken, jeder mit Hinweis');
check(!preg_match('/€|\bEuro\b|\bEUR\b|\d,\d/u', $ht) && !str_contains($ht, 'Unklar'), 'Hausbesuch ohne Arzt: keine Eurobeträge');
// Je Schritt (ab 0): EBM 1/2027 der KBV (geprüft am 24.12.2026). Regeln der KVen und der HZV-Verträge stehen in keinem Muster
foreach ([0 => ['im Einzelfall', 'jederzeit erreichbar'], 1 => ['aus medizinischen Gründen nicht möglich', 'nicht oder nur erschwert'], 2 => ['nie beides', 'zählt auch eine VERAH im EBM als MFA', 'bei anderer Praxis: Arzt fragen', 'GOÄ 52'],
    3 => ['03062: 166 Punkte', '03063: 122', 'in diesem oder im Vorquartal', 'nur Labor nach 32.2, 03322 und 31600', 'Nicht am selben Tag wie 38100 oder 38105'], 4 => ['38100: 76 Punkte', '38105: 39', 'keine Auszubildenden; keine Genehmigung nötig', 'zusätzlich abrechenbar'],
    5 => ['38100 + 38200 (76 + 90 = 166 Punkte)', '38105 + 38205 (39 + 83 = 122)', 'nicht neben 03100', 'Genehmigung nach 38.3', '38202 und 38207 gelten nicht für Hausärzte'], 6 => ['Jeder Hausarztvertrag regelt selbst', 'Praxis → Hausbesuche'],
    7 => ['Keine 01410–01415', 'kein Wegegeld', 'im begründeten Einzelfall'], 8 => ['03360, 03362 und 03370–03373 rechnet nur der Arzt ab', 'Verdacht dem Arzt melden'], 9 => ['allein keine 03000', 'spätestens am nächsten Werktag (Samstag zählt nicht)', 'neu starten']] as $i => $worte)
    foreach ($worte as $x) check(str_contains($hs[$i]['hinweis'], $x), "Hausbesuch ohne Arzt, Schritt {$i}: $x");
check(!preg_match('/KVB|99600|99039|88194|\bZ[123]\b|\b(1400|141[0-9]|0060)\b/', $pf[0]['t'] . $pf[1]['t'] . $ht), 'keine Ziffern einer KV oder eines HZV-Vertrags in den Mustern');
foreach (Ablaeufe::MUSTER as $m) {
    check(mb_strlen($m['titel']) <= 80 && mb_strlen($m['hinweis']) <= 300, 'Länge ' . $m['titel']);
    foreach ($m['schritte'] as $s) check(mb_strlen($s['titel']) <= 120 && mb_strlen($s['hinweis'] ?? '') <= 300, 'Länge: ' . $s['titel']);
}
Ablaeufe::musterAnlegen('2026-11-16');
check(count(Ablaeufe::liste()) === 5, 'nichts doppelt');
// Vorhandene Installation (Merkliste ohne die neuen Muster): genau einmal ergänzt, danach gelöscht kommen sie nicht wieder
foreach ([2, 3, 4] as $i) Ablaeufe::loeschen((int)$l[$i]['id']);
Speicher::pdo()->exec("UPDATE einstellungen SET wert = 'grippe,eu-abkommen' WHERE name = 'ablauf_muster'");
check(array_column(Ablaeufe::liste(), 'muster') === ['grippe', 'eu-abkommen', 'pflegeheim-erstkontakt', 'pflegeheim-verlauf', 'hausbesuch-team'] && count(Ablaeufe::liste()) === 5, 'vorhandene Installation bekommt die neuen Muster einmal');
// Ein schon angelegter Ablauf behält seinen Wortlaut, auch wenn das Muster später anders lautet
$pid = (int)Ablaeufe::liste()[2]['id']; Speicher::pdo()->exec("UPDATE ablauf_schritte SET hinweis = 'früherer Text' WHERE ablauf = $pid"); Speicher::pdo()->exec("UPDATE ablaeufe SET hinweis = 'früher' WHERE id = $pid");
Ablaeufe::musterAnlegen('2026-12-28'); check(count(Ablaeufe::liste()) === 5 && Ablaeufe::ablauf($pid)['hinweis'] === 'früher' && array_unique(array_column(Ablaeufe::schritte($pid), 'hinweis')) === ['früherer Text'], 'angelegter Ablauf bleibt, wie er ist');
foreach (array_slice(Ablaeufe::liste(), 2) as $a) Ablaeufe::loeschen((int)$a['id']);
Ablaeufe::loeschen((int)$eu['id']);
Ablaeufe::loeschen((int)$g['id']);
check(Ablaeufe::liste() === [], 'gelöschter mitgelieferter Ablauf kommt nicht wieder');
$gid = Ablaeufe::musterUebernehmen('grippe', 'alle', '2026-12-11');
check(Ablaeufe::ablauf($gid)['art'] === 'alle' && Ablaeufe::ablauf($gid)['start'] === '2026-12-01', 'neu übernommen für alle');
check(fehler(fn() => Ablaeufe::musterUebernehmen('gibtsnicht'), 'Vorlage'), 'unbekannte Vorlage');
Ablaeufe::loeschen($gid);
Ablaeufe::$musterAn = false;

// Durchgänge
check(Ablaeufe::plusMonate('2026-01-31', 1) === '2026-02-28' && Ablaeufe::plusMonate('2026-12-01', -12) === '2025-12-01' && Ablaeufe::plusMonate('2026-11-15', 3) === '2027-02-15', 'Monate addieren');
$j = ['start' => '2025-12-01', 'intervall' => 'jahr'];
check(Ablaeufe::durchgang($j, '2025-11-30') === null && Ablaeufe::durchgang($j, '2026-11-30') === ['schluessel' => '2025-12-01', 'von' => '2025-12-01', 'bis' => '2026-11-30']
    && Ablaeufe::durchgang($j, '2026-12-01')['schluessel'] === '2026-12-01', 'jährlicher Durchgang');
check(Ablaeufe::durchgang(['start' => '2026-01-15', 'intervall' => 'quartal'], '2026-07-14')['schluessel'] === '2026-04-15' && Ablaeufe::durchgang(['start' => '2026-01-15', 'intervall' => 'monat'], '2026-03-15')['schluessel'] === '2026-03-15', 'Quartal und Monat');
check(Ablaeufe::durchgang(['start' => '2026-05-01', 'intervall' => 'einmal'], '2030-01-01')['schluessel'] === '2026-05-01', 'einmalig');

// Vorschläge und Runden
check(Ablaeufe::vorschlaege('gleich; +5; +10 %; -2,5%') === [['art' => 'plus', 'z' => 0.0], ['art' => 'plus', 'z' => 5.0], ['art' => 'prozent', 'z' => 10.0], ['art' => 'prozent', 'z' => -2.5]], 'Vorschläge lesen');
check(fehler(fn() => Ablaeufe::vorschlaege('mehr'), 'Vorschläge') && fehler(fn() => Ablaeufe::vorschlaege('1;2;3;4;5;6;7'), 'Höchstens'), 'falsche Vorschläge');
check(Ablaeufe::runden(209, 10) === 210.0 && Ablaeufe::runden(210, 10) === 210.0 && Ablaeufe::runden(97.65, 0) === 98.0 && Ablaeufe::runden(209.0000000001, 10) === 210.0, 'aufrunden');
check(Ablaeufe::rechenweg(190, ['art' => 'prozent', 'z' => 10], 10) === '190 + 10 % = 209 → auf volle 10 aufgerundet: 210' && Ablaeufe::rechenweg(200, ['art' => 'plus', 'z' => 0], 10) === '200', 'Rechenweg');
check(Ablaeufe::vorschlagText(['art' => 'plus', 'z' => 0.0]) === 'gleich viel' && Ablaeufe::vorschlagText(['art' => 'prozent', 'z' => -5.0]) === '−5 %', 'Vorschlag als Text');

// Eigener Ablauf im Editor
check(fehler(fn() => Ablaeufe::speichern(0, ['titel' => 'X', 'ziel' => 'platz:999', 'intervall' => 'jahr', 'start' => '2026-01-01']), 'Zuständig'), 'unbekannter Arbeitsplatz');
check(fehler(fn() => Ablaeufe::speichern(0, ['titel' => 'X', 'ziel' => 'alle', 'intervall' => 'woche', 'start' => '2026-01-01']), 'Wiederholung'), 'unbekannte Wiederholung');
$a = Ablaeufe::speichern(0, ['titel' => 'Hygieneplan prüfen', 'ziel' => "funktion:$impf", 'intervall' => 'jahr', 'start' => '2026-01-01']);
$s1 = Ablaeufe::schrittSpeichern($a, 0, ['titel' => 'Zählen A', 'art' => 'zahl', 'einheit' => 'Stück']);
$s2 = Ablaeufe::schrittSpeichern($a, 0, ['titel' => 'Text', 'art' => 'text']);
$s3 = Ablaeufe::schrittSpeichern($a, 0, ['titel' => 'Zählen B', 'art' => 'zahl']);
check(fehler(fn() => Ablaeufe::schrittSpeichern($a, 0, ['titel' => 'R', 'art' => 'rechnung', 'quellen' => [(string)$s2]]), 'Grundlage'), 'Rechnung braucht frühere Zahl');
$s4 = Ablaeufe::schrittSpeichern($a, 0, ['titel' => 'Menge', 'art' => 'rechnung', 'quellen' => [(string)$s1, (string)$s3, (string)$s2, '9999'], 'zusammen' => '1', 'vorschlaege' => '0; +10 %', 'runden' => '5', 'faellig_art' => 'tage', 'faellig_tage' => '3']);
check(Ablaeufe::schritte($a)[3]['quellen'] === "$s1,$s3" && Ablaeufe::schritte($a)[3]['faellig'] === 'tage:3' && Ablaeufe::schritte($a)[3]['vorschlaege'] === '0;+10 %', 'Rechnung gespeichert (nur frühere Zahlen)');
check(fehler(fn() => Ablaeufe::schrittSpeichern($a, 0, ['titel' => 'L', 'art' => 'link', 'link' => 'http://example.org']), 'https://'), 'Link nur https');
check(fehler(fn() => Ablaeufe::schrittSpeichern($a, 0, ['titel' => 'D', 'art' => 'haken', 'faellig_art' => 'datum', 'faellig_datum' => '31.02.']), 'Tag und Monat'), 'falsches Datum');
check(fehler(fn() => Ablaeufe::schrittSpeichern($a, 0, ['titel' => 'D', 'art' => 'haken', 'faellig_art' => 'tage', 'faellig_tage' => '0']), 'Tage'), 'falsche Tage');
$s5 = Ablaeufe::schrittSpeichern($a, 0, ['titel' => 'Portal', 'art' => 'link', 'link' => 'https://portal.example.org/meldung', 'faellig_art' => 'datum', 'faellig_datum' => '1.3.', 'faellig_jahr' => '1']);
check(Ablaeufe::schritte($a)[4]['faellig'] === 'datum:03-01:1' && Ablaeufe::faelligText('datum:03-01:1') === 'ab 01.03. im Folgejahr' && Ablaeufe::faelligText('tage:3') === '3 Tage nach dem vorigen Schritt', 'festes Datum im Folgejahr');
// Verschieben: Zählen B hinter die Rechnung ⇒ fällt aus deren Grundlage
check(Ablaeufe::schrittSchieben($a, $s3, 1) !== [], 'verlorene Grundlage einer Rechnung wird gemeldet');
check(array_column(Ablaeufe::schritte($a), 'id') === array_map('strval', [$s1, $s2, $s4, $s3, $s5]) || array_map('intval', array_column(Ablaeufe::schritte($a), 'id')) === [$s1, $s2, $s4, $s3, $s5], 'verschoben');
check(Ablaeufe::schritte($a)[2]['quellen'] === (string)$s1, 'Grundlage hinter der Rechnung entfernt');
check(Ablaeufe::schrittSchieben($a, $s3, -1) === [], 'ohne Verlust keine Meldung');
Ablaeufe::schrittSpeichern($a, $s4, ['titel' => 'Menge', 'art' => 'rechnung', 'quellen' => [(string)$s1, (string)$s3], 'zusammen' => '1', 'vorschlaege' => '0; +10 %', 'runden' => '5', 'faellig_art' => 'tage', 'faellig_tage' => '3']);

// Abarbeiten
$ab = Ablaeufe::ablauf($a);
check(Ablaeufe::fuer($ab, 0, [$impf]) && !Ablaeufe::fuer($ab, 0, []) && Ablaeufe::fuer($ab, 0, [], true), 'zuständig über die Funktion, Praxisleitung sieht alle');
check(Ablaeufe::offeneLaeufe($ab, '2026-12-11') === ['2026-01-01'] && Ablaeufe::lauf($a, '2026-01-01') === null, 'laufender Durchgang erst beim ersten Schritt gespeichert');
$st = Ablaeufe::stand($ab, '2026-01-01', '2026-12-11');
check($st['aktuell'] === 0 && $st['bereit'] && array_column($st['schritte'], 'status') === ['aktuell', 'spaeter', 'spaeter', 'spaeter', 'spaeter'] && $st['schritte'][4]['ab'] === '2027-03-01', 'Stand am Anfang');
check(fehler(fn() => Ablaeufe::erledigen($ab, '2026-01-01', $s4, ['wahl' => '0'], $anna, null, '2026-12-11'), 'fehlen noch Zahlen'), 'Rechnung vorgezogen ohne ihre Zahlen');
check(fehler(fn() => Ablaeufe::erledigen($ab, '2026-01-01', $s5, [], $anna, null, '2026-12-11'), 'ab 01.03.2027'), 'festes Datum gilt auch beim Vorziehen');
check(fehler(fn() => Ablaeufe::erledigen($ab, '2026-01-01', $s1, ['wert' => ''], $anna, null, '2026-12-11'), 'Zahl'), 'Zahl ist Pflicht');
check(fehler(fn() => Ablaeufe::erledigen($ab, '2020-01-01', $s1, ['wert' => '3'], $anna, null, '2026-12-11'), 'Durchgang'), 'fremder Durchgang');
$t0 = (int)strtotime('2026-12-11 09:00');
// Späteren Schritt vorziehen: Schritt 2 vor Schritt 1
check(fehler(fn() => Ablaeufe::erledigen($ab, '2026-01-01', $s2, ['text' => ''], $anna, $t0, '2026-12-11'), 'Text'), 'Text ist Pflicht');
$e = Ablaeufe::erledigen($ab, '2026-01-01', $s2, ['text' => 'alles da'], $anna, $t0, '2026-12-11');
$st = Ablaeufe::stand($ab, '2026-01-01', '2026-12-11');
check($e === ['fertig' => false, 'naechster' => $s3] && $st['aktuell'] === 0 && array_column($st['schritte'], 'status') === ['aktuell', 'fertig', 'spaeter', 'spaeter', 'spaeter'], 'späterer Schritt vorgezogen');
check(Ablaeufe::zuletztErledigt($st)['id'] == $s2, 'vorgezogener Schritt ist der zuletzt erledigte');
$e = Ablaeufe::erledigen($ab, '2026-01-01', $s1, ['wert' => '12'], $anna, $t0 + 30, '2026-12-11');
check($e === ['fertig' => false, 'naechster' => $s3] && Ablaeufe::stand($ab, '2026-01-01', '2026-12-11')['aktuell'] === 2, 'danach der erste offene Schritt');
check(fehler(fn() => Ablaeufe::zuruecknehmen($ab, '2026-01-01', $s2, $anna, false), 'zuletzt'), 'zurücknehmen nach der Zeit, nicht nach der Reihenfolge');
$e = Ablaeufe::erledigen($ab, '2026-01-01', $s3, ['wert' => '7,5'], $ben, $t0 + 60, '2026-12-11');
check($e === ['fertig' => false, 'naechster' => $s4], 'nächster Schritt');
$st = Ablaeufe::stand($ab, '2026-01-01', '2026-12-11');
check($st['schritte'][3]['status'] === 'wartet' && $st['schritte'][3]['ab'] === '2026-12-14' && !$st['bereit'], 'Rechnung erst 3 Tage nach dem vorigen Schritt');
check(fehler(fn() => Ablaeufe::erledigen($ab, '2026-01-01', $s4, ['wahl' => '0'], $anna, $t0, '2026-12-11'), 'ab 14.12.2026'), 'wartender Schritt nicht vorher');
$z = Ablaeufe::rechenzeilen($st['schritte'][3], array_column($st['schritte'], null, 'id'), [$s1 => 12.0, $s3 => 7.5]);
check($z === [['titel' => 'Zählen A + Zählen B', 'basis' => 19.5, 'ergebnisse' => [20.0, 25.0]]], 'Rechnung zusammengezählt');
check(fehler(fn() => Ablaeufe::erledigen($ab, '2026-01-01', $s4, ['wahl' => '7'], $anna, $t0, '2026-12-15'), 'Vorschlag'), 'unbekannter Vorschlag');
check(fehler(fn() => Ablaeufe::erledigen($ab, '2026-01-01', $s4, ['wahl' => 'eigen', 'eigen' => []], $anna, $t0, '2026-12-15'), 'eigene Zahl'), 'eigene Zahl fehlt');
Ablaeufe::erledigen($ab, '2026-01-01', $s4, ['wahl' => '1', 'text' => 'wie besprochen'], $anna, (int)strtotime('2026-12-15 10:00'), '2026-12-15');
$st = Ablaeufe::stand($ab, '2026-01-01', '2026-12-15');
check((float)$st['schritte'][3]['wert']['wert'] === 25.0 && Ablaeufe::wertText($st['schritte'][3], $st['schritte'][3]['wert']) === '25 (+10 %)' && $st['schritte'][4]['status'] === 'wartet', 'Rechnung gespeichert');
// Ändern behält den ersten Zeitpunkt; nur der letzte Schritt lässt sich zurücknehmen, nur eigener oder von der Praxisleitung
Ablaeufe::erledigen($ab, '2026-01-01', $s1, ['wert' => '13'], $anna, $t0 + 999, '2026-12-15');
$w = Ablaeufe::stand($ab, '2026-01-01', '2026-12-15')['schritte'][0]['wert'];
check((float)$w['wert'] === 13.0 && (int)$w['zeit'] === $t0 + 30 && (int)$w['geaendert'] === $t0 + 999, 'erledigter Schritt geändert');
check(fehler(fn() => Ablaeufe::zuruecknehmen($ab, '2026-01-01', $s1, $anna, false), 'zuletzt'), 'nur der letzte Schritt');
check(fehler(fn() => Ablaeufe::zuruecknehmen($ab, '2026-01-01', $s4, $ben, false), 'jemand anderes'), 'fremder Schritt');
Ablaeufe::zuruecknehmen($ab, '2026-01-01', $s4, $ben, true);
check(Ablaeufe::stand($ab, '2026-01-01', '2026-12-15')['aktuell'] === 3, 'zurückgenommen');
Ablaeufe::erledigen($ab, '2026-01-01', $s4, ['wahl' => 'eigen', 'eigen' => ['30']], $anna, (int)strtotime('2026-12-15 10:00'), '2026-12-15');
check(Ablaeufe::wertText(Ablaeufe::schritte($a)[3], Ablaeufe::stand($ab, '2026-01-01', '2026-12-15')['schritte'][3]['wert']) === '30 (eigene Zahl)', 'eigene Zahl');
// Nächster Durchgang beginnt, der alte wartet noch auf das Datum im Folgejahr: beide offen
check(Ablaeufe::offeneLaeufe($ab, '2027-01-05') === ['2026-01-01', '2027-01-01'], 'alter und neuer Durchgang offen');
check(count(Ablaeufe::meine(0, [$impf], false, '2027-01-05')) === 2 && Ablaeufe::meine(0, [], false, '2027-01-05') === [], 'meine Abläufe');
$e = Ablaeufe::erledigen($ab, '2026-01-01', $s5, [], $ben, (int)strtotime('2027-03-02 08:00'), '2027-03-02');
check($e['fertig'] && (int)Ablaeufe::lauf($a, '2026-01-01')['fertig'] > 0 && Ablaeufe::offeneLaeufe($ab, '2027-03-02') === ['2027-01-01'], 'Durchgang abgeschlossen');
check((float)Ablaeufe::vorher($a, $s1, '2027-01-01')['wert'] === 13.0 && Ablaeufe::vorher($a, $s1, '2026-01-01') === null, 'Wert des letzten Durchgangs');
// Ausgeschaltet: nirgends offen, nicht abarbeitbar
Ablaeufe::einschalten($a, false);
check(Ablaeufe::meine(0, [$impf], false, '2027-03-02') === [] && fehler(fn() => Ablaeufe::erledigen(Ablaeufe::ablauf($a), '2027-01-01', $s1, ['wert' => '1'], $anna), 'ausgeschaltet'), 'ausgeschaltet');
// Schritt löschen nimmt ihn aus der Grundlage; Ablauf löschen entfernt alles
Ablaeufe::schrittLoeschen($a, $s3);
check(Ablaeufe::schritte($a)[2]['quellen'] === (string)$s1, 'gelöschter Schritt aus der Grundlage entfernt');
Ablaeufe::loeschen($a);
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM ablauf_werte')->fetchColumn() === 0 && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM ablauf_schritte')->fetchColumn() === 0, 'Ablauf mit allem gelöscht');
// Grippe-Ablauf: je Altersgruppe getrennt, immer auf 10 aufgerundet
Ablaeufe::$musterAn = true;
$gid = Ablaeufe::musterUebernehmen('grippe', "funktion:$impf", '2026-12-11');
$gab = Ablaeufe::ablauf($gid);
$gs = array_map('intval', array_column(Ablaeufe::schritte($gid), 'id'));
Ablaeufe::erledigen($gab, '2026-12-01', $gs[0], ['wert' => '190'], $anna, $t0, '2026-12-11');
Ablaeufe::erledigen($gab, '2026-12-01', $gs[1], ['wert' => '93'], $anna, $t0, '2026-12-11');
$st = Ablaeufe::stand($gab, '2026-12-01', '2026-12-11');
check(array_column(Ablaeufe::rechenzeilen($st['schritte'][2], array_column($st['schritte'], null, 'id'), [$gs[0] => 190.0, $gs[1] => 93.0]), 'ergebnisse') === [[190.0, 200.0, 210.0], [100.0, 100.0, 110.0]], 'Grippe: gleich viel, +5 %, +10 %, aufgerundet auf 10');
foreach ([[2, ['wahl' => '2']], [3, []], [4, ['text' => 'Firma Beispiel und Apotheke am Markt']]] as [$i, $d]) Ablaeufe::erledigen($gab, '2026-12-01', $gs[$i], $d, $anna, $t0, '2026-12-11');
$st = Ablaeufe::stand($gab, '2026-12-01', '2026-12-11');
check($st['schritte'][5]['status'] === 'wartet' && $st['schritte'][5]['ab'] === '2027-08-01' && Ablaeufe::wertText($st['schritte'][2], $st['schritte'][2]['wert']) === '210 Dosen, 110 Dosen (+10 %)', 'Grippe: SSB-Rezept ab 01.08. im Folgejahr');

// Bei Bedarf: nur von Hand gestartet, mehrere offen, Patientennummer
Ablaeufe::$musterAn = false;
$eid = Ablaeufe::musterUebernehmen('eu-abkommen', '', '2026-12-23');
$eu = Ablaeufe::ablauf($eid);
$es = array_map('intval', array_column(Ablaeufe::schritte($eid), 'id'));
$t1 = (int)strtotime('2026-12-23 09:00');
check((int)$eu['aktiv'] === 1 && $eu['art'] === 'alle', 'Muster ohne Funktion ist eingeschaltet und gilt für alle');
check(Ablaeufe::durchgang($eu, '2026-12-23') === null && Ablaeufe::offeneLaeufe($eu, '2026-12-23') === [] && !array_filter(Ablaeufe::meine(0, []), fn($x) => $x['ablauf']['id'] == $eid), 'kein Durchgang ohne Start');
check(array_column(Ablaeufe::startbar(0, []), 'id') == [$eid], 'startbar für alle');
check(fehler(fn() => Ablaeufe::erledigen($eu, '2026-12-23', $es[0], [], $anna, $t1), 'gibt es nicht') && fehler(fn() => Ablaeufe::erledigen($eu, '2026-12-23-001', $es[0], [], $anna, $t1), 'gibt es nicht'), 'Abhaken legt keinen Durchgang an');
foreach (['' => 'Patientennummer eintragen', 'Max Mustermann' => 'nur Ziffern', '12 34' => 'nur Ziffern', '1234567890123' => 'nur Ziffern'] as $nr => $teil) check(fehler(fn() => Ablaeufe::starten($eu, (string)$nr, $anna, $t1), $teil), "Nummer „{$nr}“ abgelehnt");
check(fehler(fn() => Ablaeufe::starten($eu, null, $anna, $t1), 'Patientennummer') && fehler(fn() => Ablaeufe::starten($gab, '', $anna, $t1), 'von selbst'), 'ohne Nummer nicht, andere Abläufe nicht von Hand');
$k1 = Ablaeufe::starten($eu, '4711', $anna, $t1);
$k2 = Ablaeufe::starten($eu, '4712', $ben, $t1 + 5);
check([$k1, $k2] === ['2026-12-23-001', '2026-12-23-002'] && !str_contains($k1 . $k2, '471') && Ablaeufe::offeneLaeufe($eu) === [$k1, $k2], 'zwei Durchgänge am selben Tag, Nummer nicht im Schlüssel');
$doppelt = '';
try { Ablaeufe::starten($eu, '04711', $ben, $t1); } catch (InvalidArgumentException $e) { $doppelt = $e->getMessage(); }
check(str_contains($doppelt, 'schon ein Durchgang offen') && !str_contains($doppelt, '4711'), 'je Patient nur ein offener Durchgang; Meldung ohne Nummer');
Ablaeufe::erledigen($eu, $k1, $es[0], ['text' => 'Karte bis Juni gültig'], $anna, $t1 + 10);
check(Ablaeufe::vorher($eid, $es[0], $k2) === null && Ablaeufe::stand($eu, $k2, '2026-12-23')['schritte'][0]['wert'] === null && Ablaeufe::stand($eu, $k2, '2026-12-23')['bereit'], 'kein Wert eines anderen Durchgangs');
// Fristen rechnen ab dem Tag des Starts
Ablaeufe::schrittSpeichern($eid, $es[0], ['titel' => 'Nachweis prüfen', 'art' => 'haken', 'faellig_art' => 'tage', 'faellig_tage' => '2']);
check(Ablaeufe::stand($eu, $k2, '2026-12-23')['schritte'][0]['ab'] === '2026-12-25', 'Frist ab dem Start');
Ablaeufe::schrittSpeichern($eid, $es[0], ['titel' => 'Nachweis prüfen', 'art' => 'haken', 'faellig_art' => 'sofort']);
// Verwerfen löscht sofort, der Schlüssel kommt nicht wieder
$texte = fn(): string => json_encode([Speicher::pdo()->query('SELECT * FROM ablauf_laeufe')->fetchAll(), Speicher::pdo()->query('SELECT * FROM ablauf_werte')->fetchAll()], JSON_UNESCAPED_UNICODE);
Ablaeufe::verwerfen($eu, $k2);
check(!str_contains($texte(), '4712') && Ablaeufe::offeneLaeufe($eu) === [$k1] && fehler(fn() => Ablaeufe::verwerfen($eu, $k2), 'nicht mehr') && fehler(fn() => Ablaeufe::verwerfen($gab, '2026-12-01'), 'bei Bedarf'), 'verworfen und gelöscht');
$k3 = Ablaeufe::starten($eu, '4712', $ben, $t1 + 20);
check($k3 === '2026-12-23-003', 'Schlüssel eines verworfenen Durchgangs wird nicht wieder vergeben');
// Löschen nach der Frist, offene bleiben; spätere Änderung verschiebt die Frist nicht
foreach ($es as $x) Ablaeufe::erledigen($eu, $k1, $x, ['text' => 'Notiz zum Fall'], $anna, $t1 + 60);
Ablaeufe::erledigen($eu, $k1, $es[1], ['text' => 'nachgetragen'], $anna, $t1 + 5 * 86400);
check((int)Ablaeufe::lauf($eid, $k1)['fertig'] === $t1 + 60 && fehler(fn() => Ablaeufe::verwerfen($eu, $k1), 'nicht mehr'), 'abgeschlossen; Verwerfen nur für offene');
check(Ablaeufe::aufraeumen($t1 + 59 + 30 * 86400) === 0 && Ablaeufe::aufraeumen($t1 + 60 + 30 * 86400) === 1, 'nach 30 Tagen gelöscht');
check(!str_contains($texte(), '4711') && !str_contains($texte(), 'Notiz zum Fall') && Ablaeufe::offeneLaeufe($eu) === [$k3] && Ablaeufe::aufraeumen($t1 + 4000 * 86400) === 0, 'Nummer und Notizen weg, offene bleiben immer');
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM ablauf_werte w JOIN ablauf_laeufe l ON l.id = w.lauf WHERE l.ablauf = ' . $gid)->fetchColumn() === 5, 'Grippe-Ablauf wird nie aufgeräumt');
// Einstellungen des Ablaufs
$kopf = ['titel' => 'EU', 'ziel' => 'alle', 'intervall' => 'bedarf', 'mit_nummer' => '1', 'loesch_tage' => '7'];
check(Ablaeufe::speichern($eid, $kopf) === $eid && (int)Ablaeufe::ablauf($eid)['loesch_tage'] === 7 && Ablaeufe::ablauf($eid)['start'] === '', 'Frist einstellbar, kein Datum nötig');
foreach (['', '0', '366', 'x'] as $x) check(fehler(fn() => Ablaeufe::speichern($eid, ['loesch_tage' => $x] + $kopf), 'Tage'), "Frist „{$x}“ mit Patientennummer abgelehnt");
check(fehler(fn() => Ablaeufe::speichern($eid, ['intervall' => 'jahr', 'start' => '2026-01-01'] + $kopf), 'nicht mehr umstellen'), 'mit Durchgängen kein Wechsel der Wiederholung');
$oid = Ablaeufe::speichern(0, ['titel' => 'Ohne Nummer', 'ziel' => 'alle', 'intervall' => 'bedarf', 'loesch_tage' => '']);
check(fehler(fn() => Ablaeufe::starten(Ablaeufe::ablauf($oid), '', $anna, $t1), 'keine Schritte'), 'ohne Schritte kein Start');
$o1 = Ablaeufe::schrittSpeichern($oid, 0, ['titel' => 'Eins', 'art' => 'haken']);
$o2 = Ablaeufe::schrittSpeichern($oid, 0, ['titel' => 'Zwei', 'art' => 'haken']);
$ohne = Ablaeufe::ablauf($oid);
$ko = Ablaeufe::starten($ohne, '4711', $anna, $t1);
check(Ablaeufe::lauf($oid, $ko)['nummer'] === '', 'Ablauf ohne Patientennummer speichert auch keine');
Ablaeufe::erledigen($ohne, $ko, $o1, [], $anna, $t1);
Ablaeufe::schrittLoeschen($oid, $o2);
check((int)Ablaeufe::lauf($oid, $ko)['fertig'] > 0 && Ablaeufe::aufraeumen($t1 + 4000 * 86400) === 0, 'letzter offener Schritt gelöscht schließt den Durchgang ab; ohne Frist bleibt er');
Ablaeufe::starten($ohne, '', $anna, $t1);
check(fehler(fn() => Ablaeufe::schrittLoeschen($oid, $o1), 'offene Durchgänge'), 'letzter Schritt nicht löschbar, solange Durchgänge offen sind');
// Ausgeschaltet: kein Start, Verwerfen geht noch
Ablaeufe::einschalten($eid, false);
$eu = Ablaeufe::ablauf($eid);
check(fehler(fn() => Ablaeufe::starten($eu, '4713', $anna, $t1), 'ausgeschaltet') && !in_array($eid, array_column(Ablaeufe::startbar(0, []), 'id')), 'ausgeschaltet nicht startbar');
Ablaeufe::verwerfen($eu, $k3);
check(Ablaeufe::offeneLaeufe($eu) === [], 'offener Durchgang eines ausgeschalteten Ablaufs verworfen');
check((int)Speicher::pdo()->query('PRAGMA secure_delete')->fetchColumn() === 1, 'sicheres Löschen eingeschaltet');

// Aktualisierung von Fassung 14: Spalten kommen dazu, Einträge bleiben, zweiter Lauf ändert nichts
$dir2 = $dir . '/alt';
mkdir($dir2);
Speicher::zuruecksetzen();
Speicher::$data = $dir2;
Ablaeufe::$musterAn = false;
$p = Speicher::pdo();
$aid = Ablaeufe::musterUebernehmen('grippe', 'alle', '2026-12-11');
Ablaeufe::erledigen(Ablaeufe::ablauf($aid), '2026-12-01', (int)Ablaeufe::schritte($aid)[0]['id'], ['wert' => '190'], $anna, $t0, '2026-12-11');
foreach (['ablaeufe' => ['mit_nummer', 'loesch_tage', 'zuletzt'], 'ablauf_laeufe' => ['nummer', 'login', 'name']] as $t => $sp) foreach ($sp as $x) $p->exec("ALTER TABLE $t DROP COLUMN $x");
$p->prepare("INSERT OR REPLACE INTO einstellungen (name, wert) VALUES ('ablauf_muster', 'grippe')")->execute();
foreach ([14, 14] as $v) {
    Speicher::pdo()->exec("PRAGMA user_version = $v");
    $p = null;
    Speicher::zuruecksetzen();
    Ablaeufe::$musterAn = true;
    check(array_column(Ablaeufe::liste(), 'muster') === ['grippe', 'eu-abkommen', 'pflegeheim-erstkontakt', 'pflegeheim-verlauf', 'hausbesuch-team'] && (int)Speicher::pdo()->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION, 'aktualisiert, neue Muster einmal angelegt');
}
$alt = Ablaeufe::ablauf($aid);
check((float)Ablaeufe::stand($alt, '2026-12-01', '2026-12-11')['schritte'][0]['wert']['wert'] === 190.0 && $alt['start'] === '2026-12-01' && (int)$alt['mit_nummer'] === 0, 'Grippe-Ablauf unverändert');
echo "tasks ablauf: in Ordnung\n";
