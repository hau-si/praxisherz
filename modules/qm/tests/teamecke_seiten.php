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
check(str_contains($h, 'Danke-Karte für Sie') && !str_contains($h, 'alles'), 'Hinweis ohne Inhalt');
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

// ---- Ausschalten --------------------------------------------------------------------------------------------------------------------
check(abgelehnt(tut('/qm/', 'qm-einstellung', ['was' => 'team_an', 'an' => '0'], 'erika', $leitung)), 'schalten nur Admins');
tut('/qm/', 'qm-einstellung', ['was' => 'team_an', 'an' => '0'], 'erika', $leitung, 'admin');
check(!str_contains(seite('/qm/', 'anna'), 'id="team"') && str_contains(seite('/qm/teamecke', 'anna'), 'ausgeschaltet') && !str_contains(seite('/qm/brett', 'anna'), 'Team-Ecke') && abgelehnt(tut('/qm/teamecke', 'team-danke', ['an' => 'ben', 'text' => 'x'], 'anna'), 'ausgeschaltet'), 'aus heißt aus');
echo "Team-Ecke (Seiten): ok\n";
