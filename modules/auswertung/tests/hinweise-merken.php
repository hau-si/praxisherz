<?php
declare(strict_types=1);
// Jede offene Seite fragt jede Minute nach Hinweisen: gerechnet wird nur neu, wenn sich etwas geändert hat. Alles erfunden.
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzAuswertung\{Hinweise, Speicher};

einrichten();
$flucht = sys_get_temp_dir() . '/aw-hinweise-merken-' . getmypid(); mkdir($flucht, 0700); mkdir($ziel = $flucht . '/' . basename(Speicher::$data), 0700); putenv("PRAXISHERZ_FLUECHTIG=$flucht");
$r = ['einlesen' => true]; $s = ['an' => false, 'zuletzt' => 1]; $dateien = static fn(): array => glob("$ziel/hinweise-*") ?: [];
heute('2027-01-15'); lies(aw_beispiel('goae'), '2026-3');
$x = Hinweise::gemerkt($r, '/auswertung', $s, []); check($x === Hinweise::liste($r, '/auswertung', $s, []) && count($x) === 1 && count($dateien()) === 1, 'erste Antwort gerechnet und gemerkt');
$f = $dateien()[0]; $d = json_decode((string)file_get_contents($f), true); $d['l'] = [['titel' => 'gemerkt']]; file_put_contents($f, json_encode($d));
check((fileperms($f) & 0777) === 0600, 'nur für das Modul lesbar');
check(Hinweise::gemerkt($r, '/auswertung', ['zuletzt' => 2] + $s, []) === $d['l'], 'nichts geändert: nicht neu gerechnet');
check(Hinweise::gemerkt(['einlesen' => false], '/auswertung', $s, []) === [], 'andere Rechte bekommen nie die gemerkte Antwort');
heute('2027-01-16'); check(Hinweise::gemerkt($r, '/auswertung', $s, []) === $x, 'neuer Tag: neu gerechnet');
lies(aw_beispiel('goae'), '2026-4'); check(Hinweise::gemerkt($r, '/auswertung', $s, []) === [], 'neue Zahlen gelten sofort');
$d = json_decode((string)file_get_contents($f), true); $d['l'] = [['titel' => 'alt']]; $d['z'] -= 301; file_put_contents($f, json_encode($d));
check(Hinweise::gemerkt($r, '/auswertung', $s, []) === [], 'nach fünf Minuten neu');
file_put_contents($f, 'kaputt'); check(Hinweise::gemerkt($r, '/auswertung', $s, []) === [], 'beschädigt: neu gerechnet');
array_map('unlink', glob("$ziel/{,.}hinweise-*", GLOB_BRACE) ?: []); rmdir($ziel); rmdir($flucht);
echo "Hinweise merken: in Ordnung.\n";
