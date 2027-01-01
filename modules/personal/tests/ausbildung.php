<?php
declare(strict_types=1);
// Modul personal: Ausbildungsweg (Plan, Stand gegen den Zeitplan, Abzeichnen ohne Doppelte) und weitere Anträge (Arbeitskleidung, Fahrtkosten, Arzttermin ohne Grund). Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzPersonal\{Antraege as An, Ausbildung as A, Personal, Speicher, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
date_default_timezone_set('Europe/Berlin');
Speicher::$data = sys_get_temp_dir() . '/personal-ausb-' . bin2hex(random_bytes(4));
register_shutdown_function(static function () { exec('rm -r ' . escapeshellarg(Speicher::$data)); });
$um = static function (string $t): void { Zeiten::$jetzt = (int)strtotime($t); };
$um('2026-12-15 10:00');
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$emilW = ['login' => 'emil', 'name' => 'Emil Muster'];
$konten = ['anna', 'emil', 'erika'];
$emil = Personal::speichern(0, ['vorname' => 'Emil', 'nachname' => 'Muster', 'art' => 'azubi', 'login' => 'emil', 'eintritt' => '2026-09-01'], $konten, $erika);
$anna = Personal::speichern(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'eintritt' => '2020-03-01'], $konten, $erika);
$m = static fn(): array => Personal::mitarbeiter($emil, Zeiten::heute());
$stufen = static fn(): int => (int)Speicher::pdo()->query('SELECT COUNT(*) FROM ausbildung_stufen')->fetchColumn();

// ---- Plan ----
$plan = A::plan();
check(count($plan) === count(A::GRUND) && array_sum(array_map(static fn(array $b): int => count($b['k']), $plan)) === array_sum(array_map(static fn(array $b): int => count($b[3]), A::GRUND)), 'Vorschlag angelegt');
foreach (A::GRUND as [$name, $von, $bis, $k]) check($von >= 1 && $bis >= $von && $bis <= 6 && $k && count($k) <= A::MAX_JE, "Bereich $name");
$k1 = $plan[0]['k'][0]['id'];
check(!A::uebernommen() && fehler(static fn() => A::abzeichnen($emil, $k1, 0, $erika), 'übernehmen') && $stufen() === 0, 'vor dem Übernehmen lässt sich nichts abzeichnen');
A::uebernehmen();
check(array_column(A::azubis(), 'id') === [$emil], 'nur Auszubildende');

// ---- Abzeichnen ----
check(A::abzeichnen($emil, $k1, 0, $erika) && !A::abzeichnen($emil, $k1, 0, $erika) && $stufen() === 1, 'Doppelklick zeichnet nur eine Stufe ab');
check(fehler(static fn() => A::abzeichnen($emil, $k1, 1, $emilW), 'jemand anderes'), 'nicht die eigene Ausbildung');
check(fehler(static fn() => A::abzeichnen($anna, $k1, 0, $erika), 'nicht in Ausbildung') && fehler(static fn() => A::abzeichnen($emil, 99999, 0, $erika), 'gibt es nicht mehr'), 'nur Auszubildende und vorhandene Kompetenzen');
foreach ([1, 2, 3] as $i) check(A::abzeichnen($emil, $k1, $i, $erika), "Stufe $i");
check(fehler(static fn() => A::abzeichnen($emil, $k1, 4, $erika), 'schon abgeschlossen'), 'nach Stufe 4 ist Schluss');
$s = A::stand($m());
check($s['erreicht'] === 1 && $s['bereiche'][0]['k'][0] === ['id' => $k1, 'name' => $plan[0]['k'][0]['name'], 'stufe' => 4, 'zeit' => Zeiten::jetzt(), 'wer' => 'Dr. med. Erika Beispiel'], 'Stand mit Name und Zeit');
check(A::zuruecknehmen($emil, $k1, 4, $erika) && !A::zuruecknehmen($emil, $k1, 4, $erika) && A::stand($m())['bereiche'][0]['k'][0]['stufe'] === 3, 'zurücknehmen, auch nur einmal');
check(count(array_filter(array_column(Personal::verlauf($emil), 'text'), static fn(string $t): bool => str_contains($t, 'zurückgenommen'))) === 1, 'beides im Verlauf');
check(fehler(static fn() => A::zuruecknehmen($emil, $plan[1]['k'][0]['id'], 0, $erika), 'nichts abgezeichnet'), 'nichts zurückzunehmen');

// ---- Stand gegen den Zeitplan ----
$art = static fn(int $id): string => array_values(array_filter(A::stand($m())['bereiche'], static fn(array $b): bool => $b['id'] === $id))[0]['stand'];
$neu = A::bereichSpeichern(0, ['name' => 'Probe', 'von' => '2', 'bis' => '3', 'neu' => "Eins\n\nZwei"]);
check($art($neu) === 'spaeter' && A::halbjahr($m()) === 1, 'vor dem Zeitraum: später');
$um('2027-02-28 10:00');
check(A::halbjahr($m()) === 1, 'einen Tag vor dem Wechsel noch im 1. Halbjahr');
$um('2027-03-01 10:00');
check(A::halbjahr($m()) === 2 && $art($neu) === 'plan', 'Beginn des Zeitraums: im Plan');
$um('2027-09-01 10:00');
check($art($neu) === 'hinter', 'nach der Hälfte ohne eine Stufe: hinter Plan');
$k = array_values(array_filter(A::plan(), static fn(array $b): bool => $b['id'] === $neu))[0]['k'];
foreach ([0, 1, 2] as $i) A::abzeichnen($emil, $k[0]['id'], $i, $erika);
check($art($neu) === 'plan', 'drei von acht Stufen nach der Hälfte: im Plan');
$um('2028-03-01 10:00');
check($art($neu) === 'hinter', 'Zeitraum vorbei und etwas offen: hinter Plan');
A::abzeichnen($emil, $k[0]['id'], 3, $erika);
foreach ([0, 1, 2, 3] as $i) A::abzeichnen($emil, $k[1]['id'], $i, $erika);
check($art($neu) === 'fertig', 'alles selbstständig: abgeschlossen');
check(A::naechster(A::stand($m()))['stand'] === 'hinter', 'als Nächstes zuerst, was hinter dem Plan liegt');
$um('2026-08-15 10:00');
check(A::halbjahr($m()) === 0, 'vor dem Beginn');
$um('2036-01-01 10:00');
check(A::halbjahr($m()) === 6, 'nach drei Jahren bleibt es das 6. Halbjahr');
$um('2026-12-15 10:00');
A::beginnSetzen($emil, '2025-09-01');
check(A::halbjahr($m()) === 3 && fehler(static fn() => A::beginnSetzen($anna, '2025-09-01'), 'nicht in Ausbildung'), 'Beginn in einer anderen Praxis');
Personal::speichern($emil, ['vorname' => 'Emil', 'nachname' => 'Muster', 'art' => 'azubi', 'login' => 'emil', 'eintritt' => '2026-09-01'], $konten, $erika);
check(A::halbjahr($m()) === 3, 'Stammdaten speichern lässt den Beginn stehen');

// ---- Plan ändern ----
$vorher = static fn(): array => ['vorher' => A::vorher(array_values(array_filter(A::plan(), static fn(array $b): bool => $b['id'] === $neu))[0])];
check(fehler(static fn() => A::bereichSpeichern(0, ['name' => 'X', 'von' => '4', 'bis' => '3']), 'vor dem Beginn') && fehler(static fn() => A::bereichSpeichern(0, ['name' => 'X', 'von' => '0', 'bis' => '3']), 'Halbjahr') && fehler(static fn() => A::bereichSpeichern(0, ['name' => '', 'von' => '1', 'bis' => '3']), 'fehlt'), 'Prüfungen');
check(fehler(static fn() => A::bereichSpeichern($neu, ['name' => 'Probe neu', 'von' => '2', 'bis' => '3', 'k' => [$k[0]['id'] => '']] + $vorher()), 'schon abgezeichnet') && fehler(static fn() => A::bereichLoeschen($neu), 'schon abgezeichnet'), 'Abgezeichnetes bleibt');
check(array_values(array_filter(A::plan(), static fn(array $b): bool => $b['id'] === $neu))[0]['name'] === 'Probe', 'nach einem Fehler ist nichts halb gespeichert');
$alt = $vorher();
A::bereichSpeichern($neu, ['name' => 'Probe', 'von' => '2', 'bis' => '3', 'k' => [$k[0]['id'] => 'Eins neu', $plan[1]['k'][0]['id'] => 'Fremd'], 'neu' => 'Drei'] + $alt);
check(fehler(static fn() => A::bereichSpeichern($neu, ['name' => 'Probe alt', 'von' => '2', 'bis' => '3', 'neu' => 'Drei'] + $alt), 'inzwischen geändert'), 'zwei Geräte: nichts überschrieben, nichts doppelt');
$b = array_values(array_filter(A::plan(), static fn(array $b): bool => $b['id'] === $neu))[0];
check(array_column($b['k'], 'name') === ['Eins neu', 'Zwei', 'Drei'] && A::plan()[1]['k'][0]['name'] === $plan[1]['k'][0]['name'], 'umbenennen, ergänzen, nur im eigenen Bereich');
A::bereichSpeichern($neu, ['name' => 'Probe', 'von' => '2', 'bis' => '3', 'k' => [$b['k'][2]['id'] => '']] + $vorher());
check(count(array_values(array_filter(A::plan(), static fn(array $b): bool => $b['id'] === $neu))[0]['k']) === 2, 'leeres Feld entfernt');

$pdoA = Speicher::pdo();
$pdoA->exec("UPDATE mitarbeiter SET art = 'mfa' WHERE id = $emil");
check(A::azubis() === [] && fehler(static fn() => A::bereichLoeschen($neu), 'schon abgezeichnet'), 'der Nachweis bleibt auch nach dem Ende der Ausbildung');
$pdoA->exec("UPDATE mitarbeiter SET art = 'azubi' WHERE id = $emil");

// ---- Anträge ----
$neuA = static fn(array $d): array => $d + ['marke' => bin2hex(random_bytes(16))];
$mm = Personal::mitarbeiter($anna, Zeiten::heute());
foreach ([[['art' => 'x'], 'Art'], [['art' => 'kleidung'], 'brauchen'], [['art' => 'fahrt', 'datum' => '2026-12-16', 'was' => 'x', 'km' => '5'], 'Zukunft'], [['art' => 'fahrt', 'datum' => '2026-12-14', 'was' => 'Kurs'], 'Kilometer oder Betrag'],
    [['art' => 'arzt', 'datum' => '2026-12-14', 'von' => '08:00', 'bis' => '09:00'], 'Vergangenheit'], [['art' => 'arzt', 'datum' => '2026-12-16', 'von' => '09:00', 'bis' => '08:00'], 'vor dem Beginn'], [['art' => 'arzt', 'datum' => '2026-12-16'], 'Uhrzeit'],
    [['art' => 'kleidung', 'was' => 'Kasack', 'marke' => 'x'], 'neu laden']] as [$d, $teil]) check(fehler(static fn() => An::stellen($mm, $neuA($d)), $teil), "Antrag: $teil");
$doppelt = $neuA(['art' => 'kleidung', 'was' => 'Kasack, Größe M']);
An::stellen($mm, $doppelt);
An::stellen($mm, $doppelt);
An::stellen($mm, $neuA(['art' => 'fahrt', 'datum' => '2026-12-14', 'was' => 'Kurs in Musterstadt', 'km' => '42', 'betrag' => '7,50']));
An::stellen($mm, $neuA(['art' => 'arzt', 'datum' => '2026-12-16', 'von' => '08:00', 'bis' => '09:30', 'was' => 'Hautarzt', 'km' => '3']));
$l = An::eigene($anna);
check(count($l) === 3 && An::offene() === 3 && (int)$l[1]['cent'] === 750 && (int)$l[1]['km'] === 42, 'drei Anträge, Doppelklick zählt einmal');
check($l[0]['art'] === 'arzt' && $l[0]['was'] === '' && (int)$l[0]['km'] === 0, 'beim Arzttermin wird kein Grund gespeichert, auch nicht, wenn einer mitkommt');
check(!str_contains(implode(' ', array_column(Personal::verlauf($anna), 'text')), 'Arzt'), 'nichts im Verlauf der Akte');
An::entscheiden((int)$l[0]['id'], true, '', $erika);
check(fehler(static fn() => An::entscheiden((int)$l[0]['id'], false, '', $erika), 'schon entschieden') && An::eigene($anna)[0]['status'] === 'ja', 'die erste Entscheidung gilt');
check(fehler(static fn() => An::zurueckziehen((int)$l[1]['id'], $emil), 'gibt es nicht mehr') && fehler(static fn() => An::zurueckziehen((int)$l[0]['id'], $anna), 'schon entschieden'), 'zurückziehen nur Eigenes und Offenes');
An::zurueckziehen((int)$l[1]['id'], $anna);
check(An::neuEntschieden($anna) === 1 && An::neuEntschieden($emil) === 0, 'Hinweis auf die Entscheidung');
$um('2026-12-23 10:00');
check(An::neuEntschieden($anna) === 0, 'nach einer Woche nicht mehr');
$um('2027-12-15 09:00');
check(An::aufraeumen() === 0, 'vor Ablauf bleibt alles');
$um('2027-12-17 11:00');      // ein Jahr zählt 366 Tage
check(An::aufraeumen() === 1 && An::offene() === 1, 'ein Jahr nach der Entscheidung gelöscht, Offenes bleibt');

// ---- Akte löschen nimmt alles mit ----
$um('2026-12-15 10:00');
An::stellen(Personal::mitarbeiter($emil, Zeiten::heute()), $neuA(['art' => 'kleidung', 'was' => 'Schuhe']));
Personal::loeschen($emil);
check($stufen() === 0 && An::offene() === 1, 'mit der Akte sind Stufen und Anträge weg');
echo "Ausbildung und Anträge: ok\n";
