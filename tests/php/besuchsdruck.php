<?php
declare(strict_types=1);
// Ausdrucke aus T2med für den Hausbesuch (Drucker „Hausbesuch“): erkennen, ablegen, ordnen, Fristen, Seiten und Rechte. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Bereiche, Besuchsdruck, Hausbesuche, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$spool = tmpdir(); mkdir("$spool/dokumente"); mkdir("$spool/tasks"); Bereiche::$wurzel = $spool;
$ein = "$spool/dokumente";
$wirft = static function (callable $f, string $text): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "Meldung „{$text}“: " . $e->getMessage()); return; } check(false, "ohne Fehler: $text"); };
$pat = static fn(string $nr, string $vor, string $nach, string $geb): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburt' => $geb, 'anschrift' => "Hauptstr. 5\n12345 Musterstadt", 'tel' => [], 'email' => ''], 'patient', 'Test');
$max = $pat('4711', 'Max', 'Mustermann', '12.05.1950');
$eva = $pat('4712', 'Eva', 'Beispiel', '01.02.1940');
$lea = $pat('4720', 'Lea', 'Zwilling', '03.03.1990');
$mia = $pat('4721', 'Mia', 'Zwilling', '03.03.1990');
$uwe1 = $pat('4730', 'Uwe', 'Doppelt', '04.04.1944');
$uwe2 = $pat('4731', 'Uwe', 'Doppelt', '04.04.1944');
$anna = $pat('4740', 'Anna', 'Müller', '05.05.1955');
$ina = $pat('4750', 'Dr. Ina', 'Groß-Öhler', '06.06.1966');

// ---- Erkennen ----
$e = static fn(array|string $t, bool $ganz = true): array => Besuchsdruck::erkennen((array)$t, $ganz, strtotime('2026-12-03 14:00'));
$plan = "Medikationsplan\nfür: Max Mustermann          geb. am: 12.05.1950\nHausarztpraxis Beispiel\nausgedruckt am: 03.12.2026\nMusterstatin 20 mg  0-0-1";
check($e($plan) === ['grund' => '', 'vorschlag' => 0, 'rid' => $max, 'art' => 'plan', 'laut' => ''] || ($e($plan)['rid'] === $max && $e($plan)['art'] === 'plan' && $e($plan)['laut'] === ''), 'eindeutig: ' . json_encode($e($plan)));
$grund = static function (array $r, string $g, int $vorschlag, string $was): void { check($r['rid'] === 0 && $r['grund'] === $g && $r['vorschlag'] === $vorschlag, "$was: " . json_encode($r)); };
check($e("Impfübersicht\nMustermann, Max\n*12.05.1950\nTetanus 01.02.1940")['rid'] === $max, 'Impfdatum = Geburtstag einer anderen Patientin: Der Name entscheidet');
check($e("Impfübersicht\nMustermann, Max\n*12.05.1950")['art'] === 'impfung', 'Art Impfungen');
check($e("Laborblatt\nMustermann, Max\n12.05.1950")['art'] === 'sonstiges' && $e("Medikationsplan und Impfungen\nMustermann, Max 12.05.1950")['art'] === 'sonstiges', 'beides oder nichts: Sonstiges');
check($e("Medikationsplan\nFrau Dr. Ina Groß-Öhler\ngeb. 06.06.1966")['rid'] === $ina, 'Titel, Umlaute, Doppelname');
check($e("Medikationsplan\nMax\nMustermann\n12.05.1950")['rid'] === $max, 'Name auf zwei Zeilen');
$grund($e("Medikationsplan\nMax Mustermann\nMusterstatin"), 'kein', 0, 'nur der Name genügt nicht');
$grund($e("Medikationsplan\ngeb. 12.05.1950"), 'kein', 0, 'nur der Geburtstag genügt nicht');
$grund($e("Medikationsplan\nMax Mustermann\neins\nzwei\ndrei\nvier\n12.05.1950"), 'kein', 0, 'zu weit auseinander');
$grund($e("Medikationsplan\nMax Musterman geb. 12.05.1950"), 'kein', 0, 'kein ähnlicher Name');
$grund($e("Max Mustermann geb. 12.05.50"), 'kein', 0, 'nur vierstellige Jahre');
$grund($e($plan . "\nBeispiel, Eva   geb. 01.02.1940"), 'mehrere', 0, 'zwei Patienten auf einer Seite');
$grund($e([$plan, "Medikationsplan\nEva Beispiel geb. 01.02.1940"]), 'mehrere', 0, 'zwei Patienten auf zwei Seiten');
$grund($e($plan . "\nFremd, Paul   geb. 09.09.1939"), 'mehrere', 0, 'zweiter Patient, der nicht im Verzeichnis steht');
$grund($e($plan . "\nFremd, Paul   geb.: 09.09.39"), 'mehrere', 0, 'auch mit zweistelligem Jahr');
$grund($e($plan . "\nPatientennummer: 9999"), 'mehrere', 0, 'fremde Patientennummer');
check($e($plan . "\nPat.-Nr. 004711")['rid'] === $max && $e("Medikationsplan\nPatientennummer 4711\ngeb. 12.05.1950")['rid'] === $max, 'Patientennummer als zweites Merkmal');
$grund($e([$plan, 'noch ein Medikament']), 'seite', $max, 'Seite ohne Namen');
check($e([$plan . "\nSeite 1 von 2", "noch ein Medikament\nSeite 2 von 2"])['rid'] === $max, 'Folgeseite mit „Seite 2 von 2“');
$grund($e([$plan . "\nSeite 1 von 3", "noch ein Medikament\nSeite 2 von 3"]), 'seite', $max, 'es fehlt eine Seite');
$grund($e([$plan . "\nSeite 1 von 1", "noch ein Medikament\nSeite 1 von 1"]), 'seite', $max, 'zwei einzelne Ausdrucke in einem');
check($e("Medikationsplan\nLea Zwilling geb. 03.03.1990")['rid'] === $lea, 'Zwilling: Der Vorname unterscheidet');
$grund($e("Medikationsplan\nLea Zwilling geb. 03.03.1990\nMia Zwilling geb. 03.03.1990"), 'mehrere', 0, 'beide Zwillinge');
$grund($e("Medikationsplan\nUwe Doppelt geb. 04.04.1944"), 'unsicher', 0, 'gleicher Name und Geburtstag');
check($e("Medikationsplan\nUwe Doppelt geb. 04.04.1944\nPat.-Nr.: 4731")['rid'] === $uwe2, 'dann entscheidet die Patientennummer');
$grund($e("Medikationsplan\nAnna Müller-Beispiel geb. 05.05.1955"), 'unsicher', $anna, 'fremdes Wort am Bindestrich: nur Vorschlag');
// Noch jemand auf dem Blatt, auch ohne „geb.“, nicht im Verzeichnis oder anders geschrieben: nie still zuordnen
foreach (['*09.09.1939', '* 09.09.39', 'Geburtstag: 09.09.1939', 'Geb.-Tag 09.09.1939', 'Geburtsdat. 9.9.1939'] as $x) $grund($e("Medikationsplan\nMustermann, Max *12.05.1950\nMusterstatin\nFremd, Paul $x"), 'mehrere', 0, "fremder Geburtstag: $x");
$grund($e("Medikationsplan\nMustermann, Max *12.05.1950\nBeispil, Eva *01.02.1940"), 'mehrere', 0, 'im Verzeichnis anders geschrieben');
foreach (['Fremd, Paul 09.09.1939', 'Paul Fremd 09.09.1939', 'Paul Fremd (09.09.1939)', 'FREMD, PAUL, 9.9.39', "Fremd, Paul\n09.09.1939", 'Stanke, Impke 09.09.1939'] as $x) $grund($e("Medikationsplan\nMax Mustermann 12.05.1950\nMusterstatin\n$x\nMusterprazol"), 'unsicher', $max, "Name mit Datum ohne Beschriftung: $x");
$grund($e(["Medikationsplan\nMustermann, Max 12.05.1950\nSeite 1 von 2", "Fremd, Paul 09.09.1939\nSeite 2 von 2"]), 'unsicher', $max, 'Folgeseite eines anderen');
foreach (['Tetanus, Diphtherie 02.05.1994', 'Grippe Influvac 14.10.2015', 'Letzte Änderung 03.04.2025', 'Praxis Beispiel 03.12.2026', 'Nächste Kontrolle 05.01.2027', 'Polio-Impfung Probevac 01.01.1960', 'Mustermann, Max 12.05.50', '01.02.1940 Tetanus'] as $x) check($e("Impfübersicht\nMustermann, Max\n$x\n*12.05.1950")['rid'] === $max, "kein Name: $x");
$grund($e("Impfübersicht Familie\nLea Zwilling geb. 03.03.1990 Pat.-Nr. 4720\nMia Zwilling geb. 03.03.1990"), 'mehrere', 0, 'Zwillinge, nur eine Nummer');
$grund($e(["Impfübersicht\nLea Zwilling geb. 03.03.1990 Pat.-Nr. 4720\nSeite 1 von 2", "Mia Zwilling geb. 03.03.1990\nSeite 2 von 2"]), 'mehrere', 0, 'Zwillinge auf zwei Seiten');
$otto = $pat('', 'Otto', 'Ohnenummer', '07.07.1937');
$grund($e("Medikationsplan\nOtto Ohnenummer geb. 07.07.1937\nPat.-Nr. 815"), 'unsicher', $otto, 'Nummer fehlt nur im Verzeichnis');
$grund($e("Medikationsplan\nOtto Ohnenummer geb. 07.07.1937\nPat.-Nr. 4711"), 'mehrere', 0, 'die Nummer gehört einem anderen');
$grund($e("Medikationsplan\nOtto Ohnenummer geb. 07.07.1937\nPat.-Nr. 815\nPat.-Nr. 816"), 'mehrere', 0, 'zwei Nummern');
check($e("Medikationsplan\nOtto Ohnenummer geb. 07.07.1937")['rid'] === $otto, 'ohne Nummer im Ausdruck: sicher');
foreach (['Medikamentenliste', 'Medikationsliste', 'Medikation', 'Dauermedikation', 'Medikamentenverordnungsplan', "Aktuelle Medikation:", "Medikationsplan\nImpfstoff Probevac"] as $x) check($e("$x\nMax Mustermann 12.05.1950")['art'] === 'plan', "Titel: $x");
check($e("Impfübersicht\nMedikation\nMax Mustermann 12.05.1950")['art'] === 'impfung' && $e("Arztbrief\nMax Mustermann 12.05.1950\nDie Medikation bleibt.")['art'] === 'sonstiges', 'der erste Titel entscheidet; im Satz zählt es nicht');
$grund($e($plan, false), 'text', $max, 'Text unvollständig: nur Vorschlag');
$grund($e('', false), 'text', 0, 'gar kein Text');
check($e(str_replace('03.12.2026', '03.02.2026', $plan))['laut'] === '2026-02-03' && $e($plan)['laut'] === '', 'älteres Druckdatum im Ausdruck');

// ---- Umschläge ----
$h = new Hausbesuche($env->db, new Zeiten($env->db), $dir);
$d = $h->drucke($env->secrets);
check(Besuchsdruck::zuTun(), 'ohne Schlüssel ist etwas zu tun');
$d->schluesselHinlegen();
check(!Besuchsdruck::zuTun(), 'danach nicht mehr');
$s = json_decode((string)file_get_contents("$ein/besuchsdruck-schluessel.json"), true);
$offen = base64_decode($s['schluessel']);
check($s['format'] === 1 && strlen($offen) === 32 && !str_contains((string)$env->db->setting('besuchsdruck.schluessel'), base64_encode($offen)), 'öffentlicher Schlüssel liegt beim Modul, der geheime verschlüsselt in den Einstellungen');
file_put_contents("$ein/besuchsdruck-schluessel.json", json_encode(['format' => 1, 'schluessel' => base64_encode(random_bytes(32))])); $d->schluesselHinlegen();
check(json_decode((string)file_get_contents("$ein/besuchsdruck-schluessel.json"), true) === $s, 'ein falscher wird berichtigt');
$bild = static function (int $b = 300, int $h = 400): string { $i = imagecreatetruecolor($b, $h); imagefill($i, 0, 0, 0xffffff); imagestring($i, 5, 20, 20, 'Mustermann ' . bin2hex(random_bytes(3)), 0); ob_start(); imagepng($i); return (string)ob_get_clean(); };
$leg = static function (array|string $texte, int $gedruckt, array $anders = [], ?string $schluessel = null) use ($ein, $offen, $bild): string {
    $k = bin2hex(random_bytes(16)); $texte = (array)$texte;
    $j = $anders + ['format' => 1, 'kennung' => $k, 'gedruckt' => $gedruckt, 'seiten' => count($texte), 'ganz' => true, 'fehler' => '', 'texte' => $texte, 'bilder' => array_map(static fn() => base64_encode($bild()), $texte)];
    file_put_contents("$ein/besuchsdruck-$k.box", sodium_crypto_box_seal((string)json_encode($j), $schluessel ?? $offen));
    return $k;
};
$jetzt = time(); $T = 86400;
$dateien = static fn(string $k = ''): int => count(glob("$dir/besuchsdruck/$k*") ?: []);
$a = $leg([$plan . "\nSeite 1 von 2", "noch ein Medikament\nSeite 2 von 2"], $jetzt - 100);
$erg = $d->einsammeln();
check($erg === ['neu' => 1, 'wartend' => 0, 'verworfen' => 0] && !glob("$ein/*.box") && $dateien($a) === 2, 'zugeordnet, Umschlag weg, zwei Seitenbilder: ' . json_encode($erg));
$z = $d->eins($a);
check((int)$z['rid'] === $max && $z['art'] === 'plan' && (int)$z['seiten'] === 2 && (int)$z['gedruckt'] === $jetzt - 100 && $d->ansehbar($z) === 2, 'Zeile');
check(str_starts_with((string)$d->bild($a, 1), "\x89PNG") && $d->bild($a, 1) !== $d->bild($a, 2) && $d->bild($a, 3) === null && $d->bild('../' . $a, 1) === null, 'Bilder je Seite');
check((fileperms("$dir/besuchsdruck") & 0777) === 0700 && (fileperms("$dir/besuchsdruck/$a-1") & 0777) === 0600, 'nur für die Basis lesbar');
foreach (["$dir/hausbesuche.sqlite", "$dir/besuchsdruck/$a-1"] as $f) check(!str_contains((string)file_get_contents($f), 'Musterstatin') && !str_contains((string)file_get_contents($f), "\x89PNG"), 'kein Klartext: ' . basename($f));
copy("$dir/besuchsdruck/$a-1", "$dir/besuchsdruck/$a-9"); check($d->bild($a, 9) === null, 'ein vertauschtes Bild lässt sich nicht öffnen'); unlink("$dir/besuchsdruck/$a-9");
// Doppelt, fremd, kaputt, zu groß, Verweis
file_put_contents("$ein/besuchsdruck-$a.box", 'egal');
check($d->einsammeln() === ['neu' => 0, 'wartend' => 0, 'verworfen' => 0] && !glob("$ein/*.box") && $d->eins($a) == $z, 'dieselbe Kennung noch einmal: nur der Umschlag geht weg');
$fremd = $leg($plan, $jetzt, [], sodium_crypto_box_publickey(sodium_crypto_box_keypair()));
$d->einsammeln(); $x = $d->eins($fremd);
check($x['grund'] === 'unlesbar' && (int)$x['rid'] === 0 && $d->ansehbar($x) === 0, 'mit fremdem Schlüssel: sichtbar als „nicht lesbar“, nicht still weg');
$wirft(static fn() => $d->zuordnen($fremd, $max, 'plan', 'Anna'), 'unvollständig');
$d->loeschen($fremd);
$k1 = $leg($plan, $jetzt, ['bilder' => [base64_encode('GIF89a')]]); $k2 = $leg($plan, $jetzt, ['bilder' => [base64_encode($bild(5000, 100))]]); $k3 = $leg($plan, $jetzt, ['seiten' => 2]); $k4 = $leg($plan, $jetzt, ['fehler' => 'zu_lang', 'seiten' => 37]); $k5 = $leg($plan, $jetzt, ['fehler' => '<b>']);
$d->einsammeln();
check(array_map(static fn(string $k): string => $d->eins($k)['grund'], [$k1, $k2, $k3, $k4, $k5]) === ['unlesbar', 'unlesbar', 'unlesbar', 'zu_lang', 'unlesbar'] && $d->ansehbar($d->eins($k4)) === 1, 'kein Bild, zu groß, falsche Zahl, zu lang (nur erste Seite)');
foreach ([$k1, $k2, $k3, $k4, $k5] as $k) $d->loeschen($k);
file_put_contents("$dir/geheim.txt", 'geheim'); symlink("$dir/geheim.txt", "$ein/besuchsdruck-" . str_repeat('a', 32) . '.box');
file_put_contents("$ein/besuchsdruck-" . str_repeat('b', 32) . '.box', str_repeat('x', 8 * 1024 * 1024 + 1));
check($d->einsammeln()['verworfen'] === 2 && is_file("$dir/geheim.txt") && Besuchsdruck::verworfen($env->db) === 2 && Besuchsdruck::verworfen($env->db, $jetzt + 15 * $T) === 0, 'Verweis und zu großer Umschlag: verworfen und gezählt');

// ---- Je Patient und Art gilt der zuletzt gedruckte ----
$gilt = static fn(int $rid, string $art = 'plan'): string => (string)($d->fuer($rid)[$art][0]['kennung'] ?? '');
$b = $leg($plan, $jetzt - 5000); $d->einsammeln();
check($gilt($max) === $a && $d->fuer($max)['plan'][1]['kennung'] === $b, 'ein älterer löst den neueren nicht ab');
$c = $leg($plan, $jetzt - 10); $d->einsammeln();
check($gilt($max) === $c && (int)$d->eins($a)['ersetzt'] > 0, 'der neuere gilt');
check(str_contains($d->loesen($c), 'gilt wieder') && $gilt($max) === $a && (int)$d->eins($a)['ersetzt'] === 0 && $d->eins($c)['grund'] === 'geloest', 'lösen: der vorige gilt wieder');
$wirft(static fn() => $d->loesen($c), 'keinem Patienten');
check($h->stand($env->db)['druck'] === 1 && $h->stand($env->db)['druck_bald'] === 0, 'Zahl für den Hinweis');
$wirft(static fn() => $d->zuordnen($c, 0, 'plan', 'Anna'), 'Patienten'); $wirft(static fn() => $d->zuordnen($c, $max, 'xx', 'Anna'), 'Art'); $wirft(static fn() => $d->zuordnen(str_repeat('0', 32), $max, 'plan', 'Anna'), 'nicht mehr');
check($d->zuordnen($c, $eva, 'plan', 'Anna') === 'Zugeordnet.' && $gilt($eva) === $c && $gilt($max) === $a, 'von Hand');
check($d->zuordnen($c, $max, 'plan', 'Anna') === 'Zugeordnet.' && $gilt($eva) === '' && $gilt($max) === $c, 'umhängen');
$d->artSetzen($c, 'impfung'); check($gilt($max) === $a && $gilt($max, 'impfung') === $c && array_keys($d->fuer($max)) === ['plan', 'impfung'], 'Art ändern');
$d->artSetzen($c, 'plan'); $d->loesen($a);
check($gilt($max) === $c && ($m = $d->zuordnen($a, $max, 'plan', 'Anna')) === 'Zugeordnet. Der Ausdruck vom ' . date('d.m.Y', $jetzt - 10) . ' ist neuer und gilt weiter.' && !str_contains($m, 'Mustermann'), 'ältere von Hand: Meldung ohne Namen');
$d->loeschen($a); check($gilt($max) === $c && $dateien($a) === 0 && $d->eins($b) !== null, 'einen vorigen löschen: nur dieser');
$d->loeschen($c); check($d->fuer($max) === [] && $dateien() === 0, 'den geltenden löschen: kein alter kommt zurück');
// Seite von vorhin: Inzwischen hat jemand anderes zugeordnet oder gelöst
$p = $leg($plan, $jetzt - 900); $w = $leg('nichts zu erkennen', $jetzt - 800); $d->einsammeln(); $d->zuordnen($w, $max, 'plan', 'Berta', null, 0);
foreach ([static fn() => $d->loeschen($w, 0), static fn() => $d->zuordnen($w, $eva, 'plan', 'Anna', null, 0)] as $f) $wirft($f, 'inzwischen einem Patienten zugeordnet');
foreach ([static fn() => $d->loeschen($w, $eva), static fn() => $d->loesen($w, null, $eva), static fn() => $d->artSetzen($w, 'impfung', null, $eva)] as $f) $wirft($f, 'nicht mehr zu diesem Patienten');
check($gilt($max) === $w && $d->eins($p) !== null && $d->fuer($eva) === [], 'nichts gelöscht, nichts umgehängt');
$d->loeschen($w, $max); check($d->fuer($max) === [], 'mit richtigem Stand geht es');
// Sonstiges: verschiedene Papiere, keins ersetzt das andere
$s1 = $leg("Wundverlauf\nMax Mustermann 12.05.1950", $jetzt - 50); $s2 = $leg("Laborwerte\nMax Mustermann 12.05.1950", $jetzt - 40); $p = $leg($plan, $jetzt - 30); $p2 = $leg($plan, $jetzt - 30); $d->einsammeln();
check(array_map(static fn(array $x): array => [$x[0]['art'], $x[1]['art'] ?? ''], $d->gueltig($max)) === [['plan', 'plan'], ['sonstiges', ''], ['sonstiges', '']] && (int)$d->eins($s1)['ersetzt'] === 0 && count($d->geltende([$max])[$max]) === 3, 'beide bleiben, der Plan hat einen vorigen');
check($d->loesen($s2) === 'Zuordnung gelöst.' && $d->zuordnen($s2, $max, 'sonstiges', 'Anna') === 'Zugeordnet.', 'kein „vorige gilt wieder“');
$d->loeschen($s2); check($d->eins($s1) !== null && $d->eins($s2) === null, 'löschen: nur dieses');
$d->artSetzen($s1, 'plan'); check((int)$d->eins($s1)['ersetzt'] > 0, 'als Plan gilt die Regel'); $d->artSetzen($s1, 'sonstiges'); check((int)$d->eins($s1)['ersetzt'] === 0, 'und zurück');
foreach ([$s1, $p, $p2] as $k) if ($d->eins($k)) $d->loeschen($k);
// Gleiche Sekunde: der später angekommene gilt
for ($i = 0; $i < 6; $i++) { $p = $leg($plan, $jetzt - 20); $d->einsammeln(); $p2 = $leg($plan, $jetzt - 20); $d->einsammeln(); check($gilt($max) === $p2 && $d->fuer($max)['plan'][1]['kennung'] === $p, 'gleiche Druckzeit: Reihenfolge der Ankunft'); $d->loeschen($p2); }
check(Besuchsdruck::alt(['gedruckt' => $jetzt - 100 * $T, 'laut' => '']) && !Besuchsdruck::alt(['gedruckt' => $jetzt - 80 * $T, 'laut' => '']) && Besuchsdruck::alt(['gedruckt' => $jetzt, 'laut' => date('Y-m-d', $jetzt - 200 * $T)]), 'älter als drei Monate, auch laut Ausdruck');

// ---- Fristen ----
$setz = static function (string $sql) use ($dir): void { (new PDO("sqlite:$dir/hausbesuche.sqlite"))->exec($sql); };
$weg = static fn(string $k): bool => $d->eins($k) === null && $dateien($k) === 0;
$p = $leg($plan, $jetzt - 5 * $T); $n = $leg($plan, $jetzt - 4 * $T); $w = $leg('nichts zu erkennen', $jetzt); $d->einsammeln();
$h->aufraeumen($jetzt + 13 * $T, false); check($d->eins($p) !== null && $d->eins($w) !== null, 'nach 13 Tagen noch da');
$h->aufraeumen($jetzt + 15 * $T, false); check($weg($p) && $weg($w) && $gilt($max) === $n, 'voriger und wartender nach 14 Tagen, der geltende bleibt');
$h->aufraeumen($jetzt + 350 * $T, false); check($gilt($max) === $n, 'der geltende bleibt fast ein Jahr');
// Besuch vor 100 Tagen: Der Besuch wird nach 90 Tagen gelöscht, die Frist rechnet trotzdem ab ihm
$id = $h->vormerken($max, ['tag' => 'heute', 'grund' => 'Test'], 'Anna')['id'];
$setz("UPDATE besuche SET stand = 'erledigt', erledigt = " . ($jetzt + 200 * $T) . " WHERE id = $id");
$h->aufraeumen($jetzt + 300 * $T, false);
check($h->besuch($id) === null && $gilt($max) === $n && (int)$d->eins($n)['besucht'] === $jetzt + 200 * $T, 'Besuch gelöscht, Zeitpunkt gemerkt');
$h->aufraeumen($jetzt + 560 * $T, false); check($gilt($max) === $n, '12 Monate ab dem letzten Hausbesuch, nicht ab dem Druck');
$id = $h->vormerken($max, ['tag' => '', 'grund' => 'Routine', 'routine' => '12'], 'Anna')['id'];
$h->aufraeumen($jetzt + 900 * $T, false); check($gilt($max) === $n, 'ein offener Besuch hält den Ausdruck, auch eine Routine');
$setz("DELETE FROM besuche WHERE id = $id");
$h->aufraeumen($jetzt + 900 * $T, false); check($weg($n), 'danach gelöscht');
$s1 = $leg("Wundverlauf\nMax Mustermann 12.05.1950", $jetzt - 300 * $T); $s2 = $leg("Laborwerte\nMax Mustermann 12.05.1950", $jetzt - 200 * $T); $d->einsammeln();
$id = $h->vormerken($max, ['tag' => '', 'grund' => 'Routine', 'routine' => '12'], 'Anna')['id'];
$h->aufraeumen($jetzt + 20 * $T, false); check($d->eins($s1) !== null, 'Sonstiges: beide noch in der Frist'); $h->aufraeumen($jetzt + 300 * $T, false); check($weg($s1) && $d->eins($s2) !== null, 'ein Besuch hält nur das neueste'); $d->loeschen($s2); $setz("DELETE FROM besuche WHERE id = $id");
$wirft(static fn() => $h->ausdruckEinstellen('0'), '1 bis 60'); $h->ausdruckEinstellen('3'); check($h->einstellungen()['ausdruck'] === 3 && $h->einstellungen()['behalten'] === 90, 'Frist einstellbar');
$n = $leg($plan, $jetzt); $d->einsammeln(); $h->aufraeumen($jetzt + 80 * $T, false); check($gilt($max) === $n, '3 Monate'); $h->aufraeumen($jetzt + 95 * $T, false); check($weg($n), 'nach 3 Monaten weg'); $h->ausdruckEinstellen('12');
// Hinweis ab Tag 10
$w = $leg('nichts', $jetzt); $d->einsammeln(); $setz('UPDATE drucke SET zeit = ' . ($jetzt - 11 * $T)); $h->merken();
check($h->stand($env->db)['druck_bald'] === 1, 'ab Tag 10 „bald gelöscht“'); $d->loeschen($w);
// Patient gelöscht, leeres Verzeichnis, verwaiste Dateien
$n = $leg($plan, $jetzt); $q = $leg("Impfliste\nEva Beispiel 01.02.1940", $jetzt); $d->einsammeln();
$ordner = Verzeichnis::$ordner; Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
$h->aufraeumen($jetzt, false); check($gilt($max) === $n, 'leeres Verzeichnis löscht nichts');
Verzeichnis::$ordner = $ordner; Verzeichnis::zuruecksetzen();
(new PDO('sqlite:' . $ordner . '/patienten.sqlite'))->exec("DELETE FROM patienten WHERE rid = $eva"); Verzeichnis::zuruecksetzen();
file_put_contents("$dir/besuchsdruck/" . str_repeat('c', 32) . '-1', 'x'); touch("$dir/besuchsdruck/" . str_repeat('c', 32) . '-1', $jetzt - 7200);
$h->aufraeumen($jetzt, false); check($weg($q) && $gilt($max) === $n && $dateien(str_repeat('c', 32)) === 0, 'Patient nicht mehr da: gelöscht; Datei ohne Zeile: gelöscht');
unlink("$dir/besuchsdruck/$n-1"); check($d->ansehbar($d->eins($n)) === 0 && $d->bild($n, 1) === null, 'fehlende Datei fällt auf');
$h->leeren(); check($d->fuer($max) === [] && $dateien() === 0, 'Verzeichnis geleert: alles weg');
// Obergrenze
$setz("WITH RECURSIVE z(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM z WHERE i < 200) INSERT INTO drucke (kennung, gedruckt, seiten, groesse, zeit) SELECT printf('%032x', i), $jetzt, 1, 1, $jetzt FROM z");
$leg('nichts', $jetzt); $x = $leg($plan, $jetzt); $erg = $d->einsammeln();
check($erg['verworfen'] === 1 && $erg['neu'] === 1 && $gilt($max) === $x, '200 warten: Unerkanntes wird verworfen, Erkanntes nicht');
$h->leeren();

// ---- Dienst praxisherz-recall: holt ab, protokolliert nur Zahlen ----
$k = $leg($plan, $jetzt);
$konf = tmpdir() . '/core.json';
$c = $env->config;
file_put_contents($konf, json_encode(['hostnames' => $c->hostnames, 'data_dir' => $c->dataDir, 'secret_key' => $c->secretKey, 'modules' => $c->modules, 'practice' => $c->practice]));
$aus = (string)shell_exec('PRAXISHERZ_CORE_CONFIG=' . escapeshellarg($konf) . ' PRAXISHERZ_PATIENTEN_ORDNER=' . escapeshellarg(Verzeichnis::$ordner) . ' PRAXISHERZ_ARBEITSPLATZ_SPOOL=' . escapeshellarg($spool) . ' /usr/bin/php ' . escapeshellarg(dirname(__DIR__, 2) . '/core/bin/praxisherz-recall') . ' 2>&1');
check(str_contains($aus, 'Ausdrucke für Hausbesuche: 1 ') && !str_contains($aus, $k) && !str_contains($aus, 'Mustermann') && $d->eins($k) !== null, "Dienst: $aus");
$d->loeschen($k);

// ---- Seiten und Rechte ----
$P = '/verwaltung/hausbesuche';
$person = static function (string $login, array $rechte) use ($env): Browser { [$uid] = $env->user($login); $env->users->setBasisRechte($uid, $rechte); $b = new Browser($env); $b->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']); $b->get('/konto'); return $b; };
$arzt = $person('arzt', ['hausbesuche', 'patienten', 'akte']);
$ohne = $person('mfa', ['hausbesuche', 'patienten']);
$nurAkte = $person('nurakte', ['akte']);
$nurBesuch = $person('nurbesuch', ['hausbesuche', 'akte']);
check($arzt->get($P)->status === 200, 'Seite Hausbesuche');
$id = $h->vormerken($max, ['tag' => 'heute', 'grund' => 'Kontrolle'], 'Anna')['id'];
check(str_contains($arzt->get("$P?id=$id")->body, 'In T2med auf den Drucker „Hausbesuch“ drucken'), 'offener Besuch ohne Ausdruck: so geht es');
$g = $leg($plan, $jetzt - 60); $w = $leg("Medikationsplan\nMax Mustermann geb. 12.05.1950\nBeispiel geb. 09.09.1939", $jetzt); $v = $leg([$plan, 'noch eine Seite']  , $jetzt - 30);
$b = $arzt->get("$P?id=$id")->body;
check(str_contains($b, 'Ausdruck vom ' . date('d.m.Y', $jetzt - 60)) && str_contains($b, '/patienten/ausdruck/' . $g . '?von=' . $id) && str_contains($b, 'Seitdem kann sich in T2med etwas geändert haben.') && str_contains($b, '2 Ausdrucke warten') && str_contains($b, 'Noch keinem Patienten zugeordnet'), 'Karte am Besuch; beim Öffnen gleich abgeholt');
check(!str_contains(strtolower($b), 'aktueller plan') && !str_contains($b, 'Impfstatus'), 'nie „aktueller Plan“');
$b = $ohne->get("$P?id=$id")->body;
check(!str_contains($b, '/patienten/ausdruck/') && !str_contains($b, 'id="ausdrucke"') && str_contains($b, '2 Ausdrucke warten auf die Zuordnung. Das geht nur mit dem Recht'), 'ohne „Akte“: nur die Zahl');
foreach (["/patienten/ausdruck/$g", "/patienten/ausdruck/$g/1", "$P?ansicht=ausdrucke"] as $x) { $r = $ohne->get($x); check($r->status === 403 && !str_contains($r->body, 'Mustermann, Max'), "ohne „Akte“: $x"); }
check($nurAkte->get("/patienten/ausdruck/$g")->status === 403 && $nurAkte->get("/patienten/ausdruck/$g/1")->status === 403, '„Akte“ allein genügt nicht');
$r = $arzt->get("/patienten/ausdruck/$g/1");
check($r->status === 200 && $r->header('Content-Type') === 'image/png' && $r->header('Cache-Control') === 'no-store' && $r->header('X-Content-Type-Options') === 'nosniff' && $r->body === $d->bild($g, 1), 'Bild');
$r = $arzt->get("/patienten/ausdruck/$g?von=$id");
check($r->status === 200 && str_contains($r->body, 'Mustermann') && str_contains($r->body, '12.05.1950') && str_contains($r->body, "$P?id=$id#ausdrucke") && str_contains($r->body, '<title>Ausdruck</title>'), 'Ansicht mit Name, Geburtsdatum und Rückweg');
foreach (["/patienten/ausdruck/$g/2", '/patienten/ausdruck/' . str_repeat('0', 32), '/patienten/ausdruck/x', "/patienten/ausdruck/$g/1/2"] as $x) check($arzt->get($x)->status === 404, "404: $x");
check(str_contains($nurBesuch->get("/patienten/ausdruck/$g")->body, 'href="/"'), 'Rückweg ohne Recht auf das Verzeichnis');
// Liste: Vorschlag, mehrere, Suche
$b = $arzt->get("$P?ansicht=ausdrucke&d=$v")->body;
check(str_contains($b, 'Vermutlich') && str_contains($b, 'Mustermann') && str_contains($b, 'data-bd-suche') && str_contains($b, 'Ja, zuordnen') && str_contains($b, 'data-loeschen="Ausdruck löschen?"'), 'Zuordnen mit Vorschlag und Suche');
$b = $arzt->get("$P?ansicht=ausdrucke&d=$w")->body;
check(str_contains($b, 'stehen mehrere Patienten') && str_contains($b, 'data-frage="Wirklich nur ein Patient?"') && !str_contains($b, 'Vermutlich'), 'mehrere Patienten');
check(!str_contains($b = $nurBesuch->get("$P?ansicht=ausdrucke&d=$v")->body, 'data-bd-suche') && str_contains($b, 'Am Hausbesuch geht es ohne Suche'), 'ohne Verzeichnis keine Suche');
check($nurBesuch->post($P, ['aktion' => 'ausdruck-zuordnen', 'wo' => 'liste', 'ausdruck' => $w, 'rid' => (string)$lea, 'art' => 'plan'])->status === 403 && (int)$d->eins($w)['rid'] === 0, 'und auch nicht von Hand geschickt');
check($ohne->post($P, ['aktion' => 'ausdruck-zuordnen', 'wo' => 'liste', 'ausdruck' => $v, 'vorschlag' => (string)$max, 'art' => 'plan'])->status === 403, 'ohne „Akte“ keine Aktion');
$r = $arzt->post($P, ['aktion' => 'ausdruck-zuordnen', 'wo' => 'liste', 'ausdruck' => $w, 'art' => 'plan']);
check($r->status === 422 && str_contains($r->body, 'Bitte zuerst den Patienten wählen') && str_contains($r->body, 'Zu wem gehört das?'), 'ohne Patient: Meldung auf derselben Seite');
$r = $arzt->post($P, ['aktion' => 'ausdruck-zuordnen', 'wo' => 'liste', 'ausdruck' => $v, 'vorschlag' => (string)$max, 'art' => 'plan']);
check($r->status === 303 && $r->header('Location') === "$P?ansicht=ausdrucke" && $gilt($max) === $v, 'Vorschlag angenommen, weiter mit dem nächsten');
check(str_contains($arzt->get("$P?ansicht=ausdrucke")->body, 'Zugeordnet.'), 'Meldung');
// Am Besuch: der Patient kommt vom Besuch, nie aus dem Formular
$r = $arzt->post($P, ['aktion' => 'ausdruck-zuordnen', 'wo' => 'besuch', 'id' => (string)$id, 'rid' => (string)$lea, 'ausdruck' => $w, 'art' => 'impfung']);
check($r->status === 303 && $r->header('Location') === "$P?id=$id#ausdrucke" && $gilt($max, 'impfung') === $w, 'am Besuch zugeordnet');
check(str_contains($arzt->get("$P?id=$id")->body, 'nicht, welcher Impfschutz besteht'), 'Satz zur Impfliste');
$b = $arzt->get("$P?id=$id")->body; check(strpos($b, 'id="ausdrucke"') < strpos($b, 'id="hb-form"') && strpos($b, 'id="ausdrucke"') < strpos($b, 'id="doku"') && str_contains($b, 'Falscher Patient?'), 'steht vor der Dokumentation, falscher Patient mit einem Klick');
check(str_contains($arzt->get("/patienten/ausdruck/$w?von=$id")->body, 'Falscher Patient?') && !str_contains($nurBesuch->get("/patienten/ausdruck/$w")->body, 'Falscher Patient?'), 'auch beim Lesen, wenn die Person es ändern darf');
// Seite von vorhin: In der Liste stand er noch ohne Patienten
foreach (['ausdruck-loeschen' => [], 'ausdruck-zuordnen' => ['rid' => (string)$lea, 'art' => 'plan']] as $x => $f) { $r = $arzt->post($P, ['aktion' => $x, 'wo' => 'liste', 'ausdruck' => $w] + $f); check($r->status === 422 && str_contains($r->body, 'inzwischen einem Patienten zugeordnet') && $gilt($max, 'impfung') === $w, "alte Liste: $x"); }
$r = $arzt->post('/verwaltung/patienten', ['aktion' => 'ausdruck-loeschen', 'wo' => 'uebersicht', 'rid' => (string)$lea, 'ausdruck' => $w]); check($r->status === 422 && $gilt($max, 'impfung') === $w, 'Übersicht eines anderen Patienten');
$r = $arzt->post($P, ['aktion' => 'ausdruck-loesen', 'wo' => 'besuch', 'id' => (string)$id, 'ausdruck' => $w]); check($gilt($max, 'impfung') === '' && $r->header('Location') === "$P?ansicht=ausdrucke&d=$w", 'gelöst, gleich weiter zum Zuordnen');
check(str_contains($arzt->get("$P?ansicht=ausdrucke&d=$w")->body, 'Zuordnung gelöst. Zu wem gehört er?'), 'Meldung');
// Erledigter Besuch, Übersicht, Übersicht ohne Hausbesuche
$arzt->post($P, ['aktion' => 'erledigt', 'id' => (string)$id]);
check(str_contains($arzt->get("$P?id=$id&ansicht=erledigt")->body, "/patienten/ausdruck/$v?von=$id"), 'auch am erledigten Besuch');
$verz = $person('verz', ['patienten', 'akte']);
$ue = "/verwaltung/patienten?id=$max&ansicht=uebersicht";
check(str_contains($verz->get($ue)->body, "/patienten/ausdruck/$v\"") && !str_contains($ohne->get($ue)->body, '/patienten/ausdruck/') && !str_contains($verz->get("/verwaltung/patienten?id=$lea&ansicht=uebersicht")->body, 'id="ausdrucke"'), 'Patientenübersicht, ohne Ausdruck keine Karte');
$r = $verz->post('/verwaltung/patienten', ['aktion' => 'ausdruck-loesen', 'wo' => 'uebersicht', 'rid' => (string)$max, 'ausdruck' => $v]);
check($r->status === 303 && $r->header('Location') === "$ue#ausdrucke" && $gilt($max) === $g && str_contains($verz->get($ue)->body, 'Der vorige Ausdruck gilt wieder.'), 'lösen aus der Übersicht');
check($verz->post('/verwaltung/patienten', ['aktion' => 'ausdruck-art', 'wo' => 'uebersicht', 'rid' => (string)$max, 'ausdruck' => $g, 'art' => 'x'])->status === 422, 'falsche Art');
// Startseite, Einstellungen
check(str_contains($arzt->get('/')->body, '2 Ausdrucke ohne Patienten') && !str_contains($ohne->get('/')->body, 'ohne Patienten'), 'Startseite nur mit „Akte“');
check($arzt->post($P, ['aktion' => 'ausdruck-einst', 'monate' => '6'])->status === 403 && !str_contains($arzt->get("$P?ansicht=einstellungen")->body, 'ausdruck-einst'), 'Einstellung nur für Admins');
[$adm] = admin_browser($env); $adm->get("$P?ansicht=einstellungen");
check($adm->post($P, ['aktion' => 'ausdruck-einst', 'monate' => '99'])->status === 422 && $adm->post($P, ['aktion' => 'ausdruck-einst', 'monate' => '6'])->status === 303 && $h->einstellungen()['ausdruck'] === 6 && !Praxisherz\Core\Unterwegs::mitAusdrucken($env->db), 'Frist und Handy');
$zahl = static fn(): int => substr_count((string)file_get_contents("$dir/audit.log"), 'ausdruck-gelesen');
$n = $zahl(); $arzt->get("$P?ansicht=ausdrucke&d=$w"); $arzt->get("/patienten/ausdruck/$g"); check($zahl() === $n, 'Seite ohne Bild: nichts gelesen'); $arzt->get("/patienten/ausdruck/$w/1"); check($zahl() === $n + 1, 'das erste Bild zählt, gleich auf welcher Seite');
$log = (string)file_get_contents("$dir/audit.log");
check(str_contains($log, 'ausdruck-gelesen') && str_contains($log, 'ausdruck-zuordnen') && !str_contains($log, $g) && !str_contains($log, 'Mustermann'), 'Protokoll ohne Kennung und Namen');
echo "besuchsdruck: OK\n";
