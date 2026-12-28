<?php
declare(strict_types=1);
// „Geld ist da“: Eine Überweisung geht Tage nach der Rechnung ein, der Besuch ist längst abgelaufen. Bestätigen aus Vorgängen und Startseite:
// Datum, Nummern, Buchhaltung (DATEV-Nachtrag, Lexware), Beleg, Akteneintrag über den noch möglichen Weg, genau einmal. Nur erfundene Daten.
date_default_timezone_set('Europe/Berlin');
require __DIR__ . '/lib.php';
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Config, Database, InvoiceReceipt, TransportError, Vorgaenge};

/** Nimmt nur den Akteneintrag an und merkt sich Token und Text; $fehler stellt eine Störung nach. */
final class AkteNetz extends PraxisherzKasse\HttpClient {
    public array $eintraege = [];
    public ?TransportError $fehler = null;
    public ?Closure $dabei = null;      // läuft, während der Eintrag unterwegs ist (zweiter PC)
    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array {
        if ($method === 'GET' && str_contains($url, '/Patient?')) return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'pat-7',
            'name' => [['family' => 'Mustermann', 'given' => ['Max']]], 'birthDate' => '1975-01-02']]]]];
        if ($method !== 'POST' || !str_ends_with($url, '/r4')) throw new LogicException('Unerwarteter Aufruf ' . $method . ' ' . $url);
        $token = ''; foreach ($headers as $h) if (str_starts_with($h, 'Authorization: Bearer ')) $token = substr($h, 22);
        $this->eintraege[] = [$token, $body['entry'][0]['resource']['valueString'] ?? ''];
        if ($this->dabei) ($this->dabei)();
        if ($this->fehler) throw $this->fehler;
        return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'type' => 'transaction-response', 'entry' => [['response' => ['status' => '201 Created', 'location' => 'Observation/obs-1/_history/1']]]]];
    }
}
const FHIR = 'https://t2med.test/aps/fhir/api/r4';
function werte(bool $echt, array $buch = []): array {
    $v = testwerte(testordner('geld'), ['practice' => ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt'],
        'bank' => ['holder' => 'Praxis Beispiel', 'iban' => 'DE02 1203 0000 0000 2020 51', 'bic' => 'BYLADEM1001', 'purpose' => 'Rechnung {nummer}'],
        'sumup' => $echt ? sumupLive() : ['mode' => 'mock'],
        'fhir' => $echt ? ['mode' => 'live', 'base_url' => FHIR, 'launch_urls' => [FHIR], 'api_key' => 'f', 'entry_code' => 'ZAHLUNG', 'ca_file' => ''] : ['mode' => 'mock', 'entry_code' => 'ZAHLUNG']]);
    if ($buch) $v['buchhaltung'] = $buch;
    return $v;
}
function kasse(array $werte, ?AkteNetz $netz = null): App { $app = new App(new Config($werte), $netz ?? new AkteNetz()); $app->db->migrate(); return $app; }
/** Offene Überweisung von vor $tage Tagen (12:00), Besuch abgelaufen und aufgeräumt wie im Betrieb; $alt = aus einem früheren Stand, noch ohne Nummer. Liefert [Kennung, Browser, Besuch-ID]. */
function offen(App $app, int $tage, bool $frei = false, bool $alt = false): array {
    $app->zeit = strtotime("-$tage days 12:00");
    if ($frei) {
        $start = $app->manualOpen(); parse_str((string)parse_url($start['url'], PHP_URL_FRAGMENT), $f);
        $x = $app->exchange($f['launch'], null); $browser = $app->browser($x['cookie']); $v = $app->visit($browser, $x['visit_id']);
    } else [$v, $browser] = besuchOeffnen($app, 'ctx-' . bin2hex(random_bytes(4)), 'token-alt', $app->config->get('fhir', 'mode') === 'live' ? FHIR : '');
    $p = $app->start($v, ['manual_amount' => '15,00', 'manual_label' => 'Attest', 'request_id' => App::id(), 'method' => 'transfer'] + ($frei ? ['patient_name' => 'Erika Beispiel'] : []));
    pruefe($p['payment_status'] === 'transfer_open', 'Überweisung nicht offen: ' . json_encode($p));
    $am = strtotime("-$tage days 12:00");
    $app->zeit = null;
    if ($alt) { $app->db->query("UPDATE payments SET doc_number='', issued_at=NULL WHERE id=?", [$p['id']]); $app->db->query('DELETE FROM doc_numbers WHERE payment_id=?', [$p['id']]); }
    $app->db->query("UPDATE visits SET created_at=?, expires_at=?, oauth_cipher='', kontakt_cipher='' WHERE id=?", [$am, $am + 8 * 3600, $v['id']]);
    return [$p['id'], $browser, $v['id']];
}
$tag = static fn(int $n): string => date('Y-m-d', strtotime("-$n days"));
$de = static fn(string $t): string => implode('.', array_reverse(explode('-', $t)));

// ---- Der Fehler: Nach Tagen ist der Besuch zu, über ihn lässt sich nichts mehr bestätigen, und in der Buchhaltung fehlt das Geld ------------------
$app = kasse(werte(false, ['datev' => true, 'berater' => '1234567', 'mandant' => '10001', 'kontenrahmen' => 'skr03']));
[$a, $browser, $besuch] = offen($app, 5);
$jahr = date('Y'); $jahrA = date('Y', strtotime('-5 days'));
pruefe(abgelehnt(fn() => $app->confirmTransfer($app->visit($browser, $besuch), $a), 'abgelaufener Besuch')->http === 401, 'Besuch nach fünf Tagen noch offen');
$buch = $app->buchhaltung();
pruefe($buch->einzeln('z:' . $a) === null, 'offene Überweisung ist noch nicht gebucht');

// ---- Liste: am Tag der Rechnung mit Knopf --------------------------------------------------------------------------------------------------------
$liste = static fn(App $x, string $t, string $art = 'tag'): array => array_column((new Vorgaenge($x->db, $x->config))->list($art, $t)['items'], null, 'id');
$z = $liste($app, $tag(5))[$a];
pruefe($z['can_geld'] && $z['can_storno'] && $z['status'] === 'Überweisung offen' && $z['paid_cents'] === 0, 'Vorgänge: Knopf an der offenen Überweisung: ' . json_encode($z));
$st = array_column($app->processed(7), null, 'id')[$a];
pruefe($st['open_transfer'] && $st['rechnungstag'] === $tag(5) && !$st['nur_tag'], 'Startseite: offene Überweisung mit Rechnungstag');

// ---- Datum prüfen, danach ist nichts verändert ---------------------------------------------------------------------------------------------------
foreach ([[date('Y-m-d', strtotime('+1 day')), 'Zukunft'], [$tag(6), 'vor der Rechnung'], ['2026-02-31', 'prüfen'], ['gestern', 'prüfen']] as [$d, $wort]) {
    $p = abgelehnt(fn() => $app->geldeingang($a, $d, 'anna'), "Datum $d");
    pruefe($p->http === 422 && str_contains($p->getMessage(), $wort), "Datum $d: " . $p->getMessage());
}
pruefe(abgelehnt(fn() => $app->geldeingang('x', '', 'anna'), 'Kennung')->http === 422 && abgelehnt(fn() => $app->geldeingang(str_repeat('0', 32), '', 'anna'), 'unbekannt')->http === 404, 'Kennung');
pruefe(zahlungZeile($app, $a)['payment_status'] === 'transfer_open' && zahlungZeile($app, $a)['doc_number'] === "TEST-IGEL-$jahrA-0001" && zeilen($app, 'doc_numbers') === 1, 'Ablehnung hat etwas verändert');

// ---- Eingang vor zwei Tagen -----------------------------------------------------------------------------------------------------------------------
$r = $app->geldeingang($a, $tag(2), 'anna');
$p = zahlungZeile($app, $a);
pruefe($r['payment']['payment_status'] === 'successful' && !$r['hinweis'] && $r['datum'] === $tag(2) && str_contains($r['message'], 'Geldeingang vom ' . $de($tag(2)) . " vermerkt, Rechnung TEST-IGEL-$jahrA-0001."), 'Antwort: ' . json_encode($r));
pruefe($p['paid_at'] === strtotime($tag(2)) && $p['transaction_id'] === "TEST-UEB-$jahr-0001" && $p['doc_number'] === "TEST-IGEL-$jahrA-0001", 'Datum und Nummern: ' . json_encode($p));
pruefe($p['doc_status'] === 'written' && zeilen($app, 'mock_records') === 1 && $app->db->one('SELECT completed_at FROM visits WHERE id=?', [$besuch])['completed_at'] !== null, 'Akteneintrag und Abschluss wie am selben Tag');
$text = $app->db->one('SELECT resource_json FROM mock_records')['resource_json'];
pruefe(str_contains($text, 'Zahlung am ' . $de($tag(2)) . ' per Überweisung eingegangen.') && !str_contains($text, '00:00 Uhr'), 'Akte ohne erfundene Uhrzeit: ' . $text);
$z = $liste($app, $tag(2))[$a];
pruefe(!isset($liste($app, $tag(5))[$a]) && $z['status'] === 'bezahlt' && !$z['can_geld'] && $z['time'] === '' && $z['paid_cents'] === 1500, 'Vorgänge danach: ' . json_encode($z));
pruefe(array_column($app->processed(7), null, 'id')[$a]['nur_tag'] === true, 'Startseite ohne Uhrzeit');
pruefe(str_starts_with($app->processedPdf($a), '%PDF'), 'Rechnung als PDF');
// Beleg: Rechnungsdatum bleibt der Tag des Ausstellens, bezahlt am Tag des Eingangs ohne Uhrzeit
$quelle = (new ReflectionMethod($app, 'receiptSource'))->invoke($app, $p);
$beleg = html_entity_decode(strip_tags(str_replace('</text>', "\n", $quelle)), ENT_XML1, 'UTF-8');
pruefe(str_contains($beleg, "Rechnungsdatum:\n" . $de($tag(5))) && !str_contains($beleg, date('d.m.Y')) && str_contains($beleg, $de($tag(2))) && !str_contains($beleg, $de($tag(2)) . ' 00:00'), 'Datum auf dem Beleg: ' . $beleg);
$posten = $buch->einzeln('z:' . $a);
pruefe($posten['datum'] === $tag(2) && $posten['methode'] === 'transfer' && $posten['nummer'] === $p['doc_number'] && $posten['summe'] === 1500, 'Buchung am Tag des Eingangs');
$protokoll = (string)file_get_contents((new PraxisherzKasse\AuditLog((string)$app->config->get('app', 'state_dir')))->path());
pruefe(str_contains($protokoll, "ueberweisung_eingang anna $a " . $tag(2)) && !str_contains($protokoll, 'Muster'), 'Protokoll: ' . $protokoll);

// ---- Zweiter Klick, zweiter PC, storniert, verworfen, andere Zahlung -------------------------------------------------------------------------------
$fehler = abgelehnt(fn() => $app->geldeingang($a, '', 'ben'), 'zweite Bestätigung');
pruefe($fehler->http === 409 && str_contains($fehler->getMessage(), 'schon vermerkt (' . $de($tag(2)) . ')') && zahlungZeile($app, $a) === $p && zeilen($app, 'doc_numbers') === 1, 'zweimal bestätigt');
[$b] = offen($app, 3);
$app->db->locked('payment-' . $b, function () use ($app, $b): void { pruefe(abgelehnt(fn() => $app->geldeingang($b, '', 'ben'), 'gleichzeitig')->http === 409, 'gleichzeitig'); });
$app->storno($b, '');
pruefe(str_contains(abgelehnt(fn() => $app->geldeingang($b, '', 'anna'), 'storniert')->getMessage(), 'storniert') && !$liste($app, $tag(3))[$b]['can_geld'], 'storniert');
foreach (['cancelled', 'discarded', 'failed'] as $stand) {
    [$c, , $cv] = offen($app, 3);
    $app->db->query('UPDATE payments SET payment_status=? WHERE id=?', [$stand, $c]);
    pruefe(abgelehnt(fn() => $app->geldeingang($c, '', 'anna'), $stand)->http === 409 && zahlungZeile($app, $c)['payment_status'] === $stand, $stand);
}
// Zwischen Prüfen und Buchen storniert: Die Buchung selbst greift nur bei einer offenen Überweisung.
$buchen = new ReflectionMethod($app, 'eingangBuchen');
pruefe(abgelehnt(fn() => $app->db->transaction(fn() => $buchen->invoke($app, $b, time())), 'Wettlauf mit Storno')->http === 409, 'Wettlauf');

// ---- DATEV: Monat schon als Datei erstellt → Nachtrag statt Lücke; heute = wie bisher mit Uhrzeit --------------------------------------------------
[$d] = offen($app, 70);
$vormonat = date('Y-m', strtotime('first day of last month')); $dort = $vormonat . '-10';
$app->db->query("INSERT INTO buch_stapel(monat,erstellt,anzahl,summe_cents,csv) VALUES(?,?,1,100,'x')", [$vormonat, time()]);
$r = $app->geldeingang($d, $dort, 'anna');
pruefe(str_contains($r['message'], 'Nachtrag') && !$r['hinweis'], 'Hinweis auf den Nachtrag: ' . $r['message']);
$s = $app->buchhaltung()->stapelErzeugen($vormonat, 'auto', time());
pruefe($s !== null && str_contains((string)$app->buchhaltung()->stapel($s['id'])['csv'], ';10' . substr($vormonat, 5) . ';'), 'Nachtrag in weiterer DATEV-Datei');
[$e] = offen($app, 1);
$r = $app->geldeingang($e, '', 'anna');
pruefe(abs((int)zahlungZeile($app, $e)['paid_at'] - time()) < 5 && $r['datum'] === date('Y-m-d') && (App::nurTag(zahlungZeile($app, $e), new DateTimeZone('Europe/Berlin')) === (date('H:i:s') === '00:00:00')), 'heute mit Uhrzeit');
$heute = $app->dayStats();
pruefe($heute['transfer'] === 1 && $heute['card'] === 0 && $heute['total_cents'] === 1500, 'Tageswerte: Überweisung zählt nicht als Karte: ' . json_encode($heute));

// ---- Früherer Stand: offene Überweisung ohne Nummer bekommt sie wie bisher erst mit dem Geld (Rechnungsdatum = dieser Tag) bzw. für das Storno ----------
[$fr] = offen($app, 9, false, true);
pruefe($liste($app, $tag(9))[$fr]['number'] === zahlungZeile($app, $fr)['reference'], 'früherer Stand nicht nachträglich nummeriert');
$app->geldeingang($fr, $tag(1), 'anna');
$p = zahlungZeile($app, $fr);
$beleg = html_entity_decode(strip_tags(str_replace('</text>', "\n", (new ReflectionMethod($app, 'receiptSource'))->invoke($app, $p))), ENT_XML1, 'UTF-8');
pruefe(str_starts_with($p['doc_number'], 'TEST-IGEL-' . $jahr) && str_contains($beleg, "Rechnungsdatum:\n" . date('d.m.Y')), 'früherer Stand beim Eingang: ' . $beleg);
[$fr] = offen($app, 9, false, true);
pruefe(str_starts_with($app->storno($fr, '')['original_number'], 'TEST-IGEL-' . $jahr), 'früherer Stand beim Storno');

// ---- Freie Eingabe ohne Akte: abgeschlossen wie immer, ohne Eintrag und ohne Warnung ----------------------------------------------------------------
[$f] = offen($app, 4, true);
$r = $app->geldeingang($f, $tag(1), 'anna');
pruefe(!$r['hinweis'] && str_contains($r['message'], 'In T2med wird nichts eingetragen.') && zahlungZeile($app, $f)['fhir_resource_id'] === 'manuell', 'freie Eingabe: ' . $r['message']);

// ---- Echter Betrieb: Weg in die Akte ohne Aufruf, sonst Hinweis – nie „ungeklärt“ -------------------------------------------------------------------
suite(staff_server(['kassieren']));
$lex = ['lexware' => true, 'lexware_key' => 'k', 'lexware_frei' => '11111111-1111-4111-8111-111111111111'];
$netz = new AkteNetz(); $werte = werte(true, $lex); $app = kasse($werte, $netz);
$app->buchhaltung()->beginnMerken(time());      // Lexware erst seit heute an
[$g] = offen($app, 6);
$gesucht = [];
$app->zugangOhneAkte = fn() => ['token' => 'zugang-1', 'lanr' => '123456789'];
$app->kontextOhneAkte = function (array $zugang, array $p) use (&$gesucht): string { $gesucht[] = $p; return 'kx-1'; };
$r = $app->geldeingang($g, $tag(3), 'anna');
$p = zahlungZeile($app, $g);
pruefe(!$r['hinweis'] && $p['doc_status'] === 'written' && $p['fhir_resource_id'] === 'Observation/obs-1' && count($netz->eintraege) === 1 && $netz->eintraege[0][0] === 'zugang-1'
    && str_contains($netz->eintraege[0][1], 'Zahlung am ' . $de($tag(3)) . ' per Überweisung') && ($gesucht[0]['pid'] ?? '') === 'pat-7' && str_contains($r['message'], 'Device Flow'), 'Eintrag ohne Aufruf: ' . json_encode([$r, $netz->eintraege, $gesucht], JSON_UNESCAPED_UNICODE));
pruefe($app->db->one('SELECT status, monat FROM buch_lexware WHERE posten=?', ['z:' . $g]) === ['status' => 'offen', 'monat' => substr($tag(3), 0, 7)], 'Lexware-Warteschlange auch bei Eingang vor dem Einschalten');
foreach (['kein Zugang' => null, 'Antwort verloren' => new TransportError('Antwort von T2med ging verloren.'), 'abgelehnt' => new TransportError('T2med hat abgelehnt.', false, 422)] as $fall => $stoerung) {
    [$h] = offen($app, 6);
    if ($stoerung === null) $app->zugangOhneAkte = fn() => null; else $app->zugangOhneAkte = fn() => ['token' => 'zugang-2', 'lanr' => '123456789'];
    $netz->fehler = $stoerung;
    $r = $app->geldeingang($h, '', 'anna');
    $p = zahlungZeile($app, $h);
    pruefe($r['hinweis'] && $p['payment_status'] === 'successful' && $p['doc_status'] === 'written' && $p['fhir_resource_id'] === 'manuell' && str_contains($r['message'], 'von Hand dokumentieren'), "$fall: " . json_encode([$r, $p], JSON_UNESCAPED_UNICODE));
    $z = $liste($app, date('Y-m-d'))[$h];
    pruefe($z['akte'] === 'hand' && str_contains($z['akte_text'], 'von Hand'), "$fall in den Vorgängen: " . json_encode($z));
}
// Zweiter PC klickt, während der erste noch in die Akte schreibt: abgelehnt, und der erste trägt trotzdem genau einmal ein.
[$w] = offen($app, 6); $netz->fehler = null; $vorher = count($netz->eintraege); $zweiter = null;
$netz->dabei = function () use ($app, $w, &$zweiter): void { $zweiter = abgelehnt(fn() => $app->geldeingang($w, '', 'ben'), 'zweiter PC'); };
$r = $app->geldeingang($w, '', 'anna'); $netz->dabei = null;
pruefe($zweiter?->http === 409 && !$r['hinweis'] && count($netz->eintraege) === $vorher + 1 && zahlungZeile($app, $w)['fhir_resource_id'] === 'Observation/obs-1', 'zweiter PC während des Eintrags: ' . json_encode($r));
// Storno danach: Zahlung und Storno stehen je einmal in der Buchhaltung und heben sich auf.
$app->storno($w, '');
$posten = array_filter($app->buchhaltung()->liste(strtotime('today'), time() + 1), static fn($p) => $p['payment_id'] === $w);
pruefe(count($posten) === 2 && array_sum(array_map(static fn($p) => $p['art'] === 'storno' ? -$p['summe'] : $p['summe'], $posten)) === 0, 'Storno nach dem Eingang');
// T2med-Rechnung als offene Überweisung (frühere Stände), inzwischen in einem anderen Vorgang bezahlt: nicht noch einmal buchen.
[$x] = offen($app, 4);
$app->db->query("UPDATE payments SET t2med_invoice='RE-77' WHERE id=?", [$x]);
$app->db->query("UPDATE payments SET t2med_invoice='RE-77' WHERE id=?", [$g]);
pruefe(str_contains(abgelehnt(fn() => $app->geldeingang($x, '', 'anna'), 'schon anders bezahlt')->getMessage(), 'anders bezahlt') && zahlungZeile($app, $x)['payment_status'] === 'transfer_open', 'schon anders bezahlt');
// Rechnung aus dem Testmodus bekommt nie eine echte Nummer
[$t] = offen($app, 2);
$app->db->query("UPDATE payments SET invoice_json=json_set(invoice_json, '$.mock', json('true')) WHERE id=?", [$t]);
pruefe(str_contains(abgelehnt(fn() => $app->geldeingang($t, '', 'anna'), 'Testrechnung')->getMessage(), 'Testmodus'), 'Testrechnung im echten Betrieb');

// ---- Oberfläche: Filter „Offen“ findet sie (auch „Alle“), Knopf nur mit Recht, Rückfrage mit Datum ---------------------------------------------------
$js = (string)file_get_contents(dirname(__DIR__) . '/public/assets/vorgaenge.js');
pruefe(preg_match('/^const gruppeStatus = .*$/m', $js, $m) === 1, 'gruppeStatus');
if (trim((string)shell_exec('command -v node')) !== '') {
    $aus = (string)shell_exec('node -e ' . escapeshellarg($m[0] . ' console.log(["Überweisung offen","überwiesen (offen)","offen","bezahlt","storniert","zurückgestellt","per Letterxpress verschickt"].map(gruppeStatus).join())'));
    pruefe(trim($aus) === 'offen,offen,offen,bezahlt,storniert,zurueck,post', 'Statusfilter: ' . $aus);
}
pruefe(str_contains($js, 'data.rights.kassieren && r.can_geld') && str_contains((string)file_get_contents(dirname(__DIR__) . '/public/assets/start.js'), "'Geld ist da'"), 'Knopf fehlt');

// ---- Schnittstelle: CSRF und Recht -----------------------------------------------------------------------------------------------------------------
$api = (string)file_get_contents(dirname(__DIR__) . '/seiten/api.php');
$gate = strpos($api, "Suite::modul()->csrfGueltig("); $ruf = strpos($api, '$app->geldeingang(');
pruefe($gate !== false && $ruf > $gate && !preg_match("/in_array\(\\\$aktion, \[[^]]*geldeingang/", $api), 'geldeingang nur nach CSRF-Prüfung und nur mit „kassieren“');
echo "Kasse, Geldeingang einer Überweisung nach Tagen: in Ordnung\n";
