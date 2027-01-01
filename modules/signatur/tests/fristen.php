<?php
declare(strict_types=1);
// Löschfristen der Signatur: je Löschstelle dieselben Fälle (kein Wert, kürzer, länger, unbegrenzt, Datei fehlt oder kaputt, ruht). Nur erfundene Daten.
date_default_timezone_set('Europe/Berlin');
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_faelle.php';
use PraxisherzSignatur\{Ansicht, Auskunft, Seite, Speicher};

function pruefe(bool $ok, string $was): void { if (!$ok) { fwrite(STDERR, "FEHLER: $was\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/sg-fristen-' . bin2hex(random_bytes(4)); mkdir("$dir/unterschriften", 0700, true); Speicher::$data = $dir;
register_shutdown_function(static function () use ($dir): void { Speicher::zuruecksetzen(); foreach ([...glob("$dir/unterschriften/*") ?: [], ...glob("$dir/*") ?: []] as $f) @unlink($f); @rmdir("$dir/unterschriften"); @rmdir($dir); });
$pdo = Speicher::pdo(); $f = sg_modul()->fristen(); $jetzt = time(); $nr = 0;
$vorgang = static function (int $zeit, string $status = 'uebertragen', array $dateien = ['.png', '.pdf', '.nachweis', '.sdb', '-2.sdb']) use ($pdo, $dir): int {
    $pdo->prepare("INSERT INTO vorgaenge (art, titel, text, patient, status, erstellt) VALUES ('sonstige', 'Test', 'Text', 'Max Mustermann', ?, ?)")->execute([$status, $zeit]);
    $id = (int)$pdo->lastInsertId();
    foreach ($dateien as $e) file_put_contents("$dir/unterschriften/$id$e", str_repeat('x', 100));
    return $id;
};
$zahl = static fn(string $sql): int => (int)$pdo->query($sql)->fetchColumn();
$da = static fn(string $muster): int => count(glob("$dir/unterschriften/$muster") ?: []);
$leeren = static function () use ($pdo, $dir): void { $pdo->exec('DELETE FROM vorgaenge'); foreach (glob("$dir/unterschriften/*") ?: [] as $d) unlink($d); };
$weg = static fn() => Seite::aufraeumen($jetzt);

foreach (['uebertragen', 'abgebrochen'] as $status)
    fristen_faelle($f, 'signatur', 'vorgaenge', $jetzt, ['neu' => fn(int $z) => $vorgang($z, $status), 'zahl' => function () use ($zahl, $da): int { $n = $zahl('SELECT COUNT(*) FROM vorgaenge'); pruefe($da('*.pdf') === $n, 'Dateien gehen mit dem Vorgang, nie ohne ihn'); return $n; }, 'leeren' => $leeren, 'loeschen' => $weg], 7200);
fristen_faelle($f, 'signatur', 'einwilligungen', $jetzt, ['neu' => function (int $z) use ($pdo, &$nr): void { $pdo->prepare("INSERT INTO einwilligungen (vorgang_id, schluessel, vorlage_id, titel, unterschrieben, bis) VALUES (?, 'p:x', 1, 'Datenschutz', ?, ?)")->execute([++$nr, $z - 86400, $z]); },
    'zahl' => fn(): int => $zahl('SELECT COUNT(*) FROM einwilligungen'), 'leeren' => fn() => $pdo->exec('DELETE FROM einwilligungen'), 'loeschen' => $weg]);

// Stiftdaten: fest, auch wenn der Vorgang länger oder unbegrenzt bleibt; Verschlüsseltes und PDF bleiben mit ihm, Offenes wird nie angefasst
pruefe($f->regel('stiftdaten')['vorgabe'] === Seite::STIFT_TAGE, 'fristen.json und Seite::STIFT_TAGE');
foreach ([['signatur.vorgaenge' => 365], ['signatur.vorgaenge' => 0], null] as $w) {
    fristen_attrappe($w); $leeren(); $vorgang($jetzt - 31 * 86400); $vorgang($jetzt - 29 * 86400); $vorgang($jetzt - 90 * 86400, 'unterschrieben');
    $weg(); pruefe($da('*.sdb') === 4 && $da('*.nachweis') === 3 && $da('*.pdf') === 3 && $zahl('SELECT COUNT(*) FROM vorgaenge') === 3, 'Stiftdaten bei ' . json_encode($w));
}

// Übersicht: wie bisher, auf Wunsch mit Anzahl und Platz
fristen_attrappe(); $leeren();
$z = Auskunft::sammeln()['fristen'];
pruefe(array_column($z, 'nach') === ['30 Tagen', 'spätestens 30 Tagen', '1 Jahr nach dem Ablauf', ''] && array_column($z, 'kennung') === ['signatur.vorgaenge', 'signatur.stiftdaten', 'signatur.einwilligungen'] && array_filter(array_column($z, 'zahlen')) === [], json_encode($z, JSON_UNESCAPED_UNICODE));
$pdo->exec('DELETE FROM einwilligungen'); foreach ([-3, -40, 50] as $t) $pdo->prepare("INSERT INTO einwilligungen (vorgang_id, schluessel, vorlage_id, titel, unterschrieben, bis) VALUES (?, 'p:x', 1, 'Datenschutz', 1, ?)")->execute([++$nr, $jetzt + $t * 86400]);
$vorgang($jetzt - 3 * 86400); $vorgang($jetzt - 9 * 86400); $vorgang($jetzt - 9 * 86400, 'wartet');
putenv('PRAXISHERZ_ZAHLEN=1'); $z = array_column(array_slice(Auskunft::sammeln()['fristen'], 0, 3), 'zahlen', 'kennung'); putenv('PRAXISHERZ_ZAHLEN');
pruefe($z['signatur.vorgaenge']['anzahl'] === 2 && $z['signatur.vorgaenge']['bytes'] > 1200 && ((array)$z['signatur.vorgaenge']['weg'])[7] === 1 && $z['signatur.stiftdaten']['anzahl'] === 2 && $z['signatur.stiftdaten']['bytes'] === 400 && $z['signatur.einwilligungen']['anzahl'] === 2, json_encode($z));
$seite = static fn(): string => Ansicht::seite('/einstellungen', 'tok', [], [], true, true, null, null, null, null);
pruefe(str_contains($seite(), 'der Zeitraum; 1 Jahr nach dem Ablauf wird'), 'Hilfetext mit der Frist'); fristen_attrappe(['signatur.einwilligungen' => 0]); pruefe(str_contains($seite(), 'nach dem Ablauf bleibt der Eintrag stehen'), 'Hilfetext ohne Frist');
echo "Signatur: Löschfristen in Ordnung.\n";
