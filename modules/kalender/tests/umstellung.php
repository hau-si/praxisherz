<?php
declare(strict_types=1);
// Update aus jeder früheren Fassung mit echtem Bestand: tests/bestand/fassung-<n>.sql hat der damalige Stand des Moduls selbst geschrieben (vergeben, zweimal verlegt, abgesagt,
// SMS verschickt und wartend, Tag gesperrt, „Rückgängig“ offen; ab Fassung 4 auch online gebucht und verlegt, in Fassung 5 eine zweite Terminart mit Luft und eine gesperrte Zeit). Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Ansicht, Belegt, Frei, Oeffnung, Online, Pflege, Rueckgaengig, Speicher, TagAnsicht, Tagessperre, Terminarten, Termine, Verzug, Zeitsperre};

Ansicht::$r = ['kalender' => true]; Ansicht::$csrf = 'x';
/** Datenordner mit dem alten Bestand; $vorher ändert ihn noch. @return array{0:string, 1:PraxisherzModul, 2:array<string,list<array<string,mixed>>>} dazu der Inhalt vor dem Update */
$alt = static function (int $v, string $vorher = ''): array {
    $dir = einrichten(); mkdir("$dir/homepage", 0770);
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]);
    $db = new PDO("sqlite:$dir/daten/kalender.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec(file_get_contents(__DIR__ . "/bestand/fassung-$v.sql") . $vorher);
    $bild = [];
    foreach ($db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $bild[$t] = $db->query("SELECT * FROM $t ORDER BY 1, 2")->fetchAll();
    $db = null;
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
    return [$dir, modul($dir), $bild];
};
for ($v = 1; $v < Speicher::VERSION; $v++) {
    [$dir, $k, $bild] = $alt($v);
    check(Speicher::zahl('PRAGMA user_version') === Speicher::VERSION && Speicher::zeilen('PRAGMA foreign_key_check') === [] && Speicher::zeile('PRAGMA integrity_check')['integrity_check'] === 'ok', "Fassung $v: heil");
    foreach ($bild as $t => $zeilen) {
        if (in_array($t, ['anliegen_woerter', 'einstellungen'], true)) continue;                         // bekommen Neues dazu
        $jetzt = Speicher::zeilen("SELECT * FROM $t ORDER BY 1, 2");
        check(count($jetzt) === count($zeilen), "Fassung $v, $t: " . count($zeilen) . ' → ' . count($jetzt));
        foreach ($zeilen as $i => $z) check(array_diff(array_keys(array_diff_assoc(array_map('strval', $z), array_map('strval', $jetzt[$i]))), $t === 'terminarten' ? ['vorlauf_tage', 'hinweis'] : []) === [], "Fassung $v, $t: Zeile $i verändert");
    }
    // Fassung 6: Vereinbart war ein Termin mit seinem ersten Eintrag im Verlauf; jede Terminart hat ihre Nummer, die nächste bekommt eine neue
    foreach ($bild['termine'] as $t) check(Speicher::zahl('SELECT vereinbart FROM termine WHERE id = ?', [$t['id']]) === min(array_column(array_filter($bild['verlauf'], static fn(array $x): bool => (int)$x['termin'] === (int)$t['id']), 'zeit')), "Fassung $v: Termin {$t['id']} vereinbart");
    $nr = array_map('intval', array_column(Speicher::zeilen('SELECT nr FROM terminarten ORDER BY rowid'), 'nr'));
    check($nr === range(1, count($bild['terminarten'])) && Speicher::wert('terminart_nr') === (string)count($nr) && Speicher::zahl('SELECT COUNT(*) FROM erinnerungen') === 0
        && Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE verschieben <> 0 OR vorbereitung_link <> 0') === 0, "Fassung $v: Nummern " . implode(',', $nr) . ', alles Neue aus');
    // Alles lesbar, alle Seiten und Wege gehen
    foreach ([1, 4, 6] as $id) { $t = Termine::eins($k, $id); check($t['stand'] === 'gebucht' && $t['notiz'] === 'alte Notiz' && str_ends_with($t['name'], ', Eva') && $t['handy'] !== '', "Fassung $v: Termin $id"); }
    check(Tagessperre::gilt('2027-01-15') && (Rueckgaengig::offen($k, 'carla')['text'] ?? '') === 'Termin abgesagt.' && Speicher::zeile('PRAGMA foreign_keys')['foreign_keys'] === 1, "Fassung $v: Tag gesperrt, „Rückgängig“");
    check(Rueckgaengig::ausfuehren($k, Rueckgaengig::offen($k, 'carla')['id'], 'carla', 'x') === 'Zurückgenommen.' && Termine::eins($k, 5)['stand'] === 'gebucht', "Fassung $v: vor dem Update abgesagt, danach zurückgenommen");
    $z = Zeitsperre::setzen(['tag' => '2027-01-14', 'von' => '10:30', 'bis' => '10:35'], 'x')['id'];
    try { Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-14', 'uhr' => '10:30', 'patient' => MAX], 'x'); check(false, 'gesperrt'); } catch (Belegt) { }
    Zeitsperre::freigeben($z);
    try { Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-14', 'uhr' => '10:20', 'patient' => MAX], 'x'); check(false, "Fassung $v: doppelt vergeben"); } catch (Belegt) { }
    check(Termine::verlegen($k, 4, ['tag' => '2027-01-14', 'uhr' => '10:45'], 'x')['id'] === max(array_column($bild['termine'], 'id')) + 1, "Fassung $v: Nummern gehen weiter");
    // Verzug: die verschickte SMS von früher zählt, die wartende noch nicht
    Verzug::setzen($k, 30, 'x');
    $l = Verzug::lage($k);
    check(array_column($l['sms'], 'id') === [1] && in_array(6, array_map(static fn(array $x): int => $x['termin']['id'], $l['anrufen']), true) && str_contains(TagAnsicht::seite($k, '2027-01-12'), 'Bleibt'), "Fassung $v: Verzug");
    $a = Terminarten::eine('akut');
    check([(int)$a['luft'], (int)$a['freigabe_uhr'], $a['freigabe']] === [0, 1080, $v >= 4 ? 'sofort' : 'abend'] && count(Frei::tag('akut', '2027-01-19', Oeffnung::paket($k))['plaetze']) === 12, "Fassung $v: ohne Luft, wer schon online bucht, behält „sofort“");
    check((int)Terminarten::eine(Terminarten::speichern($k, '', ['name' => 'Probe', 'dauer' => '10']))['nr'] === count($nr) + 1, "Fassung $v: nächste Nummer");
    Pflege::lauf($k);
}
[$dir, $k] = $alt(5);
check(count(Terminarten::liste()) === 2 && (int)Terminarten::liste()[1]['luft'] === 3 && Zeitsperre::amTag('2027-01-21') !== [], 'Fassung 5: zweite Terminart und gesperrte Zeit');

// Fassung 4: Der Link aus der Bestätigung sagt nach dem Update weiter ab, auch nach dem Verlegen; ist der ursprüngliche Termin schon gelöscht, gilt er trotzdem
foreach (['', 'PRAGMA foreign_keys = OFF; DELETE FROM verlauf WHERE termin = 8; DELETE FROM nachrichten WHERE termin = 8; DELETE FROM online_eingang WHERE termin = 8; DELETE FROM klaeren WHERE termin = 8; DELETE FROM termin_anliegen WHERE termin = 8; DELETE FROM termine WHERE id = 8;'] as $weg) {
    [$dir, $k, $bild] = $alt(4, $weg);
    if ($weg === '') $kennung = (string)array_column($bild['termine'], 'kennung', 'id')[8];
    $code = Termine::absageCode($k, $kennung);
    check((Termine::eins($k, 9)['link'] === $kennung) === ($weg === ''), 'der Link zieht mit: ' . Termine::eins($k, 9)['link']);
    check(Termine::absagenPerLink($k, strrev($code)) === null && Termine::absagenPerLink($k, $code) === 9 && Termine::eins($k, 9)['stand'] === 'abgesagt' && Termine::absagenPerLink($k, $code) === null, 'einmal abgesagt');
}
echo 'Kalender: Umstellung der Datenbank aus den Fassungen 1 bis ' . (Speicher::VERSION - 1) . " mit Bestand in Ordnung.\n";
