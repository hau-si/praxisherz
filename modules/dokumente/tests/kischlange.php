<?php
declare(strict_types=1);
// Modul Dokumente: Der KI-Rechner ist aus. Dokumente und E-Mails liegen sofort offen da, warten in der Schlange der Basis (hier ein Ordner,
// der KI-Dienst ist nachgestellt) und bekommen die Angaben der KI später, ohne Eingetragenes zu überschreiben. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
use PraxisherzDokumente\{Ansicht, Dokumente, Ki, MailAnsicht, Mailarchiv, Speicher, Verarbeitung};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
foreach (['/usr/bin/gs', '/usr/bin/qpdf'] as $p) if (!is_executable($p)) { echo "dokumente: KI-Warteschlange übersprungen ($p fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-kis-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ki'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['ki' => ['ausgang' => "$dir/ki", 'anbieter' => [['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'modell' => 'm', 'modell_ton' => '', 'bereit' => true]]]]));
Speicher::$data = "$dir/daten";
/** Neues Modulobjekt = neuer Lauf des Dienstes bzw. neue Seite (liest den Stand der Schlange frisch). */
$neu = function () use ($dir): PraxisherzModul {
    return $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_CSRF' => str_repeat('b', 64)], "$dir/verbindungen", "$dir/schluessel");
};
$stand = static fn(string $grund) => file_put_contents("$dir/ki/schlange.stand", json_encode(['zeit' => time(), 'anbieter' => ['a1b2c3d4' => ['grund' => $grund, 'ab' => 0]]]));
$auftraege = static fn(): array => glob("$dir/ki/w-*.json") ?: [];
/** Der KI-Dienst der Basis arbeitet alles ab, was liegt. */
$dienst = static function (callable $antwort) use ($auftraege): int {
    foreach ($auftraege() as $f) {
        $a = json_decode((string)file_get_contents($f), true);
        try { $e = ['stand' => 'fertig', 'text' => json_encode($antwort($a), JSON_UNESCAPED_UNICODE)]; } catch (RuntimeException $x) { $e = ['stand' => 'fehler', 'meldung' => $x->getMessage()]; }
        unlink($f);
        file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode($e));
    }
    return 0;
};
$dok = static function (string $text): int {
    $id = Dokumente::anlegen('upload', dk_text_pdf([[$text]]), 'brief.pdf');
    Dokumente::setzen($id, ['status' => 'lesen', 'text' => $text]);
    return $id;
};
$ki = ['art' => 'facharzt', 'absender' => 'Praxis Muster', 'kurz' => 'Kardiologie', 'datum' => '2026-12-05', 'betreff' => 'Kontrolle', 'patient' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'],
    'zusammenfassung' => 'Echo normal.', 'dringend' => false, 'dringend_grund' => '', 'sicher' => ['patient' => 'niedrig', 'datum' => 'hoch', 'absender' => 'niedrig']];

$k = $neu();
Ki::speichern($k, ['anbieter' => 'a1b2c3d4']);
$stand('beschaeftigt');
[$a, $b, $c, $d] = [$dok('Brief A'), $dok('Brief B'), $dok('Brief C'), $dok('Brief D')];
$k = $neu();
check(Ki::lauf($k) === [0, 0, true] && count($auftraege()) === 4 && Dokumente::eins($a)['status'] === 'lesen' && (int)Dokumente::eins($a)['ki_versuche'] === 0, 'KI beschäftigt: kurz „wird gelesen“');
check(Ki::lauf($k) === [0, 0, true] && count($auftraege()) === 4, 'nichts doppelt');
// Rechner aus: sofort offen, ruhiger Vermerk, kein Fehlversuch
$stand('aus');
$k = $neu();
Ki::lauf($k);
$x = Dokumente::eins($a);
check($x['status'] === 'offen' && $x['ki_stand'] === 'wartet' && $x['ki_fehler'] === '' && (int)$x['ki_versuche'] === 0, 'ohne KI gleich benutzbar');
Ansicht::$r = ['eingang' => true, 'vidieren' => true, 'fax' => false, 'admin' => true];
Ansicht::$csrf = str_repeat('b', 64);
Ansicht::$login = 'anna';
$s = Ansicht::eingang('', ['id' => (string)$a], [], $k, 'eingang');
check(str_contains($s, 'KI folgt, sobald der KI-Rechner an ist.') && str_contains($s, "KI\u{a0}folgt</small>") && !str_contains($s, 'value="neu-lesen"') && !str_contains($s, 'Die KI liest das Dokument gerade'), 'ruhiger Vermerk am Dokument');
// Inzwischen arbeitet die Anmeldung: B teilweise von Hand, C erledigt, D beim Arzt
Dokumente::angabenSpeichern($b, ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt'], 'Anna Muster');
Dokumente::patientSpeichern($b, ['nachname' => 'Beispiel', 'vorname' => 'Berta', 'geburtsdatum' => '03.03.1938'], 'Anna Muster');
Dokumente::setzen($c, ['status' => 'erledigt', 'erledigt' => time()]);
Dokumente::setzen($d, ['status' => 'arzt']);
$k = $neu();
Ki::lauf($k);
check(count($auftraege()) === 3, 'Erledigtes wird aus der Schlange genommen');
// Tage später ist der Rechner wieder an
$dienst(fn() => $ki);
$stand('beschaeftigt');
$k = $neu();
check(Ki::lauf($k) === [3, 0, false], 'alle nachgeholt');
$x = Dokumente::eins($a);
check($x['status'] === 'offen' && $x['ki_stand'] === 'ok' && $x['absender'] === 'Praxis Muster' && $x['p_nachname'] === 'Mustermann', 'Angaben ergänzt');
$x = Dokumente::eins($b);
check($x['art'] === 'krankenhaus' && $x['absender'] === 'Klinikum Beispielstadt' && $x['p_nachname'] === 'Beispiel' && $x['p_stand'] === 'hand' && $x['zusammenfassung'] === 'Echo normal.' && $x['betreff'] === 'Kontrolle'
    && $x['datum'] === '2026-12-05', 'Eingetragenes bleibt, Leeres wird ergänzt');
check(Dokumente::kern($x)['sicher']['absender'] === '' && Dokumente::eins($d)['status'] === 'arzt' && Dokumente::eins($d)['absender'] === 'Praxis Muster', 'keine Warnung an Selbst-Eingetragenem; beim Arzt bleibt beim Arzt');
check(Dokumente::eins($c)['ki_stand'] === 'wartet' && Dokumente::eins($c)['absender'] === '', 'Erledigtes bleibt, wie es ist');
check((glob("$dir/ki/w-*") ?: []) === [] && (int)Speicher::pdo()->query("SELECT COUNT(*) FROM werte WHERE schluessel LIKE 'ki_vor:%'")->fetchColumn() === 1, 'nichts bleibt liegen (nur der Merker des Erledigten)');
check(Ki::lauf($k) === [0, 0, false], 'jedes nur einmal');
// Zu lange beschäftigt: ebenfalls offen
$e = $dok('Brief E');
$k = $neu();
Ki::lauf($k);
Dokumente::setzen($e, ['ki_zeit' => time() - Ki::SOFORT_OFFEN - 5]);
Ki::lauf($k);
check(Dokumente::eins($e)['status'] === 'offen' && Dokumente::eins($e)['ki_stand'] === 'wartet', 'nach zehn Minuten offen');
// Echte Fehler zählen, das Offene bleibt offen und wird später erneut versucht
$dienst(fn() => throw new RuntimeException('Modell fehlt.'));
check(Ki::lauf($k) === [0, 1, false] && Dokumente::eins($e)['ki_stand'] === 'wartet' && (int)Dokumente::eins($e)['ki_versuche'] === 1 && Ki::lauf($k) === [0, 0, false], 'Fehlversuch mit Pause');
foreach ([400, 800] as $n) { Ki::lauf($k, time() + $n); $dienst(fn() => throw new RuntimeException('Modell fehlt.')); Ki::lauf($k, time() + $n); }
check(Dokumente::eins($e)['ki_stand'] === 'fehler' && (int)Dokumente::eins($e)['ki_versuche'] === 3 && Dokumente::eins($e)['status'] === 'offen', 'nach drei echten Fehlern Schluss');

// E-Mails: Der Dienst ordnet später ein, der Knopf wartet nicht auf einen ausgeschalteten Rechner
$m = Mailarchiv::aufnehmen(['von' => 'max@example.org', 'name' => 'Max Mustermann', 'betreff' => 'Frage', 'text' => 'Ich brauche einen Termin.', 'kennung' => '20261221_090000_mail-0123456789ab', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], time());
check($m > 0, 'E-Mail im Archiv');
$stand('aus');
$k = $neu();
$start = microtime(true);
check(Mailarchiv::einordnen($k, $m, Ki::ZEIT) === false && microtime(true) - $start < 2 && Dokumente::eins($m)['ki_stand'] === 'wartet' && count(glob("$dir/ki/w-*.vor") ?: []) === 1, 'Knopf: kommt nach');
check(Mailarchiv::kiLauf($k) === [0, 0, true] && count($auftraege()) === 1, 'Dienst wartet mit');
$s = MailAnsicht::seite('', ['id' => (string)$m], [], $k);
check(str_contains($s, 'KI folgt, sobald der KI-Rechner an ist.') && !str_contains($s, 'value="mail-ki"'), 'Vermerk statt Knopf');
Dokumente::setzen($m, ['ki_versuche' => 9, 'eingang' => time() - 20 * 86400]);
$dienst(fn() => ['art' => 'patient', 'tags' => ['Termin'], 'dringend' => false, 'zusammenfassung' => 'Bittet um einen Termin.', 'ordner' => '', 'antworten' => []]);
check(Mailarchiv::kiLauf($k) === [1, 0, false] && Dokumente::eins($m)['zusammenfassung'] === 'Bittet um einen Termin.', 'auch eine ältere E-Mail wird nachgeholt');
// Eingetragen, bevor die KI überhaupt gefragt wurde: während der Aufbereitung, gleich danach, an einer frischen E-Mail
$stand('beschaeftigt');
$k = $neu();
[$n1, $n2, $n3] = [Dokumente::anlegen('upload', dk_text_pdf([['Brief G mit etwas mehr Text']]), 'g.pdf'), Dokumente::anlegen('upload', dk_text_pdf([['Brief H mit etwas mehr Text']]), 'h.pdf'), Dokumente::anlegen('upload', dk_text_pdf([['Brief I mit etwas mehr Text']]), 'i.pdf')];
$hand = ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt', 'zusammenfassung' => 'von Hand'];
Dokumente::angabenSpeichern($n1, $hand, 'Anna Muster');
foreach ([$n1, $n2, $n3] as $x) Verarbeitung::aufbereiten($x);
check(Dokumente::eins($n2)['status'] === 'lesen', 'wartet auf die KI');
Dokumente::angabenSpeichern($n2, $hand, 'Anna Muster');
Dokumente::patientSpeichern($n3, ['nachname' => 'Beispiel', 'vorname' => 'Berta', 'geburtsdatum' => '03.03.1938'], 'Anna Muster');
Dokumente::patientSpeichern($n3, [], 'Anna Muster');
$m2 = Mailarchiv::aufnehmen(['von' => 'erika@example.org', 'name' => 'Erika Muster', 'betreff' => 'Frage', 'text' => 'Bitte um Rückruf.', 'kennung' => '20261221_090000_mail-0123456789ac'], time());
Dokumente::setzen($m2, ['zusammenfassung' => 'von Hand']);
Ki::lauf($k);
Mailarchiv::kiLauf($k);
$dienst(fn($a) => str_contains($a['text'], 'Rückruf') ? ['art' => 'patient', 'tags' => ['Rückruf'], 'dringend' => false, 'zusammenfassung' => 'Bittet um Rückruf.', 'ordner' => '', 'antworten' => []] : $ki);
check(Ki::lauf($k) === [3, 0, false] && Mailarchiv::kiLauf($k) === [1, 0, false], 'gelesen');
foreach ([$n1, $n2] as $n => $i) {
    $x = Dokumente::eins($i);
    check([$x['art'], $x['absender'], $x['zusammenfassung'], $x['datum']] === ['krankenhaus', 'Klinikum Beispielstadt', 'von Hand', '2026-12-05'], ['während der Aufbereitung', 'vor dem ersten Lauf'][$n] . ' Eingetragenes bleibt');
}
check(Dokumente::eins($n3)['absender'] === 'Praxis Muster' && Dokumente::eins($n3)['p_nachname'] === 'Mustermann', 'wieder Geleertes füllt die KI');
check(Dokumente::eins($m2)['zusammenfassung'] === 'von Hand' && Mailarchiv::mail(Dokumente::eins($m2))['tags'] === ['Rückruf'], 'E-Mail: Eingetragenes bleibt, der Rest kommt dazu');

// Zusammenfassung selbst geschrieben, während die KI noch aussteht: Ihr später Text überschreibt sie nie, liegt aber zum Wiederherstellen bereit
$stand('aus');
$k = $neu();
$z1 = $dok('Brief K mit etwas mehr Text');
Ki::lauf($k);
Dokumente::zusammenfassungSpeichern($z1, 'Selbst geschrieben.', 'Anna Muster');
$m3 = Mailarchiv::aufnehmen(['von' => 'erika@example.org', 'name' => 'Erika Muster', 'betreff' => 'Noch eine Frage', 'text' => 'Bitte um Rückruf am Abend.', 'kennung' => '20261221_090000_mail-0123456789ad'], time());
Mailarchiv::kiLauf($k);
Dokumente::zusammenfassungSpeichern($m3, 'Selbst notiert.', 'Anna Muster');
$antwort = fn($a) => str_contains($a['text'], 'Rückruf') ? ['art' => 'patient', 'tags' => ['Rückruf'], 'dringend' => false, 'zusammenfassung' => 'Bittet um Rückruf.', 'ordner' => '', 'antworten' => []] : $ki;
$dienst($antwort);
$k = $neu();
Ki::lauf($k);
Mailarchiv::kiLauf($k);
foreach ([[$z1, 'Selbst geschrieben.', 'Echo normal.'], [$m3, 'Selbst notiert.', 'Bittet um Rückruf.']] as [$i, $eigen, $kiText]) {
    $x = Dokumente::eins($i);
    check([$x['ki_stand'], $x['zusammenfassung'], $x['zus_ki'], $x['zus_von']] === ['ok', $eigen, $kiText, 'Anna Muster'], 'später Text der KI überschreibt nichts: ' . json_encode([$x['zusammenfassung'], $x['zus_ki']], JSON_UNESCAPED_UNICODE));
}
// Auch „Neu lesen lassen“ (gemerkter Stand danach) nimmt den eigenen Text nicht weg
Dokumente::setzen($z1, ['status' => 'lesen', 'ki_versuche' => 0, 'ki_zeit' => 0, 'ki_stand' => '', 'ki_fehler' => '']);
Ki::vorherWeg($z1);
Ki::vorherMerken(Dokumente::eins($z1));
Ki::lauf($k);
$dienst($antwort);
Ki::lauf($k = $neu());
$x = Dokumente::eins($z1);
check($x['ki_stand'] === 'ok' && $x['zusammenfassung'] === 'Selbst geschrieben.' && $x['zus_ki'] === 'Echo normal.', 'neu gelesen: eigener Text bleibt');
Dokumente::zusammenfassungSpeichern($z1, null, 'Anna Muster');
check(Dokumente::eins($z1)['zusammenfassung'] === 'Echo normal.' && Dokumente::eins($z1)['zus_von'] === '', 'Text der KI wiederhergestellt');

// Rückstau: Mehr Dokumente, als zugleich in die Schlange dürfen – trotzdem liegen alle sofort offen da
$stand('aus');
$k = $neu();
$viele = [];
$pdo = Speicher::pdo();
$pdo->exec("CREATE TEMP TABLE vorlage AS SELECT * FROM dokumente WHERE id = $a");
$pdo->exec("UPDATE vorlage SET status = 'lesen', ki_stand = '', ki_zeit = 0, ki_versuche = 0, absender = '', art = '', betreff = '', zusammenfassung = '', p_stand = '', p_nachname = '', p_vorname = '', p_geb = '', datum = ''");
for ($i = 0; $i < Ki::JE_LAUF + 30; $i++) {
    $pdo->exec("UPDATE vorlage SET id = (SELECT MAX(id) + 1 FROM dokumente), text = 'Brief Nr. $i', datei = 'rueckstau-$i.pdf'");
    $pdo->exec('INSERT INTO dokumente SELECT * FROM vorlage');
    $viele[] = (int)$pdo->lastInsertId();
}
$letztes = end($viele);
Dokumente::angabenSpeichern($letztes, $hand, 'Anna Muster');
check(Ki::lauf($k)[2] === true && count($auftraege()) === Ki::JE_LAUF, 'höchstens ' . Ki::JE_LAUF . ' in der Schlange');
check((int)$pdo->query("SELECT COUNT(*) FROM dokumente WHERE status = 'lesen'")->fetchColumn() === 0 && Dokumente::eins($letztes)['ki_stand'] === 'wartet', 'alle offen und benutzbar');
$dienst(fn() => $ki);
$stand('beschaeftigt');
$k = $neu();
check(Ki::lauf($k)[0] === Ki::JE_LAUF, 'erste hundert');
Ki::lauf($k);
$dienst(fn() => $ki);
check(Ki::lauf($k) === [30, 0, false] && Dokumente::eins($letztes)['absender'] === 'Klinikum Beispielstadt' && Dokumente::eins($letztes)['datum'] === '2026-12-05', 'der Rest folgt, Eingetragenes bleibt');
// Bei bloß beschäftigter KI ebenfalls nach zehn Minuten, auch wenn noch nichts in der Schlange liegt
$g = $dok('Brief J');
Ki::lauf($k, time() + Ki::SOFORT_OFFEN + 5);
check(Dokumente::eins($g)['status'] === 'offen', 'nach zehn Minuten offen, auch ohne Auftrag');
Dokumente::setzen($g, ['status' => 'erledigt']);
// KI ausgeschaltet: nichts mehr in der Schlange
$f = $dok('Brief F');
Ki::lauf($k);
check(count($auftraege()) === 1, 'wartet');
Ki::speichern($k, ['anbieter' => '']);
check($auftraege() === [] && Dokumente::eins($f)['status'] === 'offen' && Dokumente::eins($f)['ki_stand'] === '', 'KI aus: Schlange leer, Dokument offen');

// Ersatz bei Ausfall (22.12.2026): extern nur mit Zustimmung und nie mit „Nur KI im Praxisnetz“
$v = json_decode((string)file_get_contents("$dir/verbindungen/dokumente.json"), true);
$v['ki']['anbieter'][0]['ersatz'] = ['id' => '0a0a0a0a', 'name' => 'Wolke', 'extern' => true];
$v['ki']['anbieter'][] = ['id' => '0a0a0a0a', 'name' => 'Wolke', 'art' => 'openai', 'extern' => true, 'modell' => 'gpt-4.1', 'modell_ton' => '', 'bereit' => true];
file_put_contents("$dir/verbindungen/dokumente.json", json_encode($v));
file_put_contents("$dir/ki/schlange.stand", json_encode(['zeit' => time(), 'anbieter' => ['a1b2c3d4' => ['grund' => 'aus', 'ab' => 0, 'seit' => time() - 900, 'ersatz' => '0a0a0a0a']]]));
$k = $neu();
$m = Ki::speichern($k, ['anbieter' => 'a1b2c3d4', 'modell' => 'eigenes']);
check(str_contains($m, 'solange Ihre Zustimmung fehlt') && Ki::an($k) && Ki::ersatz($k) === false && Ki::ruht($k) && str_contains(Ki::ersatzHinweis($k), '„Wolke“ ist als Ersatz'), "ohne Zustimmung kein externer Ersatz: $m");
$g = $dok('Brief G');
Ki::lauf($k);
check(json_decode((string)file_get_contents($auftraege()[0]), true)['ersatz'] === false, 'Auftrag verbietet den Ersatz');
Ki::speichern($k, ['anbieter' => 'a1b2c3d4', 'modell' => 'eigenes', 'datenschutz' => '1']);
check(Ki::ersatz($k) === false, 'der allgemeine Haken stimmt dem Ersatz nicht zu');
$mit = ['anbieter' => 'a1b2c3d4', 'modell' => 'eigenes', 'ersatz_ja' => ['0a0a0a0a']];
Ki::speichern($k, $mit);
$k = $neu();
$ja = ['anbieter' => '0a0a0a0a', 'extern' => true, 'modell' => ''];
check(Ki::ersatz($k) === $ja && !Ki::ruht($k) && Ki::ersatzHinweis($k) === '' && Ki::laden()['ersatz_ja']['0a0a0a0a']['anbieter'] === 'Wolke' && Ki::laden()['zugestimmt'] === null, 'mit Zustimmung');
Ki::lauf($k);
check(count($auftraege()) === 1 && json_decode((string)file_get_contents($auftraege()[0]), true)['ersatz'] === $ja, 'Auftrag erlaubt den Ersatz, ohne das eigene Modell');
Ki::speichern($k, $mit);
check(Ki::ersatz($k) === $ja && count($auftraege()) === 1, 'Zustimmung und Wartendes bleiben');
Ki::speichern($k, $mit + ['nur_lokal' => '1']);
check($auftraege() === [], 'Wartendes darf ab sofort nicht mehr zum externen Ersatz');
Ki::lauf($k);
check(count($auftraege()) === 1 && json_decode((string)file_get_contents($auftraege()[0]), true)['ersatz'] === false && Dokumente::eins($g)['ki_stand'] === 'wartet', 'neu angelegt, ohne Ersatz');
check(Ki::ersatz($k) === false && Ki::an($k) && str_contains(Ki::ersatzHinweis($k), 'außerhalb der Praxis'), '„Nur KI im Praxisnetz“ schließt den externen Ersatz aus');
Ki::speichern($k, $mit);
check(Ki::ersatz($k) === $ja, 'wieder erlaubt');
Ki::speichern($k, ['anbieter' => 'a1b2c3d4', 'modell' => 'eigenes']);
check(Ki::ersatz($k) === false && Ki::laden()['ersatz_ja'] === [], 'Haken weg: Zustimmung zurückgenommen');
// Der Vermerk nennt immer den richtigen Anbieter: Zustimmung zum Ersatz und zum gewählten Anbieter stehen getrennt
Ki::speichern($k, $mit);
$fehler = '';
try { Ki::speichern($k, ['anbieter' => '0a0a0a0a', 'ersatz_ja' => ['0a0a0a0a']]); } catch (InvalidArgumentException $x) { $fehler = $x->getMessage(); }
check(str_contains($fehler, 'externer Dienst') && Ki::laden()['anbieter'] === 'a1b2c3d4', 'als Hauptanbieter braucht er eine eigene Zustimmung');
Ki::speichern($k, ['anbieter' => '0a0a0a0a', 'datenschutz' => '1']);
check(Ki::laden()['zugestimmt']['anbieter_name'] === 'Wolke' && Ki::laden()['ersatz_ja'] === [], 'Vermerk');
Ki::speichern($k, ['anbieter' => '']);
check(Ki::ersatz($k) === null, 'KI aus');

echo "dokumente: KI-Warteschlange ok\n";
