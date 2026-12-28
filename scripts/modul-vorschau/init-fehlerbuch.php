<?php
declare(strict_types=1);
// Vorschau-Daten des QM-Moduls: Fehler- und Beschwerdebuch mit 29 erfundenen Einträgen aus zwölf Monaten (3 neu, 3 in Arbeit, davon eine Maßnahme überfällig,
// 23 erledigt; 3 Punkte für die Teambesprechung). Wird von init.php geladen. Feste Nummern (700001 …), damit Bilder und Tests einen Eintrag öffnen können.
use PraxisherzQm\{Fehlerbuch, Speicher};

$feZone = date_default_timezone_get();
date_default_timezone_set('Europe/Berlin');   // wie im Betrieb
if (array_sum(Fehlerbuch::zahlen()) === 0) {
    $feTag = static fn(int $vor): string => date('Y-m-d', (int)strtotime((-$vor) . ' days'));
    $feWer = ['anna' => 'Anna Beispiel', 'carla' => 'Carla Muster', 'erika' => 'Dr. med. Erika Beispiel'];
    $feNr = 700000;
    $feNeu = static function (int $vor, string $art, string $bereich, string $text, string $wer) use (&$feNr, $feTag, $feWer): int {
        $alt = Fehlerbuch::eintragen(['art' => $art, 'bereich' => $bereich, 'tag' => $feTag($vor), 'text' => $text] + ($wer === '' ? ['ohne' => '1'] : []), ['login' => $wer, 'name' => $feWer[$wer] ?? '']);
        Speicher::pdo()->exec('UPDATE fehlerbuch SET id = ' . ++$feNr . " WHERE id = $alt");
        return $feNr;
    };
    $feMassnahme = static fn(int $id, string $was, string $wer, int $vor, int $bis) => Fehlerbuch::massnahme($id, 0, ['titel' => $was, 'zustaendig' => $wer, 'pruefung' => $feTag($bis)], ['login' => 'anna', 'name' => ''], $feTag($vor));
    $feNeu(1, 'beinahe', 'rezepte', 'Rezept für falsche Stärke vorbereitet, vor der Ausgabe bemerkt', 'carla');
    $id = $feNeu(2, 'beschwerde', 'empfang', 'Lange Wartezeit am Montag, niemand hat Bescheid gesagt', 'anna');
    Fehlerbuch::beschwerde($id, 'weg', 'persoenlich'); Fehlerbuch::beschwerde($id, 'antwort', 'nein');
    Fehlerbuch::team($feNeu(5, 'beinahe', 'labor', 'Laborröhrchen ohne Etikett', ''), true);
    $feMassnahme($feNeu(8, 'beinahe', 'impfen', 'Impfstoff fast doppelt aufgezogen', 'carla'), 'Aufgezogene Spritzen sofort beschriften', 'Carla Muster', 7, -16);
    $feMassnahme($id = $feNeu(13, 'fehler', 'befunde', 'Auffälliger Befund lag zwei Tage in der Ablage statt beim Arzt', 'erika'), 'Auffällige Befunde noch am selben Tag vorlegen', 'Dr. med. Erika Beispiel', 12, 5);
    Fehlerbuch::team($id, true);
    $feMassnahme($id = $feNeu(15, 'beschwerde', 'telefon', 'Telefon am Vormittag dauernd besetzt', ''), 'Zweites Telefon von 8 bis 10 Uhr besetzen', 'Anna Beispiel', 14, -23);
    Fehlerbuch::team($id, true); Fehlerbuch::beschwerde($id, 'weg', 'internet'); Fehlerbuch::beschwerde($id, 'antwort', 'ja');
    // Erledigt: [vor Tagen, Art, Bereich, Text, wer, Was hat sich geändert?, erledigt nach Tagen]
    foreach ([[20, 'fehler', 'labor', 'Proben zu spät fertig, der Kurier war schon weg', 'anna', 'Proben stehen jetzt ab 11:30 Uhr zur Abholung bereit.', 11],
        [22, 'beinahe', 'empfang', 'Akte eines Patienten mit gleichem Nachnamen geöffnet, vor dem Gespräch bemerkt', 'carla', 'Am Empfang wird immer nach dem Geburtsdatum gefragt.', 6],
        [31, 'beinahe', 'rezepte', 'Rezept lag im falschen Fach', 'carla', 'Fächer sind jetzt nach Anfangsbuchstaben beschriftet.', 3], [40, 'fehler', 'rezepte', 'Dauermedikament vergessen, Patient kam zweimal', '', 'Vor der Ausgabe wird der Medikationsplan daneben gelegt.', 8],
        [48, 'beschwerde', 'telefon', 'Rückruf zugesagt, aber nicht erfolgt', 'anna', 'Rückrufe stehen jetzt in der Anruferliste mit Uhrzeit.', 5], [60, 'fehler', 'labor', 'Falsches Röhrchen für die Gerinnung verwendet', 'carla', 'Farbtafel hängt am Abnahmeplatz.', 4],
        [71, 'beinahe', 'rezepte', 'Unterschrift auf dem Rezept fehlte', '', 'Rezepte werden erst nach der Unterschrift einsortiert.', 2], [85, 'beinahe', 'labor', 'Beschriftung zweier Proben fast vertauscht', 'carla', 'Etiketten werden erst am Patienten gedruckt.', 7],
        [96, 'beschwerde', 'empfang', 'Gespräch am Empfang war im Wartezimmer zu hören', 'anna', 'Diskretionsabstand ist auf dem Boden markiert.', 14], [110, 'fehler', 'rezepte', 'Packungsgröße verwechselt', 'erika', 'Größe wird bei der Ausgabe laut vorgelesen.', 5],
        [124, 'beinahe', 'telefon', 'Nachricht auf einem Zettel verloren gegangen', '', 'Nachrichten kommen nur noch ins System.', 9], [138, 'fehler', 'befunde', 'Befund in die falsche Akte sortiert, am selben Tag bemerkt', 'carla', 'Zwei Merkmale werden vor dem Ablegen verglichen.', 3],
        [152, 'beinahe', 'rezepte', 'Allergie erst beim Ausdruck bemerkt', 'erika', 'Allergien stehen jetzt als Warnung vorn in der Akte.', 6], [170, 'fehler', 'labor', 'Probe über Nacht nicht gekühlt', 'anna', 'Die letzte Runde am Abend steht auf der Aufgabenliste.', 4],
        [189, 'beschwerde', 'empfang', 'Kein Hinweis auf die geänderte Sprechzeit', '', 'Änderungen stehen eine Woche vorher an der Tür.', 10], [205, 'beinahe', 'rezepte', 'Zwei Rezepte klebten aneinander', 'carla', 'Rezepte werden einzeln gezählt ausgegeben.', 1],
        [228, 'beschwerde', 'telefon', 'Bandansage war veraltet', 'anna', 'Die Ansage kommt jetzt aus den Öffnungszeiten.', 6], [246, 'fehler', 'labor', 'Anforderungsschein ohne Diagnose verschickt', 'carla', 'Schein wird vor dem Verpacken geprüft.', 5],
        [270, 'beinahe', 'befunde', 'Fax lag beim falschen Arzt', '', 'Eingang wird zweimal am Tag verteilt.', 4], [301, 'fehler', 'sonstiges', 'Notfallkoffer nach Übung nicht aufgefüllt', 'erika', 'Koffer wird nach jeder Übung mit Liste geprüft.', 2],
        [325, 'beinahe', 'labor', 'Abnahmematerial war abgelaufen', 'carla', 'Der Vorrat wird monatlich nach Ablaufdatum sortiert.', 3], [338, 'fehler', 'rezepte', 'Rezept an die falsche Apotheke geschickt', 'anna', 'Apotheke wird vor dem Senden bestätigt.', 5],
        [350, 'beinahe', 'empfang', 'Termin doppelt vergeben', '', 'Termine werden nur noch an einem Platz eingetragen.', 8]] as [$vor, $art, $bereich, $text, $wer, $satz, $nach]) {
        $id = $feNeu($vor, $art, $bereich, $text, $wer);
        if ($art === 'beschwerde') { Fehlerbuch::beschwerde($id, 'weg', 'telefon'); Fehlerbuch::beschwerde($id, 'antwort', 'ja'); }
        Fehlerbuch::erledigen($id, $satz, $feTag($vor - $nach));
    }
}
date_default_timezone_set($feZone);
