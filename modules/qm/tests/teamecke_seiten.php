<?php
declare(strict_types=1);
// Modul qm, Seiten: Team-Ecke – Rechte, Formulare, verdeckte Tipps, Ausschalten. Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
$leitung = 'lesen,vorlegen';
$bis = date('Y-m-d', (int)strtotime('+10 days'));

check(str_contains(aufruf('/qm/teamecke', 'ben', ''), '#CODE=403'), 'ohne Recht kein Zugang');
$o = seite('/qm/teamecke', 'ben');
check(str_contains($o, 'value="team-danke"') && str_contains($o, 'unter-reiter') && !str_contains($o, 'value="team-woche"') && !str_contains($o, 'value="team-amt"') && !str_contains($o, 'id="vorrat"'), 'mitmachen ja, leiten nein');
check(!str_contains($o, '<option value="ben">') && str_contains($o, '<option value="anna">'), 'sich selbst gibt es nicht zur Auswahl');

// ---- Danke -----------------------------------------------------------------------------------------------------------------
check(str_contains(ort(tut('/qm/teamecke', 'team-danke', ['an' => 'anna', 'text' => 'für <b>alles</b>'], 'ben')), 'ok=team-danke'), 'Karte gespeichert');
$id = (int)db()->query('SELECT id FROM team_danke')->fetchColumn();
$o = seite('/qm/', 'anna');
check(str_contains($o, 'Danke an Sie') && str_contains($o, 'für &lt;b&gt;alles') && str_contains($o, 'value="team-freut"'), 'steht auf der ersten Seite, Text maskiert');
$h = aufruf('/qm/hinweise', 'anna', 'lesen');
check(str_contains($h, 'Danke-Karte für Sie') && !str_contains((string)json_encode(json_decode((string)strstr($h, "\n#CODE", true), true)['hinweise']), 'alles'), 'Hinweis ohne Inhalt');
check((int)db()->query('SELECT gefreut FROM team_danke')->fetchColumn() === 0, 'Ansehen schreibt nichts');
tut('/qm/', 'team-freut', ['id' => $id], 'anna');
check(str_contains(seite('/qm/teamecke', 'ben'), 'hat sich gefreut') && !str_contains(aufruf('/qm/hinweise', 'anna', 'lesen'), 'Danke-Karte'), '„Freut mich“ kommt an');

// ---- Spaßamt und Fragen ---------------------------------------------------------------------------------------------------------
foreach (['team-woche' => ['frage' => 'x?'], 'team-raten' => ['frage' => 'x?', 'bis' => $bis], 'team-aufloesen' => ['id' => 1], 'team-ziehen' => [], 'team-ziel' => ['titel' => 'x', 'belohnung' => 'y'], 'team-ziel-ok' => ['id' => 1], 'team-vorrat' => ['art' => 'woche', 'frage' => 'x?'], 'team-vorrat-weg' => ['id' => 1], 'team-amt' => ['login' => 'ben', 'bis' => $bis]] as $a => $f)
    check(abgelehnt(tut('/qm/teamecke', $a, $f, 'ben')), "$a braucht das Amt oder das Recht");
tut('/qm/teamecke', 'team-amt', ['login' => 'ben', 'bis' => $bis], 'erika', $leitung);
$o = seite('/qm/teamecke', 'ben');
check(str_contains($o, 'value="team-woche"') && str_contains($o, 'id="vorrat"') && !str_contains($o, 'value="team-amt"'), 'das Spaßamt stellt Fragen, vergibt das Amt aber nicht');
check(abgelehnt(tut('/qm/teamecke', 'team-amt', ['login' => 'anna', 'bis' => $bis], 'ben')), 'Amt übergibt nur, wer vorlegen darf');
tut('/qm/teamecke', 'team-woche', ['frage' => 'Tee oder Kaffee?'], 'ben');
$f = (int)db()->query("SELECT id FROM team_fragen WHERE art = 'woche'")->fetchColumn();
check(str_contains(seite('/qm/', 'anna'), 'Tee oder Kaffee?') && str_contains(ort(tut('/qm/', 'team-antwort', ['id' => $f, 'text' => 'Tee'], 'anna')), '#team'), 'Antwort direkt von der ersten Seite');
check(str_contains(seite('/qm/teamecke', 'ben'), 'Tee</p>'), 'Antworten lesen alle');

// ---- Schätzfrage: Tipps und Lösung bleiben verdeckt, auch in der Seite der Leitung ------------------------------------------------
$v = (int)db()->query("SELECT id FROM team_vorrat WHERE loesung = '1.141'")->fetchColumn();
tut('/qm/teamecke', 'team-raten', ['vorrat' => $v, 'bis' => $bis], 'ben');
$r = (int)db()->query("SELECT id FROM team_fragen WHERE art = 'schaetz'")->fetchColumn();
tut('/qm/teamecke', 'team-antwort', ['id' => $r, 'text' => '987654'], 'anna');
foreach ([['ben', 'lesen'], ['erika', $leitung]] as [$l, $re]) { $o = seite('/qm/teamecke', $l, $re); check(str_contains($o, '1 Tipp bisher') && !str_contains($o, '987654') && !str_contains($o, '1.141'), "verdeckt für $l"); }
check(str_contains(seite('/qm/teamecke', 'anna'), '987654'), 'den eigenen Tipp sieht man');
check(str_contains(ort(tut('/qm/teamecke', 'team-aufloesen', ['id' => $r], 'ben')), 'ok=team-geloest') && str_contains($o = seite('/qm/teamecke', 'anna'), '1.141') && str_contains($o, 'Gewonnen hat <strong>Anna Muster'), 'aufgelöst');

// ---- Startseite: Feld „teamecke“ --------------------------------------------------------------------------------------------------
$start = static fn(string $l): array => json_decode((string)strstr(aufruf('/qm/hinweise', $l, 'lesen'), "\n#CODE", true), true);
$tat = static fn(string $l, array $d, ?string $m = null): string => aufruf('/qm/teamecke/start', $l, 'lesen', null, (string)json_encode($d), ['HTTP_X_PRAXISHERZ_TEAM' => $m ?? $start($l)['teamecke']['marke']]);
tut('/qm/teamecke', 'team-danke', ['an' => 'anna', 'text' => 'für den Kuchen'], 'ben');
$s = $start('anna')['teamecke'];
check($s['fragen'][0]['frage'] === 'Tee oder Kaffee?' && $s['fragen'][0]['meine'] === 'Tee' && $s['fragen'][0]['zahl'] === 1 && count($s['karten']) === 1 && $s['karten'][0]['text'] === 'für den Kuchen', 'Frage und eigene Karte stehen da');
check(!str_contains(aufruf('/qm/hinweise', 'ben', 'lesen'), 'Kuchen') && !in_array('ben', array_column($start('ben')['teamecke']['an'], 'wert'), true), 'fremde Karten nie, sich selbst danken nicht');
check(!str_contains((string)json_encode($start('anna')['hinweise'], JSON_UNESCAPED_UNICODE), 'Kuchen') && (int)db()->query('SELECT COUNT(*) FROM team_danke WHERE gefreut = 0')->fetchColumn() === 1, 'Hinweis ohne Inhalt, Ansehen schreibt nichts');
$vor = (int)db()->query('SELECT COUNT(*) FROM team_antworten')->fetchColumn();
check(str_contains($tat('ben', ['art' => 'antwort', 'id' => $f, 'text' => 'Kaffee'], str_repeat('0', 64)), '#CODE=403') && (int)db()->query('SELECT COUNT(*) FROM team_antworten')->fetchColumn() === $vor, 'ohne Marke geht nichts');
check(str_contains($tat('ben', ['art' => 'freut', 'id' => $s['karten'][0]['id']]), '"ok":true') && count($start('anna')['teamecke']['karten']) === 1, 'über fremde Karten freut man sich nicht');
check(str_contains($tat('ben', ['art' => 'antwort', 'id' => $f, 'text' => 'Kaffee']), '"meine":"Kaffee"'), 'antworten');
check(str_contains($tat('ben', ['art' => 'antwort', 'id' => $f, 'text' => ['x']]), '#CODE=422') && str_contains($tat('ben', ['art' => 'weg', 'id' => $f]), '#CODE=422') && str_contains(aufruf('/qm/teamecke/start', 'ben', 'lesen'), '#CODE=405'), 'Unsinn wird abgelehnt');
check(str_contains($tat('anna', ['art' => 'freut', 'id' => $s['karten'][0]['id']]), '"karten":[]'), '„Freut mich“');
check(str_contains($tat('anna', ['art' => 'danke', 'an' => 'ben', 'text' => 'für die Ablage']), '"ok":true') && $start('ben')['teamecke']['karten'][0]['von'] === 'Anna Muster', 'Danke sagen');
tut('/qm/teamecke', 'team-raten', ['vorrat' => (int)db()->query("SELECT id FROM team_vorrat WHERE loesung <> ''")->fetchColumn(), 'bis' => $bis], 'ben');
$q = (int)db()->query("SELECT id FROM team_fragen WHERE art <> 'woche' AND stand = 'offen'")->fetchColumn();
$offen = $start('anna')['teamecke']['fragen'];
check(count($offen) === 2 && $offen[1]['id'] === $q && !isset($offen[1]['loesung']) && $offen[1]['zahl'] === 0, 'Frage zum Raten ohne Lösung und Tipps');
$tat('anna', ['art' => 'antwort', 'id' => $q, 'text' => '55555']);
check(count($start('anna')['teamecke']['fragen']) === 1 && !str_contains(aufruf('/qm/hinweise', 'ben', 'lesen'), '55555'), 'getippt: Die Zeile verschwindet, niemand sieht den Tipp');

// ---- Ausschalten --------------------------------------------------------------------------------------------------------------------
check(abgelehnt(tut('/qm/', 'qm-einstellung', ['was' => 'team_an', 'an' => '0'], 'erika', $leitung)), 'schalten nur Admins');
tut('/qm/', 'qm-einstellung', ['was' => 'team_an', 'an' => '0'], 'erika', $leitung, 'admin');
check(!str_contains(seite('/qm/', 'anna'), 'id="team"') && str_contains(seite('/qm/teamecke', 'anna'), 'ausgeschaltet') && !str_contains(seite('/qm/brett', 'anna'), 'Team-Ecke') && abgelehnt(tut('/qm/teamecke', 'team-danke', ['an' => 'ben', 'text' => 'x'], 'anna'), 'ausgeschaltet'), 'aus heißt aus');
check(!isset($start('anna')['teamecke']) && str_contains($tat('anna', ['art' => 'danke', 'an' => 'ben', 'text' => 'x'], hash_hmac('sha256', 'praxisherz-qm-teamecke', str_repeat('b', 64))), '#CODE=422'), 'aus gilt auch auf der Startseite');
echo "Team-Ecke (Seiten): ok\n";
