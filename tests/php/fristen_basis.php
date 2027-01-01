<?php
declare(strict_types=1);
// Löschfristen der Basis: jede Löschstelle mit den sechs Fällen (kein Wert, kürzer, länger, unbegrenzt, unlesbar oder ruht, früherer Wert), Speichern mit Rückfrage und 24 Stunden,
// Zurücknehmen, zwei Fenster, Verteilen und die Seite. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{AuditLog, Backup, Connections, Fristen, Hausbesuche, Kontaktliste, Notruf, Overview, Problem, Unterwegs, Verzeichnis, Vertretungsanfrage, Zeiten};

date_default_timezone_set('Europe/Berlin');
ini_set('error_log', '/dev/null');      // die Warnungen „es wird nichts gelöscht“ gehören hier dazu
const TAG = 86400;

/** Werte der Basis setzen; Zahl = gilt schon immer. */
function werte(Env $env, array|string $w): void {
    if (is_array($w)) $w = json_encode(array_map(static fn($x) => is_array($x) ? $x : ['wert' => $x, 'ab' => 0, 'vorher' => null], $w), JSON_THROW_ON_ERROR);
    $env->db->store(Fristen::SCHLUESSEL, $w);
    PraxisherzFristen::zuruecksetzen();
}

/** $legen(Zeit) legt an, $weg() löscht nach Frist, $zahl() zählt; $alt = [Einstellung, Feld] des früheren Werts; $tage rechnet die Frist um. */
function faelle(Env $env, string $name, callable $leeren, callable $legen, callable $weg, callable $zahl, ?array $alt = null): void {
    $r = Fristen::BASIS[$name]; $k = "basis.$name"; $v = $r['vorgabe']; $jetzt = time(); $ruhen = $env->db->directory . '/' . Fristen::RUHEN;
    $seit = static fn(int $n, int $dazu): int => PraxisherzFristen::zurueck($n, $r['einheit'], $jetzt) + $dazu * TAG;
    $fall = static function (string $was, array|string $w, array $zeiten, int $bleiben) use ($env, $leeren, $legen, $weg, $zahl, $name): void {
        $leeren(); foreach ($zeiten as $z) $legen($z);
        check($zahl() === count($zeiten), "$name, $was: Vorbereitung " . $zahl());
        werte($env, $w); $weg();
        check($zahl() === $bleiben, "$name, $was: " . $zahl() . " statt $bleiben");
    };
    $env->db->pdo->prepare('DELETE FROM settings WHERE key = ?')->execute([Fristen::SCHLUESSEL]);
    $uralt = [$seit($v, -4000), $seit($v, -3)];
    $fall('kein Wert', [], [$seit($v, -3), $seit($v, 3)], 1);
    $kurz = max($r['min'], 1); if ($kurz < $v) $fall('kürzer', [$k => $kurz], [$seit($kurz, -3), min($jetzt, $seit($kurz, 3))], 1);
    $fall('länger', [$k => $v + 20], [$seit($v, -3), $seit($v + 20, -3), $seit($v + 20, 3)], 2);
    $fall('unbegrenzt', [$k => 0], $uralt, 2);
    $fall('Einstellung unlesbar', '{"basis.', $uralt, 2);
    $fall('Eintrag kaputt', [$k => ['wert' => '7', 'ab' => 0, 'vorher' => null]], $uralt, 2);
    $fall('Kürzen gilt noch nicht', [$k => ['wert' => $kurz, 'ab' => $jetzt + 3600, 'vorher' => 0]], $uralt, 2);
    touch($ruhen); $fall('ruht', [], $uralt, 2); $fall('ruht mit Wert', [$k => $kurz], $uralt, 2); unlink($ruhen);
    if ($alt) {
        $lang = $v + 30;
        $env->db->store($alt[0], json_encode([$alt[1] => $lang])); $fall('früherer Wert gilt weiter', [], [$seit($v, -3), $seit($lang, -3)], 1);
        $fall('Wert der Basis geht vor', [$k => $v], [$seit($v, -3), $seit($v, 3)], 1);
        $env->db->store($alt[0], '{kaputt'); $fall('früherer Wert unlesbar', [], $uralt, 2);
        $env->db->store($alt[0], '{}');
    }
    $leeren(); werte($env, []);
}

function test_loeschstellen(): void {
    $env = new Env(); $dir = $env->config->dataDir; Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
    $h = new Hausbesuche($env->db, new Zeiten($env->db), $dir); $dokus = $h->dokus($env->secrets); new Kontaktliste($env->db, $dir);
    $hb = new PDO("sqlite:$dir/hausbesuche.sqlite"); $kl = new PDO("sqlite:$dir/kontaktliste.sqlite");
    $n = 0; $auf = static fn() => $h->aufraeumen(null, false);
    $zahl = static fn(PDO $p, string $t): callable => static fn(): int => (int)$p->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    $weg = static fn(PDO $p, string $t): callable => static fn() => $p->exec("DELETE FROM $t");
    $besuch = static function (int $t) use ($hb, &$n): void { $n++; $hb->exec("INSERT INTO besuche (rid, stand, erledigt, erstellt, geaendert) VALUES ($n, 'erledigt', $t, $t, $t)"); };
    faelle($env, 'hausbesuche', $weg($hb, 'besuche'), $besuch, $auf, $zahl($hb, 'besuche'), ['hausbesuche.einst', 'behalten']);
    faelle($env, 'besuchsdoku', $weg($hb, 'dokus'), static function (int $t) use ($hb, &$n): void { $n++; $hb->exec("INSERT INTO dokus (kennung, besuch, rid, inhalt, zeit, stand, seit) VALUES ('$n', 0, 1, 'x', $t, 'fertig', $t)"); }, $auf, $zahl($hb, 'dokus'), ['hausbesuche.einst', 'doku']);
    $druck = static fn(string $feld): callable => static function (int $t) use ($hb, &$n, $feld): void {
        $n++; $w = ['rid' => $feld === 'zeit' ? 0 : $n, 'gedruckt' => time(), 'besucht' => 0, 'ersetzt' => 0, 'zeit' => time()]; $w[$feld] = $t;
        $hb->exec("INSERT INTO drucke (kennung, art, seiten, groesse, " . implode(', ', array_keys($w)) . ") VALUES ('" . sprintf('%032x', $n) . "', 'plan', 1, 1000, " . implode(', ', $w) . ')');
    };
    foreach (['ausdruck' => 'gedruckt', 'ausdruck-ersetzt' => 'ersetzt', 'ausdruck-wartend' => 'zeit'] as $name => $feld)
        faelle($env, $name, $weg($hb, 'drucke'), $druck($feld), $auf, $zahl($hb, 'drucke'), $name === 'ausdruck' ? ['hausbesuche.einst', 'ausdruck'] : null);
    faelle($env, 'ziffern', $weg($hb, 'merker'), static function (int $t) use ($hb, &$n): void { $n++; $hb->exec("INSERT INTO merker (rid, system, ziffer, tag) VALUES ($n, 'ebm', '1', '" . date('Y-m-d', $t) . "')"); }, $auf, $zahl($hb, 'merker'));
    $l = new Kontaktliste($env->db, $dir);
    faelle($env, 'kontaktliste', $weg($kl, 'punkte'), static function (int $t) use ($kl, &$n): void { $n++; $kl->exec("INSERT INTO punkte (rid, text, stand, erledigt, zeit, geaendert) VALUES ($n, 'x', 'erledigt', $t, $t, $t)"); }, static fn() => $l->aufraeumen(), $zahl($kl, 'punkte'), ['kontaktliste.einst', 'behalten']);
    $u = new Unterwegs($env->db, $env->users, $env->audit); $un = new PDO("sqlite:$dir/unterwegs.sqlite");
    faelle($env, 'unterwegs-touren', $weg($un, 'touren'), static function (int $t) use ($un, &$n): void { $n++;
        $un->exec("INSERT INTO geraete (id, benutzer, name, lesen, abgabe, seit, zuletzt, stand, gesperrt) VALUES ('g$n', 1, 'Handy', 'l$n', 'a$n', 1, 1, 'leer', 1)"); $un->exec("INSERT INTO touren (id, geraet, besuche, geholt, ablauf, stand) VALUES ('t$n', 'g$n', '[]', $t, 1, 'fertig')"); }, static fn() => $u->aufraeumen(), $zahl($un, 'touren'));
    $env->db->store('notruf', '{"stufe":"an"}');
    faelle($env, 'notruf', static fn() => $env->db->query('DELETE FROM notrufe'), static function (int $t) use ($env, &$n): void { $n++; $env->db->query("INSERT INTO notrufe (id, art, raum, geraet, beginn, ende) VALUES (?, 'laut', 'Labor', 'p:1', ?, ?)", ["r$n", $t * 1000, $t * 1000 + 1]); },
        static fn() => (new Notruf($env->db))->protokoll(), static fn(): int => (int)$env->db->one('SELECT COUNT(*) AS n FROM notrufe')['n']);
    $audit = new AuditLog($dir); $karten = static fn(): array => glob("$dir/" . AuditLog::KARTEN_ORDNER . '/*') ?: [];
    @mkdir("$dir/" . AuditLog::KARTEN_ORDNER);
    faelle($env, 'kartenprotokoll', static fn() => array_map('unlink', $karten()), static fn(int $t) => file_put_contents("$dir/" . AuditLog::KARTEN_ORDNER . '/' . date('Y-m-d', $t) . '.log', "x\n"), static fn() => $audit->kartenAufraeumen(), static fn(): int => count($karten()));
    $ereignisse = static fn(): array => json_decode((string)$env->db->setting('zeiten.ereignisse'), true) ?: [];
    $neu = static fn() => (new Zeiten($env->db))->ereignisSpeichern(['art' => 'urlaub', 'titel' => 'Urlaub', 'von' => date('Y-m-d', time() + 30 * TAG), 'bis' => date('Y-m-d', time() + 31 * TAG)]);
    $neu(); $vorlage = $ereignisse()[0]; $alte = static fn(): array => array_values(array_filter($ereignisse(), static fn($e) => $e['bis'] < date('Y-m-d')));
    faelle($env, 'schliessungen', static fn() => $env->db->store('zeiten.ereignisse', '[]'), static function (int $t) use ($env, $ereignisse, $vorlage, &$n): void { $n++; $env->db->store('zeiten.ereignisse', json_encode([...$ereignisse(), ['id' => "e$n", 'von' => date('Y-m-d', $t), 'bis' => date('Y-m-d', $t)] + $vorlage])); }, $neu, static fn(): int => count($alte()));
    $va = new Vertretungsanfrage(new Zeiten($env->db), $env->db); $sp = new ReflectionMethod($va, 'auftraegeSpeichern');
    faelle($env, 'vertretungsanfragen', static fn() => $env->db->store('zeiten.mailauftraege', '{}'), static function (int $t) use ($env, $va, &$n): void { $n++; $env->db->store('zeiten.mailauftraege', json_encode($va->auftraege() + ["k$n" => ['kennung' => "k$n", 'seit' => $t, 'stand' => 'verschickt']])); },
        static fn() => $sp->invoke($va, $va->auftraege()), static fn(): int => count($va->auftraege()));
    // Ein gesperrtes Handy ohne Tour geht weiter nach seiner eigenen Zeit
    $un->exec('DELETE FROM touren'); $u->aufraeumen(); check((int)$un->query('SELECT COUNT(*) FROM geraete')->fetchColumn() === 0, 'leere Handys gehen nach den Touren');
    // Jede einstellbare Frist ist geprüft und zählt ihren Platz
    $besuch(time() - TAG); $druck('gedruckt')(time() - 40 * TAG);
    $z = array_column((new Fristen($env->db))->zeilen(true), null, 'kennung');
    check(count($z) === count(Fristen::BASIS) && array_filter($z, static fn($x) => $x['zahlen'] === null) === [], 'alle Fristen zählen: ' . json_encode(array_map(static fn($x) => $x['zahlen'] !== null, $z)));
    check($z['basis.ausdruck']['zahlen']['anzahl'] === 1 && $z['basis.ausdruck']['zahlen']['bytes'] === 1000 && $z['basis.ausdruck']['zahlen']['weg'][1] === 1 && $z['basis.hausbesuche']['zahlen']['anzahl'] === 1, 'Zahlen: ' . json_encode($z['basis.ausdruck']));
}

/** Zeile wie aus der Auskunft eines Moduls. */
function zeile(string $k, ?int $wert, array $mehr = []): array {
    return $mehr + ['was' => "Was $k", 'nach' => '', 'link' => '', 'kennung' => $k, 'einheit' => 'tage', 'wert' => $wert, 'vorgabe' => 14, 'min' => 7, 'max' => 0, 'unbegrenzt' => true, 'sicherung' => true, 'fest' => '', 'hinweis' => '', 'wie' => '', 'nicht_kuerzer_als' => [], 'nicht_laenger_als' => [], 'zahlen' => null];
}

function abgelehnt(callable $f, int $http, string $was): void { try { $f(); } catch (Problem $e) { check($e->http === $http, "$was: {$e->http} {$e->getMessage()}"); return; } check(false, $was . ': nicht abgelehnt'); }

function test_speichern(): void {
    $env = new Env(); $f = new Fristen($env->db); $t = strtotime('2026-10-24 14:30'); $z = [zeile('kalender.a', 30), zeile('kalender.b', null), zeile('kalender.fest', 14, ['fest' => 'Gesetz'])];
    check($f->werte() === [] && ($m = Fristen::lage($z[0], [])) === ['gilt' => 30, 'ziel' => 30, 'ab' => 0, 'marke' => '30@'], 'ohne Zutun gilt, was das Modul hat');
    check($f->speichern($z, ['kalender.a' => '30', 'kalender.b' => '0'], ['kalender.a' => '30@', 'kalender.b' => '0@'], false, $t)['laenger'] === [] && $f->werte() === [], 'nichts geändert, nichts gespeichert');
    $r = $f->speichern($z, ['kalender.a' => '7', 'kalender.b' => '0'], ['kalender.a' => '30@'], false, $t);
    check(count($r['fragen']) === 1 && $r['fragen'][0]['wert'] === 7 && $f->werte() === [], 'Kürzen fragt zuerst und speichert nichts');
    $f->speichern($z, ['kalender.a' => '7'], ['kalender.a' => '30@'], true, $t);
    check($f->werte() === ['kalender.a' => ['wert' => 7, 'ab' => $t + TAG, 'vorher' => 30]], 'nach 24 Stunden, bis dahin 30: ' . json_encode($f->werte()));
    check(Fristen::wann($t + TAG, $t) === 'morgen, 13:30 Uhr', 'über die Zeitumstellung: ' . Fristen::wann($t + TAG, $t));
    $f->speichern($z, ['kalender.a' => '7'], ['kalender.a' => '30@'], true, $t + 5); check($f->werte()['kalender.a']['ab'] === $t + TAG, 'Doppelklick verschiebt nichts');
    abgelehnt(fn() => $f->speichern($z, ['kalender.a' => '60'], ['kalender.a' => '30@'], false, $t), 409, 'zweites Fenster');
    check(Fristen::lage($z[0], $f->werte(), $t + TAG - 1)['gilt'] === 30 && Fristen::lage($z[0], $f->werte(), $t + TAG)['gilt'] === 7, 'Uhr');
    check($f->zuruecknehmen($z, 'kalender.a', $t + 10) && $f->werte()['kalender.a'] === ['wert' => 30, 'ab' => 0, 'vorher' => null] && !$f->zuruecknehmen($z, 'kalender.a', $t + 11), 'zurückgenommen, zweiter Klick harmlos');
    $r = $f->speichern($z, ['kalender.a' => '60'], ['kalender.a' => '30@0'], false, $t); check($r['laenger'] === ['kalender.a'] && $f->werte()['kalender.a'] === ['wert' => 60, 'ab' => 0, 'vorher' => null], 'länger gilt gleich');
    check($f->speichern($z, ['kalender.b' => '30'], ['kalender.b' => '0@'], false, $t)['fragen'] !== [], 'von unbegrenzt auf 30 Tage ist ein Kürzen');
    $f->speichern($z, ['kalender.b' => '30'], ['kalender.b' => '0@'], true, $t); check($f->werte()['kalender.b'] === ['wert' => 30, 'ab' => $t + TAG, 'vorher' => 0], 'vorher unbegrenzt');
    $f->speichern($z, ['kalender.b' => '60'], ['kalender.b' => '30@' . ($t + TAG)], true, $t + 3600); check($f->werte()['kalender.b'] === ['wert' => 60, 'ab' => $t + TAG + 3600, 'vorher' => 0], 'anders gekürzt: wieder 24 Stunden');
    foreach ([['kalender.a', '1', 422], ['kalender.a', '-7', 422], ['kalender.a', '8', 422], ['kalender.a', '', 422], ['kalender.fest', '30', 409], ['fremd.x', '30', 409]] as [$k, $w, $http]) abgelehnt(fn() => $f->speichern($z, [$k => $w], [$k => '60@0'], true, $t), $http, "$k = $w");
    abgelehnt(fn() => $f->speichern([zeile('k.x', 90, ['unbegrenzt' => false, 'max' => 90])], ['k.x' => '0'], ['k.x' => '90@'], true, $t), 422, 'unbegrenzt nicht erlaubt');
    // Abhängigkeiten: nur beim Ändern, in verschiedenen Einheiten
    $z = [zeile('k.zaehler', 12, ['einheit' => 'monate', 'vorgabe' => 12, 'min' => 1]), zeile('k.sperre', 365, ['nicht_kuerzer_als' => ['k.zaehler', 'weg.da']])];
    abgelehnt(fn() => $f->speichern($z, ['k.sperre' => '90'], ['k.sperre' => '365@'], true, $t), 422, 'nicht kürzer als');
    abgelehnt(fn() => $f->speichern($z, ['k.zaehler' => '0'], ['k.zaehler' => '12@'], true, $t), 422, 'auch von der anderen Seite');
    check($f->speichern($z, ['k.sperre' => '90', 'k.zaehler' => '1'], ['k.sperre' => '365@', 'k.zaehler' => '12@'], true, $t)['kuerzer'] === ['k.sperre', 'k.zaehler'], 'beide zusammen gehen');
    // Zurücknehmen nimmt mit, was davon abhängt und sonst zu kurz wäre, und nur das
    $leer = static fn() => $env->db->store(Fristen::SCHLUESSEL, '{}'); $leer();
    $z = [zeile('k.doku', null), zeile('k.besuch', null, ['nicht_kuerzer_als' => ['k.doku']])];
    $beide = fn() => $f->speichern($z, ['k.doku' => '30', 'k.besuch' => '90'], ['k.doku' => '0@', 'k.besuch' => '0@'], true, $t);
    $beide(); check($f->zuruecknehmen($z, 'k.doku', $t + 5) === ['k.doku', 'k.besuch'] && array_column($f->werte(), 'wert', null) === [0, 0], 'der Besuch nähme seine Dokumentation mit: ' . json_encode($f->werte()));
    $leer(); $beide(); $f->speichern($z, ['k.doku' => '60'], ['k.doku' => '30@' . ($t + TAG)], true, $t + 3600);
    check(array_column($f->werte(), 'ab') === [$t + TAG + 3600, $t + TAG + 3600], 'beginnt die Dokumentation neu zu warten, wartet der Besuch mit: ' . json_encode($f->werte()));
    $leer(); $beide(); check($f->zuruecknehmen($z, 'k.besuch', $t + 5) === ['k.besuch'] && $f->werte()['k.doku']['wert'] === 30, 'andersherum bleibt das Kürzen der Dokumentation');
    $env->db->store(Fristen::SCHLUESSEL, '{"kal'); abgelehnt(fn() => $f->speichern($z, ['k.sperre' => '730'], ['k.sperre' => '365@'], true, $t), 500, 'unlesbar: nichts überschreiben'); check($env->db->setting(Fristen::SCHLUESSEL) === '{"kal' && $f->paket() === null, 'bleibt stehen');
}

function test_verteilen(): void {
    [$env, $con] = con_env(['fristen' => ['stand' => '', 'ruht' => false]]); $f = new Fristen($env->db); $ruhen = $env->db->directory . '/' . Fristen::RUHEN;
    $f->nachholen($con); check(anfragen_v($env) === [] && !$f->ausstehend($con), 'nie etwas eingestellt: kein Auftrag');
    werte($env, ['kalender.a' => 30]); touch($ruhen); check(!$f->verteilen($con) && anfragen_v($env) === [], 'ruht: nichts verteilen');
    $f->gelten($con); $a = anfragen_v($env); $d = json_decode((string)file_get_contents($a[0]), true);
    check(!is_file($ruhen) && count($a) === 1 && $d['action'] === 'fristen' && $d['daten']['werte'] === ['kalender.a' => ['wert' => 30, 'ab' => 0, 'vorher' => null]], 'bestätigt: verteilt ' . json_encode($d));
    array_map('unlink', $a); $s = json_decode((string)file_get_contents(Connections::$state . '/status.json'), true);
    $stand = static fn(?array $x) => file_put_contents(Connections::$state . '/status.json', json_encode(['fristen' => $x] + $s));
    $stand(['stand' => $f->paket()['stand'], 'ruht' => false]); check(!$f->ausstehend(new Connections($env->db)), 'angekommen');
    $stand(null); $c = new Connections($env->db); check($f->ausstehend($c) && !$f->verteilen($c) && $env->db->setting('fristen.ausstehend') === '1' && anfragen_v($env) === [], 'zu alter Dienst: bleibt ausstehend');
    $stand(['stand' => 'x', 'ruht' => false]); $c = new Connections($env->db); $t = time(); $f->nachholen($c, $t); $f->nachholen($c, $t + 60); check(count(anfragen_v($env)) === 1, 'nachgeholt, höchstens alle zehn Minuten');
}

function test_zurueckgespielte_basis(): void {
    // Die zurückgespielte Basis kennt nur ältere Werte, die Module haben beim Verbindungsdienst schon 365 Tage: Was die Seite zeigt, gilt nach der Bestätigung weiter.
    [$env, $con] = con_env(['fristen' => ['stand' => str_repeat('a', 32), 'ruht' => true]]); $f = new Fristen($env->db);
    touch($env->db->directory . '/' . Fristen::RUHEN);
    $zeilen = [zeile('kalender.a', 365), zeile('kalender.b', null), zeile('kalender.fest', 9, ['fest' => 'Grund']), zeile('basis.notruf', 30)];
    check($f->fremd($con) && $f->gelten($con, $zeilen), 'bestätigt');
    $d = json_decode((string)file_get_contents(anfragen_v($env)[0]), true)['daten']['werte'];
    check(array_map(static fn(array $x): int => $x['wert'], $d) === ['kalender.a' => 365, 'kalender.b' => 0], 'Gezeigtes bleibt: ' . json_encode($d));
    // Nie etwas eingestellt, Dienst beim Bestätigen belegt: wird nachgeholt, sonst löschte nie wieder etwas
    [$env, $con] = con_env(['fristen' => ['stand' => '', 'ruht' => true]]); $f = new Fristen($env->db);
    check(!$f->ausstehend($con), 'ohne Bestätigung nichts überschreiben');
    $env->db->store('fristen.ausstehend', '1'); $f->nachholen($con); check(count(anfragen_v($env)) === 1, 'Bestätigung nachgeholt');
}

function test_verarbeitungsverzeichnis(): void {
    // Wortlaut und Reihenfolge wie vor den zentralen Löschfristen, sonst stünden geprüfte Einträge nach dem Update wieder auf „nicht geprüft“
    [$env] = con_env(); foreach (['hausbesuche', 'kontaktliste'] as $d) touch($env->config->dataDir . "/$d.sqlite");
    $v = (new Overview($env->db, $env->users, $env->modules, config: $env->config))->verarbeitungen(); $ist = static fn(string $id): array => $v->eintrag($id)['auto_fristen'];
    check($ist('basis-konten') === ['Änderungsprotokoll (Anmeldungen, Rechte): älteste ab 1 MB', 'Protokoll der Mitarbeiterkarten (wer wann an welchem PC): 7 Tage'], json_encode($ist('basis-konten'), JSON_UNESCAPED_UNICODE));
    check($ist('basis-verzeichnis') === ['Patientenverzeichnis und feste Nummern: wird nicht von selbst gelöscht', 'Erledigte Punkte „Für den nächsten Kontakt“: 90 Tage'], json_encode($ist('basis-verzeichnis'), JSON_UNESCAPED_UNICODE));
    check($ist('basis-hausbesuche') === ['Erledigte Hausbesuche: 90 Tage', 'Ausdrucke für Hausbesuche (Medikationsplan, Impfungen), ohne Hausbesuch: 12 Monate', 'Ersetzte Ausdrucke für Hausbesuche: 14 Tage', 'Ausdrucke für Hausbesuche ohne Patienten: 14 Tage',
        'Dokumentation der Hausbesuche, sobald sie in der Akte steht (sonst nie): 30 Tage'], json_encode($ist('basis-hausbesuche'), JSON_UNESCAPED_UNICODE));
}

function test_seite(): void {
    [$env, $con] = con_env(['fristen' => ['stand' => '', 'ruht' => false]]);
    Overview::$state = $env->dir . '/ueberblick'; mkdir(Overview::$state); Backup::$state = $env->dir . '/sicherung'; mkdir(Backup::$state);
    $GLOBALS['platte'] = Overview::$platte; Overview::$platte = ['frei' => 30.0 * 1073741824, 'gesamt' => 200.0 * 1073741824];
    $a = zeile('beispiel.verlauf', 30, ['was' => 'Verlauf <b>', 'hinweis' => 'mindestens 7 Tage', 'zahlen' => ['anzahl' => 500, 'bytes' => 300 * 1048576, 'je_tag' => 10 * 1048576, 'alter' => 30, 'weg' => ['7' => 128]]]);
    $alle = ['zeit' => time(), 'fehler' => '', 'items' => [], 'auskunft' => ['fristen' => [$a, zeile('beispiel.neu', 14, ['was' => 'Neues']), zeile('beispiel.fest', 365, ['was' => 'Belege', 'nach' => '1 Jahr', 'fest' => 'gesetzlich vorgeschrieben']), zeile('beispiel.wie', 30, ['was' => 'Anhang', 'nach' => '30 Tage', 'wie' => 'beispiel.verlauf']),
        zeile('fremd.x', 30, ['was' => 'Fremde Kennung', 'nach' => '30 Tage'])]]];
    foreach ($env->modules->all() as $id => $m) if (!empty($m['setup']['overview'])) file_put_contents(Overview::$state . "/$id.json", json_encode($id === 'beispiel' ? $alle : ['zeit' => time(), 'items' => [], 'auskunft' => []]));
    [$b] = admin_browser($env); $b->web = fn() => $b->defaultWeb(null, null, $con, new Backup($env->db, $env->modules), null); $u = '/verwaltung/uebersichten';
    $h = $b->get($u)->body;
    check(str_contains($h, 'name="frist[beispiel.verlauf]"') && str_contains($h, 'Verlauf &lt;b&gt;') && str_contains($h, 'belegt etwa 300 MB · bei dieser Wahl etwa 300 MB') && str_contains($h, 'name="vorher[beispiel.verlauf]" value="30@"'), 'einstellbare Zeile');
    check(!str_contains($h, 'frist[beispiel.fest]') && !str_contains($h, 'frist[beispiel.wie]') && !str_contains($h, 'fremd.x') && str_contains($h, 'gesetzlich vorgeschrieben') && str_contains($h, 'wie „Verlauf &lt;b&gt;“') && str_contains($h, 'name="frist[basis.kartenprotokoll]"'), 'feste Fristen mit Grund, fremde Kennung nicht einstellbar');
    check(str_contains($h, 'bleibt in älteren Datensicherungen') && substr_count($h, 'class="primary"') === 1 && !str_contains($h, ' style='), 'ein grüner Knopf');
    $post = static fn(array $neu, array $mehr = []) => $b->post($u, ['aktion' => 'fristen', 'frist' => $neu, 'vorher' => ['beispiel.verlauf' => '30@', 'beispiel.neu' => '14@']] + $mehr);
    $r = $post(['beispiel.verlauf' => '7', 'beispiel.neu' => '60']);
    check($r->status === 200 && str_contains($r->body, 'Wirklich kürzen?') && str_contains($r->body, 'Etwa 128 Einträge, die älter als 7 Tage sind.') && str_contains($r->body, 'name="bestaetigt"') && $env->db->setting(Fristen::SCHLUESSEL) === null, 'Rückfrage, nichts gespeichert');
    check(str_contains($post(['beispiel.neu' => '7'])->body, 'Wie viel das ist, ist noch nicht bekannt'), 'unbekannte Zahl ist keine Null');
    $r = $post(['beispiel.verlauf' => '7', 'beispiel.neu' => '60'], ['bestaetigt' => '1']); $h = $b->get($u)->body;
    check($r->status === 303 && str_contains($h, 'Längere Fristen gelten gleich, kürzere ab morgen') && str_contains($h, 'Ab morgen, ') && str_contains($h, ': 7 Tage, bis dahin 30 Tage') && count(anfragen_v($env)) === 1, 'gespeichert und verteilt');
    check($post(['beispiel.verlauf' => '7', 'beispiel.neu' => '60'], ['bestaetigt' => '1'])->status === 303 && count(anfragen_v($env)) === 1, 'Doppelklick: kein zweiter Auftrag');
    $r = $post(['beispiel.neu' => '90']); check($r->status === 409 && str_contains($r->body, 'an anderer Stelle geändert'), 'zweites Fenster: ' . $r->status);
    check($b->post($u, ['aktion' => 'fristen', 'frist' => ['beispiel.neu' => ['x']], 'vorher' => ['beispiel.neu' => ['x']]])->status === 303, 'verschachtelte Felder stören nicht');
    $b->post($u, ['aktion' => 'fristen-zurueck', 'kennung' => 'beispiel.verlauf']); check(str_contains($b->get($u)->body, 'Zurückgenommen.') && (new Fristen($env->db))->werte()['beispiel.verlauf']['wert'] === 30, 'zurückgenommen');
    $log = (string)file_get_contents($env->db->directory . '/audit.log'); check(str_contains($log, 'loeschfrist') && str_contains($log, 'beispiel.verlauf 7'), 'Protokoll');
    // Unbegrenzt: Hinweis und wann der Platz knapp wird; grün rechnet der Server wie core.js
    $b->post($u, ['aktion' => 'fristen', 'frist' => ['beispiel.verlauf' => '0'], 'vorher' => ['beispiel.verlauf' => '30@0']]); $h = $b->get($u)->body;
    check(str_contains($h, 'je Jahr etwa 3,6 GB mehr') && preg_match('/wird der Platz auf dem Server etwa im \S+ 20\d\d knapp/u', $h) === 1 && str_contains($h, '<small class="fr-info fr-nie">'), 'unbegrenzt wächst');
    touch($ruhen = $env->db->directory . '/' . Fristen::RUHEN); $h = $b->get($u)->body; check(str_contains($h, 'Gerade wird nichts von selbst gelöscht') && str_contains($b->get('/verwaltung/einrichtung')->body, 'Löschfristen ruhen'), 'ruht wird gesagt');
    check($b->post($u, ['aktion' => 'fristen-gelten'])->status === 303 && !is_file($ruhen), 'gelten wieder');
    $env->db->store(Fristen::SCHLUESSEL, '{kaputt'); $h = $b->get($u)->body; check(str_contains($h, 'nicht lesbar') && !str_contains($h, '<select name="frist'), 'unlesbar: nichts einstellbar');
    Overview::$platte = $GLOBALS['platte'];
}

run_tests();
