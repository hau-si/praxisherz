<?php
declare(strict_types=1);
// Andere Zeiten und Unterbesetzung online: Was hinausgeht, wechselt mit der geltenden Zeile; neue Zeiten erst nach „In T2med gesperrt“ für dieses Mal; bei Unterbesetzung bleibt online etwas übrig.
// Das Modul Homepage ist nachgestellt (bote.php). Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Absagelink, Besetzung, Frei, Kalendertage, Oeffnung, Online, Speicher, T2medSperre, Terminarten, Zeit, Zeitplaene};

$dir = einrichten(); mkdir("$dir/homepage", 0770); Online::$austausch = "$dir/homepage"; Speicher::$data = "$dir/daten";
$texte = ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]];
$basis = static function (array $ereignisse = []) use ($dir, $texte, &$k): array { verbinden($dir, $ereignisse, [], $texte); $k = modul($dir); return Oeffnung::paket($k); };
$paket = $basis(); Absagelink::setzen(true);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$an = ['online' => '1', 'vorlauf_tage' => '14', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'];
Online::speichern($k, 'akut', $an, 'Dr. Beispiel');
/** Ein paar Runden wie im Dienst: rechnen, übertragen, bestätigen */
$runden = static function (int $n = 3) use (&$k): void { for ($i = 0; $i < $n; $i++) { Zeit::$jetzt += 601; bote(); Online::schritt($k); } bote(); };
Online::schritt($k); $runden();
check(angebot('2027-01-14') === ['10:05', '10:15', '10:25', '10:35', '10:45', '10:55'], 'jede zweite Zeit online: ' . implode(' ', angebot('2027-01-14')));

// ---- Unterbesetzt, „nur jede zweite Zeit“: Es bleiben 10:00, 10:10 … Davon geht wieder jede zweite hinaus, nie null ----
Besetzung::speichern('akut', '50');
foreach ([33 => 2, 50 => 3, 67 => 4] as $anteil => $soll) {
    Speicher::tun('UPDATE terminarten SET homepage_anteil = CAST(? AS INTEGER)', [$anteil]);
    Besetzung::setzen('2027-01-14', 'knapp', 'Carla'); Online::schritt($k); $runden(4);
    $da = array_column(array_filter(Frei::tag('akut', '2027-01-14', $paket)['plaetze'], static fn(array $p): bool => $p['frei'] || $p['online']), 'uhr');
    check($da === ['10:00', '10:10', '10:20', '10:30', '10:40', '10:50'] && count(angebot('2027-01-14')) === $soll && !array_diff(angebot('2027-01-14'), $da) && !in_array('10:00', angebot('2027-01-14'), true), "Anteil $anteil: " . implode(' ', angebot('2027-01-14')));
}
// Auch wenn vom Zeitraum nur zwei Zeiten bleiben
Speicher::tun('UPDATE terminarten SET homepage_anteil = 50');
Terminarten::zeitenSpeichern($k, 'akut', ['do' => '10-10:20'] + WOCHE); Online::schritt($k); $runden(4);
check(angebot('2027-01-14') === ['10:10'], 'zwei bleiben, eine geht online: ' . implode(' ', angebot('2027-01-14')));
Terminarten::zeitenSpeichern($k, 'akut', WOCHE); Online::schritt($k); $runden(4);
$w = Online::warum($k, ['2027-01-14'], $paket)['2027-01-14']['akut'];
check($w[uhr('2027-01-14', '10:05')]['wort'] === 'unterbesetzt' && $w[uhr('2027-01-14', '10:00')]['wort'] === 'bleibt fürs Team', 'Grund für das Team: ' . json_encode(array_column($w, 'wort'), JSON_UNESCAPED_UNICODE));
$b = Online::beispiel(Terminarten::eine('akut'), $paket);
check($b !== null && $b['zahl'] === 12, 'Beispiel zählt den nächsten Tag');
// „keine“: alles zurück; der Tag zählt nicht mehr als nächster Termintag
Besetzung::speichern('akut', '0'); Online::schritt($k); $runden(4);
check(angebot('2027-01-14') === [] && angebot('2027-01-15') !== [], 'an diesem Tag nichts online');
Speicher::tun('UPDATE terminarten SET vorlauf_tage = 0'); Zeit::$jetzt = uhr('2027-01-13', '12:00'); Online::schritt($k); $runden(4);
check(angebot('2027-01-14') === [] && angebot('2027-01-15') !== [], 'heute und am nächsten Termintag: Der unterbesetzte Tag wird übersprungen');
Besetzung::setzen('2027-01-14', '', 'Carla'); Online::schritt($k); $runden(4);
check(angebot('2027-01-14') !== [] && angebot('2027-01-15') === [], 'aufgehoben: wieder da');
Speicher::tun('UPDATE terminarten SET vorlauf_tage = 14');

// ---- Andere Zeiten nach dem Urlaub: Zuerst nur, was jede Woche gesperrt ist, der Rest nach dem Klick ----
$paket = $basis([['id' => 'u1', 'art' => 'urlaub', 'von' => '2027-02-08', 'bis' => '2027-02-19', 'titel' => 'Praxisurlaub']]);
Zeitplaene::speichern($k, 'akut', 'nach_urlaub', ['wochen' => 1, 'zeit' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-11')], 'Carla');
Zeit::$jetzt = uhr('2027-02-12', '09:00'); melden(); Online::schritt($k); $runden(4);
check(min(angebot('2027-02-22')) === '10:05' && max(angebot('2027-02-22')) === '10:55' && max(angebot('2027-02-24')) === '08:55' && T2medSperre::unbestaetigt('akut', $paket) === 'Mo 22. bis Fr 26. Februar, 08:00–11:00', 'vor dem Klick: ' . implode(' ', angebot('2027-02-22')) . ' | ' . T2medSperre::unbestaetigt('akut', $paket));
$o = T2medSperre::offen($paket);
T2medSperre::bestaetigenPosten(array_map(static fn(array $p): string => $p['kennung'] . ':' . $p['pruef'], $o), 'Dr. Beispiel', $paket); Online::schritt($k); $runden(4);
check(min(angebot('2027-02-22')) === '08:05' && count(angebot('2027-02-22')) === 18 && max(angebot('2027-02-24')) === '10:55', 'danach alle: ' . count(angebot('2027-02-22')));
// Im Angebot steht nie ein Grund, eine Regel oder ein Name
check(!preg_match('/urlaub|quartal|besetz|knapp|regel|Carla|Dr\. Beispiel|plan/i', (string)json_encode(array_diff_key(soll(), ['texte' => 1]), JSON_UNESCAPED_UNICODE)) && !preg_match('/praxisurlaub|quartal|unterbesetzt|Carla/i', (string)json_encode(soll()['texte'], JSON_UNESCAPED_UNICODE)) && array_unique(array_map(static fn(array $a): string => implode(',', array_keys($a)), soll()['angebot'])) === [implode(',', array_keys(soll()['angebot'][0]))], 'nach außen nur Zeiten');
// Der Urlaub wird verschoben: Die falschen Zeiten kommen zurück
$paket = $basis([['id' => 'u1', 'art' => 'urlaub', 'von' => '2027-02-08', 'bis' => '2027-02-17', 'titel' => 'Praxisurlaub']]); Online::schritt($k); $runden(4);
check(min(angebot('2027-02-18')) === '10:05' && !array_filter(angebot('2027-02-18'), static fn(string $u): bool => $u < '10:00'), 'neues Mal, neue Bestätigung: ' . implode(' ', angebot('2027-02-18')));
// Wechsel der geltenden Zeile um Mitternacht: am Tag nach der Urlaubswoche wieder die gewohnten Zeiten
check(min(angebot('2027-02-25')) === '10:05' && count(angebot('2027-02-25')) === 6, 'eine Woche später wie immer: ' . implode(' ', angebot('2027-02-25')));
Zeitplaene::tagSetzen($k, '2027-02-25', ['akut' => '10-10:30'], 'Carla'); Online::schritt($k); $runden(4);
check(angebot('2027-02-25') === ['10:05', '10:15', '10:25'], 'kürzerer Tag: Der Rest kommt zurück; was jede Woche gesperrt ist, bleibt ohne neuen Klick online');
echo "Kalender: andere Zeiten und Unterbesetzung online in Ordnung.\n";
