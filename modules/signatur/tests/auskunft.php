<?php
declare(strict_types=1);
// „Wer darf Auskunft bekommen?“ am Unterschriftenpad (src/Auskunftsauftrag.php): Auftrag aus dem Verzeichnis der Basis, Vorgang, PDF zurück ins Verzeichnis
// und in die Akte. Nur erfundene Daten. Läuft aus signatur.php in einem eigenen Prozess (eigenes Verzeichnis der Patienten).
$root = dirname(__DIR__, 3);
require $root . '/core/php/modul/Praxisherz.php';
require $root . '/core/php/Verzeichnis.php';
require $root . '/core/php/Bereiche.php';
require $root . '/core/php/Auskunft.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use Praxisherz\Core\{Auskunft, Verzeichnis};
use PraxisherzSignatur\{Ablage, Ansicht, Auskunftsauftrag, Daten, Fhir, Seite, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $wort, string $msg): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $wort), "$msg: " . $e->getMessage()); return; } check(false, "$msg: kein Fehler"); }

$dir = sys_get_temp_dir() . '/sg-auskunft-' . bin2hex(random_bytes(4));
foreach (['', '/daten', '/daten/unterschriften', '/patienten', '/meldungen', '/verb', '/key', '/platz'] as $o) mkdir($dir . $o, 0700);
register_shutdown_function(static function () use ($dir): void {
    Speicher::zuruecksetzen(); Verzeichnis::zuruecksetzen();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    rmdir($dir);
});
Speicher::$data = "$dir/daten";
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
Auskunft::$ordner = "$dir/platz";
file_put_contents("$dir/key/signatur.key", str_repeat('ab', 32));
file_put_contents("$dir/verb/signatur.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/platz"]]));
$k = new PraxisherzModul('signatur', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla'], "$dir/verb", "$dir/key");
$basis = static function (callable $f) use ($dir): mixed {
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$meldungen = "$dir/meldungen"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    $o = $f(); Verzeichnis::zuruecksetzen();
    return $o;
};
Verzeichnis::$besitzerVon = static fn(): string => 'signatur';
$rid = $basis(static fn() => Verzeichnis::speichern(0, ['nummer' => '77', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1940-04-01'], 'patient', 'Test'));
$aid = $basis(static fn() => Verzeichnis::auskunftSpeichern($rid, 0, ['name' => 'Anna Beispiel', 'art' => 'ehe', 'art_text' => 'Ehefrau', 'telefon' => '0170 1112223', 'umfang' => 'termine', 'bis' => '31.12.2099'], 'Carla'));

// Umstellung von Fassung 26: Muster einmal dazu, eine gelöschte Vorlage kommt nicht wieder
$muster = static fn(): array => array_values(array_filter(Seite::vorlagen(), static fn(array $v): bool => $v['art'] === 'auskunft'));
check(count($muster()) === 1 && $muster()[0]['titel'] === 'Auskunft an Angehörige (Muster)', 'neue Installation mit Muster');
Speicher::pdo()->exec("DELETE FROM vorlagen WHERE art = 'auskunft'"); Speicher::pdo()->exec('PRAGMA user_version = 26'); Speicher::zuruecksetzen();
check(count($muster()) === 1, 'Umstellung legt das Muster an');
Speicher::zuruecksetzen(); check(count($muster()) === 1, 'nur einmal');
check(!str_contains(Ansicht::seite('/', 'x', [], Seite::vorlagen(), true, true, '', '', null, null, [], null, ''), 'Auskunft an Angehörige (Muster)'), 'nicht in der Auswahl für Patienten');

// Angebot an die Basis: nur mit Pad und eingeschalteter Vorlage
$stand = static function () use ($k): bool { Daten::melden($k); return Auskunft::padDa(); };
check(!$stand(), 'ohne Pad kein Angebot');
Seite::padSpeichern(['id' => 0, 'name' => 'Pad Anmeldung', 'arbeitsplatz' => '', 'adresse' => '192.0.2.10', 'port' => '1002', 'aktiv' => '1']);
check($stand(), 'mit Pad');
Speicher::pdo()->exec("UPDATE vorlagen SET aktiv = 0 WHERE art = 'auskunft'");
check(!$stand(), 'Vorlage aus: kein Angebot');
Speicher::pdo()->exec("UPDATE vorlagen SET aktiv = 1 WHERE art = 'auskunft'");
check($stand(), 'Vorlage wieder an');

// Auftrag einlösen: fester Text mit Person, Verhältnis, Umfang, Gültigkeit; Vorgang ist nicht unterschrieben
$auftrag = static fn(): string => $basis(static fn(): string => Auskunft::padAuftrag($rid, $aid, 'Carla'));
$kenn = $auftrag();
[$vid] = Auskunftsauftrag::einloesen($k, $kenn);
$v = Seite::vorgang($vid);
check($v['quelle'] === 'auskunft' && $v['quelle_ref'] === $kenn && $v['patient'] === 'Max Mustermann' && $v['nummer'] === '77' && $v['geburtsdatum'] === '01.04.1940' && $v['unterschrieben'] === 0 && $v['status'] !== 'unterschrieben', 'Vorgang: ' . json_encode($v, JSON_UNESCAPED_UNICODE));
foreach (['Max Mustermann', 'Anna Beispiel', 'Ehefrau', 'nur Termine und Rezepte, keine Befunde', 'bis 31.12.2099', 'jederzeit', 'widerrufen'] as $w) check(str_contains($v['text'], $w), "Text nennt „{$w}“");
check(!str_contains($v['text'], '{{') && !str_contains($v['text'], '0170'), 'keine Platzhalter, keine Telefonnummer');
check(!is_file("$dir/platz/auskunft-$kenn.json"), 'Auftrag verbraucht');
check(Auskunftsauftrag::einloesen($k, $kenn) === [$vid, ''] && (int)Speicher::pdo()->query("SELECT COUNT(*) FROM vorgaenge WHERE quelle = 'auskunft'")->fetchColumn() === 1, 'Seite neu geladen: derselbe Vorgang, kein Fehler, kein zweiter');
wirft(static fn() => Auskunftsauftrag::einloesen($k, '0123456789abcdef'), 'nicht (mehr)', 'geratene Kennung');
foreach (['../../etc/passwd', '', str_repeat('g', 16), $kenn . "\n"] as $x) wirft(static fn() => Auskunftsauftrag::einloesen($k, $x), 'Ungültig', 'falsche Kennung');
$k2 = $auftrag();
wirft(static fn() => Auskunftsauftrag::einloesen($k, $k2, time() + 7200), 'abgelaufen', 'alter Auftrag');
file_put_contents("$dir/platz/auskunft-00000000000000aa.json", '{"format":1,"kennung":"00000000000000bb","zeit":' . time() . '}');
wirft(static fn() => Auskunftsauftrag::einloesen($k, '00000000000000aa'), 'unlesbar', 'fremder Inhalt');
file_put_contents("$dir/platz/auskunft-00000000000000ab.json", '{}'); touch("$dir/platz/auskunft-00000000000000ab.json", time() - 7200);
Auskunftsauftrag::aufraeumen($k);
check(glob("$dir/platz/auskunft-*") === [] && is_file("$dir/platz/pruefgeraete.json"), 'nur alte Aufträge weggeräumt');

// Unterschrieben: PDF ins Verzeichnis und – mit dem Zugang des Patienten – in die Akte wie jedes andere Dokument; nichts an andere Stellen
$fhir = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4']) extends Fhir {
    public array $dok = [];
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->dok[] = [$kontext, $titel]; }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit): void {}
};
$unterschreiben = static function (int $vid) use ($dir): void {
    Speicher::pdo()->prepare("UPDATE vorgaenge SET status = 'unterschrieben', unterschrieben = ? WHERE id = ?")->execute([time(), $vid]);
    file_put_contents("$dir/daten/unterschriften/$vid.pdf", "%PDF-1.4\n% erfunden $vid\ntrailer<<>>\n%%EOF\n");
};
$nachweis = static fn(): array => $basis(static fn(): array => Verzeichnis::auskunftVon($rid))[0];
$ablage = static function () use ($fhir, $basis): array { Ablage::lauf(static fn() => $fhir); return $basis(static fn(): array => Verzeichnis::meldungen(['signatur'])); };
Speicher::tokenMerken('kontext-77', 'tok-77', time() + 3000, ['id' => 'p77', 'name' => 'Max Mustermann', 'geburtsdatum' => '1940-04-01', 'nummer' => '77']);
$k3 = $auftrag();
[$v3] = Auskunftsauftrag::einloesen($k, $k3);
check(Seite::vorgang($v3)['kontext'] === 'kontext-77', 'offener Aufruf aus T2med für denselben Patienten');
check($ablage() === [] && $nachweis()['nachweis'] === '', 'ohne Unterschrift geschieht nichts');
$unterschreiben($v3);
check($ablage() === ['ok' => 1], 'eine Meldung ans Verzeichnis');
$n = $nachweis();
check($n['nachweis'] === 'pad' && $n['passt'] && $basis(static fn() => file_get_contents((string)Verzeichnis::auskunftDatei($rid, $aid))) === file_get_contents("$dir/daten/unterschriften/$v3.pdf"), 'PDF steht an der Person');
check(count($fhir->dok) === 1 && $fhir->dok[0][0] === 'kontext-77' && Seite::vorgang($v3)['status'] === 'uebertragen', 'in der Akte: ' . json_encode([$fhir->dok, Seite::vorgang($v3)['ablage'], Seite::vorgang($v3)['status']]));
check($ablage() === [] && count($fhir->dok) === 1, 'nur einmal');
check((glob("$dir/meldungen/*") ?: []) === [], 'nichts liegt herum');
echo "Auskunft am Pad in Ordnung.\n";
