<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Suche im KIM-Verzeichnis (core/php/KimSuche.php): Auftrag und Ergebnis zwischen Webinterface und root-Dienst. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{KimSuche, Problem};

function suche_env(bool $an = true): string {
    [$env] = con_env(['kim_suche' => $an]);
    KimSuche::$ordner = $env->dir . '/kimsuche';
    mkdir(KimSuche::$ordner, 0700);
    return KimSuche::$ordner;
}
/** Wie der Dienst: Auftrag abholen, Ergebnis hinlegen. */
function antwort(string $o, array $d): string {
    [$a] = glob("$o/auftrag-*.json");
    unlink($a);
    file_put_contents($z = str_replace('auftrag-', 'ergebnis-', $a), json_encode($d));
    return $z;
}
function wirft(callable $f, string $art, string $wort): bool {
    try { $f(); } catch (\Throwable $e) { return $e instanceof $art && str_contains($e->getMessage(), $wort); }
    return false;
}

function test_ablauf(): void {
    $o = suche_env();
    check(KimSuche::an(), 'eingerichtet');
    $s = new KimSuche('sitzung-1');
    $n = $s->starten(['name' => "  Praxis\n Beispiel ", 'ort' => 'Musterstadt']);
    [$a] = glob("$o/auftrag-*.json");
    check(preg_match('/^[0-9a-f]{32}$/D', $n) === 1 && preg_match('/^auftrag-[0-9a-f]{32}-' . $n . '\.json$/D', basename($a)) === 1 && (fileperms($a) & 0777) === 0600, 'Nummer und Datei nur für uns');
    check(json_decode(file_get_contents($a), true) === ['name' => 'Praxis Beispiel', 'ort' => 'Musterstadt', 'plz' => ''] && !str_contains($a, 'sitzung'), 'Auftrag');
    check($s->stand($n) === ['stand' => 'wartet', 'treffer' => [], 'mehr' => false, 'satz' => ''], 'wartet');
    $t = ['name' => 'Praxis Beispiel', 'strasse' => 'Musterweg 1', 'plz' => '12345', 'ort' => 'Musterstadt', 'art' => 'einrichtung', 'fach' => '', 'beruf' => '', 'kim' => [['adresse' => 'praxis@beispiel.kim.telematik', 'zusatz' => '']]];
    $e = antwort($o, ['zeit' => time(), 'stand' => 'laeuft']);
    check($s->stand($n)['stand'] === 'wartet', 'läuft');
    file_put_contents($e, json_encode(['zeit' => time(), 'stand' => 'fertig', 'treffer' => [$t, ['name' => 'kaputt'], 'x'], 'mehr' => true, 'satz' => 'Es gibt mehr.']));
    check($s->stand($n) === ['stand' => 'fertig', 'treffer' => [$t], 'mehr' => true, 'satz' => 'Es gibt mehr.'] && $s->stand($n)['stand'] === 'fertig', 'Treffer, auch beim zweiten Lesen');
    check((new KimSuche('sitzung-2'))->stand($n)['stand'] === 'fehler' && $s->stand('../x')['stand'] === 'fehler', 'nur die eigene Sitzung');
    file_put_contents($e, json_encode(['zeit' => time() - 300, 'stand' => 'fertig', 'treffer' => [$t]]));
    check($s->stand($n)['treffer'] === [] && !is_file($e), 'nach 5 Minuten weg');
}

function test_eingaben(): void {
    $o = suche_env();
    $s = new KimSuche('s');
    foreach ([[['name' => 'ab'], '3 Zeichen'], [[], '3 Zeichen'], [['name' => ['x']], '3 Zeichen'], [['plz' => '123'], '3 Zeichen'], [['name' => 'Beispiel', 'plz' => '12a'], 'Postleitzahl'], [['kim' => 'a@example.org'], 'KIM-Adresse']] as [$f, $wort])
        check(wirft(fn() => $s->starten($f), \InvalidArgumentException::class, $wort), $wort);
    $s->starten(['kim' => ' Praxis@Beispiel.kim.telematik ']);
    check(json_decode(file_get_contents(glob("$o/auftrag-*.json")[0]), true) === ['kim' => 'praxis@beispiel.kim.telematik'], 'Abgleich nach KIM-Adresse');
    for ($i = 1; $i < 20; $i++) $s->starten(['plz' => '12345']);
    check(wirft(fn() => $s->starten(['plz' => '12345']), Problem::class, 'zu viele'), 'Grenze');
}

function test_stoerungen(): void {
    $o = suche_env();
    $s = new KimSuche('s');
    $n = $s->starten(['name' => 'Beispiel']);
    touch(glob("$o/auftrag-*.json")[0], time() - KimSuche::WARTEN - 1);
    $r = $s->stand($n);
    check($r['stand'] === 'fehler' && str_contains($r['satz'], 'Installer') && glob("$o/*") === [], 'Dienst fehlt');
    $n = $s->starten(['name' => 'Beispiel']);
    antwort($o, ['zeit' => time() - KimSuche::LAEUFT, 'stand' => 'laeuft']);
    check(str_contains($s->stand($n)['satz'], 'unterbrochen'), 'abgebrochen');
    rmdir_leer($o);
    check(wirft(fn() => $s->starten(['name' => 'Beispiel']), Problem::class, 'Installer'), 'Ordner fehlt');
    suche_env(false);
    check(!KimSuche::an() && wirft(fn() => $s->starten(['name' => 'Beispiel']), \InvalidArgumentException::class, 'nicht eingerichtet'), 'ab Werk aus');
}
function rmdir_leer(string $o): void { array_map('unlink', glob("$o/*")); rmdir($o); }

run_tests();
