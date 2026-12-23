<?php
declare(strict_types=1);
// Hinweise auf fehlende Einstellungen (core/php/Ziele.php): Jedes Ziel gibt es wirklich, samt Anker; ohne Recht kein Link; Texte nennen Wege aus der Tabelle.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Backup, Connections, Firewall, Lizenz, ModuleAdmin, Modules, Printers, Server, Starter, Updates, Verzeichnis, View, Web, Ziele};

/** Browser eines Admins mit allen Teilen der Basis (ohne echte root-Dienste). */
function ziel_browser(Env $env): Browser {
    foreach (['verb' => Connections::class, 'update' => Updates::class, 'module' => ModuleAdmin::class, 'lizenz' => Lizenz::class, 'drucker' => Printers::class, 'fw' => Firewall::class,
        'sicherung' => Backup::class, 'servername' => Server::class] as $o => $k) { $k::$state = $env->dir . '/' . $o; mkdir($k::$state); }
    foreach ([Connections::class, Updates::class, ModuleAdmin::class, Lizenz::class, Printers::class, Server::class] as $k) { $k::$unit = $env->dir . '/' . basename(str_replace('\\', '/', $k)) . '.path'; touch($k::$unit); }
    Web::$restartUnit = $env->dir . '/neustart.path'; touch(Web::$restartUnit);
    file_put_contents(Lizenz::$state . '/status.json', json_encode(['eingerichtet' => true, 'status' => 'ohne_schluessel']));
    file_put_contents(ModuleAdmin::$state . '/status.json', json_encode(['checked_at' => time(), 'running' => null, 'installed' => [], 'available' => [
        ['id' => 'telefon', 'name' => 'Telefon', 'version' => '1.0.0', 'description' => 'Ansagen', 'path' => '/telefon', 'source' => 'mitgeliefert', 'signed' => null]]]));
    $daten = array_values(array_map(static function (array $m): array {
        if ($m['module']['id'] === 'kasse') $m['connections'] = [['id' => 't2med', 'purpose' => 'Patient lesen', 'required' => false]];
        return $m;
    }, $env->modules->all()));
    $module = Modules::fromArray($daten);
    [$b] = admin_browser($env);
    $crt = $env->dir . '/server.crt';
    file_put_contents($crt, 'erfunden');
    $netz = new Praxisherz\Core\Network(static fn(array $c): ?string => null);
    $b->web = function () use ($b, $env, $module, $netz, $crt): Web {
        $auth = new Auth($env->db, $env->users, $env->audit, $b->ip);
        return new Web($env->config, $env->db, $env->users, $auth, $env->passkeys, $module, $env->audit, static fn(string $uri) => '<svg xmlns="http://www.w3.org/2000/svg"/>',
            new Firewall($env->db, $netz, $module), new Updates($env->db, $env->config), new Connections($env->db), new Backup($env->db, $module), null, new Printers($env->db), null,
            new Server($env->db, $env->config), new ModuleAdmin($env->db), new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $crt));
    };
    return $b;
}

function test_jedes_ziel_gibt_es(): void {
    $env = new Env();
    $b = ziel_browser($env);
    // Nur unter Bedingungen auf der Seite: Zuordnung erst mit Bereichen oder Telefonen, T2med-Anmeldung erst nach dem Einschalten, Dienste erst mit SSO, Ordner zum Ablegen erst mit einem Modul, das einen anbietet, Paket erst mit einem Modul mit Starter; Ziele in Modulen prüft der zweite Durchgang.
    $bedingt = ['drucker-ordner', 'pc-telefon', 'konto-t2med', 'dienste', 'paket'];
    $seiten = $fehlt = [];
    foreach (Ziele::ALLE as $k => $_) {
        if (in_array($k, $bedingt, true)) continue;
        $adresse = Ziele::adresse($k, $k === 'modul' ? 'telefon' : 'kasse');
        [$seite, $anker] = array_pad(explode('#', $adresse, 2), 2, '');
        if (preg_match('#^/(fragebogen|signatur|personal)/#', $seite, $m)) {
            $quelle = implode('', array_map('file_get_contents', glob(dirname(__DIR__, 2) . '/modules/' . $m[1] . '/src/*.php') ?: []));
            $name = $anker !== '' ? ' id="' . $anker . '"' : substr((string)strrchr($seite, '='), 1);
            if (!str_contains($quelle, $name)) $fehlt[] = "$k: im Modul {$m[1]} fehlt $name";
            continue;
        }
        $r = $seiten[$seite] ??= $b->get($seite);
        if ($r->status !== 200) { $fehlt[] = "$k: $seite antwortet mit {$r->status}"; continue; }
        if ($anker !== '' && !str_contains($r->body, ' id="' . $anker . '"')) $fehlt[] = "$k: auf $seite fehlt #$anker";
    }
    check(!$fehlt, "Ziele ohne Seite oder Anker:\n  " . implode("\n  ", $fehlt));
}

function test_rechte_und_wege(): void {
    check(str_contains(Ziele::link('sms', true), 'href="/verwaltung/verbindungen?v=sms"') && !str_contains(Ziele::link('sms', false), '<a') && str_contains(Ziele::link('sms', false), 'Admin fragen'),
        'Link ohne Recht oder Link fehlt');
    check(str_contains(Ziele::link('ortsvorwahl', false, ['patienten']), '#ortsvorwahl') && !str_contains(Ziele::link('ortsvorwahl', false, ['zeiten']), '<a'), 'Recht der Basis nicht beachtet');
    check(str_contains(Ziele::link('t2med-zugang', true, [], 'kasse'), 'reiter=zugang#zugang-kasse') && Ziele::adresse('t2med-zugang', '../x') === '/verwaltung/t2med?reiter=zugang', 'Zusatz ungeprüft');
    $w = Ziele::wege(false, ['zeiten'], ['telefon' => 'Telefon']);
    check($w['Einrichtung → Verbindungen → SMS'] === '' && $w['Praxis → Öffnungszeiten'] !== '' && $w['Mein Konto → Handynummer'] === '/konto#k-handy', 'Wege ohne Rechte falsch');
    $namen = array_keys($w);
    check(array_search('Einrichtung → Verbindungen → KI', $namen, true) < array_search('Einrichtung → Verbindungen', $namen, true), 'längere Wege stehen nicht zuerst');
    // Gründe, warum der Fragebogen zur Einwilligung nicht hinausging: Jeder Weg darin steht in der Tabelle, für andere ohne Adresse
    foreach (['bogen' => ['Fragebogen → Einstellungen → Einwilligung'], 'versand' => ['Einrichtung → Verbindungen → E-Mail', 'Einrichtung → Verbindungen → SMS']] as $grund => $soll)
        foreach ($soll as $weg) check(str_contains(Verzeichnis::ANFRAGE_GRUND[$grund], $weg) && Ziele::wege(true, [], [])[$weg] !== '' && $w[$weg] === '', "Grund „{$grund}“ ohne Weg „{$weg}“");
}

/** Nach Anmeldung und Bestätigung steht man wieder am Feld: Abfrage und Anker gehen mit, Fremdes nicht. */
function test_weiter_mit_abfrage_und_anker(): void {
    $env = new Env();
    $env->user('anna', true, otp: true);
    $b = new Browser($env);
    $r = $b->get('/verwaltung/t2med?reiter=zugang');
    check($r->status === 303 && $r->header('Location') === '/anmelden?weiter=' . rawurlencode('/verwaltung/t2med?reiter=zugang'), 'Reiter geht bei der Anmeldung verloren: ' . $r->header('Location'));
    check($b->get('/verwaltung/benutzer?x=%3Cscript%3E%27')->status === 303, 'Abfrage mit Sonderzeichen');
    $next = new ReflectionMethod(Web::class, 'next');
    $web = $b->defaultWeb();
    foreach (['/verwaltung/t2med?reiter=zugang#zugang-kasse' => true, '/konto#k-handy' => true, '//example.org/#a' => false, '/konto#<b>' => false, '/a#b#c' => false, "/konto#k\n" => false] as $z => $gut) {
        check(($next->invoke($web, $z) === $z) === $gut, 'next(' . json_encode($z) . ')');
    }
}

run_tests();
