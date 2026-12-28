<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Am Telefonmenü gebucht, dann „Arzt fällt aus“: Telefonliste, Ausdrucke, Zuordnung danach. Nur erfundene Daten; dort ist es Dienstag, 12.01.2027, 10:02 Uhr.
require __DIR__ . '/seitenhilfe.php';
require __DIR__ . '/menue_hilfe.php';
use PraxisherzKalender\{Anliegen, MenuePatient, Pflege, Speicher, Terminarten, Telefonliste, Zeit};

Zeit::$jetzt = uhr('2027-01-12', '10:02');
verbinden($dir);
Speicher::$data = "$dir/daten"; Anliegen::$austausch = "$dir/austausch";
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', ['di' => '10-13', 'mi' => '10-13'] + WOCHE);
menue_an($dir, $k);
$satz = static fn(string $h): string => trim((string)preg_replace('/\s+/', ' ', strip_tags(str_replace(['<br>', '</td>', '</small>'], ' ', $h))));
$alle = 'kalender,absagen_alle';
$menue = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/kalender/' => 'Kalender', '/telefon/' => 'Telefon'], 'ids' => ['/kalender/' => 'kalender', '/telefon/' => 'telefon']]))];
$liste = static fn(string $druck = ''): string => anfrage('/telefonliste' . $druck, null, $alle, $menue)['html'];
$fest = bucht_am_telefon(['nummer' => FESTNETZ]); $handy = bucht_am_telefon();

// ---- Tagesliste auf Papier: Wo der Name steht, gehört dazu ----
check(substr_count($satz(anfrage('/druck?tag=2027-01-12')['html']), 'ohne Namen am Telefon gebucht, Name auf der Aufnahme') === 2, 'Tagesliste gedruckt');

// ---- Arzt fällt aus: SMS ans Handy, das Festnetz kommt auf die Telefonliste – mit Nummer, Aufnahme und der Warnung, dass sie ungeprüft ist ----
$ids = [(string)$fest['termin'], (string)$handy['termin']];
$a = $tun(['aktion' => 'ausfall-eintragen', 'marke' => str_repeat('a', 32), 'von' => (string)Zeit::$jetzt, 'bis' => (string)uhr('2027-01-13', '00:00'), 'wer' => '0', 'sperren' => '1', 'weiter' => 'anruf', 'gezeigt' => implode(',', $ids), 'ids' => $ids], $alle);
check(Telefonliste::zahlen()['offen'] === 1 && str_contains($liste(), '2 Termine abgesagt.'), 'abgesagt: ' . $a['ort']);
$h = $liste();
check(str_contains($h, '<a class="kal-hoeren" href="/telefon/?id=' . $fest['vorgang'] . '">Aufnahme anhören</a>') && str_contains($h, '03023125200') && str_contains($h, 'Nummer nicht hinterlegt. Bitte Name und Geburtsdatum erfragen.'), 'Telefonliste');
check(str_contains($satz($liste('/druck')), 'ohne Namen Name auf der Aufnahme Akuttermin 03023125200 nicht hinterlegt, Geburtsdatum erfragen'), 'Telefonliste gedruckt');

// ---- Jemand anderes ruft an, auch noch ohne Namen: Das ist nicht der neue Termin des ersten ----
$neu = bucht_am_telefon(['nummer' => '+493023125999']);
check($neu['antwort']['stand'] === 'gebucht' && Zeit::tagVon($neu['antwort']['beginn']) === '2027-01-13' && Telefonliste::zahlen()['offen'] === 1, 'zwei ohne Namen sind zwei');

// ---- Zugeordnet: Der Name steht auf der Liste; war der zweite Anruf doch derselbe Patient, ist die Zeile erledigt ----
$eva = ['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-05'];
ordnetZu($fest['vorgang'], $eva, 1); MenuePatient::runde($k);
check(str_contains($satz($liste('/druck')), 'Beispiel, Eva geb. 05.05.1980') && !str_contains($liste(), 'Aufnahme anhören'), 'mit Namen');
ordnetZu($neu['vorgang'], $eva, 1); MenuePatient::runde($k);
check(Telefonliste::zahlen()['offen'] === 0 && (int)Speicher::zeile('SELECT neu FROM ausfall_termine WHERE termin = ?', [$fest['termin']])['neu'] === $neu['termin'], 'hat wieder einen Termin');

// ---- Die Pflege löscht nichts, was noch auf der Liste steht, und danach alles ----
ordnetZu($neu['vorgang'], null, 2); MenuePatient::runde($k); check(Telefonliste::zahlen()['offen'] === 1, 'Zuordnung aufgehoben: wieder offen');
Zeit::$jetzt += 3600; Pflege::lauf($k); check(str_contains($satz($liste('/druck')), 'Beispiel, Eva'), 'nach der Pflege');
Zeit::$jetzt = uhr('2027-02-15', '09:00'); Pflege::lauf($k);
check(Speicher::zahl('SELECT (SELECT COUNT(*) FROM termine) + (SELECT COUNT(*) FROM telefonliste) + (SELECT COUNT(*) FROM personen)') === 0, 'alles gelöscht');
echo "Kalender: Telefonmenü und „Arzt fällt aus“ in Ordnung.\n";
