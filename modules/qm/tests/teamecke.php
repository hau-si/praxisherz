<?php
declare(strict_types=1);
// Modul qm: Team-Ecke – Danke-Karten, Fragen, Schätzfrage, Ziehung, Ziel, Steckbrief, Spaßamt, Hinweise und Löschfrist. Alle Daten erfunden.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzQm\{Brett, Speicher, Teamecke};
date_default_timezone_set('Europe/Berlin');

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($teil === '' || str_contains($e->getMessage(), $teil), $msg . ' – Meldung: ' . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}
$dir = sys_get_temp_dir() . '/qm-teamecke-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Speicher::$data = $dir . '/daten';
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
$leute = [];
foreach (['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'carla' => 'Carla Muster', 'dana' => 'Dana Beispiel'] as $l => $n) $leute[] = $$l = ['login' => $l, 'name' => $n];
$pdo = Speicher::pdo();
$zahl = static fn(string $sql): int => (int)$pdo->query($sql)->fetchColumn();

// ---- Danke-Karten -----------------------------------------------------------------------------------------------------------
$k = Teamecke::danken(['an' => 'ben', 'text' => 'fürs Vertreten'], $leute, $anna);
check(Teamecke::danken(['an' => 'ben', 'text' => 'fürs Vertreten'], $leute, $anna) === $k, 'Doppelklick legt keine zweite Karte an');
wirft(static fn() => Teamecke::danken(['an' => 'anna', 'text' => 'x'], $leute, $anna), 'nicht sich selbst', 'selbst');
wirft(static fn() => Teamecke::danken(['an' => 'fremd', 'text' => 'x'], $leute, $anna), 'nur an Personen mit Zugang');
wirft(static fn() => Teamecke::danken(['an' => 'ben', 'text' => ' '], $leute, $anna), 'ohne Grund nicht');
Teamecke::danken(['an' => 'g:alle', 'text' => 'für den Umzug'], $leute, $anna);
check(Teamecke::danke()[0]['an_login'] === '' && Teamecke::danke()[0]['an_name'] === 'das ganze Team', 'Karte an alle');
$h = Teamecke::hinweise('ben', false, '/qm');
check(count($h) === 1 && $h[0]['zahl'] === 1 && !str_contains(json_encode($h), 'Vertreten') && !str_contains(json_encode($h), 'Anna'), 'Hinweis ohne Inhalt und Namen');
Teamecke::freut($k, 'carla');
check(Teamecke::hinweise('ben', false, '/qm') !== [], '„Freut mich“ nur von der beschenkten Person');
Teamecke::freut($k, 'ben');
check(Teamecke::hinweise('ben', false, '/qm') === [], 'danach kein Hinweis mehr');
wirft(static fn() => Teamecke::dankeWeg($k, 'carla', false), 'fremde Karte bleibt');

// ---- Ziehung: ein Los je Karte, Mindestzahl, einmal je Monat --------------------------------------------------------------------
$monat = date('Y-m');
check(Teamecke::mindestens(4) === 3 && Teamecke::mindestens(2) === 3 && Teamecke::mindestens(20) === 5, 'Mindestzahl je Teamgröße');
wirft(static fn() => Teamecke::ziehen(4), 'zu wenige im Lostopf', '3 verschiedene');
Teamecke::danken(['an' => 'carla', 'text' => 'a'], $leute, $anna);
Teamecke::danken(['an' => 'dana', 'text' => 'b'], $leute, $anna);
$pdo->exec("UPDATE team_danke SET angelegt = " . (int)strtotime($monat . '-10 12:00'));
check(Teamecke::lostopf($monat) === ['karten' => 3, 'personen' => 3], 'Karten an Gruppen sind kein Los');
check(Teamecke::ziehMonat(4, date('Y-m-d', (int)strtotime($monat . '-01 +1 month'))) === $monat, 'im Folgemonat lässt sich nachholen');
$name = Teamecke::ziehen(4, $monat . '-28');
check(in_array($name, ['Ben Beispiel', 'Carla Muster', 'Dana Beispiel'], true) && Teamecke::helden()[0]['monat'] === $monat, 'gezogen');
wirft(static fn() => Teamecke::ziehen(4, $monat . '-28'), 'keine zweite Ziehung', 'schon gezogen');

// ---- Spaßamt --------------------------------------------------------------------------------------------------------------------
Teamecke::amtSetzen(['login' => 'dana', 'bis' => '2026-06-30'], $leute, '2026-01-01');
check(Teamecke::leitet('dana', false, '2026-06-30') && !Teamecke::leitet('dana', false, '2026-07-01') && !Teamecke::leitet('ben', false, '2026-06-30') && Teamecke::leitet('ben', true, '2026-06-30'), 'Amt auf Zeit');
wirft(static fn() => Teamecke::amtSetzen(['login' => 'dana', 'bis' => '2025-12-31'], $leute, '2026-01-01'), 'nicht in der Vergangenheit');
Teamecke::amtSetzen(['login' => ''], $leute);
check(Teamecke::amt('2026-06-01')['login'] === '' && !Teamecke::leitet('', false), 'Amt frei');

// ---- Frage der Woche --------------------------------------------------------------------------------------------------------------
check(Teamecke::vorrat(6)[0]['monat'] == 6 && Teamecke::vorrat(3)[0]['monat'] == 0, 'was zum Monat passt, steht vorn');
wirft(static fn() => Teamecke::wocheNeu([], $dana), 'ohne Frage nicht');
$v = array_values(array_filter(Teamecke::vorrat(6), static fn(array $x): bool => $x['art'] === 'woche'))[0];
Teamecke::wocheNeu(['vorrat' => (string)$v['id']], $dana);
$f = Teamecke::aktuelle('woche');
check($f['frage'] === $v['frage'] && $zahl('SELECT COUNT(*) FROM team_vorrat WHERE verwendet > 0') === 1, 'aus dem Vorrat, dort als gestellt vermerkt');
Teamecke::antworten((int)$f['id'], 'Erste', $ben); Teamecke::antworten((int)$f['id'], 'Zweite', $ben);
check(array_column(Teamecke::aktuelle('woche')['antworten'], 'text') === ['Zweite'], 'eine Antwort je Person, die letzte gilt');
wirft(static fn() => Teamecke::antwortWeg((int)$f['id'], 'ben', 'anna', false), 'fremde Antwort bleibt');
Teamecke::wocheNeu(['frage' => 'Eigene Frage?', 'vorrat' => (string)$v['id']], $dana);
check(Teamecke::aktuelle('woche')['frage'] === 'Eigene Frage?' && count(Teamecke::fruehere()) === 1 && Teamecke::fruehere()[0]['antworten'][0]['text'] === 'Zweite', 'eigener Text geht vor, die alte Frage bleibt nachlesbar');
wirft(static fn() => Teamecke::antworten((int)$f['id'], 'Zu spät', $anna), 'beendete Frage', 'beendet');

// ---- Zahlen in deutscher Schreibweise ------------------------------------------------------------------------------------------------
foreach (['1.234' => 1234.0, '12,5' => 12.5, 'rund 2 000 Stück' => 2000.0, '1.234,5' => 1234.5, '42.195' => 42195.0, '3.5' => 3.5, '-4' => -4.0, 'keine' => null] as $s => $soll) check(Teamecke::zahl((string)$s) === $soll, "Zahl: $s");

// ---- Schätz- und Quizfrage ------------------------------------------------------------------------------------------------------------
$v = array_values(array_filter(Teamecke::vorrat(), static fn(array $x): bool => $x['loesung'] === '206'))[0];
Teamecke::ratenNeu(['vorrat' => (string)$v['id'], 'gewinn' => 'Kaffee', 'bis' => '2026-03-10'], $dana, '2026-03-01');
$f = Teamecke::aktuelle('raten');
$tipp = static fn(string $t, array $wer, string $tag = '2026-03-05') => Teamecke::antworten((int)Teamecke::aktuelle('raten')['id'], $t, $wer, $tag);
wirft(static fn() => Teamecke::ratenNeu(['frage' => 'Noch eine?', 'bis' => '2026-03-10'], $dana, '2026-03-01'), 'erst auflösen', 'auflösen');
wirft(static fn() => $tipp('viele', $ben), 'Schätzung braucht eine Zahl');
$tipp('180', $ben); $tipp('210', $carla); $tipp('300', $dana, '2026-03-10');
wirft(static fn() => $tipp('206', $anna, '2026-03-11'), 'nach der Frist', 'vorbei');
wirft(static fn() => Teamecke::antwortWeg((int)$f['id'], 'ben', 'anna', true), 'verdeckte Tipps nimmt niemand anderes weg');
check(Teamecke::hinweise('erika', true, '/qm', '2026-03-10') === [] && Teamecke::hinweise('erika', true, '/qm', '2026-03-11')[0]['titel'] === 'Schätzfrage auflösen' && Teamecke::hinweise('ben', false, '/qm', '2026-03-11') === [], 'nach der Frist erinnert Praxisherz, wer auflösen darf');
check(Teamecke::aufloesen((int)$f['id'], '1') === 'Carla Muster' && Teamecke::aktuelle('raten')['loesung'] === '206', 'am nächsten dran gewinnt; die Lösung aus dem Vorrat gilt');
check(Teamecke::aufloesen((int)$f['id'], '1') === 'Carla Muster', 'zweiter Klick ändert nichts');
Teamecke::ratenNeu(['frage' => 'Wie heißt unser Drucker?', 'art' => 'quiz', 'bis' => '2026-03-20'], $dana, '2026-03-12');
$id = (int)Teamecke::aktuelle('raten')['id'];
wirft(static fn() => $tipp('Otto', $dana, '2026-03-13'), 'wer die Lösung kennt, rät nicht mit', 'kennen');
$tipp('Ottokar', $ben, '2026-03-13'); $tipp('der OTTO!', $carla, '2026-03-13');
wirft(static fn() => Teamecke::aufloesen($id, ''), 'ohne Lösung nicht');
check(Teamecke::aufloesen($id, 'Otto') === 'Carla Muster', 'ganzes Wort zählt, Groß und Klein nicht');
Teamecke::ratenNeu(['frage' => 'Wie viele Stufen?', 'bis' => '2026-03-20'], $dana, '2026-03-12');
check(Teamecke::aufloesen((int)Teamecke::aktuelle('raten')['id'], '12') === '', 'ohne Tipps gewinnt niemand');

// ---- Vorrat ---------------------------------------------------------------------------------------------------------------------------
wirft(static fn() => Teamecke::vorratNeu(['art' => 'wissen', 'frage' => 'Wie viele?', 'loesung' => 'viele']), 'Lösung braucht eine Zahl');
Teamecke::vorratNeu(['art' => 'woche', 'frage' => 'Neu?']);
wirft(static fn() => Teamecke::vorratNeu(['art' => 'woche', 'frage' => 'neu?']), 'nicht doppelt', 'schon');

// ---- Ziel: Lesebestätigungen nur als Summe ---------------------------------------------------------------------------------------------
Teamecke::zielNeu(['titel' => 'Alles gelesen', 'belohnung' => 'Pizza', 'art' => 'lesen']);
$morgen = date('Y-m-d', (int)strtotime('+1 day'));
$b = Brett::anlegen(['titel' => 'Neu', 'bis' => $morgen, 'lesen' => '1', 'lesen_bis' => $morgen], $anna, true);
Brett::gelesen($b, $ben);
check(Teamecke::lesestand($leute) === ['soll' => 3, 'ist' => 1], 'gezählt ohne die Verfasserin');
$pdo->exec("UPDATE brett_gelesen SET am = " . (int)strtotime('+5 days'));
check(Teamecke::lesestand($leute)['ist'] === 0, 'zu spät zählt nicht');
Teamecke::zielGeschafft((int)Teamecke::ziel()['id']);
check((int)Teamecke::ziel()['geschafft'] === 0, 'ein gezähltes Ziel hakt niemand ab');

// ---- Steckbrief ---------------------------------------------------------------------------------------------------------------------------
Teamecke::steckSpeichern(['als' => 'MFA'], $ben);
$alt = Teamecke::vorher(Teamecke::steckbriefe()[0]);
Teamecke::steckSpeichern(['als' => 'MFA im Labor', 'vorher' => $alt], $ben);
wirft(static fn() => Teamecke::steckSpeichern(['als' => 'x', 'vorher' => $alt], $ben), 'zwei Geräte', 'inzwischen');
check(count(Teamecke::steckbriefe()) === 1 && Teamecke::steckbriefe()[0]['als'] === 'MFA im Labor', 'einer je Person');
wirft(static fn() => Teamecke::steckWeg('ben', 'anna', false), 'fremder Steckbrief bleibt');

// ---- Löschfrist --------------------------------------------------------------------------------------------------------------------------------
$alles = 'SELECT (SELECT COUNT(*) FROM team_danke) + (SELECT COUNT(*) FROM team_fragen) + (SELECT COUNT(*) FROM team_antworten) + (SELECT COUNT(*) FROM team_held) + (SELECT COUNT(*) FROM team_ziele) + (SELECT COUNT(*) FROM team_steck)';
$vorher = $zahl($alles); $vorrat = $zahl('SELECT COUNT(*) FROM team_vorrat');
Teamecke::aufraeumen((int)strtotime($monat . '-01 +1 month'));
check($zahl($alles) === $vorher, 'vor der Frist bleibt alles');
Teamecke::aufraeumen((int)strtotime('+1 year +40 days'));
check($zahl($alles) === 0 && $zahl('SELECT COUNT(*) FROM team_vorrat') === $vorrat, 'nach der Frist ist alles weg, der Vorrat bleibt');
echo "Team-Ecke: ok\n";
