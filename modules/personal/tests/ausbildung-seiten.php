<?php
declare(strict_types=1);
// Modul personal: Seiten zu Ausbildung und weiteren Anträgen – wer was sieht und darf, Druckseite, Hinweise ohne Namen und Art. Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzPersonal\{Ausbildung, Personal, Speicher};
Speicher::$data = "$dir/daten";
$wer = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$anna = Personal::speichern(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'azubi', 'login' => 'anna', 'eintritt' => $tag('-14 months')], ['anna', 'ben'], $wer);
$ben = Personal::speichern(0, ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'mfa', 'login' => 'ben', 'eintritt' => '2020-01-01'], ['anna', 'ben'], $wer);
$k = Ausbildung::plan()[0]['k'][0]['id'];
Speicher::zuruecksetzen();
$seite = '/personal/team?ansicht=ausbildung';
$nur = 'eigenes,ausbildung';

// ---- Rechte ----
check(!str_contains(aufruf($dir, $seite, 'ben', 'eigenes'), 'Ausbildungsplan') && str_contains(aufruf($dir, $seite, 'ben', 'eigenes'), '#CODE=403'), 'ohne Recht nicht');
$o = aufruf($dir, '/personal/team', 'ben', $nur);
check(str_contains($o, 'Zuerst den Plan prüfen') && !str_contains($o, 'ansicht=fristen') && !str_contains($o, '>Akten'), 'nur das Recht Ausbildung: gleich dorthin, keine Akten und Fristen');
check(!str_contains(aufruf($dir, '/personal/', 'anna', 'eigenes'), 'Meine Ausbildung') && str_contains(aufruf($dir, '/personal/ausbildung-druck', 'anna', 'eigenes'), '#CODE=404'), 'vor dem Übernehmen sieht die Person nichts');
foreach (['ausbildung-uebernehmen', 'ausbildung-stufe', 'ausbildung-bereich', 'ausbildung-bereich-weg', 'ausbildung-beginn', 'ausbildung-zurueck'] as $a) check(str_contains(urldecode(ort(aufruf($dir, '/personal/', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => $a, 'ma' => $anna, 'k' => $k, 'war' => 0])))), 'fehlt Ihnen das Recht'), "$a braucht das Recht");

// ---- Ablauf ----
check(str_contains(ort(aufruf($dir, $seite, 'ben', $nur, 'mitarbeiter', $post(['aktion' => 'ausbildung-uebernehmen']))), 'ok=ausb-plan'), 'Plan übernehmen');
$f = ['aktion' => 'ausbildung-stufe', 'ma' => (string)$anna, 'k' => (string)$k, 'war' => '0'];
check(str_contains(ort(aufruf($dir, $seite, 'ben', $nur, 'mitarbeiter', $post($f))), 'ok=ausb-stufe') && str_contains(ort(aufruf($dir, $seite, 'ben', $nur, 'mitarbeiter', $post($f))), 'ok=ausb-schon'), 'abzeichnen, Doppelklick meldet sich');
$o = aufruf($dir, $seite . '&ma=' . $anna . '&b=' . Ausbildung::plan()[0]['id'], 'ben', $nur);
check(str_contains($o, 'Stufe 1 von 4: gezeigt') && str_contains($o, 'Ben Beispiel') && str_contains($o, '2. Ausbildungsjahr, 0 von') && !str_contains($o, 'Nächstes Gespräch'), 'Stand; das Gespräch nur mit dem Recht Gespräche');
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'Meine Ausbildung') && str_contains($o, 'Stufe 1 von 4: gezeigt') && !str_contains($o, 'Stufe abzeichnen'), 'eigener Stand ohne Knopf');
check(!str_contains(aufruf($dir, '/personal/', 'ben', 'eigenes'), 'Meine Ausbildung'), 'nicht bei anderen');
$o = aufruf($dir, '/personal/ausbildung-druck', 'anna', 'eigenes');
check(str_contains($o, 'Zeitplan der Ausbildung') && str_contains($o, '1 – gezeigt') && str_contains($o, 'Unterschrift Ausbilderin'), 'eigener Zeitplan zum Drucken');
check(str_contains(aufruf($dir, "/personal/ausbildung-druck?ma=$anna", 'ben', 'eigenes'), '#CODE=403') && str_contains(aufruf($dir, "/personal/ausbildung-druck?ma=$anna", 'ben', $nur), 'Zeitplan der Ausbildung') && str_contains(aufruf($dir, "/personal/ausbildung-druck?ma=$ben", 'ben', $nur), '#CODE=404'), 'fremder Zeitplan nur mit dem Recht');
check(str_contains(aufruf($dir, $seite . '&plan=1&b=<script>', 'ben', $nur), 'Weitere Kompetenzen'), 'unsinnige Nummer schadet nicht');

// ---- Anträge ----
$sonst = '/personal/urlaub?ansicht=sonst';
$marke = str_repeat('a', 32);
check(str_contains(aufruf($dir, $sonst . '&art=arzt', 'anna', 'eigenes'), 'Den Grund müssen Sie nicht nennen') && !preg_match('/name="was"/', aufruf($dir, $sonst . '&art=arzt', 'anna', 'eigenes')), 'Arzttermin ohne Textfeld');
check(str_contains(ort(aufruf($dir, $sonst, 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'antrag-stellen', 'art' => 'arzt', 'datum' => $tag('+3 days'), 'von' => '08:00', 'bis' => '09:00', 'marke' => $marke]))), 'ok=antrag'), 'Antrag stellen');
$o = aufruf($dir, $sonst, 'ben', 'eigenes');
check(!str_contains($o, 'Anna') && !str_contains($o, 'Offene Anträge') && !str_contains($o, '08:00'), 'andere sehen nichts davon');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes,urlaub'));
check(count(array_filter($h, static fn(array $x): bool => $x['titel'] === '1 weiterer Antrag offen')) === 1 && !preg_match('/Anna|Arzt/', json_encode($h, JSON_UNESCAPED_UNICODE)), 'Hinweis ohne Name und Art');
$nr = (int)db($dir)->query('SELECT id FROM antraege')->fetchColumn();
$ja = ['aktion' => 'antrag-entscheiden', 'id' => $nr, 'ja' => '1'];
check(str_contains(urldecode(ort(aufruf($dir, $sonst, 'anna', 'eigenes', 'mitarbeiter', $post($ja)))), 'fehlt Ihnen das Recht'), 'entscheiden nur mit Recht');
check(str_contains(aufruf($dir, $sonst, 'ben', 'eigenes,urlaub'), 'Arzttermin') && str_contains(ort(aufruf($dir, $sonst, 'ben', 'eigenes,urlaub', 'mitarbeiter', $post($ja))), 'ok=antrag-ja'), 'genehmigen');
$h = hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes'));
check(in_array('Ihr Antrag ist entschieden', array_column($h, 'titel'), true) && !str_contains(json_encode($h, JSON_UNESCAPED_UNICODE), 'Arzt'), 'Hinweis an die Person ohne Art');
echo "Ausbildung und Anträge, Seiten: ok\n";
