<?php
declare(strict_types=1);
// Krankschreibung am Telefonmenü gewünscht (Auftrag „wunsch“ nach der Buchung): steht am Termin wie bei der Online-Buchung ohne Tage. Heute ist Dienstag, 12.01.2027, 9 Uhr. Nur erfundene Daten.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/menue_hilfe.php';
use PraxisherzKalender\{Ansicht, Menue, MenueAuftrag, MenueWunsch, Speicher, TagAnsicht, Terminarten, Termine, VergebenAnsicht, Zeit};

$HEUTE = '2027-01-12';
Zeit::$jetzt = uhr($HEUTE, '09:00');
Speicher::$data = ($dir = einrichten()) . '/daten';
verbinden($dir);
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
menue_an($dir, $k);
$vermerkt = static fn(): int => Speicher::zahl('SELECT COUNT(*) FROM verlauf WHERE was = ?', [MenueWunsch::VERLAUF]);

$x = bucht_am_telefon(); $vor = Termine::eins($k, $x['termin']);
check(!$vor['au_fragen'] && $vor['au'] === null, 'ohne Wunsch nichts dazu');
$bei = ['vorgang' => $x['vorgang'], 'au' => true];
// Nur für den eigenen Termin und nur mit einem gültigen Auftrag
foreach (['fremder Anruf' => [anruf(), $bei], 'fremdes Anliegen' => [$x['anruf'], ['vorgang' => 'v9'] + $bei], 'andere Nummer' => [$x['anruf'], $bei + ['nummer' => FESTNETZ]], 'nicht gewünscht' => [$x['anruf'], ['au' => 1] + $bei], 'ohne Anliegen' => [$x['anruf'], ['au' => true]],
    'abgelaufen' => [$x['anruf'], $bei + ['zeit' => Zeit::jetzt() - 301, 'bis' => Zeit::jetzt() - 1]]] as $was => [$anruf, $mehr]) check(frage('wunsch', $anruf, $mehr) === null && !Termine::eins($k, $x['termin'])['au_fragen'], $was . ': nichts');
check($vermerkt() === 0, 'nichts vermerkt');

$n = auftrag('wunsch', $x['anruf'], $bei);
check(MenueAuftrag::runde($k) === ['zu' => 1] && antwort($n) === null && glob(Menue::ordner('arbeit') . '/*.json') === [], 'übernommen, das Telefon wartet nicht auf eine Antwort');
$t = Termine::eins($k, $x['termin']);
check($t['au_fragen'] && $t['au'] === null && $t['fassung'] === $vor['fassung'] + 1 && array_diff_key($t, ['au_fragen' => 1, 'fassung' => 1]) === array_diff_key($vor, ['au_fragen' => 1, 'fassung' => 1]), 'nur der Wunsch kommt dazu, Tage nie erfunden');
frage('wunsch', $x['anruf'], $bei);
check($vermerkt() === 1 && Termine::eins($k, $x['termin'])['fassung'] === $t['fassung'], 'zweimal ist einmal');
Ansicht::$r = ['kalender' => true];
check(str_contains(TagAnsicht::seite($k, $HEUTE), 'AU-Wunsch erfragen'), 'auf der Tagesseite wie nach einer Online-Buchung');

// Am Vortag in der schmalen Karte rechts
$vortag = Zeit::plus($t['tag'], -1); Zeit::$jetzt = uhr($vortag, '09:00');
check(preg_match('~kal-naechster.*am Telefon gebucht · [^<]*AU-Wunsch erfragen~s', TagAnsicht::seite($k, $vortag)) === 1, 'auch am nächsten Termintag rechts');
Zeit::$jetzt = uhr($HEUTE, '09:00');
// Nur die Notiz geändert: Der Wunsch bleibt offen, bis Tage dastehen oder jemand den Haken herausnimmt
$offen = static fn(): bool => Termine::eins($k, $x['termin'])['au_fragen'];
$haken = 'name="au_offen" value="1" checked';
check(str_contains(VergebenAnsicht::aendern($t), $haken), 'Haken „AU-Wunsch noch offen“');
Termine::angabenAendern($k, $x['termin'], ['notiz' => 'kommt mit Begleitung', 'au_offen_da' => '1', 'au_offen' => '1'], 'x'); check($offen(), 'nur die Notiz geändert: Wunsch bleibt');
Termine::angabenAendern($k, $x['termin'], ['notiz' => 'ohne die neuen Felder'], 'x'); check($offen(), 'ältere Seite: Wunsch bleibt');
$davor = Speicher::zeile('SELECT daten FROM termine WHERE id = ?', [$x['termin']])['daten']; $zurueck = static fn(): int => Speicher::tun('UPDATE termine SET daten = ? WHERE id = ?', [$davor, $x['termin']]);
Termine::angabenAendern($k, $x['termin'], ['au_offen_da' => '1'], 'x'); check(!$offen() && !str_contains(VergebenAnsicht::aendern((array)Termine::eins($k, $x['termin'])), 'au_offen'), 'Haken heraus: geklärt'); $zurueck();
Termine::angabenAendern($k, $x['termin'], ['au' => '1', 'au_vor' => '0', 'au_tage' => '3', 'au_offen_da' => '1', 'au_offen' => '1'], 'x'); check(!$offen() && Termine::eins($k, $x['termin'])['au']['tage'] === 3, 'Tage eingetragen: geklärt');
$zurueck(); $t = Termine::eins($k, $x['termin']); check($t['au_fragen'], 'Ausgangslage');

// Patient zugeordnet: Der Wunsch bleibt. Abgesagt: Es gibt nichts mehr zu vermerken
ordnetZu($x['vorgang'], ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'], 1); PraxisherzKalender\MenuePatient::runde($k);
$t = Termine::eins($k, $x['termin']); check($t['name'] === 'Mustermann, Max' && $t['au_fragen'], 'bleibt nach dem Zuordnen');
$y = bucht_am_telefon(['nummer' => '+491701234568']); Speicher::tun("UPDATE termine SET stand = 'abgesagt' WHERE id = ?", [$y['termin']]);
frage('wunsch', $y['anruf'], ['vorgang' => $y['vorgang'], 'au' => true, 'nummer' => '+491701234568']); check($vermerkt() === 1, 'abgesagter Termin bleibt, wie er ist');
echo "Kalender: Krankschreibung am Telefonmenü gewünscht in Ordnung.\n";
