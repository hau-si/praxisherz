<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Liste aller Terminarten in den Einstellungen: Schalter für Homepage und Telefon, ein Klick, sonst der eine fehlende Schritt. Nur erfundene Daten; dort ist es Dienstag, 12.01.2027, 10:02 Uhr.
require __DIR__ . '/seitenhilfe.php';
require __DIR__ . '/menue_hilfe.php';
use PraxisherzKalender\{Anliegen, ArtenListe, Menue, Online, OnlineArten, Oeffnung, Speicher, T2medSperre, Terminarten, Zeit};

Zeit::$jetzt = uhr('2027-01-12', '10:02');
verbinden($dir); Speicher::$data = "$dir/daten"; Anliegen::$austausch = "$dir/austausch"; Online::$austausch = "$dir/homepage"; $k = modul($dir);
$h = static fn(string $pfad = '/einstellungen', string $rechte = 'kalender,einstellen'): string => anfrage($pfad, null, $rechte)['html'];
$zeile = static function (string $html, string $name): string { foreach (explode('<li', (string)(explode('</ul>', explode('kal-artliste', $html)[1] ?? '')[0])) as $l) if (str_contains($l, '<span>' . $name)) return $l; return ''; };
$satz = static fn(string $x): string => trim((string)preg_replace('/\s+/', ' ', strip_tags($x)));
$klick = static fn(string $art, string $wo, int $an = 1, array $mehr = [], string $rechte = 'einstellen'): array => $tun(['aktion' => 'art-schalter', 'art' => $art, 'wo' => $wo, 'an' => (string)$an] + $mehr, $rechte);
$folgt = static fn(array $a): string => anfrage(substr((string)explode('#', $a['ort'])[0], strlen('/kalender')), null, 'kalender,einstellen')['html'];

$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10]);
$html = $h();
check(str_contains($html, 'id="terminarten"') && $zeile($html, 'Akuttermin') !== '' && $zeile($html, 'Blutabnahme') !== '' && !str_contains($html, 'kal-arten'), 'jede Terminart eine Zeile');
$z = $zeile($html, 'Blutabnahme');
check(substr_count($z, 'class="schalter"') === 2 && substr_count($z, '<small>aus</small>') === 2 && str_contains($z, '10 Min.') && str_contains($z, 'aria-label="Blutabnahme auf der Homepage einschalten"') && str_contains($z, 'aria-label="Blutabnahme am Telefon einschalten"'), 'ab Werk überall aus: ' . $z);
check(!str_contains($html, 'style="') && !str_contains($zeile($html, 'Akuttermin'), 'kal-hinweis'), 'kein Schritt, solange niemand klickt');

// ---- Der eine fehlende Schritt, einer nach dem anderen ----
$fehlt = static function (string $art, string $wo, string $muster, string $ziel, string $name = 'Blutabnahme') use ($klick, $folgt, $zeile, $satz, $text): void {
    $a = $klick($art, $wo);
    check(!str_contains($a['ort'], 'fehler=') && str_contains($a['ort'], "schritt=$wo") && str_ends_with($a['ort'], '#terminarten'), "$muster: " . $a['ort']);
    $z = $zeile($folgt($a), $name);
    check(str_contains($satz($z), $muster) && !preg_match('/class="error"[^>]*>[^<]*' . preg_quote($muster, '/') . '/', $folgt($a)) && ($ziel === '' ? !str_contains($z, 'Dorthin') : str_contains($z, $ziel . '">Dorthin')) && substr_count($z, 'class="schalter an"') === 0, "$muster: " . $z);
};
$fehlt($blut, 'telefon', 'Bitte zuerst Terminzeiten eintragen.', '?art=' . $blut . '#wann');
$fehlt($blut, 'homepage', 'Bitte zuerst Terminzeiten eintragen.', '#wann');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE); Terminarten::zeitenSpeichern($k, $blut, ['mo' => '8-9', 'do' => '8-9']);
$fehlt($blut, 'telefon', 'Dafür braucht es das Modul Telefon', '');
$fehlt($blut, 'homepage', 'Dafür braucht es das Modul Homepage', '');
mkdir("$dir/austausch", 0770); if (!is_dir("$dir/homepage")) mkdir("$dir/homepage", 0770);
Terminarten::speichern($k, $blut, ['aktiv' => 0]); $fehlt($blut, 'telefon', 'Diese Terminart ist ausgeschaltet.', '&amp;mehr=name#name'); Terminarten::speichern($k, $blut, ['aktiv' => 1]);
$fehlt($blut, 'homepage', 'Die Notfall- und Krisenwörter müssen einmal ärztlich geprüft sein.', '#woerter');
Speicher::setzen('woerter_haken', (string)json_encode(['name' => 'Dr. Beispiel', 'zeit' => Zeit::jetzt()]));
$fehlt($blut, 'homepage', 'Sind diese Zeiten in T2med gesperrt? Sonst gibt es Termine doppelt: Mo Do 08:00–09:00.', '');

// ---- „Ja, sind gesperrt“ schaltet in einem ein, danach genügt überall ein Klick ----
$z = $zeile($h("/einstellungen?art=$blut&schritt=homepage"), 'Blutabnahme');
check(str_contains($z, 'name="gesperrt" value="1"') && str_contains($z, 'Ja, sind gesperrt: einschalten</button>'), $z);
$a = $klick($blut, 'homepage', 1, ['gesperrt' => '1']);
check(str_starts_with($text($a), 'Blutabnahme ist jetzt online buchbar.') && OnlineArten::weg(Terminarten::eine($blut)) === 'alle' && T2medSperre::unbestaetigt($blut, Oeffnung::paket($k)) === '', $text($a));
check(str_starts_with($text($klick($blut, 'telefon')), 'Blutabnahme ist in einigen Minuten am Telefon buchbar') && Menue::eingeschaltet($blut), 'Telefon mit einem Klick, bestätigt ist es schon');
$z = $zeile($h(), 'Blutabnahme');
check(substr_count($z, 'class="schalter an"') === 2 && str_contains($z, '<small>für alle</small>') && str_contains($z, '<small>wartet auf das Telefon</small>'), 'beide an: ' . $z);
telefon('ok');
check(str_contains($zeile($h(), 'Blutabnahme'), '<small>Ansagen entstehen</small>'), 'das Telefon kann sie noch nicht ansagen');
// Aus und wieder an: Tage, Anteil und Weg wie zuletzt
OnlineArten::speichern($k, $blut, ['online' => 'link', 'vorlauf_tage' => '42', 'vorlauf_min' => '2880'], 'x');
check(str_contains($zeile($h(), 'Blutabnahme'), '<small>mit Terminlink</small>'), 'mit Terminlink');
$klick($blut, 'homepage', 0); check(OnlineArten::weg(Terminarten::eine($blut)) === 'aus', 'aus');
$klick($blut, 'homepage'); $b = Terminarten::eine($blut);
check(OnlineArten::weg($b) === 'link' && (int)$b['vorlauf_tage'] === 42 && (int)$b['vorlauf_min'] === 2880, 'wieder an wie zuletzt');
check(str_contains($text($klick($blut, 'telefon', 0)), 'Ausgeschaltet.') && !Menue::eingeschaltet(), 'Telefon aus');

// ---- Akuttermin: dieselben Schalter wie bisher, seine Einstellungen bleiben ----
$vor = Terminarten::eine('akut');
$fehlt('akut', 'telefon', 'Sind diese Zeiten in T2med gesperrt?', '', 'Akuttermin');
check(str_starts_with($text($klick('akut', 'telefon', 1, ['gesperrt' => '1'])), 'Eingeschaltet.') && Menue::eingeschaltet('akut'), 'Akut am Telefon');
check(str_starts_with($text($klick('akut', 'homepage')), 'Online-Buchung eingeschaltet.') && array_diff_assoc(Terminarten::eine('akut'), $vor) === ['online' => 1, 'telefon' => 1], 'Akut online, sonst unverändert: ' . json_encode(array_diff_assoc(Terminarten::eine('akut'), $vor)));
check($text($klick('akut', 'homepage', 0)) === 'Online-Buchung ausgeschaltet.', 'und wieder aus');

// ---- Zu lang, zu viele, länger als die Terminart ----
$lang = Terminarten::speichern($k, '', ['name' => 'Ausführliche Beratung vor einer langen Reise', 'dauer' => 20]); Terminarten::zeitenSpeichern($k, $lang, ['fr' => '10-13']); T2medSperre::bestaetigen($lang, 'x', Oeffnung::paket($k));
$fehlt($lang, 'homepage', 'Der Name ist für die Homepage zu lang.', '&amp;mehr=absagen#absagen', 'Ausführliche');
$fehlt($lang, 'telefon', 'Der Name ist für die Ansage zu lang.', '"#tel-' . $lang, 'Ausführliche');
check(str_contains($h(), 'id="tel-' . $lang . '"'), 'das Feld dafür steht da, bevor sie eingeschaltet ist');
$tun(['aktion' => 'menue-speichern', 'art' => $lang, 'telefon' => '0', 'telefon_name' => 'Reiseberatung', 'telefon_tage' => '28', 'telefon_min' => '2880'], 'einstellen');
check(!Menue::eingeschaltet($lang) && Menue::ansagename(Terminarten::eine($lang)) === 'Reiseberatung' && !str_contains($text($klick($lang, 'telefon')), 'zu lang') && Menue::eingeschaltet($lang), 'kurzer Name, dann ein Klick');
check(str_contains($satz($h()), 'Welchen Termin möchten Sie? Sie sind akut krank: die 1. Reiseberatung: die 2. Für alles andere: die 3.') && str_contains($h(), 'Nur geänderte Sätze werden neu gesprochen.'), 'so klingt es');
foreach (['Eins', 'Zwei', 'Drei'] as $n) { $x = Terminarten::speichern($k, '', ['name' => $n, 'dauer' => 10]); Terminarten::zeitenSpeichern($k, $x, ['fr' => '8-9']); T2medSperre::bestaetigen($x, 'x', Oeffnung::paket($k)); if ($n !== 'Drei') $klick($x, 'telefon'); }
$fehlt($x, 'telefon', Menue::ZU_VIELE, '', 'Drei');
$anlass = Terminarten::anliegenSpeichern(0, ['name' => 'Langer Verband', 'terminart' => $blut, 'dauer' => '30']);
check(str_contains($satz($h("/einstellungen?art=$blut&mehr=absagen")), 'Nicht online, weil länger als 10 Minuten: Langer Verband.'), 'welche Anlässe fehlen');
Speicher::tun('UPDATE terminarten SET nr = 70 WHERE kennung = ?', [$blut]); $klick($blut, 'homepage', 0);
$fehlt($blut, 'homepage', 'Diese Terminart kann nicht online gehen, weil schon sehr viele angelegt wurden.', '');

// ---- Rechte und Unsinn ----
check(str_contains($text($klick($blut, 'telefon', 1, [], 'kalender')), 'Recht') && !Menue::eingeschaltet($blut), 'nur mit dem Recht „einstellen“');
foreach ([['gibtsnicht', 'telefon'], [$blut, 'fax'], ['', '']] as [$a, $wo]) check(str_contains($klick($a, $wo)['ort'], 'fehler='), "Unsinn: $a $wo");
echo "Kalender: Liste der Terminarten mit den Schaltern „Homepage“ und „Telefon“ in Ordnung.\n";
