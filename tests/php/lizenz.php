<?php
declare(strict_types=1);
// Lizenz im Webinterface (ohne echten root-Dienst und ohne Lizenzserver): Stand lesen, Frist, Sperre der Module, Seite, Anfragen.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\Lizenz;

const TEST_KEY = 'PH-ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2';

function liz_env(?array $status): Env {
    $env = new Env();
    Lizenz::$state = $env->dir . '/lizenz'; mkdir(Lizenz::$state);
    Lizenz::$unit = $env->dir . '/praxisherz-lizenz.path'; touch(Lizenz::$unit);
    if ($status !== null) file_put_contents(Lizenz::$state . '/status.json', json_encode($status));
    return $env;
}

function gueltig(array $mehr = []): array {
    return $mehr + ['eingerichtet' => true, 'status' => 'gueltig', 'praxis' => 'Praxis Dr. med. Erika Beispiel', 'typ' => 'voll', 'gueltig_bis' => 0, 'geprueft' => time() - 3600,
        'ablauf' => time() + 30 * 86400, 'schluessel' => 'PH-…-WXYZ2', 'fehler' => ''];
}

function test_ohne_lizenzpruefung_bleibt_alles_wie_bisher(): void {
    foreach ([null, ['eingerichtet' => false]] as $status) {
        $env = liz_env($status);
        $l = new Lizenz($env->db);
        check($l->stand()['zustand'] === 'aus' && !$l->aktiv() && !$l->gesperrt('kasse') && $l->hinweis() === '', 'ohne Einrichtung nicht „aus“');
        problem(fn() => $l->setKey(TEST_KEY), 409, 'Schlüssel ohne Lizenzprüfung angenommen');
        [$b] = admin_browser($env);
        check($b->get('/_auth/kasse')->status === 204, 'Modul ohne Lizenzprüfung gesperrt');
        check(!str_contains($b->get('/')->body, 'lizenz-hinweis'), 'Hinweis ohne Lizenzprüfung');
        check(str_contains($b->get('/verwaltung/lizenz')->body, 'keine Lizenzprüfung eingerichtet'), 'Seite ohne Lizenzprüfung');
    }
}

function test_zustaende_und_frist(): void {
    $l = new Lizenz(liz_env(gueltig())->db);
    check($l->stand()['zustand'] === 'ok' && $l->hinweis() === '' && !$l->gesperrt('kasse'), 'gültige Lizenz');
    $l = new Lizenz(liz_env(gueltig(['typ' => 'demo', 'gueltig_bis' => time() + 5 * 86400, 'ablauf' => time() + 5 * 86400]))->db);
    check($l->stand()['zustand'] === 'ok' && $l->stand()['bald'] && str_contains($l->hinweis(), 'läuft am'), 'Demo kurz vor Ablauf ohne Hinweis');
    // Abgelaufen vor 3 Tagen: Frist läuft noch 18 Tage, nichts gesperrt.
    $l = new Lizenz(liz_env(gueltig(['status' => 'abgelaufen', 'gueltig_bis' => time() - 3 * 86400, 'ablauf' => time() - 3 * 86400]))->db);
    $s = $l->stand();
    check($s['zustand'] === 'frist' && $s['rest_tage'] === 18 && !$l->gesperrt('kasse') && str_contains($l->hinweis(), 'In 18 Tagen') && str_contains($s['grund'], 'abgelaufen'), 'Frist falsch: ' . json_encode($s));
    // Frist vorbei: alles außer Telefon und Dokumente gesperrt.
    $l = new Lizenz(liz_env(gueltig(['status' => 'gesperrt', 'ablauf' => time() - 22 * 86400]))->db);
    check($l->stand()['zustand'] === 'gesperrt' && $l->gesperrt('kasse') && $l->gesperrt('signatur') && !$l->gesperrt('telefon') && !$l->gesperrt('dokumente'), 'Sperre nach der Frist falsch');
    // Monatliche Prüfung gelingt nicht mehr (Server nicht erreichbar): Status bleibt „gueltig“, ablauf = letzte Prüfung + 31 Tage.
    $l = new Lizenz(liz_env(gueltig(['geprueft' => time() - 40 * 86400, 'ablauf' => time() - 9 * 86400, 'fehler' => 'Lizenzserver nicht erreichbar']))->db);
    check($l->stand()['zustand'] === 'frist' && str_contains($l->stand()['grund'], 'monatliche Lizenzprüfung'), 'ausgefallene Prüfung nicht erkannt');
    $l = new Lizenz(liz_env(['eingerichtet' => true, 'status' => 'keiner', 'ablauf' => time() - 86400, 'schluessel' => ''])->db);
    check($l->stand()['zustand'] === 'frist' && str_contains($l->stand()['grund'], 'kein Lizenzschlüssel'), 'ohne Schlüssel keine Frist');
    foreach (['anderer-server' => 'anderen Server', 'unbekannt' => 'nicht bekannt', 'ungeprueft' => 'noch nicht geprüft'] as $status => $text) {
        check(str_contains((new Lizenz(liz_env(['eingerichtet' => true, 'status' => $status, 'ablauf' => time() - 60])->db))->stand()['grund'], $text), "Grund für $status fehlt");
    }
}

function test_sperre_der_module_und_hinweise(): void {
    $env = liz_env(gueltig(['status' => 'abgelaufen', 'typ' => 'demo', 'gueltig_bis' => time() - 30 * 86400, 'ablauf' => time() - 30 * 86400]));
    [$b] = admin_browser($env);
    $r = $b->get('/_auth/kasse');
    check($r->status === 403 && $r->header('X-Praxisherz-Gesperrt') === 'lizenz' && $r->header('X-Praxisherz-Benutzer') === null, 'Modul trotz abgelaufener Lizenz erreichbar');
    $seite = $b->get('/gesperrt');
    check($seite->status === 200 && str_contains($seite->body, 'Diese Anwendung ist gesperrt') && str_contains($seite->body, 'Telefon und Dokumente (mit Fax) laufen weiter') && str_contains($seite->body, 'href="/verwaltung/lizenz"'), 'Erklärseite fehlt');
    $start = $b->get('/')->body;
    check(str_contains($start, 'lizenz-hinweis') && str_contains($start, 'Die Module außer Telefon und Dokumente sind gesperrt'), 'Hinweis für Admins fehlt');
    check($b->get('/verwaltung/benutzer')->status === 200, 'Verwaltung muss erreichbar bleiben');
    // Mitarbeiter: Modul gesperrt, Erklärseite ohne Link in die Verwaltung, kein Hinweis auf der Startseite.
    [$id] = $env->user('bert');
    $env->users->setAccess($id, 'kasse', false, ['paid']);
    $m = new Browser($env);
    $m->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($m->get('/_auth/kasse')->status === 403 && $m->get('/_auth/beispiel')->header('X-Praxisherz-Gesperrt') === null, 'Sperre für Mitarbeiter bzw. Kopfzeile ohne Zugang');
    $g = $m->get('/gesperrt')->body;
    check(str_contains($g, 'Praxisleitung') && !str_contains($g, 'href="/verwaltung/lizenz"') && !str_contains($m->get('/')->body, 'lizenz-hinweis'), 'Mitarbeiter sieht Verwaltungslink oder Hinweis');
    check($m->get('/verwaltung/lizenz')->status === 403, 'Mitarbeiter auf der Lizenzseite');
    // In der Frist: nichts gesperrt, Admin sieht den Hinweis, /gesperrt führt zur Startseite.
    file_put_contents(Lizenz::$state . '/status.json', json_encode(gueltig(['status' => 'abgelaufen', 'gueltig_bis' => time() - 86400, 'ablauf' => time() - 86400])));
    [$b2] = admin_browser(liz_env(gueltig(['status' => 'abgelaufen', 'gueltig_bis' => time() - 86400, 'ablauf' => time() - 86400])));
    check($b2->get('/_auth/kasse')->status === 204 && str_contains($b2->get('/')->body, 'In 20 Tagen') && $b2->get('/gesperrt')->status === 303, 'Verhalten in der Frist falsch');
}

function test_seite_und_anfragen(): void {
    $env = liz_env(gueltig());
    [$b] = admin_browser($env);
    $up = new Praxisherz\Core\Updates($env->db, $env->config);
    Praxisherz\Core\Updates::$state = $env->dir . '/update'; mkdir(Praxisherz\Core\Updates::$state);
    $b->web = fn() => $b->defaultWeb(null, $up);
    $seite = $b->get('/verwaltung/lizenz');
    check($seite->status === 200 && str_contains($seite->body, 'Lizenz gültig') && str_contains($seite->body, 'Praxis Dr. med. Erika Beispiel') && str_contains($seite->body, 'PH-…-WXYZ2')
        && str_contains($seite->body, 'unbefristet') && !str_contains($seite->body, 'lizenz-hinweis'), 'Seite unvollständig');
    check(str_contains($b->get('/verwaltung/updates')->body, 'href="/verwaltung/lizenz"'), 'Reiter „Lizenz“ auf der Update-Seite fehlt');
    $r = $b->post('/verwaltung/lizenz', ['aktion' => 'schluessel', 'schluessel' => ' ' . strtolower(TEST_KEY) . ' ']);
    $req = json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true);
    check($r->status === 303 && $req === ['action' => 'schluessel', 'schluessel' => TEST_KEY], 'Anfrage „Schlüssel“ falsch: ' . json_encode($req));
    check((fileperms($env->dir . '/anfragen/lizenz.json') & 0777) === 0600, 'Anfragedatei mit Schlüssel ist für andere lesbar');
    check(!str_contains(implode("\n", $env->audit->recent()), 'WXYZ2') && str_contains(implode("\n", $env->audit->recent()), 'lizenz-schluessel'), 'Schlüssel im Protokoll oder Eintrag fehlt');
    $warten = $b->get('/verwaltung/lizenz');
    check(str_contains($warten->body, 'data-leise="3"') && str_contains($warten->body, 'Die Lizenz wird geprüft'), 'Seite wartet nicht auf die Prüfung');
    check(str_contains($b->post('/verwaltung/lizenz', ['aktion' => 'pruefen'])->body, 'wird noch bearbeitet'), 'zweite Anfrage während der ersten');
    unlink($env->dir . '/anfragen/lizenz.json');
    check(str_contains($b->post('/verwaltung/lizenz', ['aktion' => 'schluessel', 'schluessel' => 'PH-FALSCH'])->body, 'nicht die richtige Form') && !is_file($env->dir . '/anfragen/lizenz.json'), 'falscher Schlüssel angenommen');
    $b->post('/verwaltung/lizenz', ['aktion' => 'pruefen']);
    check(json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true) === ['action' => 'pruefen'], 'Anfrage „prüfen“ falsch');
    unlink($env->dir . '/anfragen/lizenz.json');
    unlink(Lizenz::$unit);
    check(str_contains($b->post('/verwaltung/lizenz', ['aktion' => 'pruefen'])->body, 'Lizenz-Dienst ist nicht eingerichtet'), 'ohne Dienst');
}

function test_ueberblick(): void {
    $env = liz_env(gueltig(['status' => 'abgelaufen', 'gueltig_bis' => time() - 86400, 'ablauf' => time() - 86400]));
    [$b] = admin_browser($env);
    check(str_contains($b->get('/verwaltung/einrichtung')->body, 'Lizenz gültig'), 'Punkt im Einrichtungs-Überblick fehlt');
}

function test_preis_wie_auf_dem_lizenzserver(): void {
    // Die Seite rechnet nur zur Anzeige; verbindlich ist der Lizenzserver. Beide Formeln müssen übereinstimmen.
    require_once dirname(__DIR__, 2) . '/lizenzserver/src/Lizenzen.php';
    require_once dirname(__DIR__, 2) . '/lizenzserver/src/Preis.php';
    $P = 'Praxisherz\\Lizenzserver\\Preis';
    check(Lizenz::GRUND_CENT === $P::GRUND_CENT && Lizenz::VIERTEL_CENT === $P::VIERTEL_CENT && Lizenz::JAHR_NACHLASS_PROZENT === $P::JAHR_NACHLASS_PROZENT, 'Preise weichen vom Lizenzserver ab');
    check(array_map(fn($a) => $a[0], Lizenz::ANTEILE) === $P::ANTEILE, 'Stellenanteile weichen vom Lizenzserver ab');
    foreach ([['voll' => 1], ['halb' => 1], ['voll' => 2, 'dreiviertel' => 1, 'halb' => 1, 'weiterbildung' => 1], ['dreiviertel' => 3, 'weiterbildung' => 9], ['voll' => 20, 'halb' => 7]] as $st) {
        $voll = $st + ['voll' => 0, 'dreiviertel' => 0, 'halb' => 0, 'weiterbildung' => 0];
        check(Lizenz::preisCent($voll) === $P::monat($st) && Lizenz::preisCent($voll, 'jahr') === $P::jahr($st), 'Preis weicht ab für ' . json_encode($st));
        check(Lizenz::stellenText($voll) === $P::text($st), 'Text weicht ab: ' . Lizenz::stellenText($voll) . ' / ' . $P::text($st));
    }
    check(Lizenz::preisCent(['voll' => 2, 'dreiviertel' => 1, 'halb' => 1, 'weiterbildung' => 1]) === 8175 && Lizenz::euro(8175) === '81,75 €', 'Beispielpraxis kostet nicht 81,75 €');
    // Tarif vom Lizenzserver (Verwaltung → Tarife): gleiche Rechnung mit anderen Preisen; ungültige Angaben ergeben die festen Werte.
    $tarif = ['grund_cent' => 2900, 'viertel_cent' => 400, 'nachlass' => 20];
    foreach ([['voll' => 1], ['voll' => 2, 'dreiviertel' => 1, 'halb' => 1, 'weiterbildung' => 1], ['voll' => 7, 'halb' => 3]] as $st) {
        $voll = $st + ['voll' => 0, 'dreiviertel' => 0, 'halb' => 0, 'weiterbildung' => 0];
        check(Lizenz::preisCent($voll, 'monat', $tarif) === $P::monat($st, $tarif) && Lizenz::preisCent($voll, 'jahr', $tarif) === $P::jahr($st, $tarif), 'Preis mit Tarif weicht ab für ' . json_encode($st));
    }
    check(Lizenz::tarif([]) === ['grund_cent' => 3900, 'viertel_cent' => 475, 'nachlass' => 15] && Lizenz::tarif(['grund_cent' => '29', 'viertel_cent' => 400, 'nachlass' => 20])['grund_cent'] === 3900
        && Lizenz::tarif(['grund_cent' => 2900, 'viertel_cent' => 400, 'nachlass' => 90])['nachlass'] === 15 && Lizenz::tarif($tarif) === $tarif, 'Tarifangaben werden nicht geprüft');
    problem(fn() => Lizenz::stellen(['weiterbildung' => '2']), 422, 'nur Weiterbildung angenommen');
    problem(fn() => Lizenz::stellen(['voll' => '1x']), 422, 'keine Zahl angenommen');
    check(Lizenz::stellen(['voll' => '2', 'halb' => '']) === ['voll' => 2, 'dreiviertel' => 0, 'halb' => 0, 'weiterbildung' => 0], 'Formularwerte');
}

function abo_stand(string $stand, array $mehr = []): array {
    return gueltig(['typ' => 'voll', 'gueltig_bis' => time() + 35 * 86400, 'abo' => ['stand' => $stand, 'bezahlung' => true, 'stellen' => ['voll' => 2, 'dreiviertel' => 1, 'halb' => 1, 'weiterbildung' => 1],
        'zahlweise' => 'monat', 'bezahlt_bis' => time() + 30 * 86400, 'preis_cent' => 8175, 'code' => 'ABCD2345', 'gutschrift_monate' => 1]] + $mehr);
}

function test_abo_seite_und_auftraege(): void {
    // Ohne Abo: Formular zum Abschließen mit Rechner; Auftrag „start“ mit Stellen, Zahlweise, Code und Rücksprungadresse.
    // Hat der Herausgeber keine Bezahlung eingerichtet, erscheint kein Formular (es bliebe ohne Wirkung).
    [$b0] = admin_browser(liz_env(gueltig(['typ' => 'demo', 'gueltig_bis' => time() + 20 * 86400])));
    check(!str_contains($b0->get('/verwaltung/lizenz')->body, 'Abo abschließen'), 'Abo-Formular ohne eingerichtete Bezahlung');
    $env = liz_env(gueltig(['typ' => 'demo', 'gueltig_bis' => time() + 20 * 86400, 'abo' => ['stand' => '', 'bezahlung' => true]]));
    [$b] = admin_browser($env);
    $seite = $b->get('/verwaltung/lizenz')->body;
    check(str_contains($seite, 'Abo abschließen') && str_contains($seite, 'data-abo-rechner') && str_contains($seite, 'name="voll"') && str_contains($seite, '39,00 € im Monat')
        && str_contains($seite, 'Jährlich zahlen – 15 % günstiger') && str_contains($seite, 'in Weiterbildung kostenlos'), 'Formular „Abo abschließen“ unvollständig');
    // Tarif vom Lizenzserver: Rechner und Text mit dessen Preisen
    [$bt] = admin_browser(liz_env(gueltig(['typ' => 'demo', 'gueltig_bis' => time() + 20 * 86400, 'abo' => ['stand' => '', 'bezahlung' => true, 'tarif' => ['grund_cent' => 2900, 'viertel_cent' => 400, 'nachlass' => 0]]])));
    $seite = $bt->get('/verwaltung/lizenz')->body;
    check(str_contains($seite, 'data-grund="2900" data-viertel="400" data-nachlass="0"') && str_contains($seite, '29,00 € im Monat mit der ersten Arztstelle, jede weitere Stelle 16,00 €')
        && str_contains($seite, 'Jährlich zahlen</label>'), 'Rechner nicht mit dem Tarif des Lizenzservers');
    $felder = ['aktion' => 'abo-start', 'voll' => '2', 'dreiviertel' => '1', 'halb' => '1', 'weiterbildung' => '1', 'zahlweise' => 'jahr', 'code' => ' abcd2345 '];
    check(str_contains($b->post('/verwaltung/lizenz', $felder)->body, 'bestätigen Sie') && !is_file($env->dir . '/anfragen/lizenz.json'), 'Abschluss ohne Bestätigung der Stellen');
    check(str_contains($b->post('/verwaltung/lizenz', ['weiterbildung' => '3', 'voll' => '0', 'dreiviertel' => '0', 'halb' => '0', 'bestaetigt' => '1'] + $felder)->body, 'mindestens eine Ärztin'), 'nur Weiterbildung angenommen');
    check(str_contains($b->post('/verwaltung/lizenz', ['code' => 'x y', 'bestaetigt' => '1'] + $felder)->body, 'Empfehlungscode'), 'ungültiger Empfehlungscode angenommen');
    $r = $b->post('/verwaltung/lizenz', $felder + ['bestaetigt' => '1']);
    $req = json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true);
    check($r->status === 303 && $req === ['action' => 'abo', 'art' => 'start', 'daten' => ['stellen' => ['voll' => 2, 'dreiviertel' => 1, 'halb' => 1, 'weiterbildung' => 1], 'zahlweise' => 'jahr',
        'code' => 'ABCD2345', 'zurueck' => 'https://praxisherz.example.org/verwaltung/lizenz']], 'Auftrag „start“ falsch: ' . json_encode($req));
    check(str_contains(implode("\n", $env->audit->recent()), 'lizenz-abo-start'), 'nicht protokolliert');
    unlink($env->dir . '/anfragen/lizenz.json');
    // Ergebnis des Dienstes: Knopf zur Bezahlseite (nur https), Fehlermeldung
    file_put_contents(Lizenz::$state . '/abo.json', json_encode(['art' => 'start', 'zeit' => time(), 'ok' => true, 'url' => 'https://lizenz.example.org/zahlung/test?l=1&p=abc', 'fehler' => '']));
    $seite = $b->get('/verwaltung/lizenz')->body;
    check(str_contains($seite, 'href="https://lizenz.example.org/zahlung/test?l=1&amp;p=abc" target="_blank" rel="noopener noreferrer"') && str_contains($seite, 'Zur Bezahlseite'), 'Knopf zur Bezahlseite fehlt');
    foreach (['javascript:alert(1)', 'http://unsicher.example.org/x', 'https://x.example.org/"><script>'] as $boese) {
        file_put_contents(Lizenz::$state . '/abo.json', json_encode(['art' => 'start', 'zeit' => time(), 'ok' => true, 'url' => $boese, 'fehler' => '']));
        check(!str_contains($b->get('/verwaltung/lizenz')->body, 'Zur Bezahlseite'), 'unsichere Adresse als Knopf gezeigt: ' . $boese);
    }
    file_put_contents(Lizenz::$state . '/abo.json', json_encode(['art' => 'start', 'zeit' => time(), 'ok' => false, 'url' => '', 'fehler' => 'Der Empfehlungscode ist nicht bekannt.']));
    check(str_contains($b->get('/verwaltung/lizenz')->body, 'Der Empfehlungscode ist nicht bekannt.'), 'Fehlermeldung des Lizenzservers fehlt');
    file_put_contents(Lizenz::$state . '/abo.json', json_encode(['art' => 'start', 'zeit' => time() - 3600, 'ok' => false, 'url' => '', 'fehler' => 'alt']));
    check(!str_contains($b->get('/verwaltung/lizenz')->body, 'role="alert">alt<'), 'altes Ergebnis wird noch gezeigt');

    // Laufendes Abo (Entwurf C): Zustand oben, drei Kacheln, Rechner zum Aufklappen, Empfehlungscode, Gratismonat.
    file_put_contents(Lizenz::$state . '/status.json', json_encode(abo_stand('aktiv')));
    @unlink(Lizenz::$state . '/abo.json');
    $seite = $b->get('/verwaltung/lizenz')->body;
    foreach (['Abo aktiv – 81,75 € im Monat', '3,25 Stellen (2 Vollzeit, 1 Dreiviertel, 1 Halbtags, 1 in Weiterbildung kostenlos)', 'class="abo-kacheln"', 'Abo pausieren', 'Zahlung und Rechnungen',
              'id="abo-stellen"', 'ABCD2345', '1 Gratismonat gutgeschrieben', 'value="abo-pause"', 'value="abo-portal"', 'value="abo-aendern"'] as $teil) {
        check(str_contains($seite, $teil), 'Abo-Seite ohne „' . $teil . '“');
    }
    check(!str_contains($seite, 'Abo abschließen') && !str_contains($seite, 'lizenz-hinweis'), 'laufendes Abo zeigt das Abschlussformular oder einen Hinweis');
    $b->post('/verwaltung/lizenz', ['aktion' => 'abo-aendern', 'voll' => '3', 'dreiviertel' => '0', 'halb' => '0', 'weiterbildung' => '0', 'bestaetigt' => '1']);
    check(json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true) === ['action' => 'abo', 'art' => 'aendern', 'daten' => ['stellen' => ['voll' => 3, 'dreiviertel' => 0, 'halb' => 0, 'weiterbildung' => 0]]], 'Auftrag „ändern“');
    unlink($env->dir . '/anfragen/lizenz.json');
    $b->post('/verwaltung/lizenz', ['aktion' => 'abo-pause']);
    check(json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true) === ['action' => 'abo', 'art' => 'pause', 'daten' => ['pause' => true]], 'Auftrag „Pause“');
    unlink($env->dir . '/anfragen/lizenz.json');
    $b->post('/verwaltung/lizenz', ['aktion' => 'abo-portal']);
    check(json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true)['daten'] === ['zurueck' => 'https://praxisherz.example.org/verwaltung/lizenz'], 'Auftrag „Portal“');
    unlink($env->dir . '/anfragen/lizenz.json');
}

function test_pausiertes_abo_sperrt_sofort(): void {
    // Lizenz dem Datum nach gültig, Abo pausiert: sofort gesperrt (ohne 21 Tage Frist), Telefon und Fax frei, Fortsetzen angeboten.
    $env = liz_env(abo_stand('pausiert', ['status' => 'pausiert']));
    $l = new Lizenz($env->db);
    check($l->stand()['zustand'] === 'gesperrt' && $l->gesperrt('kasse') && !$l->gesperrt('telefon') && !$l->gesperrt('dokumente') && str_contains($l->hinweis(), 'bis das Abo fortgesetzt wird'), 'Pause sperrt nicht sofort');
    [$b] = admin_browser($env);
    check($b->get('/_auth/kasse')->status === 403, 'Modul trotz Pause erreichbar');
    $seite = $b->get('/verwaltung/lizenz')->body;
    check(str_contains($seite, 'Abo pausiert – Module gesperrt') && str_contains($seite, 'value="abo-fortsetzen"') && str_contains($seite, 'Abo fortsetzen') && !str_contains($seite, 'value="abo-pause"'), 'Seite im pausierten Zustand');
    check(str_contains($b->get('/gesperrt')->body, 'Solange es pausiert ist'), 'Erklärseite bei Pause');
    $b->post('/verwaltung/lizenz', ['aktion' => 'abo-fortsetzen']);
    check(json_decode((string)file_get_contents($env->dir . '/anfragen/lizenz.json'), true) === ['action' => 'abo', 'art' => 'pause', 'daten' => ['pause' => false]], 'Auftrag „Fortsetzen“');
    // Ohne Schlüssel kein Abo
    $env2 = liz_env(['eingerichtet' => true, 'status' => 'keiner', 'ablauf' => time() - 60, 'schluessel' => '']);
    [$b2] = admin_browser($env2);
    check(str_contains($b2->post('/verwaltung/lizenz', ['aktion' => 'abo-start', 'voll' => '1', 'dreiviertel' => '0', 'halb' => '0', 'weiterbildung' => '0', 'bestaetigt' => '1'])->body, 'zuerst einen Lizenzschlüssel'), 'Abo ohne Schlüssel');
}

run_tests();
