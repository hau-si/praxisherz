<?php
declare(strict_types=1);
// Tests des Lizenzservers ohne Webserver und ohne GitHub (Quelle „ordner:“):  php lizenzserver/tests/lizenzserver.php
namespace Praxisherz\Lizenzserver;

require __DIR__ . '/../src/Lizenzen.php';
require __DIR__ . '/../src/Quelle.php';
require __DIR__ . '/../src/Verwaltung.php';
require __DIR__ . '/../src/Preis.php';

$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); }
}
function ordner(): string {
    $d = sys_get_temp_dir() . '/lizenztest-' . bin2hex(random_bytes(6));
    mkdir($d, 0700);
    register_shutdown_function(static function () use ($d) {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? rmdir((string)$f) : unlink((string)$f);
        rmdir($d);
    });
    return $d;
}
const SERVER_A = '0123456789abcdef0123456789abcdef';
const SERVER_B = 'fedcba9876543210fedcba9876543210';

$d = ordner();
$paar = sodium_crypto_sign_keypair();
$l = new Lizenzen($d . '/lizenzen.sqlite', sodium_crypto_sign_secretkey($paar));
pruefe((fileperms($d . '/lizenzen.sqlite') & 0777) === 0600, 'Datenbank für andere lesbar');

// Ausstellen: Form des Schlüssels, nur der Hash wird gespeichert, Demo braucht ein Datum.
$voll = $l->ausstellen('Praxis Dr. med. Erika Beispiel', 'voll', 0, 'Testpraxis');
pruefe(preg_match(Lizenzen::MUSTER, $voll) === 1, 'Schlüssel hat die falsche Form: ' . $voll);
pruefe(!str_contains((string)file_get_contents($d . '/lizenzen.sqlite'), $voll), 'Schlüssel steht im Klartext in der Datenbank');
foreach ([['', 'voll', 0], ['Praxis', 'gratis', 0], ['Praxis', 'demo', 0], ['Praxis', 'demo', time() - 10]] as [$p, $t, $b]) {
    try { $l->ausstellen($p, $t, $b); pruefe(false, "ungültige Lizenz ausgestellt: $p/$t/$b"); } catch (Fehler) {}
}
$demo = $l->ausstellen('Praxis Max Mustermann', 'demo', time() + 86400);
pruefe($demo !== $voll && count($l->liste()) === 2, 'zwei Lizenzen erwartet');

// Stand: gültig bindet an den ersten Server, ein zweiter Server wird abgewiesen, bis die Bindung gelöst ist.
pruefe($l->stand($voll, SERVER_A, '0.22.0-beta.48')['status'] === 'gueltig', 'gültiger Schlüssel abgewiesen');
pruefe($l->stand($voll, SERVER_A)['status'] === 'gueltig' && $l->stand($voll, SERVER_B)['status'] === 'anderer-server', 'Bindung an den Server fehlt');
$id = (int)array_values(array_filter($l->liste(), fn($x) => $x['typ'] === 'voll'))[0]['id'];
pruefe($l->eine($id)['version'] === '0.22.0-beta.48' && $l->eine($id)['server'] === SERVER_A, 'Version/Server nicht gemerkt');
$l->serverLoesen($id);
pruefe($l->stand($voll, SERVER_B)['status'] === 'gueltig', 'nach dem Lösen nicht neu gebunden');
pruefe($l->stand('PH-AAAAA-AAAAA-AAAAA-AAAAA-AAAAA', SERVER_A)['status'] === 'unbekannt' && $l->stand('falsch', SERVER_A)['status'] === 'unbekannt'
    && $l->stand($voll, 'kurz')['status'] === 'unbekannt', 'unbekannter Schlüssel/Server');
// Sperren und Ablauf
$l->sperren($id, true);
pruefe($l->stand($voll, SERVER_B)['status'] === 'gesperrt', 'Sperre wirkt nicht');
$l->sperren($id, false);
pruefe($l->stand($voll, SERVER_B)['status'] === 'gueltig', 'Entsperren wirkt nicht');
$did = (int)array_values(array_filter($l->liste(), fn($x) => $x['typ'] === 'demo'))[0]['id'];
pruefe($l->stand($demo, SERVER_A)['status'] === 'gueltig' && $l->stand($demo, SERVER_A)['typ'] === 'demo', 'Demo vor Ablauf');
$l->verlaengern($did, time() - 5);
$s = $l->stand($demo, SERVER_A);
pruefe($s['status'] === 'abgelaufen' && $s['praxis'] === 'Praxis Max Mustermann', 'Demo nach Ablauf nicht abgelaufen');
try { $l->verlaengern($did, 0); pruefe(false, 'Demo ohne Ablaufdatum'); } catch (Fehler) {}
$l->umwandeln($did);
pruefe($l->stand($demo, SERVER_A)['status'] === 'gueltig' && $l->eine($did)['typ'] === 'voll' && (int)$l->eine($did)['gueltig_bis'] === 0, 'Umwandeln in Vollschlüssel');

// Signierte Antwort: Signatur stimmt, Nonce und Server stehen drin; der öffentliche Schlüssel als PEM passt dazu.
$a = $l->antwort($voll, SERVER_B, str_repeat('ab', 16), '1.0.0');
$daten = base64_decode($a['daten']);
pruefe(sodium_crypto_sign_verify_detached(base64_decode($a['signatur']), $daten, sodium_crypto_sign_publickey($paar)), 'Signatur falsch');
$j = json_decode($daten, true);
pruefe($j['format'] === Lizenzen::FORMAT && $j['nonce'] === str_repeat('ab', 16) && $j['server'] === SERVER_B && $j['status'] === 'gueltig' && abs($j['geprueft'] - time()) < 5, 'Inhalt der Antwort falsch');
$pem = Lizenzen::pem(sodium_crypto_sign_publickey($paar));
pruefe(str_starts_with($pem, "-----BEGIN PUBLIC KEY-----\nMCowBQYDK2VwAyEA"), 'PEM des öffentlichen Schlüssels falsch');

// Bremse
for ($i = 0; $i < 3; $i++) $l->merken('test');
pruefe(!$l->erlaubt('test', 3, 600) && $l->erlaubt('test', 4, 600) && $l->erlaubt('anderer', 1, 600), 'Bremse falsch');
$l->loeschen($did);
pruefe(count($l->liste()) === 1 && $l->stand($demo, SERVER_A)['status'] === 'unbekannt', 'Löschen');

// Datum aus dem Formular
pruefe(Verwaltung::bis('') === 0 && date('H:i:s', Verwaltung::bis('2027-01-31') + 0) !== '' && Verwaltung::bis('2027-01-31') > mktime(0, 0, 0, 1, 31, 2027) - 86400, 'Datum');
try { Verwaltung::bis('31.01.2027'); pruefe(false, 'falsches Datumsformat angenommen'); } catch (Fehler) {}

// Quelle „ordner:“: Liste im Format des Updaters, Dateien nur aus der Liste, Entwürfe und fremde Tags fehlen.
$q = ordner();
file_put_contents($q . '/core-1.2.3.tar.gz', 'archiv');
file_put_contents($q . '/releases.json', json_encode([
    ['tag_name' => 'core-v1.2.3', 'prerelease' => false, 'body' => 'Neu', 'published_at' => '2026-11-28T10:00:00Z', 'assets' => [['name' => 'core-1.2.3.tar.gz', 'id' => 7, 'size' => 6], ['name' => '../böse', 'id' => 8, 'size' => 1]]],
    ['tag_name' => 'kasse-v2.0.0-beta.1', 'prerelease' => true, 'assets' => []],
    ['tag_name' => 'core-v9.9.9', 'draft' => true, 'assets' => []], ['tag_name' => 'start-iso', 'assets' => []],
]));
$quelle = new Quelle('ordner:' . $q, '', $d . '/cache');
$liste = $quelle->releases('https://lizenz.example.org');
pruefe(count($liste) === 2 && $liste[0] === ['part' => 'core', 'version' => '1.2.3', 'prerelease' => false, 'notes' => 'Neu', 'published' => '2026-11-28T10:00:00Z',
    'assets' => ['core-1.2.3.tar.gz' => 'https://lizenz.example.org/v1/datei/core-v1.2.3/core-1.2.3.tar.gz']] && $liste[1]['part'] === 'kasse' && $liste[1]['prerelease'], 'Release-Liste falsch: ' . json_encode($liste));
pruefe(file_get_contents($quelle->datei('core-v1.2.3', 'core-1.2.3.tar.gz')) === 'archiv', 'Datei nicht geliefert');
unlink($q . '/core-1.2.3.tar.gz');
pruefe(file_get_contents($quelle->datei('core-v1.2.3', 'core-1.2.3.tar.gz')) === 'archiv', 'Datei kommt nicht aus dem Cache');
foreach ([['core-v1.2.3', 'anderes.tar.gz'], ['core-v1.2.3', '../lizenzen.sqlite'], ['core-v9.9.9', 'core-1.2.3.tar.gz'], ['../x', 'y']] as [$tag, $name]) {
    try { $quelle->datei($tag, $name); pruefe(false, "fremde Datei geliefert: $tag/$name"); } catch (Fehler $e) { pruefe($e->getCode() === 404, 'falscher Fehlercode'); }
}
pruefe(str_contains($quelle->pruefen(), '2 Releases'), 'Zugangsprüfung');

// Preis des Abonnements: 39 € enthalten die erste Stelle, jede weitere Stelle 19 € anteilig, Weiterbildung kostenlos, Jahresabo 15 % günstiger.
$bsp = ['voll' => 2, 'dreiviertel' => 1, 'halb' => 1, 'weiterbildung' => 1];
pruefe(Preis::viertel($bsp) === 13 && Preis::weitere($bsp) === 9 && Preis::monat($bsp) === 8175, 'Beispielpraxis mit 3,25 Stellen kostet nicht 81,75 €: ' . Preis::monat($bsp));
foreach ([[['voll' => 1], 3900], [['halb' => 1], 3900], [['dreiviertel' => 1, 'weiterbildung' => 3], 3900], [['voll' => 2], 5800], [['voll' => 1, 'halb' => 1], 4850],
          [['voll' => 1, 'dreiviertel' => 1], 5325], [['halb' => 2], 3900], [['halb' => 3], 4850], [['voll' => 20], 3900 + 19 * 1900]] as [$st, $cent]) {
    pruefe(Preis::monat($st) === $cent, 'Monatspreis falsch für ' . json_encode($st) . ': ' . Preis::monat($st));
}
pruefe(Preis::jahr(['voll' => 1]) === 39780 && Preis::jahrStueck(Preis::VIERTEL_CENT) === 4845 && Preis::jahr($bsp) === 39780 + 9 * 4845, 'Jahrespreis falsch');
pruefe(Preis::jahr($bsp) === (int)round(Preis::monat($bsp) * 12 * 0.85), 'Jahrespreis ist nicht zwölf Monate abzüglich 15 %');
pruefe(Preis::euro(8175) === '81,75 €' && Preis::text($bsp) === '3,25 Stellen (2 Vollzeit, 1 Dreiviertel, 1 Halbtags, 1 in Weiterbildung kostenlos)' && Preis::text(['voll' => 1]) === '1 Stelle (1 Vollzeit)', 'Texte falsch: ' . Preis::text($bsp));
pruefe(Preis::pruefen(['voll' => '3']) === ['voll' => 3, 'dreiviertel' => 0, 'halb' => 0, 'weiterbildung' => 0], 'Zahlen aus dem Formular');
foreach ([[], ['weiterbildung' => 2], ['voll' => -1], ['voll' => 100], ['voll' => 1.5], ['voll' => '1x'], ['voll' => 1, 'viertel' => 1]] as $falsch) {
    try { Preis::monat($falsch); pruefe(false, 'ungültige Angabe angenommen: ' . json_encode($falsch)); } catch (Fehler) {}
}

echo $fehler === 0 ? "Lizenzserver: alle Tests grün\n" : "Lizenzserver: $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
