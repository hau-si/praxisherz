<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: „Gehen“ vergessen oder ein ganzer Tag ohne Zeit – Vorschlag aus dem veröffentlichten Dienstplan, ein Tipp trägt ihn ein (src/Stempelluecken.php).
// Freigabe, Protokoll, Kette und Monatsabschluss gelten wie von Hand. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzPersonal\{Abschluss, Ansicht, ZeitAnsicht, Dienst, Kette, Personal, Speicher, Stempelluecken, Urlaub, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/personal-luecken-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
$chef = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$wer = ['login' => 'anna', 'name' => 'Anna Muster'];
$id = Personal::speichern(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'geburt' => '1990-05-17', 'eintritt' => '2020-03-01', 'berufsjahre_ab' => '2015-02-01'], ['anna'], $chef);
Personal::vertragSpeichern($id, 0, ['ab' => '2020-03-01', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'tarif', 'gruppe' => '2', 'sonder' => 'tarif'], $chef);
$m = Personal::mitarbeiter($id);
$jetzt = static function (string $wann): void { Zeiten::$jetzt = (int)strtotime($wann); };
$dienst = static function (string $tag, string $von, string $bis, array $mehr = []) use ($m): int { return Dienst::speichern(0, $m, $mehr + ['datum' => $tag, 'von' => $von, 'bis' => $bis, 'pause' => '0']); };
$eines = static fn(): array => Stempelluecken::offene($m)[0] ?? [];
$zahl = static fn(string $t): int => (int)Speicher::pdo()->query("SELECT COUNT(*) FROM $t")->fetchColumn();

// Woche ab Montag, 7.12.2026: Dienst Montag bis Donnerstag 8–17 Uhr mit Pause 12–13 Uhr, Dienstag geteilt
$jetzt('2026-12-07 08:01');
$dienst('2026-12-07', '8:00', '17:00', ['p1von' => '12:00', 'p1bis' => '13:00']);
$dienst('2026-12-08', '8:00', '12:00'); $dienst('2026-12-08', '14:30', '18:00');
$dienst('2026-12-09', '8:00', '17:00', ['p1von' => '12:00', 'p1bis' => '13:00']);
$dienst('2026-12-10', '8:00', '17:00');
Zeiten::stempeln($m, 'kommt');
$jetzt('2026-12-07 12:02'); Zeiten::stempeln($m, 'pause');
$jetzt('2026-12-07 12:40'); Zeiten::stempeln($m, 'weiter');
check(Stempelluecken::offene($m) === [], 'läuft noch: keine Frage');

// ---- Gestern nicht ausgestempelt -----------------------------------------------------------------------------------------------
$jetzt('2026-12-08 07:55');
$l = $eines();
check($l['art'] === 'geht' && $l['geht'] === '' && Stempelluecken::text($l) === 'Gestern nicht ausgestempelt (gekommen 08:01).', 'nicht veröffentlichter Plan: kein Vorschlag');
Dienst::veroeffentlichen('2026-12-07', $chef);
$l = $eines();
check(Stempelluecken::text($l) === 'Gestern nicht ausgestempelt (gekommen 08:01), Dienstende war 17:00.' && Stempelluecken::knopf($l) === '17:00 stimmt' && $l['pausen'] === '12:02-12:40', 'Vorschlag aus dem Dienstplan: ' . json_encode($l, JSON_UNESCAPED_UNICODE));
Zeiten::stempeln($m, 'kommt');
check(count(Stempelluecken::offene($m)) === 1 && Zeiten::stand($id)['vergessen'] === null, 'bleibt stehen, wenn man heute schon gestempelt hat');
$vorher = $zahl('zeit_aenderungen');
check(fehler(static fn() => Stempelluecken::bestaetigen($m, str_replace(':', 'x', $l['schluessel']), $wer, false), 'inzwischen geändert') && $zahl('zeit_aenderungen') === $vorher, 'anderer Schlüssel: nichts eingetragen');
check(Stempelluecken::bestaetigen($m, $l['schluessel'], $wer, false) === 'Gestern: Gehen 17:00 eingetragen.', 'ein Tipp');
$e = Zeiten::eintrag($l['id']);
$p = Speicher::pdo()->query('SELECT * FROM zeit_aenderungen ORDER BY id DESC LIMIT 1')->fetch();
check(Zeiten::uhr($e['geht']) === '17:00' && Zeiten::fassung($e) === '08:01–17:00, Pause 12:02–12:40' && $p['art'] === 'aendern' && $p['name'] === 'Anna Muster' && $p['grund'] === 'Gehen vergessen, Zeit laut Dienstplan bestätigt', 'eingetragen mit Grund im Protokoll: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
check(Stempelluecken::offene($m) === [] && fehler(static fn() => Stempelluecken::bestaetigen($m, $l['schluessel'], $wer, false), 'inzwischen geändert'), 'zweiter Tipp trägt nichts doppelt ein');

// ---- Geteilter Dienst: mittags vergessen, nachmittags gestempelt ------------------------------------------------------------------------
$jetzt('2026-12-09 04:00');
Speicher::pdo()->exec("INSERT INTO zeiten (mitarbeiter, tag, kommt, geht, kommt_roh, quelle, erstellt) VALUES ($id, '2026-12-08', " . strtotime('2026-12-08 14:28') . ', ' . strtotime('2026-12-08 18:05') . ', 1, \'klick\', 1)');
$l = $eines();
check($l['art'] === 'geht' && $l['geht'] === '12:00', 'nicht in die Anwesenheit am Nachmittag hinein: ' . json_encode($l));
// Freigabe nötig: Antrag statt Eintrag, danach keine Frage mehr
Speicher::einstellen('zeit_frei', 'nie');
check(str_starts_with(Stempelluecken::bestaetigen($m, $l['schluessel'], $wer, false), 'Gestern: Gehen 12:00 beantragt.') && Zeiten::eintrag($l['id'])['geht'] === 0 && count(Zeiten::antraegeOffen()) === 1 && Stempelluecken::offene($m) === [], 'mit Freigabe: beantragt');
Zeiten::antragEntscheiden((int)Zeiten::antraegeOffen()[0]['id'], true, $chef);
check(Zeiten::uhr(Zeiten::eintrag($l['id'])['geht']) === '12:00', 'freigegeben');
Speicher::einstellen('zeit_frei', 'woche');

// ---- Ganzer Tag fehlt -------------------------------------------------------------------------------------------------------------
$jetzt('2026-12-10 07:50');
$l = $eines();
check($l['art'] === 'tag' && Stempelluecken::text($l) === 'Gestern keine Arbeitszeit gestempelt, Dienst war 08:00–17:00 (Pause 12:00–13:00).' && Stempelluecken::knopf($l) === '08:00–17:00 stimmt', 'ganzer Tag: ' . json_encode($l, JSON_UNESCAPED_UNICODE));
Dienst::speichern((int)Dienst::amTag($id, '2026-12-09')[0]['id'], $m, ['datum' => '2026-12-09', 'von' => '8:00', 'bis' => '16:00', 'pause' => '0', 'p1von' => '12:00', 'p1bis' => '13:00']);
check(fehler(static fn() => Stempelluecken::bestaetigen($m, $l['schluessel'], $wer, false), 'inzwischen geändert') && Zeiten::eintraege($id, '2026-12-09', '2026-12-09') === [], 'Plan inzwischen geändert: Der alte Knopf trägt nichts ein');
check(Stempelluecken::bestaetigen($m, $eines()['schluessel'], $wer, false) === 'Gestern: 08:00–16:00 eingetragen.' && Zeiten::fassung(Zeiten::eintraege($id, '2026-12-09', '2026-12-09')[0]) === '08:00–16:00, Pause 12:00–13:00', 'nachgetragen');
// Freitag laut veröffentlichtem Plan frei; ohne Plan entscheidet der Vertrag; mit Abwesenheit keine Frage
$jetzt('2026-12-16 08:00');
$tage = array_column(Stempelluecken::offene($m), 'geht', 'tag');
check($tage === ['2026-12-15' => '', '2026-12-14' => '', '2026-12-10' => '17:00'], 'Freitag stand kein Dienst im Plan, Montag und Dienstag ohne Plan: ' . json_encode($tage));
Urlaub::beantragen($m, ['art' => 'urlaub', 'von' => '2026-12-14', 'bis' => '2026-12-15'], $chef, true);
check(array_column(Stempelluecken::offene($m), 'tag') === ['2026-12-10'], 'eingetragene Abwesenheit: keine Frage');
Speicher::einstellen('zeit_selbst', '0');
check(Stempelluecken::offene($m) === [] && count(Stempelluecken::offene($m, true)) === 1, 'ohne eigene Korrekturen: Die Praxisleitung trägt ein');
Speicher::einstellen('zeit_selbst', '1');
$jetzt('2027-01-05 08:00');
check(min(array_column(Stempelluecken::offene($m), 'tag')) >= '2026-12-22', 'ganze Tage nur zwei Wochen zurück');
// ---- Was der Vorschlag nicht weiß: kein Knopf „stimmt“, sonst ginge die Pause still verloren ----------------------------------------------
$jetzt('2027-01-11 08:00'); Zeiten::stempeln($m, 'kommt');
$jetzt('2027-01-11 12:05'); Zeiten::stempeln($m, 'pause');
$dienst('2027-01-11', '8:00', '17:00'); $dienst('2027-01-12', '8:00', '17:00', ['pause' => '60']); $dienst('2027-01-13', '8:00', '17:00', ['pause' => '30']);
Dienst::veroeffentlichen('2027-01-11', $chef);
$jetzt('2027-01-12 07:55');
$l = $eines();
check(Stempelluecken::text($l) === 'Gestern nicht ausgestempelt (gekommen 08:00), Dienstende war 17:00. Die Pause ab 12:05 wurde nicht beendet.' && !Stempelluecken::tippbar($l), 'Pause ohne Ende: ' . json_encode($l, JSON_UNESCAPED_UNICODE));
check(fehler(static fn() => Stempelluecken::bestaetigen($m, $l['schluessel'], $wer, false), 'inzwischen geändert') && Zeiten::eintrag($l['id'])['geht'] === 0, 'auch von Hand geschickt nicht');
Ansicht::$r = array_fill_keys(array_keys(Ansicht::$r), false) + Ansicht::$r;
$o = ZeitAnsicht::luecken($m);
check(!str_contains($o, ' stimmt</button>') && str_contains($o, 'name="pausen" value="12:05-"') && str_contains($o, 'value="17:00"') && str_contains($o, 'Zeit eintragen</summary>') && !str_contains($o, 'type="hidden" name="pausen"'), 'Formular nennt den Beginn der Pause: ' . $o);
check(fehler(static fn() => Zeiten::aendern($l['id'], ['kommt' => '08:00', 'geht' => '17:00', 'pausen' => '12:05-', 'grund' => 'Gehen vergessen'], $wer, false, $id), '12:00-12:30'), 'ohne Ende der Pause ein Hinweis statt einer falschen Zeit');
Zeiten::aendern($l['id'], ['kommt' => '08:00', 'geht' => '17:00', 'pausen' => '12:05-12:50', 'grund' => 'Gehen vergessen'], $wer, false, $id);
$jetzt('2027-01-14 07:55');
$alle = array_column(Stempelluecken::offene($m), null, 'tag');
check(str_ends_with(Stempelluecken::text($alle['2027-01-12']), 'Im Dienstplan stehen 60 Min. Pause ohne Uhrzeit.') && !Stempelluecken::tippbar($alle['2027-01-12']) && Stempelluecken::tippbar($alle['2027-01-13']), 'mehr Pause im Plan, als von selbst abgezogen wird: ' . json_encode($alle, JSON_UNESCAPED_UNICODE));
// ---- Praxis zu (Schließtag oder Feiertag): keine Frage nach einem ganzen Tag, auch wenn der Dienst noch im Plan steht
$dienst('2027-01-14', '8:00', '17:00'); $dienst('2027-01-15', '8:00', '17:00');
$jetzt('2027-01-16 08:00');
check(isset(array_column(Stempelluecken::offene($m), null, 'tag')['2027-01-14']), 'offen wie sonst');
Speicher::pdo()->exec("INSERT OR IGNORE INTO praxistage (datum, art, name) VALUES ('2027-01-14', 'zu', ''), ('2027-01-15', 'feiertag', 'Erfundener Feiertag')"); Urlaub::vergessen();
$tage = array_column(Stempelluecken::offene($m), 'tag');
check(!in_array('2027-01-14', $tage, true) && !in_array('2027-01-15', $tage, true) && in_array('2027-01-13', $tage, true), 'geschlossene Praxis: ' . json_encode($tage));
$k = Kette::pruefen('zeit_aenderungen');
check($k['fehler'] === 0 || $k['fehler'] === [], 'Kette gültig: ' . json_encode($k));
echo "personal: Vergessene Abmeldung in Ordnung\n";
