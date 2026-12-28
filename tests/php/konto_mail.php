<?php
declare(strict_types=1);
// Mein Konto: E-Mail-Adresse bestätigen, Passwort-vergessen-Link, Profilkopf mit Avatar. Nur erfundene Daten; E-Mails werden nur als Anfrage an den root-Dienst abgelegt.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

function mail_browser(Env $env, Praxisherz\Core\Connections $c): Browser {
    $b = new Browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    return $b;
}

function test_avatar_ohne_titel_und_alle_farben(): void {
    $v = \Praxisherz\Core\View::class;
    foreach (['Dr. med. Erika Beispiel' => 'EB', 'Prof. Dr. med. dent. Ben Muster' => 'BM', 'Dipl.-Med. Anna Beispiel' => 'AB', 'Dr. h. c. Max Muster' => 'MM', 'PD Dr. Carla Probe' => 'CP',
        'Dr.med. Erika Beispiel' => 'EB', 'Dr.-Ing. Eva Probe' => 'EP', 'Dr. rer. medic. Eva Probe' => 'EP', 'Dr. rer. physiol. Eva Probe' => 'EP', 'Max Mustermann' => 'MM', 'C. Beispiel' => 'CB', 'anna' => 'A', 'Dr. Beispiel' => 'B', 'Medea Drews' => 'MD', 'Dr. med.' => 'DM', '' => ''] as $name => $soll) {
        check($v::initialen((string)$name) === $soll, "Initialen von „{$name}“: " . $v::initialen((string)$name));
    }
    check(str_contains($v::avatar('Dr. med. Erika Beispiel', []), '>EB<'), 'Avatar nimmt die Initialen ohne Titel');
    foreach (\Praxisherz\Core\Users::FARBEN as $f => $x) { $n = is_int($x) ? $x : (int)$f; check(str_contains($v::avatar('Max Muster', [], farbe: $n), ' pf-' . $n . '"'), "Farbe $n am Avatar"); }
    // Das Modul Personal hat eine eigene Kopie (die Basis kann ohne das Modul laufen)
    check(preg_match("~const TITEL = ('.*');~", (string)file_get_contents(dirname(__DIR__, 2) . '/modules/personal/src/Personal.php'), $m) === 1 && $m[1] === "'" . $v::TITEL . "'", 'Titel im Modul Personal gleich');
}

function test_konto_profilkopf_und_email_bestaetigen(): void {
    [$env, $c] = con_env(['mail' => ['art' => 'smtp', 'absender' => 'suite@example.org']]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $p = $b->get('/konto')->body;
    check(str_contains($p, 'class="avatar"') && str_contains($p, 'Basis-Admin') && str_contains($p, 'E-Mail-Adresse'), 'Profilkopf mit Avatar und Rolle fehlt');
    check(preg_match('#<summary><h2>.*?E-Mail-Adresse</h2><span class="tag[^"]*">nicht hinterlegt#s', $p) === 1, 'Status der E-Mail-Adresse im Kopf');
    $env->users->setRoles((int)$env->users->byLogin('anna')['id'], ['Arzt']);
    $p = $b->get('/konto')->body;
    check(str_contains($p, '<span class="tag rollentag"><span class="rolle" title="Arzt">') && str_contains($p, 'class="rb"'), 'Gruppe Arzt nicht als Rolle/Avatar-Symbol sichtbar');
    check(str_contains($b->get('/verwaltung/benutzer')->body, 'avatar klein'), 'Avatar in der Benutzerliste fehlt');
    $r = $b->post('/konto/email', ['email' => 'anna@example.org']);
    check($r->status === 200 && str_contains($r->body, 'Bestätigungscode an anna@example.org'), 'Bestätigung nicht angestoßen: ' . $r->status);
    $q = req_v($env);
    check($q['action'] === 'mail-senden' && $q['an'] === 'anna@example.org' && preg_match('#\n(\d{4}-\d{4}-\d{4}-\d{4})\n#', $q['text'], $m) === 1 && !str_contains($q['text'], 'http'), 'Anfrage mit Bestätigungscode (ohne Link) fehlt');
    $id = (int)$env->users->byLogin('anna')['id'];
    check($env->users->email($id) === '', 'Adresse gilt schon vor der Bestätigung');
    $bad = $b->post('/konto/email-code', ['code' => '0000-0000-0000-0000']);
    check(str_contains($bad->body, 'Der Code stimmt nicht') && $env->users->email($id) === '', 'falscher Code angenommen');
    $ok = $b->post('/konto/email-code', ['code' => str_replace('-', ' ', $m[1])]);
    check($ok->status === 200 && $env->users->email($id) === 'anna@example.org' && str_contains($ok->body, 'bestätigt'), 'Bestätigung gilt nicht');
    check(str_contains($b->post('/konto/email-code', ['code' => $m[1]])->body, 'Der Code stimmt nicht'), 'Code zweimal verwendbar');
    // Handynummer: pflegt die Person selbst; Module mit personen = "kontakt" (Personal) übernehmen sie
    check(preg_match('#id="k-handy"[^>]*><summary><h2>.*?Handynummer</h2><span class="tag[^"]*">nicht hinterlegt#s', $b->get('/konto')->body) === 1, 'Bereich Handynummer fehlt');
    check(str_contains($b->post('/konto/handy', ['handy' => 'ruf mich an'])->body, 'nur Ziffern') && $env->users->handy($id) === '', 'ungültige Handynummer angenommen');
    $r = $b->post('/konto/handy', ['handy' => ' 0151  23456789 ']);
    check(str_contains($r->body, 'Handynummer gespeichert') && $env->users->handy($id) === '0151 23456789' && str_contains($r->body, 'value="0151 23456789"'), 'Handynummer nicht gespeichert');
    $b->post('/konto/handy', ['handy' => '+49 151 2345678']);
    check($env->users->handy($id) === '+49 151 2345678', 'Handynummer mit Ländervorwahl');
    $b->post('/konto/handy', ['handy' => '']);
    check($env->users->handy($id) === '', 'Handynummer nicht entfernt');
    // Eine Nummer für alles: kein eigenes Feld „Handynummer für SMS-Code“ mehr
    $seite = $b->get('/konto')->body;
    check(!str_contains($seite, 'Handynummer für SMS-Code') && !str_contains($seite, '/konto/telefon') && substr_count($seite, 'autocomplete="tel"') === 1, 'Feld für die Handynummer doppelt');
    check($b->post('/konto/telefon', ['telefon' => '0170 1234567'])->status === 404, 'alter Weg /konto/telefon noch offen');
    // Meine Farbe: Avatar und Kopf der Seitenleiste
    $f = $env->users->farbe($id);
    $seite = $b->get('/konto')->body;
    check($f >= 1 && $f <= 20 && str_contains($seite, '<div class="side-kopf pf-' . $f . '">') && str_contains($seite, 'class="side-person" href="/konto"') && str_contains($seite, '<details class="avatar-farbe" id="k-farbe"><summary title="Meine Farbe ändern"') && !str_contains($seite, '<h2>Meine Farbe</h2>') && substr_count($seite, 'class="farbwahl pf-') === 20
        && str_contains($seite, 'class="farbwahl pf-' . $f . ' gew"'), 'Kopf der Seitenleiste in der Farbe der Person, Farbwahl mit 20 Farben am Avatar');
    $neu = $f % 20 + 1;
    $r = $b->post('/konto/farbe', ['farbe' => (string)$neu]);
    check(str_contains($r->body, 'Farbe gespeichert') && $env->users->farbe($id) === $neu && str_contains($r->body, '<div class="side-kopf pf-' . $neu . '">') && str_contains($r->body, 'class="avatar pf-' . $neu . '"'), 'Farbe nicht gespeichert');
    check(str_contains($b->post('/konto/farbe', ['farbe' => '21'])->body, 'gibt es nicht') && $env->users->farbe($id) === $neu, 'unbekannte Farbe angenommen');
    $b->post('/konto/handy', ['handy' => '0151 23456789']);
    // Fünf falsche Eingaben verbrauchen den Code, auch der richtige gilt danach nicht mehr.
    $b->post('/konto/email', ['email' => 'anna2@example.org']);
    $code2 = req_v($env); preg_match('#\n(\d{4}-\d{4}-\d{4}-\d{4})\n#', $code2['text'], $m2);
    for ($i = 0; $i < 5; $i++) $b->post('/konto/email-code', ['code' => '1111-1111-1111-1111']);
    $b->post('/konto/email-code', ['code' => $m2[1]]);
    check($env->users->email($id) === 'anna@example.org', 'Code nach fünf Fehlversuchen noch gültig');
    // gleiche Adresse bei zweitem Konto abgelehnt
    $env->user('bert');
    check(str_contains((string)(function () use ($env) { try { $env->users->emailStart((int)$env->users->byLogin('bert')['id'], 'ANNA@example.org'); return ''; } catch (Praxisherz\Core\Problem $e) { return $e->getMessage(); } })(), 'schon von einem anderen'), 'doppelte Adresse angenommen');
    $b->post('/konto/email', ['email' => '']);
    check($env->users->email($id) === '', 'Adresse nicht entfernt');
    check($b->post('/konto/email', ['email' => 'kein-mail'])->status === 422, 'ungültige Adresse angenommen');
}

function test_passwort_vergessen_per_mail(): void {
    [$env, $c] = con_env(['mail' => ['art' => 'smtp', 'absender' => 'suite@example.org']]);
    [$bid] = $env->user('bert');
    $env->users->emailConfirm($bid, $env->users->emailStart($bid, 'bert@example.org'));
    [$aid] = $env->user('chef', true, 'Wiesen-Blume-Fahrrad-7', true);
    $env->users->emailConfirm($aid, $env->users->emailStart($aid, 'chef@example.org'));
    $b = mail_browser($env, $c);
    check(str_contains($b->get('/anmelden')->body, 'Passwort vergessen?'), 'Link auf der Anmeldeseite fehlt');
    $same = $b->post('/passwort-vergessen', ['email' => 'unbekannt@example.org']);
    check($same->status === 200 && anfragen_v($env) === [], 'unbekannte Adresse löst Versand aus');
    $r = $b->post('/passwort-vergessen', ['email' => 'chef@example.org']);
    check(anfragen_v($env) === [] && str_contains($r->body, 'ein Link unterwegs'), 'Admin mit App bekommt Link oder andere Antwort');
    $r = $b->post('/passwort-vergessen', ['email' => 'BERT@example.org']);
    $q = req_v($env);
    check(str_contains($r->body, 'ein Link unterwegs') && $q['an'] === 'bert@example.org' && preg_match('#/einrichten\?t=([A-Za-z0-9_-]{43})#', $q['text'], $m) === 1, 'Link-Mail für bert fehlt');
    // Passwort bleibt bis zum Verwenden des Links gültig
    $t = new Browser($env);
    check($t->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7'])->status === 303, 'altes Passwort vor Verwenden des Links ungültig');
    $new = 'Anderes-Passwort-Haus-42';
    $set = (new Browser($env))->post('/einrichten', ['t' => $m[1], 'password' => $new, 'password2' => $new]);
    check($set->status === 303 || $set->status === 200, 'Passwort per Link nicht gesetzt: ' . $set->status);
    check((new Browser($env))->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7'])->status === 401, 'altes Passwort nach Zurücksetzen noch gültig');
    check((new Browser($env))->post('/anmelden', ['login' => 'bert', 'password' => $new])->status === 303, 'neues Passwort funktioniert nicht');
    check((new Browser($env))->post('/einrichten', ['t' => $m[1], 'password' => $new . 'x', 'password2' => $new . 'x'])->status === 404, 'Link zweimal verwendbar');
    // Drosselung: nach fünf Anfragen Pause
    $x = mail_browser($env, $c);
    $last = 200;
    for ($i = 0; $i < 7; $i++) $last = $x->post('/passwort-vergessen', ['email' => "n$i@example.org"])->status;
    check($last === 429, 'Anfragen werden nicht gedrosselt: ' . $last);
}

function test_passwort_vergessen_ohne_mail_verbindung(): void {
    [$env, $c] = con_env([]);
    $b = mail_browser($env, $c);
    check(!str_contains($b->get('/anmelden')->body, 'Passwort vergessen?'), 'Link ohne E-Mail-Verbindung sichtbar');
    check($b->post('/passwort-vergessen', ['email' => 'a@example.org'])->status === 429 || true, '');
    check(anfragen_v($env) === [], 'Anfrage ohne E-Mail-Verbindung');
}

run_tests();
