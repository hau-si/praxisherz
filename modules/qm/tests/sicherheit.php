<?php
declare(strict_types=1);
// Modul qm: Gefährdungsbeurteilung (Freigabe, Maßnahmen, Personenbezogenes verschlüsselt), Vier-Augen-Prinzip, Bereiche und Notfall am Dokument, Fortschritt,
// Teambesprechung halbjährlich und jährlich. Alle Daten erfunden.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzQm\{Befragung, Besprechung, Dokumente, Gefaehrdung, Kuehl, Speicher};
date_default_timezone_set('Europe/Berlin');

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($teil === '' || str_contains($e->getMessage(), $teil), $msg . ' – Meldung: ' . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}
$dir = sys_get_temp_dir() . '/qm-sicherheit-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Speicher::$data = $dir . '/daten';
Besprechung::$austausch = $dir . '/austausch';
Besprechung::$zeiten = [];
Gefaehrdung::$zu = static fn(string $t): string => 'v1:' . strrev(base64_encode($t));
Gefaehrdung::$auf = static fn(string $t): string => (string)base64_decode(strrev(substr($t, 3)));
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$qmb = ['gefaehrdung' => true];
$arzt = ['vidieren' => true];
$chefin = ['gefaehrdung' => true, 'vidieren' => true, 'leitung' => true];
$heute = date('Y-m-d');
$bald = date('Y-m-d', (int)strtotime('+1 year'));
$pdo = Speicher::pdo();

// ---- Gefährdungsbeurteilung -------------------------------------------------------------------------------------------------------
$g = Gefaehrdung::speichern(0, ['titel' => 'Labor und Blutabnahme'], $anna, $qmb);
check(Gefaehrdung::speichern(0, ['titel' => 'Labor und Blutabnahme'], $anna, $qmb) === $g, 'Doppelklick legt nichts zweimal an');
wirft(static fn() => Gefaehrdung::speichern(0, ['titel' => 'x'], $anna, []), 'ohne Recht nicht');
$frei = static fn(array $r, ?string $stand = null) => Gefaehrdung::freigeben($g, $bald, $stand ?? Gefaehrdung::stand(Gefaehrdung::eine($g)), $erika, $r);
wirft(static fn() => $frei($arzt), 'leere Beurteilung', 'Gefährdung');
Gefaehrdung::punktSpeichern($g, 0, ['gefaehrdung' => 'Stich an benutzten Kanülen', 'risiko' => '3', 'getan' => 'Abwurfbehälter an jedem Platz'], $anna, $qmb);
wirft(static fn() => Gefaehrdung::punktSpeichern($g, 0, ['gefaehrdung' => 'Stich an benutzten Kanülen', 'risiko' => '1'], $anna, $qmb), 'gleiche Gefährdung', 'steht schon da');
wirft(static fn() => Gefaehrdung::punktSpeichern($g, 0, ['gefaehrdung' => 'x', 'risiko' => '4'], $anna, $qmb), 'Risiko muss gewählt sein', 'Risiko');
$p = (int)Gefaehrdung::punkte(Gefaehrdung::eine($g))[0]['id'];
wirft(static fn() => $frei($arzt), 'hohes Risiko ohne Maßnahme', 'Maßnahme');
wirft(static fn() => $frei($qmb), 'freigeben braucht „vidieren“', 'Recht');
Gefaehrdung::massnahme($p, 0, ['titel' => 'Sichere Kanülen bestellen', 'pruefung' => $heute, 'zustaendig' => 'Anna Muster'], $anna, $qmb);
Gefaehrdung::massnahme($p, 0, ['titel' => 'Sichere Kanülen bestellen', 'pruefung' => $heute], $anna, $qmb);
check(count(Befragung::massnahmen(-$p)) === 1 && Befragung::massnahmen() === [], 'eine Maßnahme, getrennt von der Befragung');
$alt = Gefaehrdung::stand(Gefaehrdung::eine($g));
check(Gefaehrdung::liste([]) === [], 'Entwürfe sehen nur, wer daran arbeitet');
$frei($arzt);
check(Gefaehrdung::eine($g)['stand'] === 'frei' && count(Gefaehrdung::liste([])) === 1, 'freigegeben, alle lesen');
Gefaehrdung::punktSpeichern($g, $p, ['gefaehrdung' => 'Stich an benutzten Kanülen', 'risiko' => '2', 'getan' => 'Abwurfbehälter', 'vorher' => $gezeigt = Gefaehrdung::vorher(Gefaehrdung::punkte(Gefaehrdung::eine($g))[0])], $anna, $qmb);
wirft(static fn() => Gefaehrdung::punktSpeichern($g, $p, ['gefaehrdung' => 'Stich an benutzten Kanülen', 'risiko' => '1', 'getan' => 'Handschuhe', 'vorher' => $gezeigt], $erika, $qmb), 'zwei Geräte: keine Einstufung geht verloren', 'inzwischen');
check(Gefaehrdung::eine($g)['stand'] === 'entwurf' && count(Gefaehrdung::liste([])) === 1, 'Änderung hebt die Freigabe auf, die Beurteilung bleibt lesbar');
wirft(static fn() => $frei($arzt, $alt), 'freigegeben wird nur, was man vor sich hatte', 'inzwischen geändert');
$morgen = date('Y-m-d', (int)strtotime('+1 day'));
check(Gefaehrdung::zahlen($qmb, $morgen)['spaet'] === 1 && Gefaehrdung::zahlen([], $morgen)['spaet'] === 0 && Gefaehrdung::hinweise($qmb, '/qm', $morgen)[0]['stufe'] === 'err', 'überfällige Maßnahme nur für die Zuständigen');
$frei($arzt);
check(Gefaehrdung::zahlen($qmb, $bald)['pruefen'] === 1, 'Prüfung fällig');

// Personenbezogen: nur Leitung, verschlüsselt, auch in den Hinweisen nur Zahlen
$x = Gefaehrdung::speichern(0, ['titel' => 'Mutterschutz Zz-Name', 'person' => '1'], $erika, $chefin);
Gefaehrdung::punktSpeichern($x, 0, ['gefaehrdung' => 'Zz-Umgang mit Blut', 'risiko' => '3', 'getan' => 'Zz-Freigestellt'], $erika, $chefin);
check(Gefaehrdung::eine($x)['titel'] === 'Mutterschutz Zz-Name' && Gefaehrdung::punkte(Gefaehrdung::eine($x))[0]['getan'] === 'Zz-Freigestellt', 'lesbar mit Schlüssel');
$roh = json_encode([$pdo->query('SELECT * FROM gefaehrdungen')->fetchAll(), $pdo->query('SELECT * FROM gefaehrdung_punkte')->fetchAll()]);
check(!str_contains($roh, 'Zz-'), 'in der Datenbank steht kein Klartext');
check(count(Gefaehrdung::liste($qmb)) === 1 && !Gefaehrdung::sichtbar(Gefaehrdung::eine($x), $qmb + $arzt), 'ohne „leitung“ nicht zu sehen');
foreach ([static fn() => Gefaehrdung::speichern($x, ['titel' => 'y'], $anna, $qmb), static fn() => Gefaehrdung::loeschen($x, $qmb), static fn() => Gefaehrdung::speichern(0, ['titel' => 'y', 'person' => '1'], $anna, $qmb),
    static fn() => Gefaehrdung::freigeben($x, $bald, Gefaehrdung::stand(Gefaehrdung::eine($x)), $erika, $qmb + $arzt)] as $i => $f) wirft($f, "ohne „leitung“ abgelehnt ($i)");
$punkt = (int)Gefaehrdung::punkte(Gefaehrdung::eine($x))[0]['id'];
Gefaehrdung::massnahme($punkt, 0, ['titel' => 'Aufgaben neu verteilen', 'pruefung' => $heute], $erika, $chefin);
wirft(static fn() => Gefaehrdung::massnahmeStatus($punkt, (int)Befragung::massnahmen(-$punkt)[0]['id'], true, $qmb), 'auch Maßnahmen nicht über die Nummer');
Gefaehrdung::loeschen($x, $chefin);
check(Befragung::massnahmen(-$punkt) === [] && Gefaehrdung::eine($x) === null, 'gelöscht samt Maßnahmen');

// ---- Vier-Augen-Prinzip --------------------------------------------------------------------------------------------------------------
$neu = static fn(string $titel, array $wer): int => Dokumente::anlegen(['titel' => $titel, 'inhalt' => '<p>Text</p>'], $wer);
$a = $neu('Ohne Schalter', $erika);
Dokumente::vidieren($a, $erika, 'EB');
Kuehl::einstSetzen('vier_augen', '1');
$b = $neu('Mit Schalter', $erika);
wirft(static fn() => Dokumente::vidieren($b, $erika, 'EB'), 'eigene Fassung nicht', 'Vier-Augen');
Dokumente::vidieren($b, $anna, 'AM');
$c = $neu('Von zweien', $anna);
Dokumente::inhaltSpeichern($c, '<p>Geändert</p>', '', $erika);
wirft(static fn() => Dokumente::vidieren($c, $erika, 'EB'), 'auch wer nur geändert hat', 'Vier-Augen');
Dokumente::inhaltSpeichern($b, '<p>Neue Fassung</p>', '', $anna);
Dokumente::vidieren($b, $erika, 'EB');
check((int)Dokumente::version((int)Dokumente::dokument($b)['gueltig'])['nummer'] === 2, 'neue Fassung zählt für sich: wer nur Version 1 schrieb, darf Version 2 vidieren');
Dokumente::inhaltSpeichern($b, '<p>Entwurf von Erika</p>', '', $erika);
Dokumente::entwurfVerwerfen($b, $erika);
Dokumente::inhaltSpeichern($b, '<p>Entwurf von Anna</p>', '', $anna);
Dokumente::vidieren($b, $erika, 'EB');
check((int)Dokumente::version((int)Dokumente::dokument($b)['gueltig'])['nummer'] === 3, 'ein verworfener Entwurf mit derselben Nummer zählt nicht');
Kuehl::einstSetzen('vier_augen', '0');

// ---- Bereiche, Notfall, Fortschritt -----------------------------------------------------------------------------------------------------
$e = ['titel' => 'Mit Schalter', 'pruef_monate' => 12];
Dokumente::eigenschaftenSpeichern($b, $e + ['einordnen' => '1', 'bereiche' => ['7', '3', '3', 'x', '-1'], 'notfall' => '1'], $anna);
check(Dokumente::bereiche(Dokumente::dokument($b)) === [3, 7] && count(Dokumente::notfall()) === 1, 'Bereiche und Notfall gespeichert');
Dokumente::eigenschaftenSpeichern($b, $e, $anna);
check(Dokumente::bereiche(Dokumente::dokument($b)) === [3, 7], 'ein Formular ohne diese Felder ändert sie nicht');
$titel = static fn(array $f): array => array_column(Dokumente::liste($f, false), 'titel');
check($titel(['bereich' => 3]) === ['Mit Schalter', 'Ohne Schalter'] && $titel(['bereich' => 4]) === ['Ohne Schalter'], 'Filter nach Arbeitsplatz; ohne Bereich gilt für alle');
check(Dokumente::fortschritt() === ['gueltig' => 2, 'alle' => 3], 'Fortschritt');
Dokumente::archivieren($b, true, $anna);
check(Dokumente::notfall() === [], 'Archiviertes steht nicht auf der Notfallseite');

// ---- Teambesprechung halbjährlich und jährlich -------------------------------------------------------------------------------------------
$tag = date('Y-m-d', (int)strtotime('first monday of next month'));
foreach (['halbjahr' => ['jedes halbe Jahr', 6], 'jahr' => ['jedes Jahr', 12]] as $art => [$wort, $monate]) {
    $t = Besprechung::anlegen(['tag' => $tag, 'uhr' => '13:00', 'art' => $art, 'nr' => '1'], []);
    $serie = (int)Besprechung::eine($t['id'])['serie'];
    check(Besprechung::regel($serie) === $wort . ' am ersten Montag', $art . ': ' . Besprechung::regel($serie));
    $plan = $pdo->query("SELECT plan FROM besprechungen WHERE serie = $serie ORDER BY plan")->fetchAll(PDO::FETCH_COLUMN);
    $soll = (new DateTimeImmutable($tag))->modify('first day of this month')->modify("+$monate months")->modify('first monday of this month')->format('Y-m-d');
    check($plan === [$tag, $soll], "$art: zwei kommende Termine " . implode(' ', $plan));
}
wirft(static fn() => Besprechung::anlegen(['tag' => $tag, 'uhr' => '13:00', 'art' => 'jahr'], []), 'ohne Wochentag im Monat nicht');
echo "Gefährdungsbeurteilung, Vier-Augen-Prinzip, Notfall, Termine: ok\n";
