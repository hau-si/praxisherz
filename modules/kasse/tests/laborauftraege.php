<?php
declare(strict_types=1);
// Zusatzwerte zu einem Termin an der Kasse (src/Laborauftraege.php): Wunsch aus dem Kalender, Vertrag mit festgehaltenen Preisen, Zahlung nur mit Unterschrift. Nur erfundene Daten.
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Config, Hoechstwert, Laborauftraege, Laborpakete, Laboranlaesse, Versand, Vertraege};

$ordner = testordner('labor');
PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna Beispiel'], $ordner . '/verbindungen'));
date_default_timezone_set('Europe/Berlin');
$aus = $ordner . '/austausch';
foreach (['fragebogen', 'signatur', 'sono', 'kalender'] as $m) mkdir("$aus/$m", 0770, true);
Versand::$austausch = "$aus/fragebogen"; Versand::$austauschSignatur = "$aus/signatur"; Vertraege::$austauschSono = "$aus/sono"; Laborauftraege::$austausch = "$aus/kalender";
$werte = testwerte($ordner);
$werte['sumup'] = ['mode' => 'mock'] + $werte['sumup']; $werte['fhir'] = ['mode' => 'mock'] + $werte['fhir'];
$werte['practice'] = ['name' => 'Praxis Dr. med. Erika Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt', 'contact' => ''] + ($werte['practice'] ?? []);
$werte['bank'] = ['holder' => 'Praxis Beispiel', 'iban' => 'DE02 1203 0000 0000 2020 51', 'bic' => 'BYLADEM1001', 'purpose' => 'Rechnung {nummer}'];
$werte['office_printing'] = ['enabled' => true] + ($werte['office_printing'] ?? []);
$app = new App(new Config($werte)); $app->db->migrate();
$k = "$aus/kalender";
$gleich = static function (mixed $ist, mixed $soll, string $was): void { pruefe($ist === $soll, $was . ': ' . json_encode($ist, JSON_UNESCAPED_UNICODE) . ' statt ' . json_encode($soll, JSON_UNESCAPED_UNICODE)); };
$cent = static fn(string ...$p): int => (new Laborpakete($app->db))->auswahl($p, 56, 'm', 'privat')['summe_cents'];

// ---- Schlüssel und Liste für den Kalender
$app->vertraegeAbgleichen();
$pk = (string)base64_decode((string)file_get_contents("$k/schluessel"), true);
pruefe(strlen($pk) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES && (fileperms("$k/schluessel") & 0777) === 0660, 'öffentlicher Schlüssel');
pruefe(!str_contains((string)$app->db->one("SELECT value FROM settings WHERE key='labor.schluessel'")['value'], '"paar"'), 'geheimer Teil nie im Klartext');
$liste = json_decode((string)file_get_contents("$k/labor.json"), true);
pruefe(count($liste['werte']) > 20 && isset($liste['werte'][0]['ziffer'], $liste['werte'][0]['name'], $liste['werte'][0]['preis_cents']) && isset($liste['anlaesse'][0]['kasse']) && $liste['versicherungen'] === Laborpakete::VERSICHERUNGEN, 'Liste für den Kalender');
pruefe(!str_contains((string)file_get_contents("$aus/fragebogen/labor.json"), '"kasse":""') && !isset(json_decode((string)file_get_contents("$aus/fragebogen/labor.json"), true)['werte']), 'Notizen und Suche gehen nie an den Fragebogen');
$pakete = new Laborpakete($app->db);
$a = $pakete->uebersicht()['anlaesse'][0];
$pakete->handeln(['was' => 'anlass_speichern', 'id' => $a['id'], 'stand' => $a['stand'], 'name' => $a['name'], 'frei' => true, 'pakete' => $a['pakete'], 'kasse' => 'Notiz nur fürs Team']);
$gleich(json_decode((string)file_get_contents("$k/labor.json"), true)['anlaesse'][0]['kasse'], 'Notiz nur fürs Team', 'Werte für die Kasse');
pruefe(!str_contains((string)file_get_contents("$aus/fragebogen/labor.json"), 'Notiz nur fürs Team'), 'Werte für die Kasse sieht kein Patient');

// ---- So schreibt der Kalender
mkdir("$k/wunsch");
$morgen = (new DateTimeImmutable('today'))->format('Y-m-d');
$wunsch = static function (string $kennung, array $d = [], int $fassung = 1) use ($k, $pk, $morgen, $app): void {
    $d = array_replace_recursive(['kennung' => $kennung, 'fassung' => $fassung, 'gilt' => true, 'termin' => ['id' => 7, 'tag' => $morgen, 'uhr' => '08:20'], 'abgenommen' => 0,
        'patient' => ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => ((int)date('Y') - 57) . '-01-01', 'geschlecht' => 'm'], 'versicherung' => 'privat', 'gespraech' => false], $d);
    foreach (['pakete', 'werte', 'laborwerte'] as $f) $d[$f] ??= [];
    $text = json_encode($d, JSON_THROW_ON_ERROR);
    file_put_contents("$k/wunsch/$kennung.json", json_encode(['format' => 1, 'kennung' => $kennung, 'fassung' => $fassung, 'pruef' => hash('sha256', $text), 'box' => base64_encode(sodium_crypto_box_seal($text, $pk))]));
};
$p = static fn(string $id, ?int $preis = null): array => ['id' => $id, 'name' => ucfirst($id), 'preis_cents' => $preis];
$stand = static function (string $kennung) use ($k, $app): string { $app->vertraegeAbgleichen(); $d = json_decode((string)@file_get_contents("$k/stand/$kennung.json"), true) ?: []; return ($d['fassung'] ?? '?') . ' ' . ($d['vertrag'] ?? '') . ' ' . ($d['zahlung'] ?? ''); };
$oeffnen = static function (string $kennung) use ($app): array {
    parse_str((string)parse_url($app->laborVisit($kennung)['url'], PHP_URL_FRAGMENT), $f);
    $t = $app->exchange($f['launch'], null);
    return $app->visit($app->browser($t['cookie']), $t['visit_id']);
};
$karte = static fn(array $v): array => $app->state($v, ['csrf' => 'x'])['labor'];
/** „Auf Papier unterschrieben“ mit dem Angebot, das gerade auf dem Bildschirm steht */
$papier = static function (array $v, int $fassung) use ($app, $karte): void { $app->laborPapier($v, ['fassung' => $fassung, 'angebot' => $karte($v)['angebot']]); };
$n = 0;
$zahlen = static function (array $v, array $mehr) use ($app, &$n): array { return $app->start($v, $mehr + ['request_id' => 'laborzahlung-' . str_pad((string)++$n, 6, '0', STR_PAD_LEFT), 'method' => 'cash']); };
/** Unterschrift aus Signatur */
$sign = static function (string $angebot, int $betrag, array $wer = []) use ($aus, &$n): void {
    @mkdir("$aus/signatur/vertrag");
    file_put_contents("$aus/signatur/vertrag/" . substr(hash('sha256', 'v' . ++$n), 0, 16) . '.json', json_encode($wer + ['format' => 1, 'name' => 'Max Mustermann', 'geburtsdatum' => ((int)date('Y') - 57) . '-01-01', 'nummer' => '4711', 'am' => time() - 5,
        'titel' => 'Zusätzliche Laborwerte', 'betrag' => $betrag ?: null, 'leistungen' => [['id' => $angebot, 'name' => 'Zusätzliche Laborwerte', 'code' => 'labor']]]));
};

// ---- Vorschau, Vertrag und Rechnung rechnen gleich; ohne Unterschrift keine Zahlung
$a1 = str_repeat('a', 32);
$wunsch($a1, ['pakete' => [$p('leber-niere', 1), $p('vitamin-d'), $p('gibtsnicht')], 'werte' => ['3562.H1', '9999'], 'laborwerte' => [['name' => 'Zink', 'preis_cents' => null], ['name' => 'Selen', 'preis_cents' => 1890]]]);
$gleich($stand($a1), '1 offen offen', 'Stand nach dem Einlesen');
$roh = (string)$app->db->one('SELECT daten FROM laborauftraege')['daten'];
pruefe(!str_contains($roh, 'Mustermann') && !str_contains((string)file_get_contents("$k/stand/$a1.json"), 'Leber'), 'verschlüsselt; der Stand nennt nichts');
$v = $oeffnen($a1);
$c = $karte($v);
$soll = (new Laborpakete($app->db))->auswahl(['leber-niere', 'vitamin-d'], 57, 'm', 'privat', ['3562.H1'], true);
$gleich($c['summe_cents'], $soll['summe_cents'], 'Karte rechnet wie die Vorschau');
$gleich([array_column($c['laborwerte'], 'name'), $c['vertrag'], $c['zahlung'], $c['hindernis']], [['Vitamin D', 'Zink', 'Selen'], null, 'offen', ''], 'Werte vom Labor getrennt');
pruefe(!array_intersect(array_column($c['posten'], 'name'), ['Vitamin D', 'Zink', 'Selen']), 'Laborwerte nie in den Posten');
pruefe(in_array('1', array_column($c['posten'], 'code'), true) && in_array('250', array_column($c['posten'], 'code'), true), 'Beratung und Blutabnahme');
$text = implode(' ', $c['hinweise']);
pruefe(str_contains($text, 'Gibt es nicht mehr') && str_contains($text, 'Der Patient hat 0,01 € gelesen') && str_contains($text, '9999'), 'Hinweise: ' . $text);
$gleich($app->state($v, ['csrf' => 'x'])['vertraege'], [], 'kein Katalogvertrag');
$f = abgelehnt(fn() => $zahlen($v, ['labor' => 1, 'ohne_unterschrift' => true]), 'Zahlung ohne Unterschrift');
pruefe(str_contains($f->getMessage(), 'fehlt die Unterschrift'), $f->getMessage());
abgelehnt(fn() => $zahlen($v, []), 'Zahlung ohne Fassung');
abgelehnt(fn() => $zahlen($v, ['labor' => 1, 'manual_amount' => '5,00']), 'freier Betrag daneben');
abgelehnt(fn() => $app->laborVertrag($v, ['fassung' => 2]), 'falsche Fassung');

$vertrag = $app->laborVertrag($v, ['fassung' => 1]);
$gleich([$vertrag['summe_cents'], $vertrag['posten'], $vertrag['laborwerte'], strlen($vertrag['id']), $vertrag['nummer']], [$c['summe_cents'], $c['posten'], $c['laborwerte'], 32, '4711'], 'Vertrag wie Karte');
$gleich($app->laborVertrag($v, ['fassung' => 1])['id'], $vertrag['id'], 'gleicher Inhalt, gleiche Kennung');
$sign($vertrag['id'], $vertrag['summe_cents'], ['nummer' => '4712', 'name' => 'Paul Muster']);
$gleich($stand($a1), '1 offen offen', 'Unterschrift eines anderen zählt nicht');
$sign(str_repeat('9', 32), $vertrag['summe_cents']);
$gleich($stand($a1), '1 offen offen', 'Unterschrift unter etwas anderes zählt nicht');
$sign($vertrag['id'], $vertrag['summe_cents']);
$gleich($stand($a1), '1 unterschrieben offen', 'unterschrieben');
$gleich($app->vertraegeFuer(['patient_nummer' => '4711', 'patient_name' => 'Max Mustermann', 'patient_birthdate' => ((int)date('Y') - 57) . '-01-01'])['vertraege'], [], 'gilt nie für Leistungen des Katalogs');
$f = abgelehnt(fn() => $zahlen($v, ['labor' => 1]), 'keine Vorkasse');
pruefe(str_contains($f->getMessage(), 'erst nach der Blutabnahme'), $f->getMessage());

// Preis ändert sich nach der Unterschrift: Es gilt der unterschriebene
$app->db->query("UPDATE laborpakete SET faktor='1.0' WHERE id='leber-niere'");
pruefe($cent('leber-niere') !== 0 && (new Laborpakete($app->db))->auswahl(['leber-niere', 'vitamin-d'], 57, 'm', 'privat', ['3562.H1'], true)['summe_cents'] < $vertrag['summe_cents'], 'neuer Preis ist niedriger');
$gleich([$karte($v)['summe_cents'], $stand($a1)], [$vertrag['summe_cents'], '1 unterschrieben offen'], 'festgehaltener Preis');

// Blut abgenommen: gleiche Auswahl, neue Fassung im Kalender. Die alte Seite kassiert nicht mehr, die neue schon
$auswahl = ['pakete' => [$p('leber-niere', 1), $p('vitamin-d'), $p('gibtsnicht')], 'werte' => ['3562.H1', '9999'], 'laborwerte' => [['name' => 'Zink', 'preis_cents' => null], ['name' => 'Selen', 'preis_cents' => 1890]]];
$wunsch($a1, $auswahl + ['abgenommen' => time()], 2);
$gleich($stand($a1), '2 unterschrieben offen', 'Unterschrift gilt weiter');
abgelehnt(fn() => $zahlen($v, ['labor' => 1]), 'alte Fassung');
$z = $zahlen($v, ['labor' => 2]);
$gleich([$z['amount_cents'], $z['payment_status'], $stand($a1)], [$vertrag['summe_cents'], 'successful', '2 unterschrieben bezahlt'], 'bar bezahlt');
$rechnung = json_decode((string)$app->db->one('SELECT invoice_json FROM payments WHERE id=?', [$z['id']])['invoice_json'], true);
$gleich([array_column($rechnung['items'], 'goae_code'), array_sum(array_column($rechnung['items'], 'price_cents')), $rechnung['service_date'], $rechnung['patient']['name']], [array_column($c['posten'], 'code'), $vertrag['summe_cents'], date('Y-m-d'), 'Max Mustermann'], 'Rechnung wie Vertrag');
pruefe(!preg_match('/Vitamin D|Zink|Selen/', json_encode($rechnung, JSON_UNESCAPED_UNICODE)), 'kein Laborwert auf der Rechnung der Praxis');
pruefe(array_unique(array_column($rechnung['items'], 'on_request')) === [1], 'auf Verlangen');
$gleich([$zahlen($oeffnen($a1), ['labor' => 2])['id'], (int)$app->db->one("SELECT COUNT(*) AS n FROM payments WHERE labor<>''")['n']], [$z['id'], 1], 'nie zweimal');
// Storno gibt den Schritt frei, die Unterschrift bleibt
$app->storno($z['id'], '', 'anna');
$gleich($stand($a1), '2 unterschrieben offen', 'nach dem Storno');
// „Rechnung drucken“: Überweisung, gleich gedruckt; Wechsel auf bar behält den Auftrag
$v = $oeffnen($a1);
$z = $zahlen($v, ['labor' => 2, 'method' => 'transfer']);
$gleich([$z['payment_status'], $z['invoice_print']['status'] ?? null, $stand($a1)], ['transfer_open', 'simulated', '2 unterschrieben rechnung'], 'Rechnung gedruckt');
$z = $app->switchMethod($v, ['payment_id' => $z['id'], 'method' => 'cash', 'request_id' => 'laborwechsel-000001']);
$gleich([$z['payment_status'], $stand($a1)], ['successful', '2 unterschrieben bezahlt'], 'bar statt Überweisung');
abgelehnt(fn() => $app->laborPapier($v, ['fassung' => 2]), 'nach der Zahlung nichts Neues');
// Absage nach der Zahlung: kein Storno von selbst, aber ein Hinweis
$wunsch($a1, ['gilt' => false], 3);
$gleich($stand($a1), '2 unterschrieben bezahlt', 'bleibt bezahlt'); pruefe(!is_file("$k/wunsch/$a1.json"), 'zurückgezogene Datei entfernt');
pruefe(str_contains(implode(' ', $karte($oeffnen($a1))['hinweise']), 'Bitte Rückzahlung prüfen'), 'Hinweis zur Rückzahlung');

// ---- Auf Papier; danach geänderte Auswahl
$a2 = str_repeat('b', 32);
$wunsch($a2, ['pakete' => [$p('blutbild')], 'abgenommen' => time()]);
$v = $oeffnen($a2);
$papier($v, 1);
$gleich([$karte($v)['vertrag']['papier'], $stand($a2)], ['Anna Beispiel (anna)', '1 unterschrieben offen'], 'auf Papier');
$app->laborPapier($v, ['fassung' => 1, 'weg' => true]);
$gleich($stand($a2), '1 offen offen', 'Papier zurückgenommen');
$papier($v, 1);
$wunsch($a2, ['pakete' => [$p('blutbild'), $p('eisen')], 'abgenommen' => time()], 2);
$gleich([$stand($a2), $karte($v)['neu_noetig']], ['2 offen offen', true], 'geänderte Auswahl braucht eine neue Unterschrift');
abgelehnt(fn() => $zahlen($v, ['labor' => 2]), 'Zahlung mit alter Unterschrift');
$wunsch($a2, ['pakete' => [$p('blutbild')], 'abgenommen' => time()], 3);
$gleich($stand($a2), '3 unterschrieben offen', 'zurück zur alten Auswahl: Unterschrift zählt wieder');

// ---- PSA nur mit Gespräch, Geschlecht und Alter
$a3 = str_repeat('c', 32);
$wunsch($a3, ['pakete' => [$p('psa')]]);
$v = $oeffnen($a3);
pruefe(str_contains($karte($v)['hindernis'], 'Gespräch'), 'PSA erst nach dem Gespräch'); abgelehnt(fn() => $app->laborVertrag($v, ['fassung' => 1]), 'PSA ohne Gespräch');
$wunsch($a3, ['pakete' => [$p('psa')], 'gespraech' => true], 2); $stand($a3);
$gleich([$karte($v)['hindernis'], array_column($karte($v)['laborwerte'], 'name')], ['', ['PSA']], 'nach dem Gespräch');
$wunsch($a3, ['pakete' => [$p('psa')], 'gespraech' => true, 'patient' => ['geschlecht' => '']], 3); $stand($a3);
pruefe($karte($v)['hindernis'] !== '' && $karte($v)['laborwerte'] === [], 'ohne Geschlecht kein PSA');
$wunsch($a3, ['pakete' => [$p('blutbild')], 'patient' => ['geburtsdatum' => '']], 4); $stand($a3);
pruefe(str_contains($karte($v)['hindernis'], 'Geburtsdatum'), 'ohne Geburtsdatum kein Vertrag');
$wunsch($a3, ['pakete' => [$p('blutbild')], 'versicherung' => ''], 5); $stand($a3);
pruefe(str_contains($karte($v)['hindernis'], 'Versicherung'), 'ohne Versicherung kein Vertrag');

// ---- Nur Werte mit Rechnung vom Labor: an der Kasse nichts zu bezahlen
$a4 = str_repeat('d', 32);
$wunsch($a4, ['pakete' => [$p('vitamin-d')], 'versicherung' => 'kasse', 'abgenommen' => time()]);
$v = $oeffnen($a4);
$nur = (new Laborpakete($app->db))->auswahl(['vitamin-d'], 57, 'm', 'kasse')['summe_cents'];
$papier($v, 1);
if ($nur === 0) { $gleich($stand($a4), '1 unterschrieben keine', 'nichts an der Praxis'); abgelehnt(fn() => $zahlen($v, ['labor' => 1]), 'keine Zahlung'); }

// ---- Patient ist gerade aus T2med geöffnet: eigener Vorgang, der andere bleibt frei
$a5 = str_repeat('e', 32);
$app->db->query('INSERT INTO visits(id,context_id,patient_id,patient_name,patient_birthdate,patient_nummer,oauth_cipher,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?)', [str_repeat('5', 32), 'ktx5', 'pid5', 'Paula Beispiel', '1980-02-02', '815', 'x', time() - 60, time() + 3600]);
$wunsch($a5, ['pakete' => [$p('blutbild')], 'patient' => ['nummer' => '815', 'vorname' => 'Paula', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-02-02', 'geschlecht' => 'w']]);
$v = $oeffnen($a5);
$gleich([$v['patient_id'], $v['id'] !== str_repeat('5', 32), $oeffnen($a5)['id'] === $v['id']], ['pid5', true, true], 'mit Zugang aus T2med, beim zweiten Mal derselbe Vorgang');
abgelehnt(fn() => $zahlen($app->db->one('SELECT * FROM visits WHERE id=?', [str_repeat('5', 32)]), ['labor' => 1]), 'normaler Vorgang kassiert keine Zusatzwerte');
$app->db->query("UPDATE visits SET expires_at=? WHERE context_id='ktx5'", [time() - 10]);
$v2 = $oeffnen($a5);
$gleich([$v2['id'], $v2['oauth_cipher']], [$v['id'], ''], 'Zugang abgelaufen: weiter ohne');

// ---- Gescheiterte Karte, danach ändert sich etwas: nie der alte Betrag -------------------------------------------------
$kennung = static fn(string $was): string => substr(hash('sha256', 'labor-' . $was), 0, 32);
$zwei = ['pakete' => [$p('leber-niere'), $p('blutbild')], 'abgenommen' => time()];
$w = 0;
/** Unterschrieben auf Papier, Karte am Terminal, dann $status */
$karteLief = static function (string $was, string $status) use ($app, $kennung, $wunsch, $stand, $oeffnen, $papier, $zahlen, $zwei): array {
    $a = $kennung($was); $wunsch($a, $zwei); $stand($a); $v = $oeffnen($a); $papier($v, 1);
    $z = $zahlen($v, ['labor' => 1, 'method' => 'card']);
    if ($status !== '') $app->mock($v, ['payment_id' => $z['id'], 'status' => $status]);
    return [$a, $v, $z];
};
$wechsel = static function (array $v, array $z, string $art) use ($app, &$w): array { return $app->switchMethod($v, ['payment_id' => $z['id'], 'method' => $art, 'request_id' => 'laborwechsel-1' . str_pad((string)++$w, 5, '0', STR_PAD_LEFT)]); };
[$a, $v, $z] = $karteLief('gleich', 'failed');
$gleich([$app->state($v, ['csrf' => 'x'])['payment']['payment_status'], $wechsel($v, $z, 'cash')['amount_cents'], $stand($a)], ['failed', $z['amount_cents'], '1 unterschrieben bezahlt'], 'nichts geändert: gleich bar');
foreach (['Auswahl' => ['pakete' => [$p('blutbild')], 'abgenommen' => time()], 'abgesagt' => ['gilt' => false], 'anderer Patient' => ['patient' => ['nummer' => '4712', 'vorname' => 'Paul']] + $zwei] as $was => $d) {
    [$a, $v, $z] = $karteLief($was, 'failed');
    $wunsch($a, $d, 2);      // ohne Abgleich dazwischen: Die Kasse muss selbst nachsehen
    abgelehnt(fn() => $wechsel($v, $z, 'cash'), "Wechsel auf bar, $was");
    $gleich((int)$app->db->one("SELECT COUNT(*) AS n FROM payments WHERE labor=? AND payment_status IN ('successful','transfer_open')", [$a])['n'], 0, "nichts gebucht, $was");
    if ($was === 'Auswahl') $gleich([$app->state($v, ['csrf' => 'x'])['payment'], $karte($v)['neu_noetig']], [null, true], 'statt des alten Betrags steht der neue Auftrag da');
}
[$a, $v, $z] = $karteLief('papier weg', 'failed'); $app->laborPapier($v, ['fassung' => 1, 'weg' => true]);
abgelehnt(fn() => $wechsel($v, $z, 'transfer'), 'Papier zurückgenommen');
// Auch ein neuer Versuch und der Vertrag sehen im Kalender nach
$a = $kennung('frisch'); $wunsch($a, $zwei); $stand($a); $v = $oeffnen($a); $papier($v, 1); $wunsch($a, ['pakete' => [$p('blutbild')], 'abgenommen' => time()], 2);
abgelehnt(fn() => $zahlen($v, ['labor' => 1]), 'am Termin eben geändert'); $gleich($app->laborVertrag($v, ['fassung' => 2])['posten'] !== [], true, 'Vertrag mit dem neuen Stand');
// Gescheitert, dann „Rechnung drucken“: Der Druck läuft auch hier
[$a, $v, $z] = $karteLief('rechnung', 'failed'); $r = $wechsel($v, $z, 'transfer');
$gleich([$r['payment_status'], $r['invoice_print']['status'], $stand($a)], ['transfer_open', 'simulated', '1 unterschrieben rechnung'], 'Rechnung statt Karte');

// ---- Karte läuft: nichts daneben -------------------------------------------------------------------------------------------
[$a, $v, $z] = $karteLief('laeuft', '');
$gleich($stand($a), '1 unterschrieben laeuft', 'Karte läuft');
$f = abgelehnt(fn() => $app->laborPapier($v, ['fassung' => 1, 'weg' => true]), 'Papier weg, während die Karte läuft'); pruefe(str_contains($f->getMessage(), 'läuft gerade'), $f->getMessage());
$gleich($karte($v)['hindernis'], '', 'kein Hindernis'); $app->mock($v, ['payment_id' => $z['id'], 'status' => 'successful']);
$gleich($stand($a), '1 unterschrieben bezahlt', 'danach bezahlt');

// ---- Papier gilt nur für den Betrag, der auf dem Bildschirm steht -----------------------------------------------------------
$a = $kennung('preis'); $wunsch($a, ['pakete' => [$p('eisen')], 'abgenommen' => time()]); $stand($a); $v = $oeffnen($a); $alt = $app->laborVertrag($v, ['fassung' => 1]);
$faktor = $app->db->one("SELECT faktor FROM laborpakete WHERE id='eisen'")['faktor']; $app->db->query("UPDATE laborpakete SET faktor='1.0' WHERE id='eisen'");
$f = abgelehnt(fn() => $app->laborPapier($v, ['fassung' => 1, 'angebot' => $alt['id']]), 'Papier mit altem Preis'); pruefe(str_contains($f->getMessage(), 'Preis hat sich'), $f->getMessage());
abgelehnt(fn() => $app->laborPapier($v, ['fassung' => 1]), 'Papier ohne Angabe des Angebots');
$c = $karte($v); pruefe($c['summe_cents'] < $alt['summe_cents'] && str_contains(implode(' ', $c['hinweise']), 'Der letzte Vertrag nannte'), 'Hinweis auf den anderen Preis: ' . json_encode($c['hinweise'], JSON_UNESCAPED_UNICODE));
$papier($v, 1); $gleich([$stand($a), $karte($v)['vertrag']['papier'] !== ''], ['1 unterschrieben offen', true], 'mit dem neuen Betrag');
$app->db->query("UPDATE laborpakete SET faktor=? WHERE id='eisen'", [$faktor]);
// Ein Vertrag, der einen anderen Betrag nennt, zählt nicht
$a = $kennung('betrag'); $wunsch($a, $zwei); $stand($a); $x = $app->laborVertrag($oeffnen($a), ['fassung' => 1]); $sign($x['id'], 100); $gleich($stand($a), '1 offen offen', 'anderer Betrag'); $sign($x['id'], $x['summe_cents']); $gleich($stand($a), '1 unterschrieben offen', 'richtiger Betrag');

// ---- Zu viele Zeilen, doppelter Name, nachgetragene Nummer --------------------------------------------------------------------
$a = $kennung('viele'); $spalten = implode(',', array_diff(array_column($app->db->query('PRAGMA table_info(laborpakete)')->fetchAll(), 'name'), ['id', 'name']));
$viele = []; for ($i = 1; $i <= Laborauftraege::ZEILEN_MAX + 1; $i++) { $app->db->query("INSERT INTO laborpakete(id,name,$spalten) SELECT ?,?,$spalten FROM laborpakete WHERE id='vitamin-d'", ["v$i", "Wert $i"]); $viele[] = $p("v$i"); }
$wunsch($a, ['pakete' => array_slice($viele, 0, -1)]); $stand($a); $v = $oeffnen($a); $c = $karte($v); $gleich([count($c['laborwerte']), $c['hindernis']], [Laborauftraege::ZEILEN_MAX, ''], '60 Zeilen gehen');
$wunsch($a, ['pakete' => $viele], 2); $stand($a); $c = $karte($v); $gleich(count($c['laborwerte']), Laborauftraege::ZEILEN_MAX + 1, 'nichts still gekürzt'); pruefe(str_contains($c['hindernis'], 'zu viele Werte'), 'zu viele Zeilen: ' . $c['hindernis']);
$app->db->query("DELETE FROM laborpakete WHERE name LIKE 'Wert %'");
$a = $kennung('doppelt'); $wunsch($a, ['pakete' => [$p('vitamin-d'), $p('blutbild')], 'laborwerte' => [['name' => 'vitamin d ', 'preis_cents' => 3000], ['name' => 'Zink', 'preis_cents' => null]]]); $stand($a); $c = $karte($oeffnen($a));
$gleich(array_column($c['laborwerte'], 'name'), ['Vitamin D', 'Zink'], 'derselbe Wert nur einmal'); pruefe(str_contains(implode(' ', $c['hinweise']), 'zählt nur einmal'), 'mit Hinweis');
$a = $kennung('nummer'); $wunsch($a, ['patient' => ['nummer' => '']] + $zwei); $stand($a); $papier($oeffnen($a), 1); $wunsch($a, $zwei, 1); $gleich($stand($a), '1 unterschrieben offen', 'nachgetragene Patientennummer');

// ---- Ohne die Zusatzwerte abgenommen: kein Vertrag, keine Zahlung -----------------------------------------------------------
$a = $kennung('ohne'); $wunsch($a, $zwei + ['ohne' => true]); $stand($a); $v = $oeffnen($a); $c = $karte($v);
$gleich([$c['gesperrt'], str_contains($c['hindernis'], 'ohne die Zusatzwerte')], [true, true], 'gesperrt mit Grund');
abgelehnt(fn() => $app->laborVertrag($v, ['fassung' => 1]), 'kein Vertrag'); $sign($c['angebot'], $c['summe_cents']); $gleich($stand($a), '1 unterschrieben offen', 'Unterschrift kam danach');
$f = abgelehnt(fn() => $zahlen($v, ['labor' => 1]), 'trotzdem keine Zahlung'); pruefe(str_contains($f->getMessage(), 'Doch angefordert'), $f->getMessage()); pruefe(str_contains($karte($v)['hindernis'], 'Doch angefordert'), 'auch auf der Karte');
$wunsch($a, $zwei); $stand($a); $gleich($zahlen($v, ['labor' => 1])['payment_status'], 'successful', 'doch angefordert');

// ---- Der Vorgang gehört immer dem Patienten des Termins ----------------------------------------------------------------------
$anna = ['nummer' => '', 'vorname' => 'Anna', 'nachname' => 'Zwilling']; $berta = ['nummer' => '4722', 'vorname' => 'Berta', 'nachname' => 'Zwilling'];
$a = $kennung('zwilling'); $wunsch($a, ['patient' => $anna] + $zwei); $stand($a); $alt = $oeffnen($a); $gleich($alt['patient_name'], 'Anna Zwilling', 'zuerst Anna');
$wunsch($a, ['patient' => $berta] + $zwei, 2); $stand($a); $v = $oeffnen($a); $gleich([$v['patient_name'], $v['patient_nummer'], $v['id']], ['Berta Zwilling', '4722', $alt['id']], 'berichtigt');
$papier($v, 2); $z = $zahlen($v, ['labor' => 2]); $gleich(json_decode((string)$app->db->one('SELECT invoice_json FROM payments WHERE id=?', [$z['id']])['invoice_json'], true)['patient']['name'], 'Berta Zwilling', 'Rechnung an die richtige Person');
// Ein Vorgang aus T2med wird nie umgeschrieben: neuer Vorgang
$app->db->query("UPDATE visits SET expires_at=? WHERE context_id='ktx5'", [time() + 3600]); $a = $kennung('t2med'); $paula = ['nummer' => '815', 'vorname' => 'Paula', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-02-02', 'geschlecht' => 'w'];
$wunsch($a, ['patient' => $paula] + $zwei); $stand($a); $alt = $oeffnen($a); $gleich($alt['patient_id'], 'pid5', 'aus T2med');
$wunsch($a, ['patient' => ['nummer' => '816', 'vorname' => 'Petra'] + $paula] + $zwei, 2); abgelehnt(fn() => $app->laborVertrag($alt, ['fassung' => 2]), 'offene Seite mit dem alten Patienten');
$v = $oeffnen($a); $gleich([$v['id'] !== $alt['id'], $v['patient_id'] !== 'pid5', $v['patient_name']], [true, true, 'Petra Beispiel'], 'eigener Vorgang');

// ---- Abgesagt und nichts bezahlt: Angaben sofort weg, zurückgenommen gilt alles wieder ----------------------------------------
$a = $kennung('absage'); $wunsch($a, $zwei); $stand($a); $papier($oeffnen($a), 1); $wunsch($a, ['gilt' => false], 0); $stand($a);
$labor = (new ReflectionProperty($app, 'labor'))->getValue($app); $gleich([Laborauftraege::leer($labor->eins($a)), str_contains(json_encode($labor->eins($a)), 'Mustermann'), $app->db->one('SELECT angebote FROM laborauftraege WHERE kennung=?', [$a])['angebote']], [true, false, ''], 'geleert');
$f = abgelehnt(fn() => $app->laborVisit($a), 'nichts zu öffnen'); pruefe(str_contains($f->getMessage(), 'nichts zu bezahlen'), $f->getMessage());
$wunsch($a, $zwei); $gleich([$stand($a), $app->db->one('SELECT angebote FROM laborauftraege WHERE kennung=?', [$a])['angebote'] !== ''], ['1 unterschrieben offen', true], 'Absage zurückgenommen: Unterschrift zählt');
$v = $oeffnen($a); $z = $zahlen($v, ['labor' => 1]); $wunsch($a, ['gilt' => false], 0); $stand($a); $gleich(Laborauftraege::leer($labor->eins($a)), false, 'bezahlt: bleibt für die Rückzahlung'); $app->storno($z['id'], '', 'anna'); $stand($a); $gleich(Laborauftraege::leer($labor->eins($a)), true, 'nach dem Storno weg');

// ---- Ohne Drucker sagt „Rechnung drucken“, dass nichts gedruckt wurde ----------------------------------------------------------
$stumm = new App(new Config(['office_printing' => ['enabled' => false]] + $werte)); $a = $kennung('stumm'); $wunsch($a, $zwei); $stand($a); $v = $oeffnen($a); $papier($v, 1);
$z = $stumm->start($v, ['labor' => 1, 'method' => 'transfer', 'request_id' => 'laborstumm-000001']); $gleich([$z['invoice_print']['status'], $z['invoice_print']['error'] !== ''], ['aus', true], 'kein Drucker: ' . json_encode($z['invoice_print']));

// ---- Fehlendes und Kaputtes
abgelehnt(fn() => $app->laborVisit(str_repeat('f', 32)), 'unbekannter Auftrag');
file_put_contents("$k/wunsch/" . str_repeat('f', 32) . '.json', '{"format":1,"kennung":"' . str_repeat('f', 32) . '","pruef":"' . str_repeat('0', 16) . '","box":"AAAA"}');
$app->vertraegeAbgleichen(); pruefe($app->db->one('SELECT 1 FROM laborauftraege WHERE kennung=?', [str_repeat('f', 32)]) === null, 'Unlesbares wird übergangen');
$app->db->query("UPDATE laborauftraege SET bis='2020-01-01' WHERE kennung=?", [$a4]); unlink("$k/wunsch/$a4.json"); $app->vertraegeAbgleichen();
pruefe(!is_file("$k/stand/$a4.json") && $app->db->one('SELECT 1 FROM laborauftraege WHERE kennung=?', [$a4]) === null, 'Altes verschwindet');
rename($k, "$k-weg"); $app->db->query("UPDATE laborauftraege SET bis='2020-01-01'"); $app->vertraegeAbgleichen(); pruefe(!is_dir($k), 'ohne Kalender passiert nichts');
$gleich((int)$app->db->one('SELECT COUNT(*) AS n FROM laborauftraege')['n'], 0, 'die Löschfrist gilt auch ohne das Modul Kalender');
echo "Kasse: Zusatzwerte zum Termin bestanden.\n";
