<?php
declare(strict_types=1);
// Telefonieren direkt im Agent (AgentTelefon): einschalten am Rechner selbst, Grenzen, Tischtelefon geht vor, entfernen. Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
$dir = sys_get_temp_dir() . '/tf-at-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ap'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/ap"]]));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
putenv("PRAXISHERZ_DATEN=$dir/daten"); putenv('PRAXISHERZ_ASTERISK=/bin/false'); putenv('PRAXISHERZ_PROGRAMM=' . dirname(__DIR__));
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{AgentTelefon, Anlage, Anrufe, PcTelefon};
$modul = static fn(?string $pc, bool $erkannt = true, string $name = 'Büro'): PraxisherzModul => new PraxisherzModul('telefon', $pc === null ? [] : ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => $pc, 'name' => $name, 'online' => true, 'erkannt' => $erkannt]))], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $modul(null);
$fehler = static function (callable $f): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } return ''; };
$frag = static fn(string $pc, string $was, array $mehr = [], ?int $jetzt = null): array => AgentTelefon::antwort($modul($pc), ['action' => $was] + $mehr, $jetzt);
$basis = static fn(array $telefone = [], array $pcs = []) => file_put_contents("$dir/ap/pc-telefon.json", json_encode(['format' => 1, 'telefone' => (object)$telefone] + ($pcs ? ['pc_telefone' => $pcs] : [])));
$k = $modul(null);
$basis();
Anlage::speichern(['leitungen' => [['id' => 'l1', 'name' => 'Test', 'anbieter' => 'andere', 'benutzer' => '4930123456', 'passwort' => $k->verschluesseln('nurtest', 'leitung'), 'domain' => 'sip.example.invalid']],
    'telefon' => ['leitung_ein' => 'l1', 'nummer_ein' => '4930123456'], 'netz' => ['lokal' => '192.0.2.0/24'],
    'nebenstellen' => [['nummer' => '201', 'name' => 'Empfang', 'passwort' => $k->verschluesseln(str_repeat('A', 24), 'nebenstelle'), 'warteschlange' => true]]] + Anlage::laden(), $k);
[$f1, $f2] = [str_repeat('a', 32), str_repeat('b', 32)];

// Nur ein von der Basis erkannter Rechner; eine Kennung im Körper zählt nicht
check($fehler(static fn() => AgentTelefon::antwort($modul(null), ['action' => 'stand', 'arbeitsplatz' => 'pc-a'])) !== '' && $fehler(static fn() => AgentTelefon::antwort($modul('pc-a', false), ['action' => 'stand'])) !== '', 'nur erkannt');
$s = $frag('pc-a', 'stand');
check($s['moeglich'] && !$s['eingeschaltet'] && !isset($s['tisch']) && count(Anlage::laden()['nebenstellen']) === 1, 'Stand legt nichts an');
$z = $frag('pc-a', 'einschalten', ['fenster' => $f1, 'arbeitsplatz' => 'pc-x']);
check($z['ok'] && $z['nummer'] === '202' && strlen($z['passwort']) >= 16 && $z['name'] === 'Büro' && array_keys(AgentTelefon::rechner()) === ['pc-a'], 'eingeschaltet: ' . json_encode(array_diff_key($z, ['passwort' => 1])));
check(!str_contains((string)file_get_contents("$dir/daten/pc-selbst.json"), $z['passwort']) && (fileperms("$dir/daten/pc-selbst.json") & 0777) === 0600, 'kein Passwort in der Merkdatei');
check(PcTelefon::amAgent('202') && $frag('pc-a', 'da', ['fenster' => $f1])['gilt'] && !$frag('pc-a', 'da', ['fenster' => $f2])['gilt'], 'Lebenszeichen');
check(($frag('pc-a', 'einschalten', ['fenster' => $f2])['belegt'] ?? false) === true && isset($frag('pc-a', 'einschalten', ['fenster' => $f2, 'uebernehmen' => true])['passwort']), 'nur ein Telefon je Rechner, übernehmen geht');
check((Anrufe::basisTelefone()['pc-a'] ?? '') === '202' && Anrufe::telefonVonPc('pc-a') === '202', 'zählt als Telefon des Rechners');
Anrufe::telefoneMelden(Anlage::laden());
check(str_contains((string)file_get_contents("$dir/ap/telefone.json"), '"pc":"pc-a"'), 'der Basis gemeldet (Zugang zum WebSocket)');
// Über den Starter-Schlüssel (kennt jeder PC) lässt sich am Rechner nie ein Gespräch öffnen
check(str_contains($fehler(static fn() => Anrufe::telLink(Anlage::laden(), ['nummer' => '030 1234567', 'arbeitsplatz' => 'pc-a'], 'praxisherz.example.org')), 'am Symbol'), 'kein Wählen von anderen PCs aus');
check($frag('pc-a', 'aus', ['fenster' => $f2])['ok'] && !PcTelefon::amAgent('202') && count(Anlage::laden()['nebenstellen']) === 2, 'aus: Nebenstelle bleibt');
// Tischtelefon am Platz: Vorgabe bleibt das Tischtelefon; der Rechner bekommt eine eigene Nebenstelle daneben (Feld tisch, neues Passwort)
$basis(['pc-a' => '201']);
$s = $frag('pc-a', 'stand');
check($s['moeglich'] && $s['tisch']['nummer'] === '201' && Anrufe::telefonVonPc('pc-a') === '201', 'Tischtelefon ist die Vorgabe');
$neu = $frag('pc-a', 'einschalten', ['fenster' => $f1]);
$eigen = PcTelefon::nebenstellen(Anlage::laden())['pc-a'];
check($eigen['tisch'] === '201' && $eigen['nummer'] === $neu['nummer'] && $neu['passwort'] !== $z['passwort'] && $eigen['warteschlange'] === true, 'eigene Nebenstelle neben dem Tischtelefon');
check(Anrufe::telefonVonPc('pc-a') === $neu['nummer'] && PcTelefon::fuerAnruf(Anlage::laden(), 'pc-a') !== null && PcTelefon::hier($modul('pc-a'), Anlage::laden()) === null, 'gewählt: der Rechner ist das Telefon, das Telefonfenster bedient weiter das Tischtelefon');
$frag('pc-a', 'aus', ['fenster' => $f1]);
check(Anrufe::telefonVonPc('pc-a') === '201' && PcTelefon::fuerAnruf(Anlage::laden(), 'pc-a') === null, 'abgewählt: wieder das Tischtelefon');
$basis([], ['pc-m' => 'Mac']);
check(isset($frag('pc-m', 'einschalten', ['fenster' => $f1])['passwort']) && !isset(AgentTelefon::rechner()['pc-m']), 'vom Admin festgelegt: kein eigener Eintrag');
// Entfernen durch den Admin: Nebenstelle weg, der Agent erfährt es
Anlage::speichern(PcTelefon::ohneSelbst($k, 'pc-a'), $k);
$d = $frag('pc-a', 'da', ['fenster' => $f1]);
check(!$d['gilt'] && !$d['eingeschaltet'] && AgentTelefon::rechner() === [] && $fehler(static fn() => AgentTelefon::entfernen('pc-a')) !== '', 'entfernt');
// Höchstens zehn neue je Stunde
$t = time();
for ($i = 1; $i <= 9; $i++) $frag("pc-n$i", 'einschalten', ['fenster' => $f1], $t);
check(str_contains($fehler(static fn() => $frag('pc-n10', 'einschalten', ['fenster' => $f1], $t)), 'viele Rechner') && isset($frag('pc-n10', 'einschalten', ['fenster' => $f1], $t + 3700)['nummer']), 'Grenze je Stunde');
$frag('pc-n10', 'einschalten', ['fenster' => $f1], $t + 95 * 86400);
$frag('pc-neu', 'einschalten', ['fenster' => $f1], $t + 95 * 86400);
check(array_keys(AgentTelefon::rechner()) === ['pc-n10', 'pc-neu'], 'nach 90 Tagen ohne Nutzung weg: ' . json_encode(array_keys(AgentTelefon::rechner())));
echo "agent-telefon.php: alles in Ordnung\n";
