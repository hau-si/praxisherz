<?php
declare(strict_types=1);
// Drucker je PC (Druckplatz.php): Auflösung, Seiten Arbeitsplätze, Drucker und Mein Konto, Kopf und Datei für die Module, Modulhilfe.
// Zwei Anmeldeplätze mit je einem Bon- und Praxisdrucker. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Bereiche, Druckplatz, Printers, Starter, StartSeite, Web};

const ALLE_DRUCKER = ['A4-1' => 'Praxisdrucker', 'A4-2' => 'Praxisdrucker', 'Bon-1' => 'Bondrucker', 'Bon-2' => 'Bondrucker', 'Etiketten' => 'Etikettendrucker'];

/** @param list<string> $gestoppt */
function dr_status(Env $env, array $drucker = ALLE_DRUCKER, array $gestoppt = []): Printers {
    Printers::$state = $env->dir . '/drucker';
    if (!is_dir(Printers::$state)) mkdir(Printers::$state);
    Printers::$unit = $env->dir . '/praxisherz-drucker.path'; touch(Printers::$unit);
    $q = [];
    foreach ($drucker as $n => $art) $q[] = ['name' => (string)$n, 'address' => '192.0.2.80', 'state' => in_array($n, $gestoppt, true) ? 'gestoppt' : 'bereit', 'description' => 'Praxisherz ' . $art, 'managed' => true, 'modul' => ''];
    $q[] = ['name' => 'vTermine', 'address' => 'auf diesem Server', 'state' => 'bereit', 'description' => 'Praxisherz Modul terminzettel: x', 'managed' => true, 'modul' => 'terminzettel'];
    file_put_contents(Printers::$state . '/status.json', json_encode(['warteschlangen' => $q]));
    return new Printers($env->db);
}

/** @return array{0:Env,1:Druckplatz,2:string,3:string} */
function dr_env(): array {
    $env = new Env();
    Bereiche::$wurzel = $env->dir . '/spool';
    mkdir($env->dir . '/spool/kasse', 0777, true);
    Druckplatz::$heute = null;
    $pr = dr_status($env);
    $ap = new Arbeitsplaetze($env->db);
    $ap->annahme(true);
    foreach ([['ANMELDUNG1', '192.0.2.21'], ['ANMELDUNG2', '192.0.2.22']] as [$n, $ip]) $ap->anmelden($n, 'windows', $ip);
    $ids = array_column($ap->liste(), 'id', 'rechner');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=?', [time()]);
    $env->db->store('drucker.rollen', json_encode(['buero' => 'A4-1', 'bon' => 'Bon-1', 'etikett' => 'Etiketten']));
    $env->db->store('drucker.bonbreite', '80');
    return [$env, new Druckplatz($env->db, $pr), $ids['ANMELDUNG1'], $ids['ANMELDUNG2']];
}

/** Browser an der ganzen Basis, mit Druckern und Starter (die Seite Arbeitsplätze braucht ihn). */
function dr_browser(Env $env): Browser {
    $crt = $env->dir . '/server.crt';
    exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($env->dir . '/k.key') . ' -out ' . escapeshellarg($crt) . ' -subj /CN=praxisherz.example.org -days 2 2>/dev/null', $o, $code);
    check($code === 0, 'Testzertifikat');
    [$w] = admin_browser($env);
    $w->web = fn() => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $w->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, null, null, null, new Printers($env->db), null, null, null, new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $crt));
    return $w;
}

function kopf_modul(array $kopf, array $pc = [], array $mehr = []): PraxisherzModul {
    return new PraxisherzModul('kasse', ['PRAXISHERZ_DRUCKER' => rawurlencode((string)json_encode($kopf))] + ($pc ? ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode($pc))] : []) + ['X' => '1'], ...$mehr);
}

function test_kleine_praxis_bleibt_wie_sie_ist(): void {
    [$env, , $a] = dr_env();
    $d = new Druckplatz($env->db, dr_status($env, ['A4-1' => 'Praxisdrucker', 'Bon-1' => 'Bondrucker', 'Etiketten' => 'Etikettendrucker']));
    check($d->mehrere() === [], 'je Rolle ein Drucker: nichts zu wählen');
    check($d->kopf($a) === ['buero' => 'A4-1', 'bon' => 'Bon-1', 'etikett' => 'Etiketten', 'bonbreite' => 80, 'etikettformat' => ['groesse' => '50x25', 'dpi' => 203]], 'Kopf wie bisher: ' . json_encode($d->kopf($a)));
    $d->melden('kasse', (new Arbeitsplaetze($env->db))->liste());
    check(!is_file(Bereiche::ordner('kasse') . '/drucker.json'), 'keine Datei für die Module');
    $b = dr_browser($env);
    check(str_contains($b->get('/hilfe/arbeitsplatz')->body, 'ANMELDUNG1') && !str_contains($b->last->body, 'drucker_bon['), 'Arbeitsplätze: keine Drucker-Spalten');
    check(!str_contains($b->get('/verwaltung/drucker')->body, 'dr-nutzung') && !str_contains($b->get('/verwaltung/drucker?bereich=zuordnung')->body, 'Drucker je PC'), 'Drucker: nichts Neues');
    check(!str_contains($b->get('/konto')->body, 'Drucker an diesem PC'), 'Mein Konto: nichts Neues');
    check(!str_contains($b->last->body, 'konto#drucken') && !str_contains(rawurldecode((string)$b->get('/_auth/kasse')->header('X-Praxisherz-Menue')), 'druckwahl'), 'Suche der Seitenleiste führt nirgends ins Leere');
}

function test_je_pc(): void {
    [$env, $d, $a, $b] = dr_env();
    check($d->mehrere() === ['buero', 'bon'] && $d->kandidaten('bon') === ['Bon-1', 'Bon-2'] && $d->kandidaten('etikett') === ['Etiketten'], 'Auswahl je Rolle');
    $d->setzen([$a, $b], ['bon' => [$a => '', $b => 'Bon-2'], 'buero' => [$b => 'A4-2']]);
    $d->formatSetzen(['Bon-2' => ['bonbreite' => 58]]);
    check($d->fuerPc($a) === $d->fuerAlle() && $d->fuerPc(null)['bon'] === 'Bon-1' && $d->fuerPc('ffffffffffffffff')['bon'] === 'Bon-1', 'ohne Abweichung, ohne PC, unbekannter PC: Drucker für alle');
    check($d->fuerPc($b) === ['buero' => 'A4-2', 'bon' => 'Bon-2', 'etikett' => 'Etiketten'], 'Anmeldung 2 druckt auf ihren Druckern');
    $k = $d->kopf($b);
    check($k['bon'] === 'Bon-2' && $k['bonbreite'] === 58 && $k['alle']['bon'] === 'Bon-1' && $k['alle']['bonbreite'] === 80 && $k['mehrere'] === ['buero', 'bon'], 'Kopf mit Format des Druckers: ' . json_encode($k));
    foreach ([['bon' => [$b => 'A4-1']], ['bon' => [$b => 'vTermine']], ['buero' => [$b => 'Gibtsnicht']]] as $w) {
        try { $d->setzen([$b], $w); check(false, 'angenommen: ' . json_encode($w)); } catch (InvalidArgumentException) {}
    }
    check($d->nutzung('Bon-1', [$a => 'Anmeldung 1', $b => 'Anmeldung 2']) === ['Bondrucker für alle übrigen PCs'] && $d->nutzung('Bon-2', [$a => 'Anmeldung 1', $b => 'Anmeldung 2']) === ['Bondrucker an Anmeldung 2'], 'wer druckt wo');
    // Drucker entfernt: der Name bleibt am PC stehen (Druck meldet einen Fehler), nie still der für alle
    $weg = new Druckplatz($env->db, dr_status($env, array_diff_key(ALLE_DRUCKER, ['Bon-2' => 1])));
    check($weg->fuerPc($b)['bon'] === 'Bon-2' && !in_array('Bon-2', $weg->vorhandene(), true), 'entfernter Drucker fällt nicht still auf den für alle zurück');
    $weg->setzen([$b], ['bon' => [$b => 'Bon-2']]);   // unverändert mitgeschickt: erlaubt
    $weg->setzen([$b], ['bon' => [$b => '']]);
    check($weg->jePc() === [$b => ['buero' => 'A4-2']], 'wieder wie für alle');
    $weg->pcEntfernt($b);
    check($weg->jePc() === [], 'PC entfernt: Abweichung weg');
}

function test_nur_heute(): void {
    [, $d, $a, $b] = dr_env();
    $d->setzen([$b], ['bon' => [$b => 'Bon-2']]);
    Druckplatz::$heute = '2027-01-14';
    $d->heuteSetzen($b, ['bon' => 'Bon-1']);
    check($d->fuerPc($b)['bon'] === 'Bon-1' && $d->fuerPc($a)['bon'] === 'Bon-1' && $d->jePc()[$b]['bon'] === 'Bon-2', 'heute am Drucker der anderen Anmeldung');
    check($d->nutzung('Bon-1', [$a => 'Anmeldung 1', $b => 'Anmeldung 2']) === ['Bondrucker für alle übrigen PCs', 'heute auch Bondrucker für Anmeldung 2'] && $d->nutzung('Bon-2', [$a => 'Anmeldung 1', $b => 'Anmeldung 2']) === ['Bondrucker an Anmeldung 2 (heute woanders)'], 'Seite Drucker nennt die Ausnahme von heute');
    $d->heuteSetzen($b, ['bon' => 'Bon-2']);
    check($d->nurHeute() === [], 'wie eingerichtet gewählt: keine Ausnahme');
    $d->heuteSetzen($b, ['bon' => 'Bon-1', 'buero' => 'A4-2']);
    Druckplatz::$heute = '2027-01-15';
    check($d->nurHeute() === [] && $d->fuerPc($b)['bon'] === 'Bon-2', 'am nächsten Tag wie eingerichtet');
    Druckplatz::$heute = null;
}

function test_datei_und_modulhilfe(): void {
    [$env, $d, $a, $b] = dr_env();
    $ap = new Arbeitsplaetze($env->db);
    $datei = Bereiche::ordner('kasse') . '/drucker.json';
    $d->setzen([$b], ['bon' => [$b => 'Bon-2']]);
    $d->formatSetzen(['Bon-2' => ['bonbreite' => 58]]);
    $d->melden('kasse', $ap->liste());
    $d->melden('gibtsnicht', $ap->liste());
    $s = json_decode((string)file_get_contents($datei), true);
    check($s['format'] === 1 && $s['alle']['bon'] === 'Bon-1' && $s['drucker']['Bon-2']['bonbreite'] === 58 && $s['pcs'] === [$b => ['name' => 'ANMELDUNG2', 'ip' => '192.0.2.22', 'bon' => 'Bon-2']], 'Datei: ' . json_encode($s));
    // zwei PCs hinter derselben Adresse: die Adresse sagt nichts, sie bleibt weg; meldet sich der andere nicht mehr, gilt sie wieder
    $env->db->query('UPDATE arbeitsplaetze SET ip=? WHERE id=?', ['::ffff:192.0.2.22', $a]);
    $d->melden('kasse', $ap->liste());
    check(!isset(json_decode((string)file_get_contents($datei), true)['pcs'][$b]['ip']), 'gemeinsame Adresse bleibt weg');
    $env->db->query('UPDATE arbeitsplaetze SET zuletzt=? WHERE id=?', [time() - 86400, $a]);
    $d->melden('kasse', $ap->liste());
    check(json_decode((string)file_get_contents($datei), true)['pcs'][$b]['ip'] === '192.0.2.22', 'der andere PC ist umgezogen');

    $verb = $env->dir . '/verbindungen'; mkdir($verb);
    file_put_contents("$verb/kasse.json", json_encode(['arbeitsplatz' => ['ordner' => Bereiche::ordner('kasse')]]));
    $hier = kopf_modul($d->kopf($a), ['id' => $a, 'name' => 'Anmeldung 1'], [$verb]);
    check($hier->druckerRollen()['bon'] === 'Bon-1' && $hier->bonBreite() === 80 && $hier->amDrucker('bon') === ' auf „Bon-1“' && $hier->amDrucker('etikett') === '', 'eigener PC');
    check($hier->druckerFuer('bon', $b) === 'Bon-2' && $hier->bonBreite('Bon-2') === 58 && $hier->druckerFuer('bon') === 'Bon-1' && $hier->druckerFuer('bon', 'ffffffffffffffff') === 'Bon-1', 'Vorgang eines anderen PCs');
    $dort = kopf_modul($d->kopf($b), ['id' => $b, 'name' => 'Anmeldung 2'], [$verb]);
    check($dort->druckerRollen()['bon'] === 'Bon-2' && $dort->bonBreite() === 58 && $dort->druckerFuerAlle()['bon'] === 'Bon-1' && $dort->druckerFuer('bon') === 'Bon-1' && $dort->druckerFuer('bon', $b) === 'Bon-2' && $dort->druckerFuer('bon', $a) === 'Bon-1', 'Anmeldung 2');
    $still = new PraxisherzModul('kasse', ['X' => '1'], $verb);
    check($still->druckerRollen()['bon'] === '' && $still->druckerFuer('bon', $b) === 'Bon-2' && $still->druckerFuer('bon') === 'Bon-1' && $still->bonBreite('Bon-2') === 58 && $still->bonBreite('Bon-1') === 80, 'im Hintergrund aus der Datei');
    check($still->etikett('Etiketten')['name'] === '50x25', 'Etikettenformat aus der Datei');
    $d->heuteSetzen($b, ['bon' => 'Bon-1']);
    $d->melden('kasse', $ap->liste());
    check($still->druckerFuer('bon', $b) === 'Bon-1', '„nur heute“ gilt auch im Hintergrund');
    $s = json_decode((string)file_get_contents($datei), true); $s['pcs'][$b]['heute']['tag'] = '2020-01-01'; file_put_contents($datei, json_encode($s));
    check($still->druckerFuer('bon', $b) === 'Bon-2', '„nur heute“ von gestern gilt nicht mehr');
    check((new PraxisherzModul('kasse', ['X' => '1'], $env->dir . '/leer'))->druckerFuer('bon', $b) === '', 'ohne Datei und Anfrage: nichts bekannt');
    // Abweichungen weg und nur noch ein Drucker: vorhandene Datei wird nachgezogen
    $d->pcEntfernt($b);
    (new Druckplatz($env->db, dr_status($env, ['A4-1' => 'Praxisdrucker', 'Bon-1' => 'Bondrucker'])))->melden('kasse', $ap->liste());
    check(json_decode((string)file_get_contents($datei), true)['pcs'] === [], 'vorhandene Datei nachgezogen');
}

function test_ordner_gehoert_dem_modul(): void {
    [$env, $d, , $b] = dr_env();
    $ap = new Arbeitsplaetze($env->db);
    $datei = Bereiche::ordner('kasse') . '/drucker.json';
    $fremd = $env->dir . '/geheim'; file_put_contents($fremd, 'bleibt');
    symlink($fremd, $datei . '.neu'); symlink($fremd, $datei);
    $d->setzen([$b], ['bon' => [$b => 'Bon-2']]);
    $d->melden('kasse', $ap->liste());
    check(file_get_contents($fremd) === 'bleibt' && !is_link($datei) && json_decode((string)file_get_contents($datei), true)['pcs'][$b]['bon'] === 'Bon-2', 'ein Verweis im Ordner des Moduls lenkt die Basis nicht um');
    check((fileperms($datei) & 0777) === 0644 && count(glob($datei . '.*')) === 1, 'lesbar für das Modul, keine Reste');
}

function test_seiten(): void {
    [$env, , $a, $b] = dr_env();
    $w = dr_browser($env);
    $h = $w->get('/hilfe/arbeitsplatz')->body;
    check(str_contains($h, 'id="zuordnung"') && str_contains($h, 'name="drucker_bon[' . $b . ']"') && str_contains($h, 'name="drucker_buero[' . $a . ']"') && !str_contains($h, 'drucker_etikett[') && str_contains($h, 'Bon-1 (wie für alle)'), 'Drucker je PC neben Bereich und Telefon');
    $form = ['aktion' => 'pc-zuordnen', 'pc' => [$a, $b], 'drucker_bon' => [$a => '', $b => 'Bon-2'], 'drucker_buero' => [$a => '', $b => 'A4-2']];
    check(substr_count($h, '>Bon-1</option>') === 0 && substr_count($h, '>Bon-2</option>') === 2, 'der Drucker für alle steht nicht zweimal in der Auswahl');
    check($w->post('/verwaltung/arbeitsplaetze', $form)->status === 303, 'Speichern');
    $stand = static fn(): array => json_decode((string)@file_get_contents(Bereiche::ordner('kasse') . '/drucker.json'), true) ?: [];
    check(($stand()['pcs'][$b]['bon'] ?? '') === 'Bon-2', 'die Module erfahren es sofort, nicht erst beim nächsten Seitenaufruf');
    $d = new Druckplatz($env->db, new Printers($env->db));
    check($d->jePc() === [$b => ['buero' => 'A4-2', 'bon' => 'Bon-2']], 'gespeichert: ' . json_encode($d->jePc()));
    $w->weitere['ph_platz'] = $b;
    $kopf = json_decode(rawurldecode((string)$w->get('/_auth/kasse')->header('X-Praxisherz-Drucker')), true);
    check((new PraxisherzModul('kasse', ['PRAXISHERZ_MENUE' => (string)$w->last->header('X-Praxisherz-Menue')]))->menue()['druckwahl'] === true, 'Suche auch auf Modulseiten');
    check(($kopf['bon'] ?? '') === 'Bon-2' && ($kopf['buero'] ?? '') === 'A4-2' && ($kopf['alle']['bon'] ?? '') === 'Bon-1' && is_file(Bereiche::ordner('kasse') . '/drucker.json'), 'Kopf für das Modul am PC: ' . json_encode($kopf));
    // Modul in älterer Fassung: Es merkt sich den Drucker der letzten Anfrage, deshalb bekommt es weiter den für alle
    $alt = $env->modules->all();
    $alt['kasse']['module']['core_api'] = '19';
    $neu = $env->modules; $env->modules = Praxisherz\Core\Modules::fromArray(array_values($alt));
    check((json_decode(rawurldecode((string)$w->get('/_auth/kasse')->header('X-Praxisherz-Drucker')), true)['bon'] ?? '') === 'Bon-1', 'ältere Fassung eines Moduls: Drucker für alle');
    $env->modules = $neu;
    unset($w->weitere['ph_platz']);
    check((json_decode(rawurldecode((string)$w->get('/_auth/kasse')->header('X-Praxisherz-Drucker')), true)['bon'] ?? '') === 'Bon-1', 'Handy, Tablet: Drucker für alle');
    check($w->post('/verwaltung/arbeitsplaetze', ['drucker_bon' => [$b => 'Etiketten']] + $form)->status === 422, 'falsche Art abgelehnt');
    $l = $w->get('/verwaltung/drucker')->body;
    check(str_contains($l, 'Bondrucker an ANMELDUNG2') && str_contains($l, 'Bondrucker für alle übrigen PCs'), 'Druckerseite zeigt, wer wo druckt');
    $z = $w->get('/verwaltung/drucker?bereich=zuordnung')->body;
    check(str_contains($z, 'name="breite[Bon-1]"') && str_contains($z, 'name="breite[Bon-2]"') && !str_contains($z, 'name="bonbreite"') && str_contains($z, 'name="etikettgroesse"') && str_contains($z, '/hilfe/arbeitsplatz#pc-drucker'), 'Papierbreite je Bondrucker');
    $rollen = ['aktion' => 'rollen', 'buero' => 'A4-1', 'bon' => 'Bon-1', 'etikett' => 'Etiketten'];
    check($w->post('/verwaltung/drucker', $rollen + ['breite' => ['Bon-1' => '80', 'Bon-2' => '58'], 'etikettgroesse' => '62x29', 'etikett_dpi' => '300'])->status === 303, 'Formate speichern');
    check($d->format('Bon-1')['bonbreite'] === 80 && $d->format('Bon-2')['bonbreite'] === 58 && $d->format('Etiketten')['etikettformat'] === ['groesse' => '62x29', 'dpi' => 300], 'Formate je Drucker');
    check($w->post('/verwaltung/drucker', $rollen + ['breite' => ['Bon-1' => '70']])->status === 422, 'falsche Breite');
    // Drucker für alle gewechselt: jeder behält seine Breite
    $w->post('/verwaltung/drucker', ['bon' => 'Bon-2'] + $rollen + ['breite' => ['Bon-1' => '80', 'Bon-2' => '58']]);
    check($d->fuerAlle()['bon'] === 'Bon-2' && $env->db->setting('drucker.bonbreite') === '58' && $d->format('Bon-1')['bonbreite'] === 80, 'Breite gehört zum Drucker');
    $w->post('/verwaltung/drucker', $rollen);
    // Neuer Bondrucker: Seine Art nennt die Papierbreite schon, die anderen behalten ihre
    check($w->post('/verwaltung/drucker', ['aktion' => 'anlegen', 'art' => 'tm-m30iii', 'name' => 'Bon-3', 'adresse' => '192.0.2.83'])->status === 303 && $d->format('Bon-3')['bonbreite'] === 80 && $d->format('Bon-2')['bonbreite'] === 58, 'Breite aus der Art des neuen Druckers');
    // Zweites Gerät derselben Art ohne eigenen Namen: Es darf das erste nicht ersetzen
    dr_status($env, ['TM-m30III' => 'Bondrucker'] + ALLE_DRUCKER);
    $pr = new Printers($env->db);
    check($pr->vorschlag('tm-m30iii', '192.0.2.99') === 'TM-m30III-2' && $pr->vorschlag('tm-m30iii', 'socket://192.0.2.99:9100') === 'TM-m30III-2', 'zweiter Drucker bekommt eine Nummer');
    check($pr->vorschlag('tm-m30iii', '192.0.2.80') === 'TM-m30III' && $pr->vorschlag('tm-m30iii', 'socket://192.0.2.80:9100') === 'TM-m30III' && $pr->vorschlag('zebra', '192.0.2.99') === 'Etiketten-2' && $pr->vorschlag('tm-m10', '192.0.2.99') === 'TM-m10', 'gleiche Adresse: derselbe Drucker');
    dr_status($env);
    // Entfernter Drucker: beide Seiten sagen es
    dr_status($env, array_diff_key(ALLE_DRUCKER, ['Bon-2' => 1]));
    foreach (['/hilfe/arbeitsplatz', '/verwaltung/drucker'] as $u) check(str_contains($w->get($u)->body, 'Diese Drucker gibt es nicht mehr: ANMELDUNG2: Bondrucker „Bon-2“'), $u . ': entfernter Drucker gemeldet');
    check(str_contains($w->get('/hilfe/arbeitsplatz')->body, 'Bon-2 – nicht mehr da</option>'), 'bleibt in der Auswahl sichtbar');
    dr_status($env);
    $w->post('/verwaltung/arbeitsplaetze', ['aktion' => 'platz-entfernen', 'id' => $b]);
    check($d->jePc() === [], 'Arbeitsplatz entfernt');
}

function test_mein_konto_und_startseite(): void {
    [$env, $d, $a, $b] = dr_env();
    $d->setzen([$b], ['bon' => [$b => 'Bon-2']]);
    $w = dr_browser($env);
    check(str_contains($w->get('/konto')->body, 'Dieser Browser gehört zu keinem PC. Er druckt dort') && $w->post('/konto/drucken', ['bon' => 'Bon-1'])->status === 422, 'ohne PC keine Ausnahme');
    $w->weitere['ph_platz'] = $b;
    $h = $w->get('/konto')->body;
    check(str_contains($h, 'action="/konto/drucken"') && str_contains($h, 'Bon-2 (wie eingerichtet)') && str_contains($h, '<select name="buero">'), 'Auswahl für heute');
    check($w->post('/konto/drucken', ['bon' => 'Etiketten'])->status === 422, 'falsche Art');
    check($w->post('/konto/drucken', ['bon' => 'Bon-1', 'buero' => ''])->status === 303 && $d->fuerPc($b)['bon'] === 'Bon-1' && $d->fuerPc($a)['bon'] === 'Bon-1', 'gilt für diesen PC');
    check(str_contains($w->get('/konto')->body, 'heute woanders'), 'Zustand sichtbar');
    $w->post('/konto/drucken', ['bon' => '', 'buero' => '']);
    check($d->nurHeute() === [], 'wieder wie eingerichtet');
    // Der für heute gewählte Drucker wird entfernt, je Rolle bleibt nur einer: Die Ausnahme lässt sich weiter zurücknehmen
    $w->post('/konto/drucken', ['bon' => 'Bon-1']);
    dr_status($env, ['A4-1' => 'Praxisdrucker', 'Bon-2' => 'Bondrucker']);
    check(str_contains($w->get('/konto')->body, 'Bon-1 – nicht mehr da</option>') && !str_contains($w->last->body, '<select name="buero">') && $w->post('/konto/drucken', ['bon' => ''])->status === 303 && $d->nurHeute() === [], 'Ausnahme mit entferntem Drucker');
    dr_status($env);
    // Startseite: Störung nennt den Drucker; am eigenen führt sie zur Ausnahme
    $pr = dr_status($env, ALLE_DRUCKER, ['Bon-2']);
    foreach ([[$b, '/konto#drucken', 'Bondrucker „Bon-2“'], [$a, '', 'Drucker „Bon-2“']] as [$pc, $link, $titel]) {
        $s = new StartSeite($env->db, 'carla', false, (new Druckplatz($env->db, $pr))->fuerPc($pc), $pr);
        $s->druckplatz = new Druckplatz($env->db, $pr); $s->pc = $pc; $s->pcNamen = [$a => 'Anmeldung 1', $b => 'Anmeldung 2'];
        $st = $s->stoerungen();
        check(count($st) === 1 && $st[0]['titel'] === $titel && $st[0]['link'] === $link, 'Störung: ' . json_encode($st, JSON_UNESCAPED_UNICODE));
    }
    check(str_contains($st[0]['text'], 'Bondrucker an Anmeldung 2'), 'wer betroffen ist');
}

run_tests();
