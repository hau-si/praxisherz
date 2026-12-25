<?php
declare(strict_types=1);
// Vorschau-Daten des QM-Moduls: Teambesprechung mit einem abgeschlossenen Protokoll von vor vier Wochen und dem heutigen Termin (begonnen, damit er auch an einem
// geschlossenen Tag heute bleibt). Wird von init.php nach init-fehlerbuch.php geladen. Alles erfunden.
use PraxisherzQm\Besprechung;

$bsZone = date_default_timezone_get();
date_default_timezone_set('Europe/Berlin');   // wie im Betrieb
if (Besprechung::offene() === [] && Besprechung::letzte() === null) {
    $bsLeute = array_map(static fn(string $l, string $n): array => ['login' => $l, 'name' => $n, 'gruppen' => [], 'admin' => $l === 'anna', 'rechte' => ['lesen'], 'farbe' => 0, 'fehlt' => false, 'vertretung' => ''],
        ['anna', 'ben', 'carla', 'dana', 'emil'], ['Dr. med. Erika Beispiel', 'Ben Beispiel', 'Carla Muster', 'Dana Beispiel', 'Emil Muster']);
    $bsWer = static fn(int $i): array => ['login' => $bsLeute[$i]['login'], 'name' => $bsLeute[$i]['name']];
    $bsZiel = Besprechung::$austausch;
    Besprechung::$austausch = '';   // beim Anlegen niemand abwesend
    Besprechung::$zeiten = ['woche' => ['sprech' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'], [['08:00', '18:00']])], 'ereignisse' => []];   // jeden Tag offen: sonst rückte der heutige Termin am Wochenende auf Montag
    // Vor vier Wochen: zwei Themen, drei Aufgaben, abgeschlossen; Ben und Carla haben gelesen
    Besprechung::$jetzt = (int)strtotime('today 13:00 -28 days');
    if (date('N', Besprechung::$jetzt) > 5) Besprechung::$jetzt = (int)strtotime('last friday 13:00', Besprechung::$jetzt);      // am Wochenende gibt es keine Besprechung, sie rückte auf Montag
    $bsAlt = Besprechung::anlegen(['tag' => date('Y-m-d', Besprechung::$jetzt), 'uhr' => '13:00', 'art' => 'einmal', 'leitung' => 'anna', 'protokoll' => 'carla'], $bsLeute)['id'];
    $bsThema = static function (string $text, string $ergebnis, array $aufgaben, int $wer) use ($bsAlt, $bsLeute, $bsWer): void {
        Besprechung::vorschlagen($text, $bsWer($wer), $bsAlt);
        $id = (int)array_values(array_slice(Besprechung::themen($bsAlt), -1))[0]['id'];
        Besprechung::ergebnis($id, '', $ergebnis);
        foreach ($aufgaben as [$was, $login, $tage]) {
            $a = Besprechung::aufgabeNeu($id);
            foreach (['text' => $was, 'login' => $login, 'bis' => date('Y-m-d', strtotime("today +$tage days"))] as $f => $w) Besprechung::aufgabeFeld($a, $f, '', $w, $bsLeute);
        }
    };
    $bsThema('Grippeimpfung: Ablauf am Mittwoch', "Impfsprechstunde mittwochs 11 bis 12 Uhr.\nAufklärungsbögen liegen am Empfang.", [['Aushang für das Wartezimmer drucken', 'ben', -7]], 2);
    $bsThema('Neues Etikettengerät im Labor', 'Alle Etiketten vor der Abnahme drucken, nie auf Vorrat.', [['Kurzanleitung ans Gerät kleben', 'carla', -14], ['Ersatzrolle bestellen', 'anna', 3]], 1);
    Besprechung::abschliessen($bsAlt, $bsLeute, $bsWer(0));
    Besprechung::$jetzt += 7 * 86400;
    foreach (Besprechung::vomLetztenMal(['id' => 0, 'tag' => date('Y-m-d', Besprechung::$jetzt)]) as $a) if ($a['login'] === 'carla') Besprechung::erledigt((int)$a['id'], true, $bsWer(2));
    Besprechung::gelesen($bsAlt, $bsWer(1)); Besprechung::gelesen($bsAlt, $bsWer(2));
    // Heute und danach jeden Monat
    Besprechung::$jetzt = null;
    Besprechung::anlegen(['tag' => date('Y-m-d'), 'uhr' => '13:00', 'art' => 'monat', 'nr' => (int)date('j') > (int)date('t') - 7 ? 'L' : (string)min(4, intdiv((int)date('j') - 1, 7) + 1), 'leitung' => 'anna', 'protokoll' => 'carla'], $bsLeute);
    $bsHeute = (int)Besprechung::offene()[0]['id'];
    Besprechung::vorschlagen("Vertretung über den Jahreswechsel\nWer übernimmt die Rezepte am 2. Januar?", $bsWer(2), $bsHeute);
    Besprechung::vorschlaege(Besprechung::eine($bsHeute));
    foreach (Besprechung::themen($bsHeute) as $t) if (str_starts_with($t['titel'], 'Telefon am Vormittag')) Besprechung::ergebnis((int)$t['id'], '', "Zweites Telefon ab sofort von 8 bis 10 Uhr besetzt.\nRezepte bitte über das Kontaktformular.");
    Besprechung::daSetzen($bsHeute, 'dana', false, $bsLeute);
    Besprechung::$austausch = $bsZiel;
    Besprechung::$zeiten = null;
}
date_default_timezone_set($bsZone);
