<?php
declare(strict_types=1);
// Modul homepage: Urlaubshinweis in der Online-Anfrage (Plugin ab 0.14.0). Die Schließungen stellt das Plugin zusammen, welche gilt, rechnet anfrage.js (unter Node).
// Aufruf mit einem Pfad: schreibt stattdessen eine Seite mit dem Formular dorthin (tests/browser/test_homepage_urlaub.py). Nur erfundene Praxen.
date_default_timezone_set('Europe/Berlin');
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }

$nord = ['name' => 'Praxis Nordhang', 'strasse' => 'Beispielweg 1', 'ort' => '00000 Musterstadt', 'telefon' => '0800 1112223', 'zusatz' => ''];
$sued = ['name' => 'Praxis Südtor', 'strasse' => '', 'ort' => '', 'telefon' => '0800 4445556', 'zusatz' => ''];
$tage = [];
$zu = static function (string $von, string $bis, string $grund, array $vertretung = [], bool $feiertag = false) use (&$tage): void {
    for ($d = $von; $d <= $bis; $d = date('Y-m-d', (int)strtotime($d . ' 12:00 +1 day'))) $tage[$d] = ['zeiten' => [], 'grund' => $grund, 'feiertag' => $feiertag, 'vertretung' => $vertretung];
};
$zu('2026-12-21', '2026-12-24', 'Weihnachtsurlaub', [$nord]);
$zu('2026-12-25', '2026-12-26', 'Weihnachtsurlaub', [$nord], true);
$zu('2026-12-27', '2026-12-31', 'Weihnachtsurlaub', [$sued]);
$zu('2027-01-01', '2027-01-01', 'Neujahr', [], true);
$zu('2027-01-06', '2027-01-06', 'Dreikönig', [], true);
$zu('2027-02-10', '2027-02-12', 'Fortbildung');
$zu('2027-03-05', '2027-03-05', 'Fortbildung');
$zu('2027-03-26', '2027-03-26', 'Karfreitag', [], true);
$zu('2027-03-29', '2027-03-29', 'Ostermontag', [], true);
$vormittag = [['08:00', '12:00']];
$oeffnung = praxisherz_oeffnung_bereinigen(['woche' => ['mo' => $vormittag, 'di' => $vormittag, 'mi' => $vormittag, 'do' => $vormittag, 'fr' => $vormittag, 'sa' => [], 'so' => []], 'tage' => $tage]);
$urlaub = static fn(string $von, string $bis, array $p): array => ['von' => $von, 'bis' => $bis, 'titel' => '', 'vertretung' => $p];
$urlaube = praxisherz_urlaube_bereinigen([$urlaub('2026-12-21', '2026-12-31', [$nord, $sued]), $urlaub('2027-05-10', '2027-05-14', [$nord]), $urlaub('2027-05-17', '2027-05-21', [$nord])]);
update_option('praxisherz_oeffnung', $oeffnung);
update_option('praxisherz_urlaube', $urlaube);
update_option('praxisherz_anfrage', praxisherz_anfrage_bereinigen(['aktiv' => true, 'schluessel' => 'PHQ1' . str_repeat('A', 1624), 'arten' => ['rezept', 'ueberweisung', 'sonstiges'], 'knopf' => true]) ?? ['schluessel' => 'x', 'arten' => ['rezept', 'ueberweisung', 'sonstiges'], 'knopf' => true]);

if (isset($argv[1])) {
    $dir = dirname(__DIR__) . '/wordpress/praxisherz-hinweise';
    // Erfundener Schlüssel: Der Browser-Test sendet auch ab (die Antworten der Homepage kommen aus dem Test)
    $der = (string)preg_replace('/-----[A-Z ]+-----|\s+/', '', (string)openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']))['key']);
    update_option('praxisherz_anfrage', praxisherz_anfrage_bereinigen(['schluessel' => $der, 'arten' => ['rezept', 'ueberweisung', 'sonstiges'], 'knopf' => true]));
    // Seite wie aus dem Zwischenspeicher vom 15.12.2026: das Datum setzt der Browser-Test
    $pausen = praxisherz_anfrage_pausen('2026-12-15');
    $html = (string)preg_replace('/ data-pausen="[^"]*"/', ' data-pausen="' . esc_attr((string)json_encode($pausen, PRAXISHERZ_JSON_ATTRIBUT)) . '"', praxisherz_anfrage_formular('t'));
    check(str_contains($html, 'data-pausen='), 'Formular mit Schließungen');
    file_put_contents($argv[1], '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Beispiel</title><style>body{font-family:sans-serif;margin:16px}' . file_get_contents("$dir/anfrage.css") . '</style><body>'
        . $html . '<script>' . file_get_contents("$dir/anfrage.js") . '</script></body></html>');
    exit;
}

$p = praxisherz_anfrage_pausen('2026-12-15');
check(array_map(fn($x) => [$x['von'], $x['bis'], $x['u']], $p['p']) === [['2026-12-21', '2026-12-31', 1], ['2027-02-10', '2027-02-12', 0], ['2027-05-10', '2027-05-21', 1]],
    'mehrtägige Schließungen; einzelne Tage und Feiertage nicht, zwei Urlaube mit Wochenende dazwischen zusammen: ' . json_encode($p['p']));
check($p['offen'] === '12345' && in_array('2027-01-01', $p['zu'], true) && $p['auf'] === [], 'Wochentage und geschlossene Tage');
check(array_map(fn($v) => [$v['von'], $v['bis'], $v['p'][0][0]], $p['p'][0]['v']) === [['2026-12-21', '2026-12-26', 'Praxis Nordhang'], ['2026-12-27', '2026-12-31', 'Praxis Südtor']], 'Vertretung wechselt im Urlaub');
check($p['p'][2]['v'][0]['p'][0] === ['Praxis Nordhang', '0800 1112223'], 'ohne Angabe je Tag die Praxen des Urlaubs');
$html = praxisherz_anfrage_formular('t');
check(!str_contains($html, '<script') && !str_contains($html, ' style="'), 'nur Daten, kein Skript in der Seite');

/** @return list<?array> Ergebnis von urlaub() je Datum */
$rechnen = static function (array $daten, array $am): array {
    $js = 'const a = require(process.argv[1]); const d = JSON.parse(process.argv[2]); process.stdout.write(JSON.stringify(JSON.parse(process.argv[3]).map((t) => a.urlaub(d, t))));';
    $aus = shell_exec('TZ=Europe/Berlin node -e ' . escapeshellarg($js) . ' ' . escapeshellarg(dirname(__DIR__) . '/wordpress/praxisherz-hinweise/anfrage.js') . ' ' . escapeshellarg((string)json_encode($daten)) . ' ' . escapeshellarg((string)json_encode($am)));
    return json_decode((string)$aus, true) ?? [];
};
[$frueh, $drei, $fr, $im, $spaet, $silvester, $danach, $fortb, $mai] = $rechnen($p, ['2026-12-17', '2026-12-18', '2026-12-20', '2026-12-22', '2026-12-28', '2026-12-31', '2027-01-01', '2027-02-11', '2027-05-15']);
check($frueh === null && $danach === null, 'mehr als drei Tage vorher und danach: kein Hinweis');
check($drei['satz'] === 'Wir sind vom 21.12.2026 bis 31.12.2026 im Urlaub.' || $drei['satz'] === 'Wir sind vom 21.12. bis 31.12.2026 im Urlaub.', 'Satz: ' . $drei['satz']);
check($drei['praxen'] === [['Praxis Nordhang', '0800 1112223']] && $drei['melden'] === 'Wir melden uns ab Montag, 04.01.2027.', 'Freitag vor dem Urlaub: Der nächste Werktag ist erst danach');
check($rechnen($p, ['2026-12-19'])[0]['melden'] === 'Wir melden uns ab Montag, 04.01.2027.' && $rechnen(praxisherz_anfrage_pausen('2027-05-07'), ['2027-05-07'])[0]['melden'] === 'Wir melden uns ab Montag, 24.05.', 'Wochenende davor');
check($rechnen($p, ['2027-02-08'])[0]['melden'] === '' && $rechnen($p, ['2027-02-09'])[0]['melden'] === 'Wir melden uns ab Montag, 15.02.', 'liegt noch ein Praxistag dazwischen, bleibt der gewohnte Satz');
check($im['praxen'][0][0] === 'Praxis Nordhang' && $spaet['praxen'] === [['Praxis Südtor', '0800 4445556']], 'Vertretung von heute');
check($silvester['melden'] === 'Wir melden uns ab Montag, 04.01.2027.', 'Neujahr und Wochenende zählen nicht als Praxistag');
check($fortb['satz'] === 'Die Praxis ist vom 10.02. bis 12.02.2027 geschlossen.' && $fortb['praxen'] === [], 'andere Schließung ohne „Urlaub“');
check($mai['satz'] === 'Wir sind vom 10.05. bis 21.05.2027 im Urlaub.' && $mai['melden'] === 'Wir melden uns ab Montag, 24.05.', 'zusammengelegter Urlaub');

// Ohne Öffnungszeiten: nur die Urlaube, ohne Tag
delete_option('praxisherz_oeffnung');
$ohne = praxisherz_anfrage_pausen('2026-12-15');
check(count($ohne['p']) === 3 && $rechnen($ohne, ['2026-12-22'])[0]['melden'] === 'Wir melden uns nach unserem Urlaub.' && $rechnen($ohne, ['2026-12-19'])[0]['melden'] === '', 'ohne bekannte Sprechzeiten');
update_option('praxisherz_urlaube', []);
check(praxisherz_anfrage_pausen('2026-12-15') === [] && !str_contains(praxisherz_anfrage_formular('t'), 'ph-af-urlaub'), 'ohne Urlaub steht nichts in der Seite');

// Satz „nächster Werktag“: ersetzen oder ergänzen
$satz = static fn(string $text, string $melden): string => trim((string)shell_exec('node -e ' . escapeshellarg('process.stdout.write(require(process.argv[1]).antwortSatz(process.argv[2], process.argv[3]))') . ' '
    . escapeshellarg(dirname(__DIR__) . '/wordpress/praxisherz-hinweise/anfrage.js') . ' ' . escapeshellarg($text) . ' ' . escapeshellarg($melden)));
$neu = 'Wir melden uns ab Montag, 04.01.2027.';
check($satz(PRAXISHERZ_TEXTE['af_hinweis'][0], $neu) === 'Kein Notfallkontakt: Im Notfall 112, außerhalb der Sprechzeiten 116 117. ' . $neu, 'Standardtext: Satz ersetzt');
check($satz('Antwort am nächsten Arbeitstag. Danke!', $neu) === $neu . ' Danke!' && $satz('Im Notfall 112.', $neu) === 'Im Notfall 112. ' . $neu && $satz('Im Notfall 112.', '') === 'Im Notfall 112.', 'eigene Texte');
echo "Urlaubshinweis der Online-Anfrage: alle Tests bestanden.\n";
