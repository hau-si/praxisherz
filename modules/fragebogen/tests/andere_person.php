<?php
declare(strict_types=1);
// Eine Patientennummer gehört nach dem Einlesen aus T2med jemand anderem: Unterschriften der früheren Person (Fragebogen und Signatur) gelten nicht für die neue,
// eigene schon; Adresse und Handynummer der neuen füllen keinen Bogen der früheren. Heirat ändert nichts. Echte Klassen von Basis und beiden Modulen, nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
require_once dirname(__DIR__, 2) . '/signatur/src/bootstrap.php';
use PraxisherzFragebogen\{Datenschutz, Pad, Scores, Speicher, Zentral};
use PraxisherzSignatur\{Datenschutz as SgDatenschutz, Karte as SgKarte, Seite, Speicher as SgSpeicher};
use Praxisherz\Core\Verzeichnis;

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-ap-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true); mkdir("$dir/patienten");
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten"; SgSpeicher::$data = "$dir/signatur"; Scores::$musterOrdner = '';
Pad::$austausch = SgDatenschutz::$austausch = "$dir/austausch";
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();

/** Liste aus T2med einlesen, wie es die Basis tut; danach lesen die Module wieder nur. */
$einlesen = static function (string $zeile) use ($dir): void {
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    Verzeichnis::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat);E-Mail\n$zeile\n");
    Verzeichnis::abgleich(true);
    PraxisherzPatienten::verzeichnis();
};
$wer = static fn(string $vor, string $nach, string $geb): array => PraxisherzKarte::patient(['nummer' => '4711', 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb]) ?? [];
$sg = Seite::pdo();
$sg->exec("UPDATE vorlagen SET ablauf = 1, aktiv = 1 WHERE art = 'datenschutz'");
$vorlage = (int)$sg->query("SELECT id FROM vorlagen WHERE art = 'datenschutz' LIMIT 1")->fetchColumn();
$n = 0;
$unterschrift = static function (array $p, int $zeit) use ($sg, $vorlage, &$n): void {
    $n++;
    [$nr, $person] = Datenschutz::werte($p);
    Speicher::pdo()->prepare('INSERT INTO datenschutz (einladung, nummer_hash, person_hash, unterschrieben) VALUES (?, ?, ?, ?)')->execute(["e$n", $nr, $person, $zeit]);
    $sg->prepare('INSERT INTO einwilligungen (vorgang_id, schluessel, vorlage_id, original, titel, unterschrieben, bis, nummer_hash, person_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$n, 'x', $vorlage, $vorlage, 'Datenschutz', $zeit, time() + 86400 * 300, $nr, $person]);
};
/** Gilt die Unterschrift: [Fragebogen, Signatur, Zahl der Einwilligungen in der Übersicht der Signatur] */
$gilt = static fn(array $p): array => [(Datenschutz::karte(['lesen' => true, 'einladen' => false], '/fragebogen', $p)['datenschutz']['stufe'] ?? '') === 'ok', (SgKarte::mehr(true, '/signatur', $p)['datenschutz']['stufe'] ?? '') === 'ok', count(SgKarte::einwilligungen($p))];

$einlesen('4711;Pia;Vorher;01.02.1950;0170 5550001;vorher@example.org');
$unterschrift($wer('Pia', 'Vorher', '1950-02-01'), time() - 86400);
check($gilt($wer('Pia', 'Vorher', '1950-02-01')) === [true, true, 1], 'unterschrieben');
$einlesen('4711;Pia;Neuname;01.02.1950;0170 5550001;vorher@example.org');
check($gilt($wer('Pia', 'Neuname', '1950-02-01')) === [true, true, 1], 'nach der Heirat gilt sie weiter');
$einlesen('4711;Max;Nachfolger;09.09.1980;0170 8880001;nachfolger@example.org');
$max = $wer('Max', 'Nachfolger', '1980-09-09');
check($gilt($max) === [false, false, 0], 'gilt nicht für die neue Person: ' . json_encode($gilt($max)));
foreach ([static fn() => Datenschutz::widerrufen(true, $max), static fn() => SgKarte::widerrufen(true, $max)] as $f) { try { $f(); check(false, 'nichts zu widerrufen'); } catch (InvalidArgumentException) {} }
check((int)Speicher::pdo()->query('SELECT MAX(widerrufen) FROM datenschutz')->fetchColumn() === 0 && (int)$sg->query('SELECT MAX(widerrufen) FROM einwilligungen')->fetchColumn() === 0, 'die frühere bleibt unberührt');
// Die neue Person hat selbst unterschrieben: danach, aber auch schon vor dem Einlesen
$unterschrift($max, time() - 3600);
check($gilt($max) === [true, true, 1], 'eigene Unterschrift vor dem Einlesen');
$unterschrift($max, time() + 1);
check($gilt($max)[2] === 2 && $gilt($max)[0], 'eigene Unterschrift danach');
$einlesen('4711;Max;Nachfolger-Neu;09.09.1980;0170 8880001;nachfolger@example.org');
check($gilt($wer('Max', 'Nachfolger-Neu', '1980-09-09'))[1], 'auch bei ihr bleibt sie nach einer Namensänderung');
// Kontakt vorbelegen: nur für den, der es ist
check(Zentral::kontakt('4711', 'Max Nachfolger', '1980-09-09')['email'] === 'nachfolger@example.org', 'Kontakt der neuen Person');
$leer = Zentral::kontakt('4711', 'Pia Vorher', '1950-02-01');
check($leer['email'] === '' && $leer['telefon'] === '', 'frühere Person: nie die Adresse der neuen');
echo "Andere Person hinter der Patientennummer, Fragebogen und Signatur: in Ordnung\n";
