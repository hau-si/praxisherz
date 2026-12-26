<?php
declare(strict_types=1);
// Tests des Lizenzservers ohne Webserver und ohne GitHub (Quelle „ordner:“):  php lizenzserver/tests/lizenzserver.php
namespace Praxisherz\Lizenzserver;

require __DIR__ . '/../src/Lizenzen.php';
require __DIR__ . '/../src/Quelle.php';
require __DIR__ . '/../src/Verwaltung.php';
require __DIR__ . '/../src/Preis.php';
require __DIR__ . '/../src/Abos.php';
require __DIR__ . '/../src/Zahlung.php';
require __DIR__ . '/../src/Tarife.php';
require __DIR__ . '/../src/Partner.php';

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
// Die Nummer einer gelöschten Lizenz wird nie neu vergeben (an ihr hängen Abo, Zahlungen und Empfehlungen) – auch nicht, wenn es die höchste war.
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

// Abonnement mit nachgestelltem Zahlungsdienst: beginnen, bezahlen (Lizenz wird verlängert), ändern, pausieren, Praxis wirbt Praxis.
$da = ordner();
$la = new Lizenzen($da . '/l.sqlite', sodium_crypto_sign_secretkey($paar));
$abos = new Abos($da . '/l.sqlite', $la);
$la->abo = static fn(int $nr): array => $abos->auskunft($nr);
$dienst = new AboDienst($abos, new ZahlungTest('https://lizenz.example.org', 'salz'));
$kA = $la->ausstellen('Praxis Dr. med. Erika Beispiel', 'demo', time() + 5 * 86400);
$kB = $la->ausstellen('Praxis Max Mustermann', 'demo', time() + 5 * 86400);
$idA = (int)array_values(array_filter($la->liste(), fn($x) => $x['praxis'] === 'Praxis Dr. med. Erika Beispiel'))[0]['id'];
$idB = (int)array_values(array_filter($la->liste(), fn($x) => $x['praxis'] === 'Praxis Max Mustermann'))[0]['id'];
$codeA = $abos->von($idA)['code'];
pruefe(preg_match('/^[A-HJ-NP-Z2-9]{8}$/', $codeA) === 1 && $abos->von($idA)['code'] === $codeA && $abos->von($idB)['code'] !== $codeA, 'Empfehlungscode je Lizenz fest und verschieden');
pruefe($abos->auskunft($idA)['stand'] === '' && $abos->auskunft($idA)['preis_cent'] === 0, 'ohne Abo kein Stand');
// A schließt ab (monatlich)
$r = $dienst->start(['id' => $idA, 'praxis' => 'x'], ['stellen' => $bsp, 'zahlweise' => 'monat', 'zurueck' => 'https://praxisherz.example.org/verwaltung/lizenz']);
pruefe(str_starts_with($r['url'], 'https://lizenz.example.org/zahlung/test?l=' . $idA . '&p=') && str_contains($r['url'], 'zurueck=https%3A%2F%2Fpraxisherz.example.org'), 'Adresse der Bezahlseite: ' . $r['url']);
pruefe($abos->von($idA)['stand'] === 'offen' && $la->stand($kA, SERVER_A)['status'] === 'gueltig', 'vor der Zahlung noch nichts verlängert');
$vorher = (int)$la->eine($idA)['gueltig_bis'];
$dienst->bezahlt($idA);
$a = $abos->auskunft($idA);
pruefe($a['stand'] === 'aktiv' && $a['preis_cent'] === 8175 && abs($a['bezahlt_bis'] - strtotime('+1 month')) < 5, 'nach der Zahlung nicht aktiv: ' . json_encode($a));
pruefe((int)$la->eine($idA)['gueltig_bis'] === $a['bezahlt_bis'] + 5 * 86400 && (int)$la->eine($idA)['gueltig_bis'] > $vorher && $la->eine($idA)['typ'] === 'voll', 'Lizenz nicht bis zum bezahlten Ende plus Puffer verlängert');
$dienst->bezahlt($idA);
pruefe(abs($abos->von($idA)['bezahlt_bis'] - strtotime('+2 months')) < 5 && $abos->von($idA)['monate'] === 2, 'zweite Zahlung hängt nicht an');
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
// signierte Antwort enthält die Abo-Auskunft, aber keine Kundennummer
$j = json_decode(base64_decode($la->antwort($kA, SERVER_A, str_repeat('cd', 16))['daten']), true);
pruefe($j['status'] === 'gueltig' && $j['abo']['stand'] === 'aktiv' && $j['abo']['stellen'] === $bsp && $j['abo']['code'] === $codeA && !isset($j['abo']['kunde']) && !isset($j['nr']), 'Abo in der Antwort: ' . json_encode($j));
// Stellen ändern, pausieren (Lizenz meldet „pausiert“), fortsetzen
$dienst->aendern(['id' => $idA], ['stellen' => ['voll' => 1]]);
pruefe($abos->auskunft($idA)['preis_cent'] === 3900, 'Stellen ändern');
$dienst->pause(['id' => $idA], ['pause' => true]);
pruefe($la->stand($kA, SERVER_A)['status'] === 'pausiert' && $abos->von($idA)['stand'] === 'pausiert', 'Pause wirkt nicht');
try { $dienst->pause(['id' => $idA], ['pause' => true]); pruefe(false, 'zweimal pausiert'); } catch (Fehler) {}
$dienst->pause(['id' => $idA], ['pause' => false]);
pruefe($la->stand($kA, SERVER_A)['status'] === 'gueltig', 'Fortsetzen wirkt nicht');
pruefe(str_contains($dienst->portal(['id' => $idA], ['zurueck' => 'javascript:alert(1)'])['url'], 'art=portal') && !str_contains($dienst->portal(['id' => $idA], ['zurueck' => 'javascript:alert(1)'])['url'], 'javascript'), 'Portal bzw. Rücksprung nicht geprüft');
// B wird von A geworben (Jahresabo zählt zwölf Monate): beide bekommen einen Gratismonat, genau einmal
try { $dienst->start(['id' => $idB], ['stellen' => ['voll' => 1], 'code' => 'FALSCH99']); pruefe(false, 'unbekannter Empfehlungscode'); } catch (Fehler) {}
try { $dienst->start(['id' => $idA], ['stellen' => ['voll' => 1]]); pruefe(false, 'zweites Abo für dieselbe Lizenz'); } catch (Fehler) {}
$dienst->start(['id' => $idB], ['stellen' => ['voll' => 1], 'zahlweise' => 'monat', 'code' => strtolower($codeA)]);
$dienst->bezahlt($idB); $dienst->bezahlt($idB);
pruefe($abos->von($idA)['gutschrift_monate'] === 0 && $abos->von($idB)['gutschrift_monate'] === 0, 'Gutschrift vor dem dritten bezahlten Monat');
$dienst->bezahlt($idB);
pruefe($abos->von($idA)['gutschrift_monate'] === 1 && $abos->von($idB)['gutschrift_monate'] === 1, 'nach drei bezahlten Monaten bekommen beide einen Gratismonat');
$dienst->bezahlt($idB);
pruefe($abos->von($idA)['gutschrift_monate'] === 1 && $abos->gutschriftEinloesen($idA) && !$abos->gutschriftEinloesen($idA), 'Gutschrift nur einmal');
// Kündigung: nichts wird mehr verlängert, die Lizenz läuft zum bezahlten Ende aus
$abos->beenden($idB);
pruefe($abos->von($idB)['stand'] === 'gekuendigt' && $la->stand($kB, SERVER_B)['status'] === 'gueltig', 'Kündigung');
// ohne eingerichtete Bezahlung
try { (new AboDienst($abos, null))->start(['id' => $idB], ['stellen' => ['voll' => 1]]); pruefe(false, 'Abo ohne Zahlungsdienst'); } catch (Fehler $e) { pruefe($e->getCode() === 503, 'Fehlercode ohne Zahlungsdienst'); }
foreach (['https://praxisherz/verwaltung/lizenz' => true, 'https://192.0.2.5:8443/verwaltung/lizenz' => true, 'http://praxisherz/x' => false, 'https://a@b/x' => false, 'https://x/?a=<b>' => false] as $adr => $ok) {
    pruefe((AboDienst::zurueck($adr) !== '') === $ok, 'Rücksprungadresse falsch bewertet: ' . $adr);
}

echo $fehler === 0 ? "Lizenzserver: alle Tests grün\n" : "Lizenzserver: $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
