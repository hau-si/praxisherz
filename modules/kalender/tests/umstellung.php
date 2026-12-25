<?php
declare(strict_types=1);
// Update aus jeder früheren Fassung mit echtem Bestand: tests/bestand/fassung-<n>.sql hat der damalige Stand des Moduls selbst geschrieben (vergeben, zweimal verlegt, abgesagt,
// SMS verschickt und wartend, Tag gesperrt, „Rückgängig“ offen; ab Fassung 4 auch online gebucht und verlegt, ab Fassung 5 eine zweite Terminart mit Luft und eine gesperrte Zeit, in Fassung 6 der Haken „In T2med gesperrt“ nur beim Akuttermin,
// in Fassung 7 Verschieben, Höchstzahl, andere Zeiten und Erinnerung eingeschaltet; soll-7.json = was damals auf die Homepage ging und frei war; in Fassung 8 eine Terminart „nur mit Terminlink“; in Fassung 9 ein Termin am Anliegen des Telefons). Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Absage, Anliegen, Ansicht, Ausfall, Belegt, Frei, Menue, Oeffnung, Online, Pflege, Rueckgaengig, Speicher, T2medSperre, TagAnsicht, Tagessperre, Terminarten, Termine, Verzug, Zeit, Zeitplan, Zeitsperre};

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
        foreach ($zeilen as $i => $z) check(array_diff(array_keys(array_diff_assoc(array_map('strval', $z), array_map('strval', $jetzt[$i]))), match ($t) { 'terminarten' => ['vorlauf_tage', 'hinweis'], 'fenster' => ['ressource'], default => [] }) === [], "Fassung $v, $t: Zeile $i verändert");
    }
    // Fassung 6: Vereinbart war ein Termin mit seinem ersten Eintrag im Verlauf; jede Terminart hat ihre Nummer, die nächste bekommt eine neue
    foreach ($bild['termine'] as $t) check(Speicher::zahl('SELECT vereinbart FROM termine WHERE id = ?', [$t['id']]) === min(array_column(array_filter($bild['verlauf'], static fn(array $x): bool => (int)$x['termin'] === (int)$t['id']), 'zeit')), "Fassung $v: Termin {$t['id']} vereinbart");
    $nr = array_map('intval', array_column(Speicher::zeilen('SELECT nr FROM terminarten ORDER BY rowid'), 'nr'));
    check($nr === range(1, count($bild['terminarten'])) && Speicher::wert('terminart_nr') === (string)count($nr) && Speicher::zahl('SELECT COUNT(*) FROM erinnerungen') === 0
        && ($v >= 6 || Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE verschieben <> 0 OR vorbereitung_link <> 0') === 0), "Fassung $v: Nummern " . implode(',', $nr) . ', alles Neue aus');
    // Fassung 7: Jede Terminart hat genau eine Zeile „Jede Woche“; sie behält ihre Zeiträume samt Nummer und Höchstzahl und gilt an jedem Tag. Welche Ressource, ist egal (0)
    $soll = [];
    $immer = array_column(array_filter($bild['zeitplaene'] ?? [], static fn(array $z): bool => $z['regel'] === 'normal' && $z['ab'] === ''), 'id');
    foreach ($bild['fenster'] as $f) if ($v < 7 || in_array($f['plan'], $immer, true)) foreach ($bild['fenster_arten'] as $a) if ($a['fenster'] === $f['id']) $soll[$a['terminart']][(int)$f['wochentag']][(int)$f['von']] = ['id' => (int)$f['id'], 'ressource' => 0, 'von' => (int)$f['von'], 'bis' => (int)$f['bis'], 'hoechstens' => $a['hoechstens'] === null ? null : (int)$a['hoechstens']];
    foreach ($bild['terminarten'] as $a) for ($tag = '2027-01-18'; $tag <= '2027-01-24'; $tag = Zeit::plus($tag, 1)) {
        $f = $soll[$a['kennung']][Zeit::wochentag($tag)] ?? []; ksort($f);
        check(Zeitplan::fenster((string)$a['kennung'], $tag, Oeffnung::paket($k)) === array_values($f), "Fassung $v: Zeiten {$a['kennung']} am $tag");
    }
    check($soll && ($v >= 7 || count($bild['terminarten']) === Speicher::zahl('SELECT COUNT(*) FROM zeitplaene')) && count($bild['terminarten']) === Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE regel = 'normal' AND ab = ''")
        && ($v >= 7 || Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE max_tag IS NOT NULL OR max_woche IS NOT NULL OR reserve_tage IS NOT NULL') === 0) && Speicher::zahl("SELECT COUNT(*) FROM einstellungen WHERE name = 't2med_sperren' OR name LIKE 'online_haken.%'") === 0, "Fassung $v: eine Zeile je Terminart, alles Neue aus");
    // Fassung 8: Neue Spalten stehen auf der Vorgabe, keine Terminlinks, keine Telefontermine; was in Fassung 8 schon eingestellt war, bleibt
    check(Speicher::zahl("SELECT COUNT(*) FROM terminarten WHERE anruf <> 0 OR online_weg <> 'alle' OR online_name || frage || frage_hinweis <> '' OR frage_richtig <> 'ja'") === ($v < 8 ? 0 : 1) && Speicher::zahl('SELECT COUNT(*) FROM termine WHERE versuche <> 0 OR versuch_zeit <> 0') === 0
        && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE weg <> 'sms' OR takt <> 'online' OR link <> 0") === 0 && Speicher::zahl('SELECT COUNT(*) FROM rueck WHERE link <> 0') === 0 && Speicher::zahl('SELECT COUNT(*) FROM terminlinks') === 0, "Fassung $v: alles Neue aus");
    // Fassung 9: niemand fällt aus, niemand ist anzurufen, und die Liste sieht aus wie vorher
    check(array_map(static fn(string $t): int => Speicher::zahl("SELECT COUNT(*) FROM $t"), ['ausfaelle', 'telefonliste', 'ausfall_termine']) === [0, 0, 0] && Ausfall::stand() === '' && !Absage::wartet() && !is_file(Absage::marke()), "Fassung $v: kein Ausfall");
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
// Wer schon online bucht, merkt vom Update nichts: Kein Angebot kommt zurück, nichts ist neu zu bestätigen
for ($v = 4; $v < Speicher::VERSION; $v++) {
    [$dir, $k, $bild] = $alt($v);
    $da = array_column(array_filter($bild['online'], static fn(array $z): bool => $z['stand'] === 'angeboten' && $z['bis'] > Zeit::jetzt()), 'nr');
    $wp = ['folge' => (int)Speicher::wert('online_folge', '0'), 'angebot' => [], 'buchungen' => [], 'zeit' => Zeit::jetzt()]; melden(); Online::schritt($k);
    check(count($da) > 5 && !array_diff($da, array_column(Speicher::zeilen("SELECT nr FROM online WHERE stand = 'angeboten'"), 'nr')) && T2medSperre::unbestaetigt('akut', Oeffnung::paket($k)) === '', "Fassung $v: das laufende Angebot bleibt");
}
// Fassung 7: Ohne neue Einstellung geht genau dasselbe auf die Homepage wie vor dem Update, und genau dieselben Zeiten sind frei. Felder dürfen dazukommen, nichts darf anders sein
[$dir, $k] = $alt(7);
$damals = json_decode((string)file_get_contents(__DIR__ . '/bestand/soll-7.json'), true);
$wp = ['folge' => (int)Speicher::wert('online_folge', '0'), 'angebot' => [], 'buchungen' => [], 'zeit' => Zeit::jetzt()]; melden(['plugin' => '0.18.0']); Online::schritt($k);
$gleich = static function (mixed $a, mixed $b, string $wo) use (&$gleich): void {
    if (!is_array($a) || !is_array($b) || array_is_list($a)) { if (is_array($a) && is_array($b) && count($a) === count($b)) { foreach ($a as $i => $x) $gleich($x, $b[$i], "$wo.$i"); return; } check($a === $b, "Fassung 7: $wo war " . json_encode($a) . ', ist ' . json_encode($b)); return; }
    foreach ($a as $f => $x) { check(array_key_exists($f, $b), "Fassung 7: $wo.$f fehlt"); $gleich($x, $b[$f], "$wo.$f"); }
};
check(count($damals['soll']['angebot']) > 5 && count($damals['frei']) === 2, 'Fassung 7: Vorher-Aufnahme');
$gleich($damals['soll'], soll(), 'soll');
foreach ($damals['frei'] as $a => $tage) for ($tag = '2027-01-12'; $tag <= '2027-02-05'; $tag = Zeit::plus($tag, 1))
    check(implode(', ', array_map(static fn(array $x): string => $x['uhr'] . ' ' . ($x['frei'] ? 'frei' : $x['grund']), Frei::tag((string)$a, $tag, Oeffnung::paket($k))['plaetze'])) === ($tage[$tag] ?? ''), "Fassung 7: freie Zeiten $a am $tag");

// Fassung 9: Das Menü am Telefon ist aus, und die Stände an den Anliegen bleiben Byte für Byte gleich – sonst bekäme das Telefon nach dem Update jeden noch einmal
[$dir, $k] = $alt(9); mkdir("$dir/austausch", 0770); Anliegen::$austausch = "$dir/austausch"; mkdir("$dir/austausch/termine", 0770);
$stand = '{"format":1,"fassung":1799740200,"vorgang":"20270112_085000_abc","termin":10,"beginn":1800429000,"stand":"gebucht","sms":"keine","wer":"Carla Muster","zeit":1799740200,"fuer":""}';
file_put_contents($f = "$dir/austausch/termine/20270112_085000_abc.json", $stand);
check(Anliegen::abgleichen($k) === 0 && file_get_contents($f) === $stand && !Menue::eingeschaltet() && !Menue::laeuft() && !is_dir("$dir/austausch/menue") && Speicher::zahl('SELECT COUNT(*) FROM termine WHERE menue <> 0') === 0, 'Fassung 9: nichts neu gemeldet, Menü aus');
unlink($f); Anliegen::abgleichen($k);
check(file_get_contents($f) === str_replace('"fassung":1799740200', '"fassung":' . Zeit::jetzt(), $stand), 'Fassung 9: Standdatei wie vor dem Update: ' . file_get_contents($f));

[$dir, $k] = $alt(5);
check(count(Terminarten::liste()) === 2 && (int)Terminarten::liste()[1]['luft'] === 3 && Zeitsperre::amTag('2027-01-21') !== [], 'Fassung 5: zweite Terminart und gesperrte Zeit');

// Fassung 6: Der Haken beim Akuttermin gilt mit Name und Zeit weiter, für die Blutabnahme steht der Hinweis weiter da. War kein Hinweis offen, gilt alles als bestätigt, ohne Namen
[$dir, $k] = $alt(6);
$b = T2medSperre::bestaetigt('akut');
check($b !== null && $b['name'] !== '' && array_column(T2medSperre::offen(Oeffnung::paket($k)), 'name') === ['Blutabnahme'], 'Fassung 6: Haken und offener Hinweis ' . json_encode([$b, T2medSperre::hinweis()], JSON_UNESCAPED_UNICODE));
[$dir, $k] = $alt(6, " DELETE FROM einstellungen WHERE name = 't2med_sperren';");
check(T2medSperre::offen(Oeffnung::paket($k)) === [] && T2medSperre::bestaetigt((string)Terminarten::liste()[1]['kennung'])['name'] === '', 'Fassung 6: nichts offen, nichts nachzuholen');

// Fassung 4: Der Link aus der Bestätigung sagt nach dem Update weiter ab, auch nach dem Verlegen; ist der ursprüngliche Termin schon gelöscht, gilt er trotzdem
foreach (['', 'PRAGMA foreign_keys = OFF; DELETE FROM verlauf WHERE termin = 8; DELETE FROM nachrichten WHERE termin = 8; DELETE FROM online_eingang WHERE termin = 8; DELETE FROM klaeren WHERE termin = 8; DELETE FROM termin_anliegen WHERE termin = 8; DELETE FROM termine WHERE id = 8;'] as $weg) {
    [$dir, $k, $bild] = $alt(4, $weg);
    if ($weg === '') $kennung = (string)array_column($bild['termine'], 'kennung', 'id')[8];
    $code = Termine::absageCode($k, $kennung);
    check((Termine::eins($k, 9)['link'] === $kennung) === ($weg === ''), 'der Link zieht mit: ' . Termine::eins($k, 9)['link']);
    check(Termine::absagenPerLink($k, strrev($code)) === null && Termine::absagenPerLink($k, $code) === 9 && Termine::eins($k, 9)['stand'] === 'abgesagt' && Termine::absagenPerLink($k, $code) === null, 'einmal abgesagt');
}
echo 'Kalender: Umstellung der Datenbank aus den Fassungen 1 bis ' . (Speicher::VERSION - 1) . " mit Bestand in Ordnung.\n";
