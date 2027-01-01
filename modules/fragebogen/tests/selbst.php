<?php
declare(strict_types=1);
// Fragebogen zu einem selbst gebuchten Termin: Name, Geburtsdatum und Handynummer kann jeder eintippen. Ausgefüllt wartet der Bogen unter „Ohne Patient“; vorher geht nichts in die Akte,
// ins Verzeichnis oder an die Kasse. Die Antworten stehen trotzdem schon am Termin. Kalender, T2med und SMS sind nachgestellt. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use Praxisherz\Core\Verzeichnis as V;
use PraxisherzFragebogen\{Ansicht, Boegen, Einladungen, FesteLinks, Fhir, Kurzbogen, Pad, Rechnungsversand, Scores, Speicher, Uebertragung};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-selbst-' . bin2hex(random_bytes(4));
foreach (['daten', 'schl', 'verb', 'ausgang', 'kal', 'kal/auftraege', 'kasse', 'patienten', 'meld', 'pad'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir): void { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten"; Scores::$musterOrdner = ''; Kurzbogen::$kalender = "$dir/kal"; Kurzbogen::$austausch = "$dir/keins"; Rechnungsversand::$austausch = "$dir/kasse"; Pad::$austausch = "$dir/pad";
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meld";
file_put_contents("$dir/schl/fragebogen.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verb/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]));
$k = new PraxisherzModul('fragebogen', ['X' => '1'], "$dir/verb", "$dir/schl");
PraxisherzPatienten::verzeichnis();
$basis = static function (callable $f) use ($dir): mixed { V::$ordner = "$dir/patienten"; V::$nurLesen = false; V::$meldungen = "$dir/meld"; V::$besitzerVon = static fn(): string => 'fragebogen'; V::zuruecksetzen(); $r = $f(); V::zuruecksetzen(); V::$nurLesen = true; return $r; };
$max = static fn(): array => (array)V::finden('4711', 'Max', 'Mustermann', '1970-04-01');
$basis(static fn() => V::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0171 2345678', 'email' => 'max@example.org'], 'patient'));
$basis(static fn() => (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw = 'ja', einw_quelle = 'fragebogen', einw_zeit = 1000, rechnung = 'mail', dokumente = 'mail', versicherung = 'gesetzlich' WHERE nummer = '4711'"));
Boegen::musterAnlegen();
$privat = array_column(Boegen::alle(), null, 'muster')['privat'];
$bogen = Boegen::speichern(0, 'Aufnahmebogen Beispiel', '', true, ['bausteine' => array_map(static fn(array $b): array => array_diff_key($b, ['pflicht' => 1]), $privat['daten']['bausteine'])] + $privat['daten'], 'Test');

$paar = sodium_crypto_box_keypair(); file_put_contents("$dir/kal/antwort-schluessel", base64_encode(sodium_crypto_box_publickey($paar)));
Kurzbogen::fuerKalender(static fn() => Kurzbogen::bereitstellen($k));
$schluessel = base64_decode((string)json_decode((string)file_get_contents("$dir/kal/kurzboegen.json"), true)['schluessel']);
/** Auftrag wie vom Kalender; liefert die Einladung. */
$schickt = static function (array $dazu) use ($k, $dir, $schluessel, $bogen): array {
    $a = bin2hex(random_bytes(16)); $v = bin2hex(random_bytes(16));
    file_put_contents("$dir/kal/auftraege/$a.json", json_encode(['format' => 1, 'anliegen' => $v, 'ab' => time(), 'box' => base64_encode(sodium_crypto_box_seal((string)json_encode($dazu + ['auftrag' => $a, 'anliegen' => $v, 'bogen' => $bogen, 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01',
        'nummer' => '', 'geschlecht' => '', 'telefon' => '+491715550102', 'wer' => 'Online-Buchung', 'neutral' => true, 'selbst' => true]), $schluessel))]));
    check(Kurzbogen::fuerKalender(static fn(): int => Kurzbogen::auftraege($k, 'Praxis Beispiel')) === 1, 'verschickt');
    return Speicher::pdo()->query('SELECT * FROM einladungen ORDER BY rowid DESC LIMIT 1')->fetch();
};
$bild = imagecreatetruecolor(200, 60); imagefill($bild, 0, 0, 0xffffff); imageline($bild, 5, 5, 150, 50, 0); ob_start(); imagepng($bild); $png = 'data:image/png;base64,' . base64_encode((string)ob_get_clean());
$fuellt = static function (array $e, array $antworten, string $geb = '') use ($k): array {
    $e = Einladungen::eins($e['id']);
    (new ReflectionMethod(Einladungen::class, 'uebernehmen'))->invoke(null, $k, $e, ['id' => $e['id'], 'antworten' => $antworten, 'geburtsdatum' => $geb ?: $e['geburtsdatum']], time());
    return (array)Einladungen::eins($e['id']);
};
$meldet = static function () use ($k, $dir, $paar): array {
    Kurzbogen::fuerKalender(static fn(): int => Kurzbogen::melden($k)); $o = [];
    foreach (glob("$dir/kal/antworten/*.enc") ?: [] as $f) { $o[] = json_decode((string)sodium_crypto_box_seal_open((string)base64_decode((string)file_get_contents($f)), $paar), true); unlink($f); }
    return $o;
};
/** Alles, was die Basis und die Kasse bekämen, einlesen */
$weiter = static function () use ($basis, $dir): int { $n = count(glob("$dir/meld/*.json") ?: []) + count(glob("$dir/kasse/*/*.json") ?: []); $basis(static fn() => V::meldungen(['fragebogen'])); foreach (glob("$dir/kasse/*/*.json") ?: [] as $f) unlink($f); return $n; };
$t2 = new class([]) extends Fhir {
    public int $n = 0;
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->n++; }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void { $this->n++; }
};
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['k1', json_encode(['pid' => 'p-4711', 'nummer' => '4711', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'telefon' => '', 'email' => '']), $k->verschluesseln('tok', 't2med'), time() + 3600]);
$fremd = ['b78s7d2c' => 'fremd@example.org', 'baszr34t' => '0171 5550102', 'notfalltel' => '0171 5550102', 'rgversand' => 2, 'dokversand' => 1, 'einw' => 1, 'unterschrift' => $png];

// ---- Jemand bucht mit fremdem Namen und eigener Nummer: Der Bogen wartet, nichts geht weiter, auch nicht bei geöffneter Akte
$vorher = $max();
$e = $fuellt($schickt([]), $fremd);
check([$e['vertretung'], (int)$e['geb_ok'], $e['status']] === [FesteLinks::MARKE, -1, 'ausgefuellt'] && Einladungen::liste('ausgefuellt') === [] && count(Einladungen::liste('ohne')) === 1, 'wartet unter „Ohne Patient“');
check(Uebertragung::automatisch($k, $t2, 'Praxis Beispiel') === ['abgelegt' => 0, 'kontakt' => 0, 'fehler' => 0] && $t2->n === 0, 'nie von selbst in die Akte');
check($weiter() === 0 && $max() === $vorher, 'Verzeichnis und Kasse erfahren nichts: ' . json_encode($max()));
$m = $meldet();
check(count($m) === 1 && $m[0]['stand'] === 'da' && $m[0]['zeilen'] !== [], 'am Termin stehen die Antworten schon: ' . json_encode($m));
// Es steht da, was los ist, und der Kontakt ist nicht mit einem Klick übernommen
Ansicht::$r = ['lesen' => true, 'einladen' => true, 'loeschen' => true] + Ansicht::$r;
$v = FesteLinks::vorschlag($e);
check(($v['nummer'] ?? '') === '4711' && FesteLinks::weichtAb(FesteLinks::kontaktVergleich($k, $e, $v)), 'Vorschlag aus dem Verzeichnis, Kontakt ist zu klären');
$html = (new ReflectionMethod(Ansicht::class, 'ohnePatient'))->invoke(null, $k, $e);
check(str_contains($html, 'bei der Buchung selbst angegeben') && !str_contains($html, 'festen Link ausgefüllt') && str_contains($html, 'name="kontakt"'), 'Seite: ' . $html);
// Zuordnen ohne „geklärt“: Der Bogen gehört zum Patienten, seine Adresse und Nummer gelten nicht
check(FesteLinks::zuordnen($k, $e['id'], $v, 'Carla Muster') === false, 'Kontakt nicht übernommen');
$weiter(); $n = $max(); $e = (array)Einladungen::eins($e['id']);
check([$n['email'], $n['handy']] === [$vorher['email'], $vorher['handy']] && FesteLinks::ohneKontakt($e) && !FesteLinks::anKasse($e) && Einladungen::kontakt($e, Einladungen::antworten($k, $e)) === ['telefon' => '', 'email' => ''], 'fremder Kontakt bleibt draußen: ' . json_encode($n));
Uebertragung::automatisch($k, $t2, 'Praxis Beispiel'); check($t2->n > 0, 'nach dem Zuordnen wie jeder andere Bogen');

// ---- Steht die Person noch nicht im Verzeichnis, entsteht kein Eintrag und keine Einwilligung
$e = $fuellt($schickt(['name' => 'Nina Neumann', 'geburtsdatum' => '1988-03-05']), ['rgversand' => 0, 'dokversand' => 0, 'einw' => 0] + $fremd);
check($weiter() === 0 && V::finden('', 'Nina', 'Neumann', '1988-03-05') === null, 'kein Eintrag, nichts an die Kasse');
$meldet();
$basis(static fn() => V::speichern(0, ['nummer' => '815', 'vorname' => 'Nina', 'nachname' => 'Neumann', 'geburt' => '1988-03-05'], 'patient'));
$v = FesteLinks::vorschlag($e); $x = FesteLinks::kontaktVergleich($k, $e, $v);
check(($v['nummer'] ?? '') === '815' && array_column($x, 'stand') === ['neu', 'neu'] && FesteLinks::weichtAb($x), 'eine Nummer, die nirgends hinterlegt ist, belegt nichts');
FesteLinks::zuordnen($k, $e['id'], $v, 'Carla Muster', true); $weiter(); $n = (array)V::finden('815', 'Nina', 'Neumann', '1988-03-05');
check($n['email'] === 'fremd@example.org' && !V::ohneRueckfrage($n) && !FesteLinks::anKasse((array)Einladungen::eins($e['id'])), 'vom Team geklärt: gilt als mündlich, nie ohne Rückfrage: ' . json_encode($n));

// ---- Steht genau diese Nummer beim Patienten, ist nichts zu klären, und der Bogen geht den gewöhnlichen Weg
$e = $fuellt($schickt(['telefon' => '+491712345678']), []);
check([$e['vertretung'], (int)$e['geb_ok']] === ['', 1] && !FesteLinks::selbst($e) && !FesteLinks::fremdesZiel($e), 'hinterlegte Nummer: wie bisher');
$meldet();
// Trägt die Praxis die Nummer erst später ein, genügt danach ein Klick
$e = $fuellt($schickt(['name' => 'Otto Beispiel', 'geburtsdatum' => '1951-06-07']), []);
$basis(static fn() => V::speichern(0, ['nummer' => '816', 'vorname' => 'Otto', 'nachname' => 'Beispiel', 'geburt' => '1951-06-07', 'handy' => '0171 5550102'], 'patient'));
check(!FesteLinks::weichtAb(FesteLinks::kontaktVergleich($k, $e, FesteLinks::vorschlag($e))) && FesteLinks::zuordnen($k, $e['id'], FesteLinks::vorschlag($e), 'Carla Muster') && !FesteLinks::ohneKontakt((array)Einladungen::eins($e['id'])), 'inzwischen hinterlegt: ein Klick');
$meldet(); $weiter();

// ---- Anderes Geburtsdatum im Bogen als bei der Buchung: am Termin „bitte prüfen“, nach dem Zuordnen die Antworten
$e = $fuellt($schickt(['name' => 'Paula Beispiel', 'geburtsdatum' => '1990-05-04']), [], '1991-05-04');
check([$e['vertretung'], (int)$e['geb_ok']] === [FesteLinks::MARKE, 0] && array_column($meldet(), 'stand') === ['pruefen'], 'Geburtsdatum passt nicht');
check(str_contains((new ReflectionMethod(Ansicht::class, 'ohnePatient'))->invoke(null, $k, $e), 'Geburtsdatum passt nicht'), 'steht auf der Seite');
FesteLinks::zuordnen($k, $e['id'], ['nummer' => '', 'name' => 'Paula Beispiel', 'geburtsdatum' => '1990-05-04'], 'Carla Muster');
check(array_column($meldet(), 'stand') === ['da'], 'nach dem Zuordnen stehen sie am Termin');

// ---- Vergibt das Team den Termin, hat es den Patienten selbst gewählt: gewöhnlicher Weg, neue Kontaktdaten erst nach Bestätigung
$e = $fuellt($schickt(['selbst' => false, 'nummer' => '4711']), []);
check([$e['vertretung'], (int)$e['geb_ok']] === ['', 1] && FesteLinks::fremdesZiel($e) && !FesteLinks::selbst($e), 'vom Team vergeben');
echo "Fragebogen zum selbst gebuchten Termin ok\n";
