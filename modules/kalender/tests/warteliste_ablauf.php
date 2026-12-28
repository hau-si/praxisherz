<?php
declare(strict_types=1);
// Warteliste an den Nahtstellen: Buchung auf anderem Weg, selbst abgesagte Zeit, vorhandener Termin, persönlicher Link und Telefonliste während eines Angebots. Es wird nichts verschickt.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Ansicht, Speicher, Terminarten, Termine, Warteliste, WartelisteFrist, WartelisteTabelle, Zeit};

$dir = einrichten(); mkdir("$dir/patienten"); mkdir("$dir/meldungen"); verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 1234567']]]);
Speicher::$data = "$dir/daten"; $k = $GLOBALS['kal_test_modul'] = modul($dir);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1971-04-01', 'handy' => '0171 2345671'], 'patient');
Verzeichnis::zuruecksetzen();
$p = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1971-04-01'];
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
Warteliste::einstellen('selbst', '60');
$wartet = static function () use ($k, $p): int { $id = Warteliste::vormerken($k, ['terminart' => 'akut', 'patient' => $p, 'handy' => '0171 2345671', 'warte_bis' => '28'], 'x')['id']; Zeit::$jetzt += 60; return $id; };
$termin = static fn(string $tag, string $uhr): int => Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr($tag, $uhr), 'patient' => $p, 'handy' => '', 'schon' => true, 'quelle' => 'homepage'], 'Patient')['id'];
$stand = static fn(int $id): string => (string)Speicher::zeile('SELECT stand FROM warteliste WHERE id = ?', [$id])['stand'];
$angebot = static fn(int $id): int => Speicher::zahl('SELECT COALESCE(t.beginn, 0) FROM warteliste w LEFT JOIN termine t ON t.id = w.angebot WHERE w.id = ?', [$id]);

// ---- Hat er inzwischen selbst gebucht (Homepage, Telefon), wartet er nicht mehr und bekommt keine SMS
$w = $wartet(); $t = $termin('2027-01-14', '10:00');
check(Warteliste::lauf($k) === 0 && $stand($w) === 'fertig', 'selbst gebucht: kein Angebot mehr');

// ---- Wer schon einen Termin hat, möchte früher kommen: später wird von selbst nichts angeboten
$w = $wartet(); Zeit::$jetzt = uhr('2027-01-14', '09:05');
check(Warteliste::lauf($k) === 0 && $stand($w) === 'wartet', 'nichts nach dem Termin, den er schon hat');

// ---- Die Zeit, die er eben selbst abgesagt hat, bekommt er nicht gleich wieder angeboten; sagt die Praxis ab, schon
Zeit::$jetzt = uhr('2027-01-12', '09:10');
Speicher::tun("UPDATE warteliste SET zeiten = '{\"tage\":[4],\"haelfte\":\"\"}' WHERE id = ?", [$w]);
Termine::absagen($k, $t, 'Patient am Telefon', null, Termine::WUNSCH);
check(Warteliste::lauf($k) === 1 && $angebot($w) === uhr('2027-01-14', '10:05'), 'nicht die eben abgesagte Zeit: ' . date('d.m. H:i', $angebot($w)));
Warteliste::ablehnen($k, $w, false, 'x');

// ---- Ein bloßes Angebot ist noch kein Termin: Sein Link gilt weiter, und er bleibt in der Telefonliste. Erst die Zusage beendet beides.
$t = $termin('2027-01-15', '10:00'); Termine::absagen($k, $t, 'x');
Speicher::tun("INSERT INTO terminlinks(kennung, code_hash, terminart, person, daten, quelle, ab, bis, stand, wer, zeit, geaendert) SELECT 'k', 'h', 'akut', person, '', 'recall', '2027-01-12', '2027-02-12', 'offen', 'x', 0, 0 FROM termine WHERE id = ?", [$t]);
Speicher::tun("INSERT INTO ausfaelle(marke, von, bis, weiter, wer, zeit, geaendert) VALUES('m', 0, 0, 'anruf', 'x', 0, 0)");
Speicher::tun("INSERT INTO telefonliste(ausfall, person, art, grund, beginn, zeit) SELECT 1, person, 'absage', 'test', beginn, 0 FROM termine WHERE id = ?", [$t]);
Speicher::tun('INSERT INTO ausfall_termine(termin, ausfall, zeile) VALUES(?, 1, 1)', [$t]);
$offen = static fn(): string => Speicher::zeile('SELECT stand FROM terminlinks')['stand'] . ' ' . Speicher::zeile('SELECT stand FROM telefonliste')['stand'];
$w = $wartet();
check(Warteliste::lauf($k) === 1 && $offen() === 'offen offen', 'Angebot läuft: ' . $offen());
Zeit::$jetzt += 3601; Warteliste::abgleichen($k);
check($stand($w) === 'wartet' && $offen() === 'offen offen', 'Frist um: ' . $offen());
Zeit::$jetzt -= 3601;
check(Warteliste::lauf($k) === 1, 'nächstes Angebot'); Warteliste::annehmen($w);
check($stand($w) === 'fertig' && $offen() === 'erledigt termin', 'zugesagt: ' . $offen());

// ---- Er wartete auf etwas Früheres als seinen Termin und hat den Termin nun wahrgenommen: Er wartet nicht mehr und bekommt keine SMS
Speicher::tun("UPDATE termine SET stand = 'abgesagt' WHERE stand IN ('gebucht', 'vorgemerkt')"); Zeit::$jetzt = uhr('2027-02-01', '09:00');
$sms = static fn(): int => count(glob("$dir/ausgang/*.json") ?: []);
$t = $termin('2027-02-04', '10:00'); Zeit::$jetzt += 60; $w = $wartet(); $davor = $sms();
Warteliste::abgleichen($k); check($stand($w) === 'wartet', 'der Termin von vorher beendet das Warten nicht');
Zeit::$jetzt = uhr('2027-02-08', '09:00');
check(WartelisteFrist::hatte((array)Warteliste::eine($k, $w)) === '2027-02-04' && Warteliste::lauf($k) === 0 && $stand($w) === 'wartet', 'Tag vorbei, nichts vermerkt: bleibt stehen, aber keine SMS von selbst');
Ansicht::$r = ['kalender' => true]; check(str_contains(WartelisteTabelle::seite($k), 'Hatte am 04.02. einen Termin. Wartet er noch?'), 'das Team sieht es');
Termine::stand($k, $t, 'da', 'x'); check(Warteliste::lauf($k) === 0 && $stand($w) === 'fertig' && $sms() === $davor, 'wahrgenommen: wartet nicht mehr');
// Nicht erschienen: Er wartet weiter. Ein Termin vor „Frühestens ab“ zählt nicht
$t = $termin('2027-02-11', '10:00'); Zeit::$jetzt += 60; $w = $wartet(); Zeit::$jetzt = uhr('2027-02-12', '07:00'); Termine::stand($k, $t, 'nicht_erschienen', 'x'); Warteliste::abgleichen($k);
check($stand($w) === 'wartet' && WartelisteFrist::hatte((array)Warteliste::eine($k, $w)) === '', 'nicht erschienen: wartet weiter'); Warteliste::streichen($w);
$t = $termin('2027-02-15', '10:00'); Zeit::$jetzt += 60; $w = Warteliste::vormerken($k, ['terminart' => 'akut', 'patient' => $p, 'handy' => '', 'warte_bis' => '0', 'warte_ab' => '2027-04-01'], 'x')['id'];
Zeit::$jetzt = uhr('2027-02-15', '10:30'); Termine::stand($k, $t, 'da', 'x'); Warteliste::abgleichen($k); check($stand($w) === 'wartet', 'möchte erst ab April wieder kommen');
echo "Warteliste an den Nahtstellen in Ordnung.\n";
