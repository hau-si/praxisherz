<?php
declare(strict_types=1);
// Fragebögen und Scores von der KI entwerfen lassen: Prüfung der Antwort, ausgeschaltet speichern, nichts ohne Übernehmen.
require dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzFragebogen\{Boegen, KiEntwurf, Scores, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-ki-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Speicher::$data = $dir;
Scores::$musterOrdner = '';
register_shutdown_function(static function () use ($dir): void { foreach (glob("$dir/*") ?: [] as $f) @unlink($f); @rmdir($dir); });
$k = new PraxisherzModul('fragebogen', ['X' => '1'], "$dir/verb", "$dir/schl");
$wer = 'anna';

$antwortBogen = "Hier ist der Bogen:\n```json\n" . json_encode(['titel' => 'Reiseimpfung', 'kurz' => 'Vor der Reiseberatung', 'einleitung' => 'Bitte beantworten Sie die Fragen.',
    'bausteine' => [['typ' => 'text', 'frage' => 'Wohin reisen Sie?', 'pflicht' => true], ['typ' => 'auswahl', 'frage' => 'Wie lange?', 'optionen' => ['bis 2 Wochen', 'länger']],
        ['typ' => 'unterschrift', 'frage' => 'Unterschrift'], ['typ' => 'janein', 'frage' => 'Haben Sie Allergien?']]], JSON_UNESCAPED_UNICODE) . "\n```";
$antwortScore = json_encode(['titel' => 'Beispiel-Score', 'kurz' => 'Zum Test', 'hinweis' => 'Nur ein Beispiel.', 'verfasser' => 'Jemand', 'kategorien' => ['Test'],
    'felder' => [['id' => 'fieber', 'typ' => 'janein', 'frage' => 'Fieber', 'punkte' => 2, 'punkte_nein' => 0], ['id' => 'puls', 'typ' => 'zahl', 'frage' => 'Puls', 'einheit' => '/min', 'min' => 20, 'max' => 250]],
    'ergebnisse' => [['id' => 'punkte', 'titel' => 'Punkte', 'formel' => 'summe + wenn(puls > 100; 1; 0)', 'einheit' => 'Punkte', 'stellen' => 0, 'stufen' => [['ab' => 0, 'text' => 'niedrig', 'art' => 'ok'], ['ab' => 2, 'text' => 'erhöht', 'art' => 'warn']]]],
    'ausgabe' => '{{titel}}: {{ergebnis}} – {{stufe}}'], JSON_UNESCAPED_UNICODE);
$gesendet = [];
PraxisherzModul::$kiNachbau = function (array $a) use (&$gesendet, &$naechste): string { $gesendet[] = $a; return $naechste; };
$verb = "$dir/verb"; @mkdir($verb, 0700);
file_put_contents("$verb/fragebogen.json", json_encode(['ki' => ['anbieter' => [['id' => 'aaaaaaaa', 'name' => 'Praxis-KI', 'art' => 'lokal', 'extern' => false, 'modell' => 'm', 'bereit' => true],
    ['id' => 'bbbbbbbb', 'name' => 'Wolke', 'art' => 'openai', 'extern' => true, 'modell' => 'm', 'bereit' => true]]]]));
$an = $k->kiAnbieter();
if (count($an) !== 2) { echo "Fragebogen-KI: Anbieterliste der Testumgebung passt nicht – übersprungen wäre falsch.\n"; check(false, 'Anbieter der Testumgebung: ' . json_encode($an)); }
$bogen = fn(array $in) => PraxisherzKiEntwurf::anfrage($k, $in, KiEntwurf::BOGEN, [KiEntwurf::class, 'bogen'], fn(array $e): string => '/vorlagen?id=' . KiEntwurf::bogenSpeichern($e, $wer));
$score = fn(array $in) => PraxisherzKiEntwurf::anfrage($k, $in, KiEntwurf::SCORE, [KiEntwurf::class, 'score'], fn(array $e): string => '/vorlagen?score=' . KiEntwurf::scoreSpeichern($e, $wer));
$wirft = function (callable $f, string $teil, string $msg): void { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { check(str_contains($e->getMessage(), $teil), "$msg: " . $e->getMessage()); return; } check(false, $msg); };

check(count($bogen(['aktion' => 'anbieter'])['anbieter']) === 2, 'Anbieter zur Auswahl');
$wirft(fn() => $bogen(['aktion' => 'start', 'beschreibung' => 'x', 'anbieter' => 'aaaaaaaa']), 'beschreiben', 'zu kurze Beschreibung');
$wirft(fn() => $bogen(['aktion' => 'start', 'beschreibung' => 'Bogen zur Reiseimpfung', 'anbieter' => 'bbbbbbbb']), 'externen', 'extern nur mit Zustimmung');
$vorher = count(Boegen::alle());
$naechste = $antwortBogen;
$job = $bogen(['aktion' => 'start', 'beschreibung' => 'Bogen zur Reiseimpfung', 'anbieter' => 'aaaaaaaa'])['job'];
check($gesendet[0]['json'] === true && str_contains($gesendet[0]['text'], 'Reiseimpfung') && str_contains($gesendet[0]['anweisung'], 'Fragebogen'), 'Auftrag an die KI');
$e = $bogen(['aktion' => 'stand', 'job' => $job]);
check($e['titel'] === 'Reiseimpfung' && count($e['vorschau']) === 3 && str_contains($e['vorschau'][1][1], 'bis 2 Wochen'), 'Vorschau ohne die Unterschrift: ' . json_encode($e['vorschau'], JSON_UNESCAPED_UNICODE));
check(count(Boegen::alle()) === $vorher, 'vor dem Übernehmen ist nichts gespeichert');
$naechste = str_replace('Wohin reisen Sie?', 'Reiseziel?', $antwortBogen);
$job = $bogen(['aktion' => 'start', 'beschreibung' => 'Bogen zur Reiseimpfung', 'anbieter' => 'aaaaaaaa', 'vorher' => $e['entwurf'], 'wunsch' => 'kürzer'])['job'];
check(str_contains(end($gesendet)['text'], 'Änderungswunsch') && str_contains(end($gesendet)['text'], 'kürzer'), 'Nachbessern schickt Entwurf und Wunsch');
$e = $bogen(['aktion' => 'stand', 'job' => $job]);
$url = $bogen(['aktion' => 'uebernehmen', 'entwurf' => $e['entwurf']])['url'];
$neu = Boegen::eins((int)substr($url, strrpos($url, '=') + 1));
check($neu !== null && !(int)$neu['aktiv'] && $neu['titel'] === 'Reiseimpfung' && $neu['daten']['bausteine'][0]['frage'] === 'Reiseziel?', 'Entwurf ausgeschaltet gespeichert');
$naechste = 'Das kann ich nicht.';
$job = $bogen(['aktion' => 'start', 'beschreibung' => 'Bogen zur Reiseimpfung', 'anbieter' => 'aaaaaaaa'])['job'];
$wirft(fn() => $bogen(['aktion' => 'stand', 'job' => $job]), 'keinen brauchbaren Entwurf', 'Antwort ohne JSON');
$wirft(fn() => $bogen(['aktion' => 'uebernehmen', 'entwurf' => ['titel' => 'X', 'kurz' => '', 'daten' => ['bausteine' => [['typ' => 'boese', 'frage' => 'x']]]]]), '', 'gefälschter Entwurf wird geprüft');

$naechste = $antwortScore;
$job = $score(['aktion' => 'start', 'beschreibung' => 'Beispiel-Score mit Fieber und Puls', 'anbieter' => 'aaaaaaaa'])['job'];
$s = $score(['aktion' => 'stand', 'job' => $job]);
check(str_contains(end($s['vorschau'])[0], 'summe + wenn(puls > 100; 1; 0)') && $s['entwurf']['daten']['verfasser'] === '' && str_contains($s['entwurf']['daten']['hinweis'], 'ohne Gewähr'), 'Score geprüft, ohne Verfasser, mit Hinweis');
$url = $score(['aktion' => 'uebernehmen', 'entwurf' => $s['entwurf']])['url'];
$sc = Scores::eins((int)substr($url, strrpos($url, '=') + 1));
check($sc !== null && !(int)$sc['aktiv'], 'Score ausgeschaltet gespeichert');
$naechste = str_replace('wenn(puls > 100; 1; 0)', 'wenn(puls > 100, 1, 0)', $antwortScore);
$job = $score(['aktion' => 'start', 'beschreibung' => 'Beispiel-Score mit Fieber und Puls', 'anbieter' => 'aaaaaaaa'])['job'];
$wirft(fn() => $score(['aktion' => 'stand', 'job' => $job]), 'keinen brauchbaren Entwurf', 'falsche Formel wird abgelehnt');
check(mb_strlen(KiEntwurf::BOGEN) < 8000 && mb_strlen(KiEntwurf::SCORE) < 8000, 'Anweisungen passen in einen Auftrag');
echo "Fragebogen-KI-Tests grün.\n";
