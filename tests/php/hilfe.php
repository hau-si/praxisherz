<?php
declare(strict_types=1);
// Hilfe (/hilfe, /hilfe/<name>): Dateien core/hilfe/*.md, Ausgabe ohne HTML aus der Datei, Rechte an Links, Suche.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{Hilfe, HilfeSeite, KiSeite, Symbole, View, Ziele};

/** Eigener Ordner mit einer Hilfeseite. */
function hilfe_datei(string $text): void {
    Hilfe::$ordner = sys_get_temp_dir() . '/ph-hilfe-' . bin2hex(random_bytes(6));
    mkdir(Hilfe::$ordner);
    file_put_contents(Hilfe::$ordner . '/probe.md', $text);
}

/** Alle Blöcke einer Seite, auch die inneren. */
function hilfe_bloecke(array $bloecke): array {
    $o = [];
    foreach ($bloecke as $b) $o = [...$o, $b, ...hilfe_bloecke($b['bloecke'] ?? [])];
    return $o;
}

/** Gibt es diese Hilfeseite und darauf diesen Abschnitt? */
function hilfe_ziel_da(string $name, string $anker): bool {
    $s = Hilfe::seite($name);
    return $s !== null && ($anker === '' || preg_match('/ id="' . preg_quote($anker, '/') . '"/', (new HilfeSeite(true))->anleitung($s)) === 1);
}

function test_seiten_sind_vollstaendig(): void {
    Hilfe::$ordner = '';
    $dateien = array_map(fn($f) => basename($f, '.md'), glob(dirname(__DIR__, 2) . '/core/hilfe/*.md'));
    check(array_values(array_diff($dateien, array_keys(Hilfe::liste()))) === ['README'], 'Datei ohne gültigen Kopf oder Namen; README.md (Hinweis für GitHub) ist keine Hilfeseite');
    check(Hilfe::seite('README') === null, 'README.md wird als Hilfeseite gezeigt');
    $wege = array_map(fn($z) => $z[0], Ziele::ALLE);
    foreach (Hilfe::liste() as $name => $k) {
        foreach (['titel', 'kurz', 'suche', 'stand', 'programm'] as $feld) check($k[$feld] !== '', "$name: „{$feld}“ fehlt");
        preg_match('/^symbol: *(.*)$/m', (string)file_get_contents(dirname(__DIR__, 2) . "/core/hilfe/$name.md"), $sym);
        check(isset(Symbole::ALLE[$sym[1] ?? '']), "$name: Symbol „" . ($sym[1] ?? '') . '“ gibt es nicht');
        $s = Hilfe::seite($name);
        $html = (new HilfeSeite(true))->anleitung($s);
        preg_match_all('/ id="([^"]+)"/', $html, $ids);
        check(count($ids[1]) === count(array_unique($ids[1])), "$name: Kennung doppelt");
        preg_match_all('/href="#([^"]+)"/', $html, $sprung);
        check(array_diff($sprung[1], $ids[1]) === [], "$name: Sprungziel fehlt: " . implode(', ', array_diff($sprung[1], $ids[1])));
        foreach (hilfe_bloecke(array_merge(...array_column($s['abschnitte'], 'bloecke'))) as $b) {
            if ($b['art'] === 'bild') {
                $datei = dirname(__DIR__, 2) . '/core/public/assets/hilfe/' . $b['datei'];
                check(is_file($datei) && filesize($datei) < 120000, "$name: Bild {$b['datei']} fehlt oder ist zu groß");
                check($b['alt'] !== '', "$name: Bild {$b['datei']} ohne Beschreibung");
                check(preg_match('#/hilfe/' . preg_quote($b['datei'], '#') . '[^>]*" alt="[^"]*" width="\d+" height="\d+"#', $html) === 1, "$name: Bild {$b['datei']} ohne Maße (Sprünge landen daneben)");
            }
            if ($b['art'] === 'schritt') check($b['bloecke'] !== [], "$name: Schritt „{$b['titel']}“ ist leer");
        }
        // Verweise auf andere Hilfeseiten und die Seiten, deren „?“ hierher führt
        preg_match_all('~\]\(/hilfe/(?!arbeitsplatz\b)([a-z0-9-]+)(?:#([a-z0-9-]+))?\)~', (string)file_get_contents(dirname(__DIR__, 2) . "/core/hilfe/$name.md"), $quer, PREG_SET_ORDER);
        foreach ($quer as $q) check(hilfe_ziel_da($q[1], $q[2] ?? ''), "$name: Verweis auf {$q[0]} führt ins Leere");
        foreach (array_filter(explode(' ', $k['seiten'])) as $seite) {
            check(preg_match('~^/[a-z0-9/_-]*(\?[a-z0-9_=&-]+)?(#[a-z][a-z0-9-]*)?$~D', $seite) === 1, "$name: Seite „{$seite}“ im Kopf ist falsch geschrieben");
            [$ohne, $anker] = explode('#', $seite, 2) + [1 => ''];
            check(hilfe_ziel_da($name, $anker), "$name: Abschnitt „{$anker}“ für das „?“ gibt es nicht");
            check(Hilfe::zurSeite($ohne) === "/hilfe/$name" . ($anker !== '' ? "#$anker" : ''), "$name: Das „?“ auf {$ohne} führt nach " . Hilfe::zurSeite($ohne) . ' (Seite doppelt vergeben?)');
        }
        // Menüwege im Text müssen genau so in der Seitenleiste stehen (core.js macht Links daraus).
        preg_match_all('/\*\*((?:Startseite|Einrichtung|Praxis|Mein Konto) → [^*]+)\*\*/u', (string)file_get_contents(dirname(__DIR__, 2) . "/core/hilfe/$name.md"), $m);
        foreach ($m[1] as $w) check(in_array($w, $wege, true), "$name: Menüweg „{$w}“ gibt es nicht (Ziele::ALLE)");
        foreach (['[[', '**', ':::', '](', '{#'] as $rest) check(!str_contains(strip_tags($html), $rest), "$name: Auszeichnung „{$rest}“ nicht erkannt");
        check(!preg_match('/\b(?!192\.0\.2\.|0\.0\.0\.0|127\.0\.0\.1)\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\b/', strip_tags($html)), "$name: nur Beispieladressen 192.0.2.x");
    }
}

function test_installation_hat_alle_teile(): void {
    Hilfe::$ordner = '';
    $s = Hilfe::seite('installation');
    check(array_slice(array_column($s['abschnitte'], 'id'), 1) === ['vorher', 'weg', 'teil-1', 'teil-2', 'teil-3', 'teil-4', 'teil-5', 'teil-6', 'fertig', 'probleme', 'stand'], 'Teile der Anleitung');
    $wege = array_filter(hilfe_bloecke($s['abschnitte'][3]['bloecke']), fn($b) => $b['art'] === 'weg');
    check(array_column($wege, 'id') === ['weg-a', 'weg-b', 'weg-c', 'weg-d'], 'Wege');
    check(array_values($wege)[0]['bloecke'][2]['nr'] === 'A1', 'Schritte im Weg A heißen A1, A2 …: ' . json_encode(array_values($wege)[0]['bloecke'][2]['nr'] ?? null));
}

function test_kein_html_und_keine_fremden_ziele(): void {
    hilfe_datei("---\ntitel: Probe <b>x</b>\nkurz: <script>1</script>\nprogramm: https://boese.example.org\n---\n## Teil <img src=x>\nText <script>alert(1)</script> und **fett <i>**, [Klick](javascript:alert(1)), [Weg](//boese.example.org), [Hoch](/../etc), [Gut](/konto).\n![\"><script>](bild.png \"<b>u</b>\")\n| a | <u>b</u> |\n");
    $s = Hilfe::seite('probe');
    check($s['programm'] === '', 'fremde Seite im Kopf');
    $html = (new HilfeSeite(true))->anleitung($s) . (new HilfeSeite(true))->uebersicht('');
    foreach (['<script', '<i>', '<img src=x', '<u>', '<b>', 'href="javascript', 'boese.example.org', '/../'] as $x) check(!str_contains($html, $x), "ausgegeben: $x");
    check(str_contains($html, '&lt;script&gt;alert(1)') && str_contains($html, '<a href="/konto">Gut</a>'), 'Text oder erlaubter Link fehlt');
    foreach (['../probe', 'probe.md', 'Probe', 'arbeitsplatz', ''] as $n) check(Hilfe::seite($n) === null, "Name „{$n}“ angenommen");
    Hilfe::$ordner = '';
}

/** Knöpfe, die eine Anleitung zu einem Modul nennt, heißen im Programm (Basis oder dieses Modul) genauso. */
function test_knoepfe_gibt_es(): void {
    Hilfe::$ordner = '';
    $wurzel = dirname(__DIR__, 2);
    $lesen = static function (string $ordner): string {
        $t = '';
        if (!is_dir($ordner)) return '';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ordner, FilesystemIterator::SKIP_DOTS)) as $f) if (in_array($f->getExtension(), ['php', 'js'], true)) $t .= file_get_contents((string)$f) . "\n";
        return $t;
    };
    $basis = $lesen($wurzel . '/core/php') . $lesen($wurzel . '/core/public/assets') . $lesen($wurzel . '/core/public/unterwegs');
    foreach (Hilfe::liste() as $name => $k) {
        if (in_array($name, ['installation', 'ki-server', 'ki-doku'], true)) continue;      // nennen auch Knöpfe fremder Programme
        $quelle = $basis;
        foreach (glob($wurzel . '/modules/*/module.toml') as $f) {
            if (!preg_match('/^path = "([^"]+)"/m', (string)file_get_contents($f), $m)) continue;
            foreach ([$k['programm'], ...explode(' ', $k['seiten'])] as $seite) if (str_starts_with($seite . '/', $m[1] . '/') || str_starts_with($seite, $m[1] . '?')) { $quelle .= $lesen(dirname($f) . '/src') . $lesen(dirname($f) . '/seiten') . $lesen(dirname($f) . '/public'); break; }
        }
        $quelle = html_entity_decode($quelle, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('/\[\[([^\]]+)\]\]/u', (string)file_get_contents("$wurzel/core/hilfe/$name.md"), $m);
        foreach (array_unique($m[1]) as $knopf) {
            // Zahlen, Uhrzeiten und Beträge setzt das Programm ein; die Stücke dazwischen müssen wörtlich vorkommen („10:10 eintragen“ → „ eintragen“)
            foreach (preg_split('/\d+(?:[:.,]\d+)*/', $knopf) as $stueck) if (mb_strlen(trim($stueck)) > 1) check(str_contains($quelle, trim($stueck)), "$name: Knopf „{$knopf}“ gibt es im Programm nicht");
        }
    }
}

function test_fragezeichen_fuehrt_zur_passenden_hilfe(): void {
    hilfe_datei("---\ntitel: Kalender\nreihe: 1\nprogramm: /kalender/\nseiten: /kalender/ausfall#ausfall /kalender/einstellungen?mehr=frage#online /verwaltung/zeiten?ansicht=aushang\n---\n## Arzt fällt aus {#ausfall}\na\n## Online\nb\n");
    file_put_contents(Hilfe::$ordner . '/start.md', "---\ntitel: Start\nreihe: 2\nprogramm: /verwaltung/verbindungen?v=ki\nseiten: / /verwaltung/zeiten\naufgaben: nein\n---\n## Teil 1\na\n");
    foreach (['/kalender' => '/hilfe/probe', '/kalender/' => '/hilfe/probe', '/kalender/woche?tag=2026-12-24' => '/hilfe/probe', '/kalender/ausfall?a=1' => '/hilfe/probe#ausfall', '/kalender/ausfall/liste' => '/hilfe/probe#ausfall',
        '/kalender/einstellungen?mehr=frage&x[]=1' => '/hilfe/probe#online', '/kalender/einstellungen?mehr=anders' => '/hilfe/probe', '/kalenderblatt' => '/hilfe', '/' => '/hilfe/start', '/?neu=1' => '/hilfe/start', '/konto' => '/hilfe',
        '/verwaltung/zeiten?ansicht=aushang' => '/hilfe/probe', '/verwaltung/zeiten?ansicht=woche' => '/hilfe/start', '/verwaltung/verbindungen?v=ki' => '/hilfe/start', '/verwaltung/verbindungen' => '/hilfe', '' => '/hilfe/start'] as $von => $ziel)
        check(Hilfe::zurSeite($von) === $ziel, "„{$von}“ führt nach " . Hilfe::zurSeite($von) . " statt {$ziel}");
    // Übersicht: jede Aufgabe einzeln, Teile einer langen Anleitung nicht
    $u = (new HilfeSeite(true))->uebersicht('');
    check(str_contains($u, '<a href="/hilfe/probe#ausfall">Arzt fällt aus</a>') && !str_contains($u, 'Teil 1') && str_contains($u, 'href="/hilfe/start"'), 'Übersicht nach Aufgaben');
    // Auf jeder Seite der Basis und der Module neben dem Titel, einmal, in einem neuen Tab
    $env = new Env();
    [$b] = admin_browser($env);
    foreach (['/' => '/hilfe/start', '/konto' => '/hilfe', '/verwaltung/zeiten' => '/hilfe/start', '/verwaltung/zeiten?ansicht=aushang' => '/hilfe/probe'] as $von => $ziel) {
        $h = $b->get($von)->body;
        check(substr_count($h, 'seiten-hilfe"') === 1 && preg_match('#</h1><a class="hilfe-knopf seiten-hilfe" href="' . preg_quote($ziel, '#') . '" target="_blank" rel="noopener"#', $h) === 1, "„?“ auf {$von}");
    }
    foreach (['/hilfe', '/hilfe/probe'] as $von) check(!str_contains($b->get($von)->body, 'seiten-hilfe"'), "„?“ auf {$von} führt im Kreis");
    check(str_contains($b->get('/hilfe/arbeitsplatz')->body, 'seiten-hilfe"'), '„?“ auf der Seite Arbeitsplätze');
    $alt = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_URI'] = '/kalender/ausfall?a=1';
    $h = View::page('Kalender', '<header class="seitenkopf"><div><h1>Termine</h1></div></header><h1>x</h1>', ['pfad' => '/kalender/ausfall', 'admin' => false, 'login' => 'carla', 'csrf' => '', 'apps' => [], 'basis' => []], '', null, ['roh' => true]);
    check(str_contains($h, '<h1>Termine</h1><a class="hilfe-knopf seiten-hilfe" href="/hilfe/probe#ausfall"') && substr_count($h, 'seiten-hilfe"') === 1, '„?“ auf der Seite eines Moduls');
    if ($alt === null) unset($_SERVER['REQUEST_URI']); else $_SERVER['REQUEST_URI'] = $alt;
    Hilfe::$ordner = '';
}

/** Kein Anker und keine Zuordnung steht in einer Anleitung zweimal. */
function test_sprungziele_sind_eindeutig(): void {
    foreach (glob(dirname(__DIR__, 2) . '/core/hilfe/*.md') ?: [] as $datei) {
        $text = (string)file_get_contents($datei);
        preg_match_all('/\{#([^}]+)\}/', $text, $anker);
        $seiten = preg_match('/^seiten:(.*)$/m', $text, $m) ? preg_split('/\s+/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY) : [];
        foreach ([$anker[1], $seiten] as $liste) check(array_diff_assoc($liste, array_unique($liste)) === [], basename($datei) . ': doppelt: ' . implode(' ', array_diff_assoc($liste, array_unique($liste))));
    }
}

/** Hauptseiten der Module (Kopfleiste und ihre Reiter): das „?“ führt zu einem eigenen Abschnitt, nicht nur an den Anfang der Anleitung. */
function test_hauptseiten_haben_einen_abschnitt(): void {
    Hilfe::$ordner = '';
    foreach (['/qm/handbuch', '/qm/kuehlschrank', '/qm/kuehlschrank/einstellungen', '/qm/fehler', '/qm/befragung', '/tasks/team', '/tasks/verlauf', '/tasks/ablaeufe', '/tasks/geraete', '/fragebogen/bewertung',
        '/personal/team', '/personal/team?ansicht=fristen', '/personal/team?ansicht=fortbildungen', '/personal/team?ansicht=lehrpraxis', '/personal/team?ansicht=bewerbungen', '/personal/team?ansicht=homepage', '/personal/terminal',
        '/kalender/jahr', '/kalender/zahlen', '/kalender/klaeren', '/doku/aufgaben', '/sono/bausteine', '/sono/vorgaenge', '/telefon/sms', '/telefon/statistik', '/dokumente/aufgaben', '/signatur/vorgaenge', '/homepage/oeffnungszeiten'] as $seite)
        check(str_contains((string)Hilfe::zurSeite($seite), '#'), "„?“ auf {$seite} führt zu keinem Abschnitt");
    check(Hilfe::zurSeite('/qm/kuehlschrank/datei') === '/hilfe/qm#kuehlschrank' && Hilfe::zurSeite('/personal/team?ansicht=bewerbungen') === '/hilfe/personal#bewerbungen', 'falscher Abschnitt');
}

function test_kaesten_und_listen(): void {
    hilfe_datei("---\ntitel: Probe\n---\n#### Eins\nText\nweiter\n> Danach: a\n> noch a\n> Klappt nicht: b\n- [ ] eins\n- [ ] zwei\n\n1. x\n2. y\n#### Zwei\n| A | B |\n|---|---|\n| 1 | |\n");
    $b = Hilfe::seite('probe')['abschnitte'][0]['bloecke'];
    check(array_column($b, 'nr') === ['1', '2'], 'Nummern der Schritte');
    check(array_column($b[0]['bloecke'], 'art') === ['absatz', 'kasten', 'kasten', 'haken', 'nummern'], 'Blöcke: ' . json_encode(array_column($b[0]['bloecke'], 'art')));
    check(Hilfe::text($b[0]['bloecke'][0]['text']) === 'Text weiter' && Hilfe::text($b[0]['bloecke'][1]['text']) === 'a noch a' && $b[0]['bloecke'][2]['kasten'] === 'fehler', 'Text der Kästen');
    check(count($b[1]['bloecke'][0]['zeilen'][0]) === 2 && Hilfe::text($b[1]['bloecke'][0]['kopf'][1]) === 'B', 'Tabelle mit leerem Feld');
    Hilfe::$ordner = '';
}

function test_seite_fuer_alle_angemeldeten(): void {
    Hilfe::$ordner = '';
    $env = new Env();
    $anonym = (new Browser($env))->get('/hilfe/installation');
    check($anonym->status === 303 && str_starts_with((string)$anonym->header('Location'), '/anmelden'), 'ohne Anmeldung offen');
    [$b] = admin_browser($env);
    $r = $b->get('/hilfe');
    check($r->status === 200 && str_contains($r->body, 'href="/hilfe/installation"') && str_contains($r->body, 'class="hilfe-link" href="/hilfe" aria-current="page"'), 'Übersicht');
    $r = $b->get('/hilfe/installation');
    check($r->status === 200 && str_contains($r->body, 'data-print') && str_contains($r->body, 'href="/verwaltung/assistent">') && str_contains($r->body, 'Stand: '), 'Anleitung für Admins');
    check($b->get('/hilfe/gibt-es-nicht')->status === 404, 'unbekannte Seite');
    check(str_contains($b->get('/verwaltung/assistent')->body, '/hilfe/installation#assistent') && str_contains($b->get('/')->body, 'href="/hilfe/installation"'), 'Verweise aus Assistent und Startseite');
    check(str_contains($b->get('/hilfe/arbeitsplatz')->body, 'Arbeitsplätze'), '/hilfe/arbeitsplatz bleibt');
    $env->user('carla');
    $c = new Browser($env);
    $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $r = $c->get('/hilfe/installation');
    check($r->status === 200 && str_contains($r->body, 'href="/hilfe"') && !str_contains($r->body, 'href="/verwaltung/assistent"'), 'Anleitung ohne Admin-Recht: ' . $r->status);
    check(preg_match('#id="menu-suchindex">[^<]*hilfe..?installation#', $r->body) === 1, 'Hilfe fehlt in der Suche der Seitenleiste');
}

function test_ohne_recht_keine_links_in_die_einrichtung(): void {
    Hilfe::$ordner = '';
    $s = Hilfe::seite('installation');
    $ohne = new HilfeSeite(false);
    check(!str_contains($ohne->werkzeuge($s) . $ohne->anleitung($s), 'href="/verwaltung/'), 'Link ohne Recht');
    hilfe_datei("---\ntitel: Probe\nprogramm: /verwaltung/zeiten\n---\n[Zeiten](/verwaltung/zeiten) [Server](/verwaltung/server)\n");
    $s = Hilfe::seite('probe');
    $mfa = new HilfeSeite(false, ['zeiten']);
    check(str_contains($mfa->werkzeuge($s), 'href="/verwaltung/zeiten"') && str_contains($mfa->anleitung($s), '<strong>Server</strong>'), 'Recht der Basis nicht beachtet');
    // Seiten eines Moduls nur, wer es öffnen darf (sonst „Seite nicht gefunden“) – auch als Admin
    hilfe_datei("---\ntitel: Probe\nprogramm: /kalender/\n---\n[Aufgaben](/tasks/bestellung) [Konto](/konto) [Start](/) [Teil](#teil)\n## Teil\nx\n");
    $s = Hilfe::seite('probe');
    foreach ([true, false] as $admin) {
        $h = new HilfeSeite($admin, [], ['/tasks']);
        check(!str_contains($h->werkzeuge($s), 'href="/kalender/"') && str_contains($h->anleitung($s), 'href="/tasks/bestellung"') && str_contains($h->anleitung($s), 'href="/konto"') && str_contains($h->anleitung($s), '<a href="/">Start') && str_contains($h->anleitung($s), 'href="#teil">Teil'), 'Zugang zum Modul nicht beachtet');
        check(str_contains((new HilfeSeite($admin, [], ['/kalender']))->werkzeuge($s), 'href="/kalender/"'), 'Seite des Moduls nicht erreichbar');
    }
    Hilfe::$ordner = '';
}

function test_suche(): void {
    Hilfe::$ordner = '';
    foreach (['Synology', 'usb stick', 'lizenzschluessel', 'LIZENZSCHLÜSSEL'] as $q) check((Hilfe::suchen($q)[0]['name'] ?? '') === 'installation', "„{$q}“ nicht gefunden");
    $t = Hilfe::suchen('Schlüsselblatt')[0]['stellen'] ?? [];
    check(in_array('schluesselblatt-drucken', array_column($t, 'id'), true), 'Treffer führt nicht zum Schritt');
    // Wörter aus dem Alltag: Die passende Anleitung steht ganz oben, auch mit anderer Endung, Füllwörtern oder wenn ein Wort nirgends vorkommt.
    foreach (['Fax senden' => 'dokumente', 'wie kann ich ein Fax verschicken' => 'dokumente', 'Passwort vergessen' => 'bedienen', 'Drucker druckt nicht' => 'drucker', 'Drucker geht nicht' => 'drucker', 'Urlaub eintragen' => 'personal',
        'Praxisurlaub' => 'oeffnungszeiten', 'krank melden' => 'personal', 'ausstempeln vergessen' => 'personal', 'Patient zurückrufen' => 'telefon', 'Rechnung stornieren' => 'kasse', 'Karte verloren' => 'karte',
        'Papier bestellen' => 'aufgaben', 'Öffnungszeiten ändern' => 'oeffnungszeiten', 'Fragebogen schicken' => 'fragebogen', 'Handynummer ändern' => 'verzeichnis', 'neue Mitarbeiterin' => 'benutzer', 'Virenschutz' => 'verbindungen',
        'Hausbesuch dokumentieren' => 'hausbesuche', 'automatisch anrufen vor dem Termin' => 'kalender', 'Kontrolltermin Ultraschall' => 'sono', 'Zettel aus dem Kalender' => 'terminzettel',
        'Recall von selbst' => 'recall'] as $q => $soll)
        check(($ist = Hilfe::suchen($q)[0]['name'] ?? '') === $soll, "Suche „{$q}“: zuerst {$ist} statt {$soll}");
    check(in_array('telefon', array_column(array_slice(Hilfe::suchen('SMS schicken'), 0, 3), 'name'), true), 'Suche „SMS schicken“ ohne das Telefon unter den ersten drei');
    check(Hilfe::suchen('gibtesnirgends') === [] && Hilfe::suchen(' <> ') === [], 'Treffer ohne Grund');
    $o = (new HilfeSeite(true))->uebersicht('<script>xgibtesnicht');
    check(!str_contains($o, '<script>') && str_contains($o, 'leerstand'), 'Suchwort ungeprüft ausgegeben');
}

function test_befehle(): void {
    hilfe_datei("---\ntitel: P\n---\n## A\n\n#### Eins\n\nText\n```bash\necho \"<x>\" | tee a\n# kein Titel\n\n- keine Liste\n```\nDanach\n");
    $b = Hilfe::seite('probe')['abschnitte'][0]['bloecke'][0]['bloecke'];
    check(array_column($b, 'art') === ['absatz', 'befehl', 'absatz'] && Hilfe::text($b[1]['text']) === "echo \"<x>\" | tee a\n# kein Titel\n\n- keine Liste", 'Befehl nicht wörtlich');
    $h = (new HilfeSeite(true))->anleitung(Hilfe::seite('probe'));
    check(!str_contains($h, '<x>') && str_contains($h, 'data-copy="echo &quot;&lt;x&gt;&quot; | tee a'), 'Befehl nicht maskiert');
    Hilfe::$ordner = '';
    // Schrittnummern, auf die der Text verweist, stimmen
    $s = array_values(array_filter(hilfe_bloecke(array_merge(...array_column(Hilfe::seite('ki-server')['abschnitte'], 'bloecke'))), fn($b) => $b['art'] === 'schritt'));
    check(count($s) === 15 && str_starts_with($s[3]['titel'], 'Zugriff nur für Praxisherz') && str_starts_with($s[9]['titel'], 'Docker für Whisper') && str_starts_with($s[10]['titel'], 'Whisper starten') && str_starts_with($s[12]['titel'], 'Neustart') && str_starts_with($s[14]['titel'], 'Herunterfahren'), 'Schritte verschoben');
    $s = array_values(array_filter(hilfe_bloecke(array_merge(...array_column(Hilfe::seite('ki-doku')['abschnitte'], 'bloecke'))), fn($b) => $b['art'] === 'schritt'));
    check(array_map(fn($i) => explode(' ', $s[$i]['titel'])[0], [1, 2, 3, 4, 5, 8, 9, 11]) === ['Treiber', 'Karte', 'Zugriff', 'Ollama', 'Ollama', 'WhisperX', 'WhisperX', 'In'] && count($s) === 13, 'KI-Rechner für Doku: Schritte verschoben');
}

/** Knöpfe, die die Anleitung zum Kalender nennt, heißen im Modul genauso. */
function test_kalender_knoepfe(): void {
    $modul = '';
    foreach (glob(dirname(__DIR__, 2) . '/modules/kalender/src/*.php') as $f) $modul .= file_get_contents($f);
    preg_match_all('/\[\[([^\]]+)\]\]/u', (string)file_get_contents(dirname(__DIR__, 2) . '/core/hilfe/kalender.md'), $m);
    check(count(array_unique($m[1])) > 40, 'Knöpfe nicht gefunden');
    foreach (array_unique($m[1]) as $k) {
        $wort = trim((string)preg_replace('/^(\d+:\d+|\d+ Termine) /u', '', $k));      // „10:10 eintragen“, „4 Termine absagen“: die Zahl setzt das Programm ein
        check(str_contains($modul, $wort), "Kalender: Knopf „{$k}“ gibt es nicht mehr");
    }
}

function test_empfehlungen(): void {
    $text = (string)file_get_contents(dirname(__DIR__, 2) . '/core/hilfe/ki-server.md');
    foreach (KiSeite::KARTEN as [$karte, $modell, $getestet, $ton]) {
        check(preg_match('/^\| ' . preg_quote($karte, '/') . ' \|.*`' . preg_quote($modell, '/') . '` \| ' . preg_quote($ton, '/') . ' \| ' . ($getestet ? '\*\*In der Praxis getestet\*\*' : 'Nicht selbst getestet') . ' \|$/m', $text) === 1, 'Anleitung nennt für ' . $karte . ' etwas anderes');
        check(isset(KiSeite::LOKAL_TEXT[$modell]), 'Vorschlag fehlt: ' . $modell);
    }
    check(array_sum(array_column(KiSeite::KARTEN, 2)) === 1, 'getestet ist nur eine Lösung');
    foreach (KiSeite::ARTEN as $k => $t) if ($k === 'lokal') check(str_contains($text, $t), 'Art heißt in der Anleitung anders');
    // Beschriftungen, die die Anleitung nennt, gibt es auf der Seite
    [$env, $c] = con_env(['ki' => ['anbieter' => [
        ['id' => 'a1b2c3d4', 'name' => 'Texte', 'art' => 'lokal', 'url' => 'http://192.0.2.20:11434/v1', 'extern' => false, 'modell' => 'gemma4:12b-it-qat'],
        ['id' => '0a0a0a0a', 'name' => 'Fern', 'art' => 'openai', 'extern' => true, 'modell' => 'gpt-4.1']], 'vorrang' => []]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $s = $b->get('/verwaltung/verbindungen?v=ki')->body;
    foreach (['KI-Anbieter hinzufügen', 'Modell für Texte', 'Modell für Aufnahmen', 'Gleichzeitige Anfragen', 'Denkmodus', 'Wann läuft der eigene Server?', 'Nur zu den Praxiszeiten', 'MAC-Adresse zum Wecken', 'Ersatz bei Ausfall', 'Verbindung prüfen', 'API-Schlüssel'] as $t)
        check(str_contains($s, $t) && str_contains($text, $t), 'Beschriftung stimmt nicht mehr: ' . $t);
    check(str_contains($s, 'datalist id="ki-lokal-text"><option value="gemma4:12b-it-qat"') && str_contains($s, 'list="ki-lokal-text"'), 'Vorschläge für den eigenen Server');
    foreach (KiSeite::LOKAL_TON as $m => $_) check(str_contains($s, 'value="' . $m . '"') && substr_count((string)file_get_contents(__DIR__ . '/../../core/hilfe/ki-server.md'), $m) >= 2, 'Whisper-Modell in Vorschlag und Anleitung gleich: ' . $m);
    // Hinweis: beim neuen Eintrag offen, beim eigenen Server zu, bei anderen Arten versteckt (core.js schaltet um)
    check(substr_count($s, 'data-ki-art="lokal"') === 3 && substr_count($s, 'data-ki-art="lokal" open>') === 1 && substr_count($s, 'data-ki-art="lokal" hidden>') === 1 && substr_count($s, 'href="/hilfe/ki-server">Anleitung') === 3, 'Hinweis zu Karte und Modell');
    check(str_contains($s, 'seiten-hilfe" href="/hilfe/ki-server" target="_blank"'), '„?“ der KI-Seite führt nicht zur Anleitung');
    check(str_contains($s, 'nicht selbst getestet'), 'Ungetestetes gekennzeichnet');
    $r = $b->get('/hilfe/ki-server');
    check($r->status === 200 && str_contains($r->body, 'Eigener KI-Server in der Praxis') && str_contains($r->body, 'data-copy="nvidia-smi"'), 'Anleitung im Programm');
}

run_tests();
