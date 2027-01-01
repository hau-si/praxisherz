<?php
declare(strict_types=1);
// Löschfristen: je Löschstelle dieselben Fälle (kein Wert, kürzer, länger, unbegrenzt, Datei fehlt oder kaputt, ruht, alter Modulwert). Nur erfundene Daten.
require __DIR__ . '/hilfe.php';
require dirname(__DIR__, 3) . '/tests/fristen_faelle.php';
use PraxisherzKalender\{Aenderlink, Aktionen, Auskunft, Auswertung, EinstAnsicht, Online, Pflege, Regeln, Speicher, Terminarten, Terminlink, Warteliste, Zaehler, Zeit, Zeitplaene};

Zeit::$jetzt = uhr('2027-03-20', '11:00'); $jetzt = Zeit::$jetzt;
$dir = einrichten(); verbinden($dir); Speicher::$data = "$dir/daten"; $k = modul($dir); $GLOBALS['kal_test_modul'] = $k;
Terminarten::liste(); $f = $k->fristen();
$tag = static fn(int $zeit): string => date('Y-m-d', $zeit);
$person = static function (): int { Speicher::tun("INSERT INTO personen(daten) VALUES('x')"); return (int)Speicher::pdo()->lastInsertId(); };
$nr = 0;
$termin = static function (int $zeit, ?int $p = null) use ($tag, $person, &$nr): int {
    Speicher::tun("INSERT INTO termine(kennung, terminart, tag, beginn, ende, stand, person, daten) VALUES(?, 'akut', ?, ?, ?, 'fertig', ?, 'geheim')", ['t' . ++$nr, $tag($zeit), $zeit, $zeit + 600, $p ?? $person()]);
    $id = (int)Speicher::pdo()->lastInsertId();
    Speicher::tun("INSERT INTO verlauf(termin, zeit, wer, was, inhalt) VALUES(?, ?, 'x', 'vergeben', 'abc')", [$id, $zeit]);
    return $id;
};
$zahl = static fn(string $wo): Closure => static fn(): int => Speicher::zahl('SELECT COUNT(*) FROM ' . $wo);
$leer = static fn(string ...$t): Closure => static function () use ($t): void { foreach ($t as $x) Speicher::tun("DELETE FROM $x"); };
$pflege = static function (): void { Pflege::loeschen(); };
$faelle = static fn(string $name, array $tun, mixed ...$mehr) => fristen_faelle($f, 'kalender', $name, $jetzt, $tun, ...$mehr);

// ---- Termine mit Patient und Verlauf; früher stand die Frist im Modul (1 bis 90 Tage) ----
$alt = static fn(?int $w) => $w === null ? Speicher::tun("DELETE FROM einstellungen WHERE name = 'loeschen_tage'") : Speicher::setzen('loeschen_tage', (string)$w);
$weg = $leer('warteliste', 'verlauf', 'klaeren', 'termine', 'zaehler', 'personen');
foreach (['termine', 'verlauf', 'personen'] as $t) $faelle('termine', ['neu' => $termin, 'zahl' => $zahl($t), 'leeren' => $weg, 'loeschen' => $pflege, 'alt' => $alt], frueher: 40);
$faelle('termine', ['neu' => fn(int $z) => Speicher::tun("INSERT INTO klaeren(grund, zeit) VALUES('regel', ?)", [$z]), 'zahl' => $zahl('klaeren'), 'leeren' => $weg, 'loeschen' => $pflege, 'alt' => $alt], frueher: 90);
foreach (['0' => 1, '500' => 90, 'viel' => null, '-3' => null] as $wert => $soll) { Speicher::setzen('loeschen_tage', (string)$wert); check(Pflege::bisher() === $soll, "gespeichert $wert"); }
$alt(null); check(Pflege::bisher() === null, 'nie eingestellt');
// Zeiten vergangener Tage
$plan = static fn(int $z) => Speicher::tun("INSERT INTO zeitplaene(terminart, regel, ab) VALUES('akut', 'tag', ?)", [$tag($z)]);
$faelle('termine', ['neu' => $plan, 'zahl' => $zahl("zeitplaene WHERE regel = 'tag'"), 'leeren' => $leer("zeitplaene WHERE regel = 'tag'"), 'loeschen' => fn() => Zeitplaene::aufraeumen($k), 'alt' => $alt], frueher: 40);

// ---- Die übrigen Fristen ----
$faelle('zaehler', ['neu' => function (int $z) use ($person, $tag, &$nr): void { Speicher::tun("INSERT INTO zaehler(person, tag, was, termin_kennung) VALUES(?, ?, 'nicht_erschienen', ?)", [$person(), $tag($z), 'z' . ++$nr]); }, 'zahl' => $zahl('zaehler'), 'leeren' => $weg, 'loeschen' => $pflege]);
$warte = function (int $z) use ($person): void { Speicher::tun("INSERT INTO warteliste(person, terminart, stand, beendet) VALUES(?, 'akut', 'fertig', ?)", [$person(), $z]); };
$faelle('warteliste', ['neu' => $warte, 'zahl' => $zahl('warteliste'), 'leeren' => $weg, 'loeschen' => $pflege]);
Speicher::tun("INSERT INTO warteliste(person, terminart, stand) VALUES(?, 'akut', 'wartet')", [$person()]); $pflege(); check($zahl('warteliste')() === 1, 'wer wartet, bleibt'); $weg();
$gespraech = static function (int $z) use ($person): int { $p = $person(); Speicher::tun("INSERT INTO rueckfragen(person, stand, ergebnis, wer, zeit) VALUES(?, 'fertig', 'sperren', 'x', ?)", [$p, $z]); return $p; };
$sperre = static function (int $z) use ($gespraech, $tag): void {
    $p = $gespraech($z); $r = (int)Speicher::pdo()->lastInsertId();
    Speicher::tun("INSERT INTO sperren(person, rueckfrage, von, bis, begruendung, wer) VALUES(?, ?, ?, ?, 'mehrfach nicht erschienen', 'x')", [$p, $r, $tag($z - 60 * 86400), $tag($z)]);
};
foreach (['sperren' => $sperre, 'rueckfragen' => $gespraech] as $t => $neu) $faelle('sperren', ['neu' => $neu, 'zahl' => $zahl($t), 'leeren' => $leer('sperren', 'rueckfragen', 'personen'), 'loeschen' => $pflege]);
$faelle('wochenzahlen', ['neu' => fn(int $z) => Speicher::tun("INSERT OR IGNORE INTO wochen VALUES(?, 'akut', 'termine', 3)", [$tag($z)]), 'zahl' => $zahl('wochen'), 'leeren' => $leer('wochen'), 'loeschen' => $pflege]);
$link = static function (int $z, string $stand = 'gebucht') use ($person, &$nr): void { Speicher::tun("INSERT INTO terminlinks(kennung, code_hash, terminart, person, daten, quelle, bis, stand, zeit, geaendert) VALUES(?, ?, 'akut', ?, '', 'team', '2027-01-01', ?, ?, ?)", ['l' . ++$nr, "h$nr", $person(), $stand, $z, $z]); };
$faelle('terminlinks', ['neu' => $link, 'zahl' => $zahl('terminlinks'), 'leeren' => $leer('terminlinks', 'personen'), 'loeschen' => $pflege]);
$link($jetzt - 9000 * 86400, 'offen'); $pflege(); check($zahl('terminlinks')() === 1, 'was noch unterwegs ist, bleibt'); $leer('terminlinks', 'personen')();

// ---- Ohne Löschfrist für die Warteliste bleibt Erledigtes auch, wenn sein Termin geht ----
fristen_attrappe(['kalender.warteliste' => 0]);
Speicher::tun("INSERT INTO warteliste(person, terminart, stand, beendet, angebot) VALUES(?, 'akut', 'fertig', ?, ?)", [$person(), $jetzt - 40 * 86400, $termin($jetzt - 40 * 86400)]);
$pflege(); check($zahl('termine')() === 0 && $zahl('warteliste WHERE angebot IS NULL')() === 1 && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'Warteliste unabhängig vom Termin'); $weg();
// Die Zahlen je Woche zählen einen Termin nie doppelt und nie gar nicht, gleich welche Frist gilt
foreach ([['kalender.termine' => 0], ['kalender.termine' => 10]] as $w) { fristen_attrappe($w); $weg(); $leer('wochen')(); $termin($jetzt - 30 * 86400); $pflege(); $pflege(); check(array_sum(array_column(Auswertung::wochen(), 'termine')) === 1, 'Zahlen je Woche'); }
$weg(); $leer('wochen')();

// ---- Feste Fristen stehen so in der Beschreibung, wie der Code sie benutzt; die Übersicht nennt alle ----
$fest = static fn(string $klasse, string $name): int => (new ReflectionClassConstant($klasse, $name))->getValue();
check($f->regel('ausfaelle')['vorgabe'] === Pflege::TAGE && $f->regel('anruf_ja')['vorgabe'] * 365 === $fest(PraxisherzKalender\Erinnerungsanruf::class, 'JA_TAGE') && $f->regel('einladungen')['vorgabe'] === $fest(PraxisherzKalender\Einladung::class, 'AUFHEBEN')
    && str_contains((string)file_get_contents(dirname(__DIR__) . '/src/Online.php'), '- ' . $f->regel('online_kennungen')['vorgabe'] . ' * 86400'), 'feste Fristen');
Zaehler::einschalten(); fristen_attrappe();
$z = Auskunft::sammeln()['fristen']; check(array_column($z, 'kennung') === array_map(static fn(string $n): string => "kalender.$n", $f->namen()) && array_filter(array_column($z, 'zahlen')) === [], 'alle genannt, ungefragt ohne Zahlen');
check(array_slice(array_column($z, 'nach'), 0, 7) === ['14 Tagen', '45 Tagen', '12 Monaten', '7 Tagen', '12 Monaten', '3 Jahren', '24 Monaten'], json_encode(array_column($z, 'nach'), JSON_UNESCAPED_UNICODE));
// Platzbedarf: nur Vergangenes, und „weg“ zählt genau, was die Pflege löschen würde. Gezählt wird mit der echten Uhr; 5 und 9 Tage liegen an jedem Tag sicher vor und hinter 7
Zeit::$jetzt = $jetzt = time();
foreach ([1, 5, 9, 12] as $n) $termin($jetzt - $n * 86400); $termin($jetzt + 86400); $termin($jetzt); $warte($jetzt - 86400);
putenv('PRAXISHERZ_ZAHLEN=1'); $z = array_column(Auskunft::sammeln()['fristen'], 'zahlen', 'kennung'); putenv('PRAXISHERZ_ZAHLEN');
check($z['kalender.termine']['anzahl'] === 4 && $z['kalender.termine']['bytes'] > 1600 && ((array)$z['kalender.termine']['weg'])[7] === 2 && $z['kalender.warteliste']['anzahl'] === 1, json_encode($z));
foreach ($z as $name => $x) check($x !== null, "$name: nicht gezählt");
fristen_attrappe(['kalender.termine' => 7]); check(Pflege::loeschen() === 2, 'so viele wie angekündigt');

// ---- Texte und Wirkung auf den Link „neuer Termin“; das eigene Formular gibt es nicht mehr ----
foreach ([[[], 7, '14 Tage', 'nach 14 Tagen'], [['kalender.termine' => 3], 3, '3 Tage', 'nach 3 Tagen'], [['kalender.termine' => 0], 7, 'unbegrenzt', 'nicht von selbst gelöscht']] as [$w, $link, $kurz, $satz]) {
    fristen_attrappe($w); check(Aenderlink::neuTage() === $link, "Link: $link");
    [$html, $stand] = (new ReflectionMethod(EinstAnsicht::class, 'aufbewahrung'))->invoke(null);
    check($stand === $kurz && str_contains($html, $satz) && str_contains($html, '/verwaltung/uebersichten') && !str_contains($html, '<form'), $html);
}
foreach ([[[], 'In 12 Monaten: 1 × nicht erschienen'], [['kalender.zaehler' => 24], 'In 24 Monaten: 1 × nicht erschienen'], [['kalender.zaehler' => 0], 'Bisher: 1 × nicht erschienen']] as [$w, $satz]) { fristen_attrappe($w); check(Zaehler::satz([['was' => 'nicht_erschienen']]) === $satz, $satz); }
scheitert(fn() => Aktionen::tun($k, ['aktion' => 'aufbewahrung', 'tage' => '1'], 'carla', 'x'), InvalidArgumentException::class, 'eigenes Formular');
echo "Kalender: Löschfristen in Ordnung.\n";
