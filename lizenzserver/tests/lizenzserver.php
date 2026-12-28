<?php
declare(strict_types=1);
// Tests des Lizenzservers ohne Webserver und ohne GitHub (Quelle „ordner:“):  php lizenzserver/tests/lizenzserver.php
namespace Praxisherz\Lizenzserver;

require __DIR__ . '/../src/Lizenzen.php';
require __DIR__ . '/../src/Quelle.php';
require __DIR__ . '/../src/Verwaltung.php';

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
pruefe(Lizenzen::netz('2001:db8:1:2::1') === Lizenzen::netz('2001:db8:1:2:9::1') && Lizenzen::netz('2001:db8:1:2::1') !== Lizenzen::netz('2001:db8:1:3::1')
    && Lizenzen::netz('::ffff:192.0.2.7') === '192.0.2.7' && Lizenzen::netz('192.0.2.7') === '192.0.2.7', 'IPv6: ein /64 ist ein Absender');
$l->loeschen($did);
pruefe(count($l->liste()) === 1 && $l->stand($demo, SERVER_A)['status'] === 'unbekannt', 'Löschen');
// Die Nummer einer gelöschten Lizenz wird nie neu vergeben – auch nicht, wenn es die höchste war.
$hoch = $l->ausstellen('Praxis Max Mustermann', 'demo', time() + 86400);
$hochNr = (int)$l->liste()[0]['id'];
foreach ($l->liste() as $z) if (Lizenzen::hash($hoch) === $z['hash']) $hochNr = (int)$z['id'];
$l->loeschen($hochNr);
$nach = $l->ausstellen('Praxis Erika Musterfrau', 'demo', time() + 86400);
$nachNr = 0;
foreach ($l->liste() as $z) if (Lizenzen::hash($nach) === $z['hash']) $nachNr = (int)$z['id'];
pruefe($nachNr > $hochNr && $l->eine($hochNr) === null, 'Nummer einer gelöschten Lizenz neu vergeben: ' . $hochNr . ' → ' . $nachNr);
$l->loeschen($nachNr);
pruefe(count($l->liste()) === 1, 'Aufräumen nach der Nummernprüfung');

// Datum aus dem Formular
pruefe(Verwaltung::bis('') === 0 && date('H:i:s', Verwaltung::bis('2027-01-31') + 0) !== '' && Verwaltung::bis('2027-01-31') > mktime(0, 0, 0, 1, 31, 2027) - 86400, 'Datum');
try { Verwaltung::bis('31.01.2027'); pruefe(false, 'falsches Datumsformat angenommen'); } catch (Fehler) {}
pruefe(Verwaltung::version() === trim((string)file_get_contents(__DIR__ . '/../VERSION')), 'Verwaltung zeigt die Fassung aus VERSION');

// Quelle „ordner:“: Entwürfe zählen nicht mit.
$q = ordner();
file_put_contents($q . '/releases.json', json_encode([
    ['tag_name' => 'core-v1.2.3', 'prerelease' => false, 'body' => 'Neu', 'published_at' => '2026-11-28T10:00:00Z', 'assets' => [['name' => 'core-1.2.3.tar.gz', 'id' => 7, 'size' => 6], ['name' => '../böse', 'id' => 8, 'size' => 1]]],
    ['tag_name' => 'kasse-v2.0.0-beta.1', 'prerelease' => true, 'assets' => []],
    ['tag_name' => 'core-v9.9.9', 'draft' => true, 'assets' => []], ['tag_name' => 'start-iso', 'assets' => []],
]));
$quelle = new Quelle('ordner:' . $q, '', $d . '/cache');
pruefe(str_contains($quelle->pruefen(), '2 Releases'), 'Zugangsprüfung');

// Abgelaufen und von einem anderen Server gefragt: Zuerst zählt, wem der Schlüssel gehört
$fremdS = $l->ausstellen('Praxis Muster', 'voll', time() + 3600);
$l->stand($fremdS, str_repeat('a', 32));
(new \PDO('sqlite:' . $d . '/lizenzen.sqlite'))->exec("UPDATE lizenzen SET gueltig_bis=" . (time() - 60) . " WHERE hash='" . Lizenzen::hash($fremdS) . "'");
pruefe($l->stand($fremdS, str_repeat('a', 32))['status'] === 'abgelaufen' && $l->stand($fremdS, str_repeat('b', 32))['status'] === 'anderer-server', 'abgelaufen, fremder Server');
// Versuche zählen, bevor geprüft wird; der richtige wird erlassen
$nr = 0;
for ($i = 0; $i < 3; $i++) $nr = $l->versuch('probe', 3, 600);
pruefe($nr > 0 && $l->versuch('probe', 3, 600) === 0, 'vierter Versuch');
$l->erlassen($nr);
pruefe($l->versuch('probe', 3, 600) > 0 && $l->versuch('probe', 3, 600) === 0, 'erlassen');

// Datenbank einer früheren Fassung mit den Tabellen der Abonnements: läuft weiter, nichts wird gelöscht, eine Pause gilt nicht mehr.
$alt = ordner() . '/lizenzen.sqlite';
$db = new \PDO('sqlite:' . $alt, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE abos (lizenz INTEGER PRIMARY KEY, stand TEXT NOT NULL DEFAULT ''); CREATE TABLE zahlungen (id INTEGER PRIMARY KEY, lizenz INTEGER NOT NULL);
    CREATE TABLE tarife (id INTEGER PRIMARY KEY, name TEXT NOT NULL); CREATE TABLE werte (schluessel TEXT PRIMARY KEY, wert TEXT NOT NULL); INSERT INTO abos VALUES (1, 'pausiert'); INSERT INTO werte VALUES ('totp:letzter', '42')");
$la = new Lizenzen($alt, sodium_crypto_sign_secretkey($paar));
$k = $la->ausstellen('Praxis Dr. med. Erika Beispiel', 'voll', 0);
$j = json_decode(base64_decode($la->antwort($k, SERVER_A, str_repeat('cd', 16))['daten']), true);
pruefe($j['status'] === 'gueltig' && !isset($j['abo']) && !isset($j['nr']), 'Antwort mit früherer Datenbank: ' . json_encode($j));
pruefe($la->wert('totp:letzter') === '42' && $la->wert('fehlt') === '', 'gemerkter Anmeldecode bleibt');
$la->wertSetzen('totp:letzter', '43');
pruefe($la->wert('totp:letzter') === '43' && (int)$db->query('SELECT COUNT(*) FROM abos')->fetchColumn() === 1, 'Tabellen früherer Fassungen bleiben liegen');

echo $fehler === 0 ? "Lizenzserver: alle Tests grün\n" : "Lizenzserver: $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
