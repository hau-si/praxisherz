<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// „Daten prüfen“ (PraxisherzDaten in der Modulhilfe): offene Fragen, Vorbelegung, Prüfung, Vergleich, Meldungen, Geräteliste und das Feld „pruefen“ der
// Patientenkarte mit Rechten. Nur erfundene Daten.
require __DIR__ . '/lib.php';
$root = dirname(__DIR__, 2);
require_once $root . '/core/php/modul/Praxisherz.php';
require_once $root . '/core/php/Verzeichnis.php';

use Praxisherz\Core\Verzeichnis;

$dir = tmpdir();
mkdir("$dir/patienten"); mkdir("$dir/meldungen"); mkdir("$dir/geraete");
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
/** Als Basis schreiben; danach liest das Modul wieder nur. */
$basis = static function (callable $f) use ($dir): mixed {
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    $o = $f(); Verzeichnis::zuruecksetzen();
    return $o;
};
const EVA = ['nummer' => '77', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-06'];
check(PraxisherzDaten::auftrag(EVA) === null, 'ohne Verzeichnis kein Auftrag');
$rid = $basis(static fn() => Verzeichnis::speichern(0, ['nummer' => '77', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '06.05.1980', 'tel' => ['0170 1234567'], 'email' => 'eva@example.org'], 'patient', 'Test'));
$melden = static fn(array $m, string $modul = 'fragebogen'): string => $basis(static fn() => Verzeichnis::melden(['format' => 1] + $m, $modul));

// Nichts beantwortet: drei Fragen, Unterschrift, keine Rechnungszeile
$a = PraxisherzDaten::auftrag(EVA);
check(array_keys($a['fragen']) === ['email', 'sms', 'erinnerung'] && $a['unterschrift'] && !$a['alles_da'] && $a['knopf'] === 'Fertig' && $a['rechnung'] === null && $a['hinweis'] === PraxisherzDaten::HINWEIS
    && $a['handy'] === '+491701234567' && $a['handy_anzeige'] === '0170 1234567' && $a['gruss'] === 'Guten Tag Eva Beispiel', 'Auftrag: ' . json_encode($a));
check(PraxisherzDaten::auftrag(['nummer' => '78'] + EVA) === null && PraxisherzDaten::auftrag(['nummer' => '', 'geburtsdatum' => '1981-01-01'] + EVA) === null, 'nur bei sicherem Treffer');

// Versicherung unbekannt: Ein Gerät, das sie erfragen kann, bekommt Rechnungsweg und PVS gleich mit; sie zählen nur nach „Privat“
$ptv = ['titel' => 'T', 'text' => 'Text', 'frage' => 'F'];
$v = PraxisherzDaten::auftrag(EVA, $ptv, true);
check($a['versicherung'] === null && $a['ohne'] === ['versicherung'] && str_contains(PraxisherzDaten::hinweisOhne($a, ['versicherung' => 'Grund']), 'Nicht dabei: Versicherung (Grund).'), 'älteres Gerät: am PC gesagt');
check($v['versicherung'] === PraxisherzDaten::VERSICHERUNG && $v['rechnung']['wert'] === '' && $v['abrechnung'] === $ptv && $v['ohne'] === [] && PraxisherzDaten::hinweisOhne($v, []) === '', 'gefragt: ' . json_encode($v));
$roh = ['rechnung' => 'post', 'abrechnung' => 'ja'];
foreach (['', 'gesetzlich', 'quatsch'] as $w) check(($x = PraxisherzDaten::pruefen($v, ['versicherung' => $w] + $roh)['antwort']) && $x['rechnung'] === '' && $x['abrechnung'] === '' && $x['versicherung'] === ($w === 'gesetzlich' ? $w : ''), "nur bei Privat: $w");
$x = PraxisherzDaten::pruefen($v, ['versicherung' => 'privat'] + $roh)['antwort'];
$m = PraxisherzDaten::meldung($v, $x, true);
check($m['versicherung'] === 'privat' && $m['rechnung'] === 'post' && $m['einwilligung_abrechnung'] === 'ja' && !isset(PraxisherzDaten::meldung($v, $x, false)['einwilligung_abrechnung']), 'Meldung: ' . json_encode($m));
check(!isset(PraxisherzDaten::meldung($v, PraxisherzDaten::pruefen($v, [])['antwort'], false)['versicherung']), 'unbeantwortet bleibt offen');

// Antwort prüfen: Ungültiges wird genannt und nie übernommen, Unbeantwortetes bleibt offen
$p = PraxisherzDaten::pruefen($a, ['handy' => '030 123456', 'email' => 'falsch', 'fragen' => ['email' => 'ja', 'sms' => 'vielleicht', 'fremd' => 'ja'], 'rechnung' => 'mail']);
check(array_keys($p['fehler']) === ['handy', 'email'] && $p['antwort'] === ['handy' => '', 'email' => '', 'fragen' => ['email' => 'ja'], 'rechnung' => '', 'abrechnung' => '', 'versicherung' => ''], 'Festnetz und falsche Adresse: ' . json_encode($p));
$p = PraxisherzDaten::pruefen($a, ['handy' => '0171 7654321', 'email' => 'Eva@Example.org', 'fragen' => ['email' => 'ja', 'sms' => 'nein']]);
check($p['fehler'] === [] && PraxisherzDaten::vergleich($a, $p['antwort']) === [['was' => 'Handy', 'bisher' => '0170 1234567', 'neu' => '0171 7654321']], 'nur Geändertes im Vergleich: ' . json_encode($p));
check(PraxisherzDaten::vergleich($a, PraxisherzDaten::pruefen($a, [])['antwort']) === [], '„Alles stimmt“: nichts zu tun');

// Meldung: geprüft + Antworten; „ja“ nur mit Unterschrift; Geändertes erst beim Übernehmen
$m = PraxisherzDaten::meldung($a, $p['antwort'], false);
check($m['geprueft'] === true && !isset($m['einwilligung']) && $m['einwilligung_sms'] === 'nein' && !isset($m['handy']), 'ohne Unterschrift kein „ja“: ' . json_encode($m));
$m = PraxisherzDaten::meldung($a, $p['antwort'], true);
check($m['einwilligung'] === 'ja' && $melden($m) === 'ok', 'Meldung angenommen');
$b = PraxisherzDaten::auftrag(EVA);
check(array_keys($b['fragen']) === ['erinnerung'] && $b['email_stand'] === 'ja' && $b['handy'] === '+491701234567', 'nur noch die offene Frage: ' . json_encode($b));
$u = PraxisherzDaten::meldungAenderungen($b, $p['antwort'], 'Carla');
check(!isset($m['kontakt_bestaetigt']) && $u['kontakt_bestaetigt'] === true, '„Übernehmen“ ist eine Bestätigung des Teams, die Antwort des Patienten allein nicht');
check($u['handy'] === '+491717654321' && $u['wer'] === 'Carla' && !isset($u['email']) && $melden($u) === 'ok' && PraxisherzDaten::auftrag(EVA)['handy'] === '+491717654321', 'Übernehmen: ' . json_encode($u));
check(PraxisherzDaten::meldungAenderungen(PraxisherzDaten::auftrag(EVA), $p['antwort'], 'Carla') === null, 'schon übernommen');
$melden(['patient' => EVA, 'einwilligung_erinnerung' => 'nein']);
$c = PraxisherzDaten::auftrag(EVA);
check($c['fragen'] === [] && !$c['unterschrift'] && $c['alles_da'] && $c['knopf'] === 'Alles stimmt' && $c['hinweis'] === '', 'alles beantwortet: ein Tipp genügt');
// Nur mündlich zugestimmt: die Frage kommt wieder (die Unterschrift fehlt noch)
$melden(['patient' => EVA, 'einwilligung_erinnerung' => 'ja', 'einw_quelle' => 'muendlich'], 'telefon');
check(array_keys(PraxisherzDaten::auftrag(EVA)['fragen']) === ['erinnerung'], 'mündlich bleibt offen');
$melden(['patient' => EVA, 'einwilligung_erinnerung' => 'ja']);

// Rechnungen nur bei Privatpatienten, vorbelegt; bei Nein zu E-Mails nur ein Hinweis
$melden(['patient' => EVA, 'versicherung' => 'privat']);
$d = PraxisherzDaten::auftrag(EVA);
check($d['rechnung']['wert'] === '' && !$d['alles_da'] && !$d['unterschrift'] && $d['knopf'] === 'Fertig', 'Rechnungsweg noch offen');
$p = PraxisherzDaten::pruefen($d, ['rechnung' => 'postdup'])['antwort'];
check(PraxisherzDaten::vergleich($d, $p) === [['was' => 'Rechnungen', 'bisher' => '', 'neu' => 'Per Post mit Duplikat']] && PraxisherzDaten::meldungAenderungen($d, $p, 'Carla')['rechnung'] === 'postdup', 'Rechnungsweg im Vergleich');
$melden(['patient' => EVA, 'rechnung' => 'mail']);
$d = PraxisherzDaten::auftrag(EVA);
check($d['rechnung'] === ['wert' => 'mail', 'wahl' => PraxisherzDaten::RECHNUNG] && $d['alles_da'] && PraxisherzDaten::rechnungHinweis($d, []) === '', 'gespeichert und vorbelegt: ein Tipp genügt');
$melden(['patient' => EVA, 'einwilligung' => 'nein']);
$d = PraxisherzDaten::auftrag(EVA);
check(PraxisherzDaten::rechnungHinweis($d, []) === PraxisherzDaten::RECHNUNG_NEIN && PraxisherzDaten::rechnungHinweis($d, ['rechnung' => 'post']) === '', 'Hinweis, nichts erzwungen');
check(PraxisherzDaten::pruefen(['email' => ''] + $d, ['rechnung' => 'mail'])['fehler'] === ['rechnung' => PraxisherzDaten::RECHNUNG_ADRESSE], 'E-Mail ohne Adresse');

// Abrechnung über die PVS: nur bei Privat, nur ohne „ja“ oder „nein“, nur mit dem Text der Praxis; freiwillig; „ja“ nur mit Unterschrift
$pt = ['titel' => 'Einwilligung', 'text' => "Erster Absatz.\n\nZweiter Absatz.", 'frage' => 'Ich willige ein.'];
$basis(static fn() => Verzeichnis::versicherungSetzen($rid, 'gesetzlich', 'Test'));
check(PraxisherzDaten::auftrag(EVA, $pt)['abrechnung'] === null, 'nicht privat: kein Punkt');
$basis(static fn() => Verzeichnis::versicherungSetzen($rid, 'privat', 'Test'));
$q = PraxisherzDaten::auftrag(EVA, $pt);
check($q['ohne'] === [] && PraxisherzDaten::auftrag(EVA)['ohne'] === ['abrechnung'] && PraxisherzDaten::auftrag(EVA, $pt, true)['versicherung'] === null, 'bekannt privat: keine Frage danach');
check($q['abrechnung'] === $pt && $q['unterschrift'] && !$q['alles_da'] && $q['knopf'] === 'Fertig' && PraxisherzDaten::auftrag(EVA)['abrechnung'] === null, 'offen: ' . json_encode($q));
check(PraxisherzDaten::abrechnungText(['text' => ''] + $pt) === null && PraxisherzDaten::abrechnungText(['text' => str_repeat('x', PraxisherzDaten::ABRECHNUNG_MAX + 1)] + $pt) === null, 'leerer oder zu langer Text: nie gekürzt, dann kein Punkt');
check(PraxisherzDaten::pruefen($q, [])['fehler'] === [] && !isset(PraxisherzDaten::meldung($q, PraxisherzDaten::pruefen($q, [])['antwort'], false)['einwilligung_abrechnung']), 'unbeantwortet möglich');
$j = PraxisherzDaten::pruefen($q, ['abrechnung' => 'ja'])['antwort'];
check(PraxisherzDaten::brauchtUnterschrift($j) && !isset(PraxisherzDaten::meldung($q, $j, false)['einwilligung_abrechnung']) && PraxisherzDaten::meldung($q, $j, true)['einwilligung_abrechnung'] === 'ja', '„ja“ nur mit Unterschrift');
check(PraxisherzDaten::pruefen(PraxisherzDaten::auftrag(EVA), ['abrechnung' => 'ja'])['antwort']['abrechnung'] === '', 'nicht gefragt: zählt nicht');
check($melden(PraxisherzDaten::meldung($q, PraxisherzDaten::pruefen($q, ['abrechnung' => 'nein'])['antwort'], false)) === 'ok' && PraxisherzDaten::auftrag(EVA, $pt)['abrechnung'] === null, 'nach „nein“ kein Punkt mehr');

// Geräteliste für Einrichtung → Arbeitsplätze
mkdir("$dir/verbindungen");
file_put_contents("$dir/verbindungen/signatur.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/geraete"]]));
$k = new PraxisherzModul('signatur', [], "$dir/verbindungen");
check(PraxisherzDaten::geraeteMelden($k, [['id' => 'pad:3', 'name' => 'Pad Labor', 'mehr' => 'x']]) && json_decode(file_get_contents("$dir/geraete/pruefgeraete.json"), true) === ['format' => 1, 'geraete' => [['id' => 'pad:3', 'name' => 'Pad Labor']]], 'Geräte gemeldet');
check(!PraxisherzDaten::geraeteMelden(new PraxisherzModul('kasse', [], "$dir/verbindungen"), []), 'ohne Verbindung nichts');

// Patientenkarte: Feld „pruefen“ und die Schritte pruefen* nur mit dem Recht auf das Verzeichnis
$ruf = static function (array $ein, array $menue) use ($dir, $root): array {
    $code = 'require ' . var_export("$root/core/php/modul/Praxisherz.php", true) . '; PraxisherzPatienten::$ordner = ' . var_export("$dir/patienten", true) . ';
        $s = ["PRAXISHERZ_BENUTZER" => "bert", "PRAXISHERZ_CSRF" => "x", "PRAXISHERZ_MENUE" => ' . var_export(rawurlencode((string)json_encode($menue)), true) . ']; $_SERVER = ["REQUEST_METHOD" => "POST", "HTTP_X_PRAXISHERZ_CSRF" => "x"] + $s + $_SERVER;
        $laeuft = null;
        PraxisherzKarte::beantworten(new PraxisherzModul("signatur", $_SERVER), static fn() => [["text" => "Offen", "link" => "/signatur/"]], null,
            ["pruefen" => static function (array $p, array $in) use (&$laeuft): string { $laeuft = ["wo" => "Pad", "kennung" => $in["ziel"]]; return "Unterwegs."; }], "Vorgänge",
            static function () use (&$laeuft): array { return ["ziele" => [["id" => "pad:3", "name" => "Pad", "bereit" => true]], "laeuft" => $laeuft]; });';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $r);
    fwrite($r[0], (string)json_encode($ein + ['patient' => EVA])); fclose($r[0]);
    $aus = stream_get_contents($r[1]) . stream_get_contents($r[2]); proc_close($p);
    return json_decode($aus, true) ?? ['roh' => $aus];
};
$mit = ['basis' => ['patienten']];
$j = $ruf([], $mit);
check(count($j['zeilen'] ?? []) === 1 && $j['pruefen'] === ['ziele' => [['id' => 'pad:3', 'name' => 'Pad', 'bereit' => true]], 'laeuft' => null, 'vergleich' => null], 'Feld „pruefen“: ' . json_encode($j));
check(array_keys($ruf(['nur' => 'pruefen'], $mit)) === ['pruefen'], 'Nachfragen: nur dieses Feld');
$j = $ruf(['aktion' => 'pruefen', 'ziel' => 'pad:3'], $mit);
check($j['ok'] === true && $j['pruefen']['laeuft'] === ['wo' => 'Pad', 'kennung' => 'pad:3'], 'nach dem Schritt der neue Stand');
check(!isset($ruf([], [])['pruefen']) && isset($ruf(['aktion' => 'pruefen', 'ziel' => 'pad:3'], [])['error']) && $ruf(['nur' => 'pruefen'], []) === [], 'ohne Recht auf das Verzeichnis nichts');
echo "Daten prüfen in Ordnung.\n";
