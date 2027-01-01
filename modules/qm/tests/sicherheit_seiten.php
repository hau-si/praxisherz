<?php
declare(strict_types=1);
// Modul qm, Seiten: Gefährdungsbeurteilung, Notfallseite, Vier-Augen-Prinzip, Arbeitsplätze und Aufbau im Handbuch – Rechte, Aktionen, Hinweise, Ausdruck. Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
$bald = date('Y-m-d', (int)strtotime('+1 year'));
$eins = static fn(string $sql): mixed => db()->query($sql)->fetchColumn();

// ---- Gefährdungsbeurteilung ------------------------------------------------------------------------------------------------------
check(str_contains(seite('/qm/gefaehrdung', 'anna'), 'Noch keine Beurteilung freigegeben') && !str_contains(seite('/qm/gefaehrdung?neu=1', 'anna'), 'gef-speichern'), 'ohne Recht nur lesen');
check(abgelehnt(tut('/qm/gefaehrdung', 'gef-speichern', ['titel' => 'Labor'], 'anna')), 'anlegen braucht das Recht');
$o = seite('/qm/gefaehrdung?neu=1', 'ben', 'lesen,gefaehrdung');
check(str_contains($o, 'value="gef-speichern"') && !str_contains($o, 'name="person"'), 'Personenbezogenes bietet das Formular nur der Leitung an');
tut('/qm/gefaehrdung', 'gef-speichern', ['titel' => 'Labor <b>1</b>'], 'ben', 'lesen,gefaehrdung');
$g = (int)$eins('SELECT id FROM gefaehrdungen');
check(str_contains(aufruf("/qm/gefaehrdung/druck?g=$g", 'anna', 'lesen'), '#CODE=404') && !str_contains(seite("/qm/gefaehrdung?g=$g", 'anna'), 'Labor'), 'Entwurf sieht nur, wer daran arbeitet');
tut('/qm/gefaehrdung', 'gef-punkt', ['g' => $g, 'gefaehrdung' => 'Stichverletzung', 'risiko' => 3, 'getan' => 'Behälter'], 'ben', 'lesen,gefaehrdung');
$p = (int)$eins('SELECT id FROM gefaehrdung_punkte');
$o = seite("/qm/gefaehrdung?g=$g", 'ben', 'lesen,gefaehrdung');
check(str_contains($o, 'Labor &lt;b&gt;1') && str_contains($o, 'Risiko hoch') && str_contains($o, 'fehlt noch eine Maßnahme') && !str_contains($o, 'value="gef-freigeben"'), 'Risiko und fehlende Maßnahme sichtbar, Freigabe nicht für alle');
check(str_contains(ort(tut('/qm/gefaehrdung', 'gef-massnahme', ['p' => $p, 'id' => 0, 'titel' => 'Kanülen tauschen', 'pruefung' => date('Y-m-d')], 'ben', 'lesen,gefaehrdung')), "#p$p"), 'Maßnahme springt zurück zum Punkt');
$o = seite("/qm/gefaehrdung?g=$g", 'erika', 'lesen,vidieren');
check(preg_match('/name="stand" value="([0-9a-f]{16})"/', $o, $m) === 1 && str_contains($o, 'value="gef-freigeben"') && !str_contains($o, 'gef-punkt-loeschen'), 'vidieren heißt freigeben, nicht bearbeiten');
check(abgelehnt(tut('/qm/gefaehrdung', 'gef-freigeben', ['g' => $g, 'pruefen' => $bald, 'stand' => $m[1]], 'ben', 'lesen,gefaehrdung')), 'freigeben nicht mit „bearbeiten“');
tut('/qm/gefaehrdung', 'gef-freigeben', ['g' => $g, 'pruefen' => $bald, 'stand' => $m[1]], 'erika', 'lesen,vidieren');
check(str_contains(seite("/qm/gefaehrdung?g=$g", 'anna'), 'freigegeben') && str_contains(aufruf('/qm/gefaehrdung/druck', 'anna', 'lesen'), 'Kanülen tauschen'), 'freigegeben: alle lesen und drucken');
db()->exec("UPDATE massnahmen SET pruefung = '2020-01-01'");
check(str_contains(aufruf('/qm/hinweise', 'ben', 'lesen,gefaehrdung'), 'Maßnahme überfällig') && !str_contains(aufruf('/qm/hinweise', 'anna', 'lesen'), 'überfällig') && str_contains(seite('/qm/', 'ben', 'lesen,gefaehrdung'), '1 überfällig'), 'Hinweis und Kachel nur für Zuständige');

// ---- Notfallseite, Arbeitsplätze, Aufbau --------------------------------------------------------------------------------------------
$s = 'lesen,schreiben';
check(str_contains(seite('/qm/notfall', 'anna'), 'Ersetzt nicht den Notruf 112') && !str_contains(seite('/qm/', 'anna'), 'qm-kachel notfall') && str_contains(seite('/qm/', 'ben', $s), 'qm-kachel notfall'), 'leere Notfallseite wirbt nur bei Schreibenden');
$ort = ort(tut('/qm/neu', 'anlegen', ['titel' => 'Reanimation', 'pruef_monate' => 12], 'ben', $s));
preg_match('#/dokument/(\d+)#', $ort, $m);
$d = (int)$m[1];
$o = seite("/qm/dokument/$d?bearbeiten=1", 'ben', $s);
check(str_contains($o, 'name="einordnen" value="1"') && str_contains($o, 'name="notfall"') && preg_match('/name="stand" value="([^"]+)"/', $o, $m) === 1, 'Editor mit Notfall-Haken');
check(!abgelehnt($a = tut("/qm/dokument/$d", 'speichern', ['stand' => $m[1], 'titel' => 'Reanimation', 'pruef_monate' => '12', 'inhalt' => '<p>Wir rufen den Arzt.</p>', 'einordnen' => '1', 'notfall' => '1'], 'ben', $s)), 'gespeichert ' . ort($a));
check(!str_contains(seite('/qm/notfall', 'anna'), 'Reanimation') && str_contains(seite('/qm/handbuch', 'ben', $s), '0 von 1 Dokumenten freigegeben'), 'Entwurf steht nicht auf der Notfallseite; Aufbau im Handbuch');

// Schlagwort „Notfall“ ohne Haken: nur Freigegebenes als Vorschlag, kein Ersatz für den Haken
db()->exec("UPDATE dokumente SET tags = ',Notfall,', notfall = 0 WHERE id = $d");
check(!str_contains(seite('/qm/notfall', 'anna'), 'Vielleicht gemeint') && str_contains($o = seite('/qm/notfall', 'ben', $s), 'href="/qm/handbuch?tag=Notfall">Zum Handbuch') && !str_contains($o, 'Vielleicht gemeint'), 'Entwurf mit Schlagwort wird nicht vorgeschlagen');
db()->exec("UPDATE dokumente SET gueltig = entwurf WHERE id = $d");
check(str_contains($o = seite('/qm/notfall', 'anna'), 'Vielleicht gemeint') && str_contains($o, "href=\"/qm/dokument/$d\">Reanimation") && !str_contains($o, 'Zum Handbuch') && !str_contains(seite('/qm/', 'anna'), 'qm-kachel notfall'), 'Freigegebenes mit Schlagwort als Link, Kachel unverändert');
db()->exec("UPDATE dokumente SET gueltig = NULL, notfall = 1 WHERE id = $d");

// Startseite: Weg zum Fehlerbuch, Zahnrad nur für Admins, „Start“ hervorgehoben auf den Seiten der Kacheln
$o = seite('/qm/', 'anna');
check(str_contains($o, '/qm/fehler?neu=1">Fehler oder Beschwerde eintragen</a>') && str_contains($o, 'button primary mit-icon" href="/qm/" aria-current="page"') && !str_contains($o, '#einstellungen"'), 'Startseite fürs Team');
$o = seite('/qm/', 'erika', '', 'admin');
check(str_contains($o, 'class="ib" href="/qm/#einstellungen"') && str_contains($o, '/qm/kuehlschrank/einstellungen">Kühlschränke'), 'Zahnrad und Weg zu den Kühlschränken für Admins');
foreach (['notfall', 'gefaehrdung', 'fortbildung', 'wissen', 'vorlagen', 'brett'] as $u) check(str_contains(seite("/qm/$u", 'anna'), 'button primary mit-icon" href="/qm/">'), "$u: „Start“ hervorgehoben, ohne aria-current");

// ---- Vier-Augen-Prinzip --------------------------------------------------------------------------------------------------------------
$sv = 'lesen,schreiben,vidieren';
check(!str_contains(seite('/qm/', 'ben', $sv), 'id="einstellungen"') && abgelehnt(tut('/qm/', 'qm-einstellung', ['was' => 'vier_augen', 'an' => '1'], 'ben', $sv)), 'schalten dürfen nur Administratoren');
check(str_contains(seite('/qm/', 'erika', '', 'admin'), 'aria-checked="false" aria-label="Vier-Augen-Prinzip"'), 'ab Werk aus');
tut('/qm/', 'qm-einstellung', ['was' => 'vier_augen', 'an' => '1'], 'erika', '', 'admin');
$o = seite("/qm/dokument/$d?ansicht=entwurf", 'ben', $sv);
check(str_contains($o, 'Vidieren muss jemand anderes.') && !str_contains($o, 'value="vidieren"') && str_contains($o, '<button class="primary">Zur Prüfung einreichen') && str_contains($o, 'class="button secondary" href="/qm/dokument/' . $d . '?bearbeiten=1"'), 'eigene Fassung: Erklärung statt Knopf');
$o = seite("/qm/dokument/$d?ansicht=entwurf", 'anna', $sv);
check(preg_match('/value="vidieren"><input type="hidden" name="stand" value="([^"]+)"/', $o, $m) === 1 && str_contains($o, '<button class="secondary">Zur Prüfung einreichen'), 'eine andere Person vidiert, nur ein grüner Knopf');
tut("/qm/dokument/$d", 'vidieren', ['stand' => $m[1], 'kuerzel' => 'AM'], 'anna', $sv);
$o = seite('/qm/notfall', 'anna');
check(str_contains($o, "href=\"#n$d\"") && str_contains($o, 'Wir rufen den Arzt.') && str_contains(seite('/qm/', 'anna'), 'qm-kachel notfall'), 'gültiges Dokument steht auf der Notfallseite');
check(!str_contains(seite('/qm/handbuch', 'ben', $s), 'Dokumenten freigegeben'), 'alles freigegeben: kein Balken mehr');
echo "Gefährdungsbeurteilung, Notfall, Vier-Augen-Prinzip (Seiten): ok\n";
