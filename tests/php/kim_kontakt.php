<?php
declare(strict_types=1);
// KIM-Verzeichnis im Alltag: POST /patienten/kim-suche und /patienten/kim-uebernehmen (Adresse an einen Eintrag, neuer Kontakt, nichts doppelt, nichts aus dem Browser). Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require dirname(__DIR__) . '/browser/kim-ergebnis.php';

use Praxisherz\Core\{Auth, KimSuche, Request, Verzeichnis};

$env = new Env();
kim_an($env->dir . '/kimsuche');
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$heim = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '030 5550199'], 'fest', 'Anna');
$haupt = (int)Verzeichnis::eintrag($heim)['wege']['bid'];
$wb = Verzeichnis::bereichSpeichern($heim, 0, ['name' => 'Wohnbereich 1', 'telefon' => '030 5550120'], 'Anna');
$max = Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1940', 'tel' => ['030 1234567'], 'email' => 'max@example.org'], 'patient', 'Anna');
[$cid] = $env->user('carla');
$env->users->setRoles($cid, ['MFA']);
$b = new Browser($env);
$b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$env->user('otto');
$o = new Browser($env);
$o->post('/anmelden', ['login' => 'otto', 'password' => 'Wiesen-Blume-Fahrrad-7']);
$ruf = static function (Browser $wer, string $weg, array|string $j, array $kopf = ['x-praxisherz-suche' => '1']): array {
    $r = $wer->defaultWeb()->handle(new Request('POST', '/patienten/kim-' . $weg, [], [], [Auth::COOKIE => (string)$wer->cookie], $kopf + ['host' => $wer->host, 'origin' => 'https://' . $wer->host, 'user-agent' => 'Test'], '192.0.2.10', is_string($j) ? $j : (string)json_encode($j)));
    return ['status' => $r->status] + (array)json_decode($r->body, true);
};
$treffer = [
    ['name' => 'Seniorenheim Beispiel gGmbH', 'strasse' => 'Parkweg 1', 'plz' => '12345', 'ort' => 'Musterstadt', 'art' => 'einrichtung', 'fach' => 'Pflege', 'kim' => [['adresse' => 'heim@beispiel.kim.telematik', 'zusatz' => ''], ['adresse' => 'wb1@beispiel.kim.telematik', 'zusatz' => 'Wohnbereich 1']]],
    ['name' => 'Praxis Dr. Muster', 'strasse' => 'Hauptstr. 5', 'plz' => '12345', 'ort' => 'Musterstadt', 'art' => 'einrichtung', 'fach' => 'Arztpraxis', 'kim' => [['adresse' => 'praxis@beispiel.kim.telematik', 'zusatz' => '']]],
    ['name' => 'Dr. Erika Muster', 'strasse' => '', 'plz' => '', 'ort' => '', 'art' => 'person', 'fach' => 'Ärztin/Arzt', 'kim' => [['adresse' => 'erika@beispiel.kim.telematik', 'zusatz' => '']]],
];
$suche = static function () use ($ruf, $b, $treffer): string {          // Suche starten und fertig werden lassen
    $r = $ruf($b, 'suche', ['name' => 'Beispiel', 'ort' => 'Musterstadt']);
    check($r['status'] === 200 && $r['stand'] === 'wartet' && $r['nummer'] !== '', 'gestartet: ' . json_encode($r));
    check($ruf($b, 'suche', ['nummer' => $r['nummer']])['stand'] === 'wartet', 'noch kein Ergebnis');
    kim_ergebnis($r['nummer'], $treffer);
    return $r['nummer'];
};

// ---- Wer darf ----
check($ruf($b, 'suche', ['name' => 'Beispiel'], [])['status'] === 403 && $ruf($b, 'uebernehmen', ['neu' => true], [])['status'] === 403, 'ohne eigenen Kopf');
check($ruf($b, 'suche', ['name' => 'Beispiel'], ['x-praxisherz-suche' => '1', 'sec-fetch-site' => 'cross-site'])['status'] === 403, 'fremde Seite');
foreach (['suche', 'uebernehmen'] as $w) check($ruf($o, $w, ['name' => 'Beispiel'])['status'] === 403, "ohne Recht auf das Verzeichnis: $w");
check($ruf($b, 'suche', ['name' => ''])['status'] === 422 && $ruf($b, 'suche', 'kein json')['status'] === 422, 'ohne Namen: Satz statt Suche');
check(str_contains($b->get('/konto')->body, ' data-kim-verzeichnis="1"') && !str_contains($o->get('/konto')->body, 'data-kim-verzeichnis'), 'der Rahmen sagt, wer suchen darf');
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
$menue = (string)$b->get('/_auth/kasse')->header('X-Praxisherz-Menue');
if ($menue !== '') check((new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => $menue]))->menue()['kimsuche'] === true, 'auch auf Modulseiten');

// ---- Treffer ----
Verzeichnis::speichern(0, ['name' => 'Praxis Muster', 'kim' => 'PRAXIS@beispiel.kim.telematik'], 'fest', 'Anna');
$n = $suche();
$r = $ruf($b, 'suche', ['nummer' => $n]);
check($r['stand'] === 'fertig' && count($r['treffer']) === 3 && $r['treffer'][0]['anschrift'] === "Parkweg 1\n12345 Musterstadt" && array_column($r['treffer'], 'symbol') === ['', 'arztpraxis', 'person'], 'Treffer: ' . json_encode($r));
check($r['treffer'][1]['kim'][0]['eingetragen']['name'] === 'Praxis Muster' && $r['treffer'][0]['kim'][0]['eingetragen'] === null, 'schon Eingetragenes gekennzeichnet');
check($ruf($o, 'suche', ['nummer' => $n])['status'] === 403, 'Ergebnis einer anderen Person');

// ---- An einen Eintrag ----
$nimm = static fn(array $j): array => $ruf($b, 'uebernehmen', $j + ['nummer' => $n, 'treffer' => 0, 'adresse' => 'heim@beispiel.kim.telematik']);
foreach ([['adresse' => 'fremd@beispiel.kim.telematik'], ['adresse' => 'praxis@beispiel.kim.telematik'], ['treffer' => 9], ['treffer' => '0'], ['treffer' => -1], ['nummer' => str_repeat('0', 32)], ['nummer' => '../x']] as $x) {
    check($nimm($x + ['rid' => $heim, 'bid' => 0])['status'] === 422 && $nimm($x + ['neu' => true])['status'] === 422, 'nicht im Ergebnis: ' . json_encode($x));
}
check(Verzeichnis::eintrag($heim)['wege']['kim'] === '', 'nichts gesetzt');
$r = $nimm(['rid' => $heim, 'bid' => 0]);
check($r['stand'] === 'ok' && $r['bid'] === $haupt && $r['name'] === 'Seniorenheim Beispiel' && Verzeichnis::eintrag($heim)['wege']['kim'] === 'heim@beispiel.kim.telematik', 'gesetzt: ' . json_encode($r));
$v = Verzeichnis::verlauf($heim);
check($v[0]['wer'] === 'Carla' && $v[0]['text'] === 'KIM-Adresse ergänzt (KIM-Verzeichnis)', 'Verlauf ohne Adresse: ' . json_encode($v[0]));
check($nimm(['rid' => $heim, 'bid' => $haupt])['stand'] === 'ok' && count(Verzeichnis::verlauf($heim)) === count($v), 'zweiter Klick ändert nichts');
$wbN = ['adresse' => 'wb1@beispiel.kim.telematik', 'rid' => $heim];
$r = $nimm($wbN + ['bid' => $haupt]);
check($r['stand'] === 'ersetzen' && $r['alt'] === 'heim@beispiel.kim.telematik' && Verzeichnis::eintrag($heim)['wege']['kim'] === 'heim@beispiel.kim.telematik', 'andere Adresse: erst fragen');
check($nimm($wbN + ['bid' => $haupt, 'vorher' => 'alt@beispiel.kim.telematik'])['stand'] === 'ersetzen', 'bestätigt wurde eine andere alte Adresse');
check($nimm($wbN + ['bid' => $haupt, 'vorher' => 'heim@beispiel.kim.telematik'])['stand'] === 'ok' && Verzeichnis::eintrag($heim)['wege']['kim'] === 'wb1@beispiel.kim.telematik', 'bestätigt ersetzt');
$r = $nimm($wbN + ['bid' => $wb]);
check($r['stand'] === 'ok' && $r['bid'] === $wb && $r['name'] === 'Seniorenheim Beispiel · Wohnbereich 1' && Verzeichnis::eintrag($heim)['bereiche'][0]['kim'] === 'wb1@beispiel.kim.telematik' && Verzeichnis::eintrag($heim)['bereiche'][0]['telefon'] === '030 5550120', 'am Bereich: ' . json_encode($r));
check($nimm(['rid' => $max, 'bid' => 0])['status'] === 422 && $nimm(['rid' => 99999, 'bid' => 0])['status'] === 422 && $nimm(['rid' => $heim, 'bid' => 99999])['status'] === 422, 'kein fester Eintrag');
$r = $nimm(['treffer' => 1, 'adresse' => 'praxis@beispiel.kim.telematik', 'rid' => $heim, 'bid' => $wb, 'vorher' => 'wb1@beispiel.kim.telematik']);
check($r['status'] === 422 && str_contains($r['fehler'], 'steht schon bei „Praxis Muster“'), 'Adresse gehört einer anderen Einrichtung');
// Formular, das vor dem Übernehmen geöffnet wurde, nimmt die Adresse nicht wieder weg; eine Änderung von Hand gilt
$form = ['name' => 'Seniorenheim Beispiel', 'telefon' => '030 5550100', 'kim' => '', 'vorher_kim' => ''];
Verzeichnis::speichern($heim, $form, 'fest', 'Anna');
check(Verzeichnis::eintrag($heim)['wege']['kim'] === 'wb1@beispiel.kim.telematik', 'älteres Formular der Einrichtung');
Verzeichnis::bereichSpeichern($heim, $wb, ['name' => 'Wohnbereich 1', 'telefon' => '030 5550120', 'kim' => '', 'vorher_kim' => ''], 'Anna');
check(Verzeichnis::eintrag($heim)['bereiche'][0]['kim'] === 'wb1@beispiel.kim.telematik', 'älteres Formular des Bereichs');
Verzeichnis::speichern($heim, ['kim' => '', 'vorher_kim' => 'wb1@beispiel.kim.telematik'] + $form, 'fest', 'Anna');
check(Verzeichnis::eintrag($heim)['wege']['kim'] === '', 'von Hand geleert');

// ---- Neuer Kontakt ----
$zahl = static fn(): int => Verzeichnis::stand()['fest'];
$vor = $zahl();
$erika = ['treffer' => 2, 'adresse' => 'erika@beispiel.kim.telematik', 'neu' => true];
$r = $nimm($erika + ['telefon' => '030 9990100', 'fax' => '030 1234567', 'email' => 'max@example.org']);
$e = Verzeichnis::eintrag((int)($r['rid'] ?? 0));
check($r['stand'] === 'ok' && $r['neu'] === true && $r['ohne'] === ['Faxnummer', 'E-Mail-Adresse'] && $zahl() === $vor + 1, 'angelegt: ' . json_encode($r));
check($e['nachname'] === 'Dr. Erika Muster' && $e['symbol'] === 'person' && $e['wege']['telefon'] === '030 9990100' && $e['wege']['fax'] === '' && $e['wege']['kim'] === 'erika@beispiel.kim.telematik' && $r['bid'] === (int)$e['wege']['bid'], 'Angaben eines Patienten kommen nicht mit: ' . json_encode($e['wege']));
$r2 = $nimm($erika);
check($r2['stand'] === 'gibt' && $r2['rid'] === $r['rid'] && $zahl() === $vor + 1, 'zweiter Klick legt nichts doppelt an: ' . json_encode($r2));
$neu = ['neu' => true, 'telefon' => '030 5550120'];
$r = $nimm($neu);
check($r['stand'] === 'aehnlich' && $r['grund'] === 'Telefonnummer' && $r['rid'] === $heim && $r['bid'] === $wb && $zahl() === $vor + 1, 'Nummer gehört schon zu einem Bereich: ' . json_encode($r));
Verzeichnis::speichern(0, ['name' => 'seniorenheim beispiel ggmbh', 'telefon' => '030 7770100'], 'fest', 'Anna');
$r = $nimm(['neu' => true]);
check($r['stand'] === 'aehnlich' && $r['grund'] === 'Name', 'gleicher Name');
$r = $nimm(['neu' => true, 'trotzdem' => true]);
check($r['stand'] === 'ok' && Verzeichnis::eintrag($r['rid'])['anschrift'] === "Parkweg 1\n12345 Musterstadt" && Verzeichnis::eintrag($r['rid'])['symbol'] === '', 'trotzdem neu, mit Anschrift; „Pflege“ kann Heim oder Dienst sein, kein geratenes Symbol');
check($nimm(['neu' => true, 'telefon' => 'abc', 'treffer' => 0, 'adresse' => 'wb1@beispiel.kim.telematik'])['status'] === 422, 'unsinnige Nummer');

// ---- Seite: Knöpfe verborgen, KIM-Nachricht nur mit Kennungen und mit dem Recht in Dokumente ----
$p = $b->get("/verwaltung/patienten?art=fest&id=$heim&b=$wb")->body;
check(preg_match('/<button [^>]*data-kim-suche[^>]* data-rid="' . $heim . '" data-bid="' . $wb . '"[^>]* hidden>/', $p) === 1, 'Knopf am Bereich');
check(!str_contains($p, 'data-kim-schreiben'), 'ohne Modul Dokumente keine KIM-Nachricht');
check(str_contains($b->get('/verwaltung/patienten?art=fest&neu=1')->body, ' data-kim-fuellen') && str_contains($p, ' data-kim-oeffnen'), 'Neuanlage');

// ---- Suche nicht eingerichtet ----
kim_aus();
check($ruf($b, 'suche', ['name' => 'Beispiel'])['status'] === 409 && $nimm(['neu' => true])['status'] === 409 && !str_contains($b->get('/konto')->body, 'data-kim-verzeichnis'), 'ohne Einrichtung');
echo "kim_kontakt ok\n";
