<?php
declare(strict_types=1);
// „Termine klären“ fragt jede offene Seite jede Minute ab: Die Zeiten je Terminart und Tag werden dabei nur einmal geholt, gleich wie viele Termine vergeben sind –
// und nach einer Änderung gilt sofort das Neue. Gezählt werden Abfragen an die Datenbank, nie Zeit. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{Besetzung, Dienstplan, Oeffnung, Ressourcen, Speicher, Terminarten, Termine, Zeitplaene, Zeitplan};

final class Abfrage extends PDOStatement {
    public static int $zahl = 0;
    protected function __construct() { self::$zahl++; }
}
$dir = einrichten();
Speicher::$data = "$dir/daten";
verbinden($dir);
$GLOBALS['kal_test_modul'] = $k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$neu = static fn(string $tag, string $uhr): int => Termine::vergeben($k, ['terminart' => 'akut', 'tag' => $tag, 'uhr' => $uhr, 'patient' => ['nachname' => 'Beispiel', 'vorname' => 'Ina']], 'Carla Muster')['id'];
$pdo = Speicher::pdo();
/** Abfragen für „Termine klären“, danach die Antwort */
$zaehlen = static function () use ($k, $pdo): array {
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Abfrage::class]);
    Abfrage::$zahl = 0;
    $o = Termine::klaeren($k);
    $n = Abfrage::$zahl;
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);
    return [$n, array_column($o, 'id')];
};
$tage = ['2027-01-14', '2027-01-15'];
foreach ($tage as $t) $neu($t, '10:00');
[$wenig, $z] = $zaehlen();
check($z === [], 'nichts zu klären');
$ids = array_fill_keys($tage, []);
foreach ($tage as $t) foreach (['10:10', '10:15', '10:20', '10:25', '10:30', '10:40', '10:45', '10:50'] as $u) $ids[$t][] = $neu($t, $u);
[$viel, $z] = $zaehlen();
check($z === [] && $viel === $wenig, "Abfragen bei zwei Terminen: $wenig, bei 18 an denselben Tagen: $viel");
// Ausnahme an einem Tag: gleich beim nächsten Mal zu sehen, nur dort; Termine bis 10:30 passen noch
Zeitplaene::tagSetzen($k, '2027-01-14', ['akut' => '10-10:30'], 'x');
check($zaehlen()[1] === array_slice($ids['2027-01-14'], 4), 'geänderter Tag gilt sofort: ' . json_encode($zaehlen()[1]));
Zeitplaene::tagWieImmer($k, '2027-01-14');
check($zaehlen()[1] === [], 'wieder wie immer');
// Eine wiederkehrende Ausnahme fällt auf die gewöhnliche Woche zurück, auch dafür je Tag nur einmal
Zeitplaene::speichern($k, 'akut', 'quartal_anfang', ['zahl' => 4, 'zeit' => ['mo' => '8-9', 'di' => '8-9', 'mi' => '8-9', 'do' => '8-9', 'fr' => '8-9']], 'x');
check(Zeitplan::fuer('akut', '2027-01-14', Oeffnung::paket($k))['regel'] === 'quartal_anfang', 'Quartalsanfang gilt');
[$mit, $z] = $zaehlen();
check($z === [] && $mit === $wenig + 2 * 2, "gewöhnliche Woche je Tag einmal nachgesehen: $wenig, $mit");
// Mit Arbeitsplatz kommen je Tag gleich viele dazu, nicht je Termin; gelesen wird der Dienstplan
Besetzung::$ordner = "$dir/personal"; mkdir("$dir/personal"); $labor = Ressourcen::arbeitsplatz(3, 'Labor'); Ressourcen::bedarfSpeichern($k, 'akut', [1], [], false, $labor);
file_put_contents("$dir/personal/dienste.json", json_encode(['format' => 1, 'von' => '2027-01-12', 'bis' => '2028-02-16', 'standard' => true, 'wochen' => ['2027-01-11' => 'plan'], 'muster' => [[3 => [[480, 630, 1]]]], 'tage' => ['2027-01-14' => 0, '2027-01-15' => 0]]));
check(Dienstplan::zustand() === 'an' && $zaehlen()[1] === [...array_slice($ids[$tage[0]], 4), ...array_slice($ids[$tage[1]], 4)], 'ab 10:30 ist niemand eingeteilt: ' . json_encode($zaehlen()[1]));
[$alle] = $zaehlen();
foreach ($tage as $t) foreach (array_slice($ids[$t], 1) as $id) Termine::absagen($k, $id, 'x');
check($zaehlen()[0] === $alle, "Abfragen mit Arbeitsplatz bei 18 Terminen: $alle, bei vier: " . $zaehlen()[0]);
echo "kalender: Termine klären sparsam ok\n";
