<?php
declare(strict_types=1);
// Modul qm, Seiten: interne Fortbildung, Lesepfade, Wundbehandlung und T2med-Vorlagen – Rechte, Aktionen, Ausdruck, Dateien. Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
$eins = static fn(string $sql): mixed => db()->query($sql)->fetchColumn();
$f = 'lesen,fortbildung';
$csrf = ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64)];

// ---- Fortbildung ------------------------------------------------------------------------------------------------------------------
check(!str_contains(seite('/qm/fortbildung?neu=1', 'anna'), 'lek-speichern') && str_contains(seite('/qm/fortbildung?neu=1', 'erika', $f), 'value="lek-speichern"'), 'schreiben nur mit dem Recht');
check(abgelehnt(tut('/qm/fortbildung', 'lek-speichern', ['titel' => 'x'], 'anna')) && str_contains(aufruf('/qm/fortbildung/stand', 'anna', 'lesen'), '#CODE=403') && str_contains(aufruf('/qm/fortbildung/druck', 'anna', 'lesen'), '#CODE=403'), 'Pflegen und Übersicht aller nur mit dem Recht');
tut('/qm/fortbildung', 'lek-speichern', ['titel' => 'Blut <i>abnehmen</i>', 'text' => 'Erst fragen.', 'praxis' => '1', 'monate' => '12'], 'erika', $f);
$l = (int)$eins('SELECT id FROM lektionen');
check(!str_contains(seite("/qm/fortbildung?l=$l", 'anna'), 'Erst fragen') && str_contains(seite("/qm/fortbildung?l=$l", 'erika', $f), 'Entwurf, sieht nur'), 'Entwurf bleibt unter sich');
tut('/qm/fortbildung', 'lek-frage', ['l' => $l, 'frage' => 'Wie viele Merkmale prüfen Sie?', 'antwort' => ['eins', 'zwei'], 'richtig' => ['1']], 'erika', $f);
tut('/qm/fortbildung', 'lek-frei', ['l' => $l, 'an' => '1'], 'erika', $f);
$o = seite("/qm/fortbildung?l=$l&aendern=1", 'erika', $f);
check(preg_match('/name="vorher" value="([0-9a-f]{32})"/', $o, $m) === 1, 'das Formular zum Ändern schickt mit, was es gezeigt hat');
$form = ['l' => $l, 'titel' => 'Blut <i>abnehmen</i>', 'praxis' => '1', 'monate' => '12', 'vorher' => $m[1]];
check(!abgelehnt(tut('/qm/fortbildung', 'lek-speichern', ['text' => 'Erst fragen. Dann stauen.'] + $form, 'erika', $f)) && abgelehnt(tut('/qm/fortbildung', 'lek-speichern', ['text' => 'Alt.'] + $form, 'ben', $f), 'inzwischen'), 'zwei Geräte');
$o = seite("/qm/fortbildung?l=$l", 'anna');
check(str_contains($o, 'Blut &lt;i&gt;') && preg_match('/name="marke" value="([0-9a-f]{16})"/', $o, $m) === 1 && str_contains($o, 'type="radio"') && !str_contains($o, '✓') && !str_contains($o, 'lek-praxis'), 'Wissenscheck ohne Lösung');
$q = (int)$eins('SELECT id FROM lektion_fragen');
check(abgelehnt(tut('/qm/fortbildung', 'lek-theorie', ['l' => $l, 'marke' => $m[1], 'a' => [$q => ['0']]], 'anna'), '0 von 1 richtig'), 'falsch beantwortet');
check(!abgelehnt(tut('/qm/fortbildung', 'lek-theorie', ['l' => $l, 'marke' => $m[1], 'a' => [$q => ['1']]], 'anna')) && str_contains(seite("/qm/fortbildung?l=$l", 'anna'), 'Theorie nachgewiesen am'), 'bestanden');
check(abgelehnt(tut('/qm/fortbildung', 'lek-praxis', ['l' => $l, 'login' => 'anna'], 'ben')), 'Praxis bestätigt nicht jeder');
tut('/qm/fortbildung', 'lek-praxis', ['l' => $l, 'login' => 'anna'], 'erika', $f);
$o = seite('/qm/fortbildung/stand', 'erika', $f);
check(substr_count($o, 'class="tag ok"') === 2 && str_contains(aufruf('/qm/fortbildung/druck', 'erika', $f), 'Dr. med. Erika Beispiel'), 'Übersicht und Ausdruck: wer hat die Praxis bestätigt');

// ---- Einarbeitung --------------------------------------------------------------------------------------------------------------------
check(str_contains(seite('/qm/fortbildung/einarbeitung', 'ben'), 'kein Lesepfad zugewiesen') && abgelehnt(tut('/qm/fortbildung/einarbeitung', 'pfad-speichern', ['titel' => 'x', 'gruppe' => 'mfa'], 'ben')), 'ohne Recht nur der eigene Pfad');
tut('/qm/fortbildung/einarbeitung', 'pfad-speichern', ['titel' => 'Erste Wochen', 'gruppe' => 'azubi'], 'erika', $f);
$p = (int)$eins('SELECT id FROM pfade');
tut('/qm/', 'anlegen', ['titel' => 'Geheimer Entwurf', 'pruef_monate' => '12'], 'erika', 'lesen,schreiben');
$e = (int)$eins("SELECT id FROM dokumente WHERE titel = 'Geheimer Entwurf'");
check($e > 0 && abgelehnt(tut('/qm/fortbildung/einarbeitung', 'pfad-schritt', ['p' => $p, 'ziel' => "dokument-$e"], 'erika', $f), 'Bitte ein Dokument'), 'Titel eines Entwurfs nur, wer schreibt oder vidiert');
tut('/qm/fortbildung/einarbeitung', 'pfad-schritt', ['p' => $p, 'ziel' => "lektion-$l"], 'erika', $f);
tut('/qm/fortbildung/einarbeitung', 'pfad-zuweisen', ['p' => $p, 'login' => 'ben', 'frist' => '2099-01-31'], 'erika', $f);
$o = seite('/qm/fortbildung/einarbeitung', 'ben');
check(str_contains($o, 'Mein Lesepfad: Erste Wochen') && str_contains($o, '0 von 1 erledigt') && str_contains($o, 'bis 31.01.2099') && !str_contains($o, 'pfad-zuweisen'), 'eigener Lesepfad');
check(str_contains(aufruf('/qm/hinweise', 'ben', 'lesen'), '1 Lektion offen') && !str_contains(aufruf('/qm/hinweise', 'ben', 'lesen'), 'Blut') && str_contains(seite('/qm/', 'ben'), '1 offen'), 'Hinweis nur mit Zahl, Kachel zeigt sie');
check(!str_contains(seite('/qm/fortbildung/einarbeitung', 'anna'), 'Ben Beispiel'), 'andere sehen nicht, wer eingearbeitet wird');

// ---- Wundbehandlung --------------------------------------------------------------------------------------------------------------------
check(!str_contains(seite('/qm/', 'anna'), 'Wundbehandlung</strong>') && str_contains(seite('/qm/wunde', 'anna'), 'ausgeschaltet'), 'ab Werk aus, keine Kachel');
check(abgelehnt(tut('/qm/', 'qm-einstellung', ['was' => 'wunde_an', 'an' => '1'], 'ben', 'lesen,schreiben,vidieren')), 'einschalten nur als Admin');
tut('/qm/', 'qm-einstellung', ['was' => 'wunde_an', 'an' => '1'], 'erika', 'lesen', 'admin');
tut('/qm/wunde/bearbeiten', 'wunde-speichern', ['name' => 'Schaumverband', 'grund' => ['rot'], 'exsudat' => ['mittel', 'viel'], 'produkt' => 'Beispielschaum "10"', 'pzn' => '12345678', 'begruendung' => 'Wunde {grund}, Exsudat {exsudat}.'], 'ben', 'lesen,schreiben');
tut('/qm/wunde/bearbeiten', 'wunde-warn', ['text' => 'Fieber', 'vorher' => preg_match('/value="wunde-warn"><input type="hidden" name="vorher" value="([0-9a-f]{32})"/', seite('/qm/wunde/bearbeiten', 'ben', 'lesen,schreiben'), $m) ? $m[1] : ''], 'ben', 'lesen,schreiben');
check(str_contains(seite('/qm/wunde', 'anna'), 'noch nicht ärztlich freigegeben') && !str_contains(seite('/qm/wunde', 'anna'), 'Schaumverband'), 'ohne Freigabe kein Vorschlag');
$o = seite('/qm/wunde/bearbeiten', 'erika', 'lesen,vidieren');
check(preg_match('/name="stand" value="([0-9a-f]{32})"/', $o, $m) === 1 && !str_contains($o, 'wunde-loeschen') && abgelehnt(tut('/qm/wunde/bearbeiten', 'wunde-frei', ['stand' => $m[1]], 'ben', 'lesen,schreiben')), 'freigeben nur mit „vidieren“');
tut('/qm/wunde/bearbeiten', 'wunde-frei', ['stand' => $m[1]], 'erika', 'lesen,vidieren');
$o = seite('/qm/wunde', 'anna');
check(str_contains($o, 'Schaumverband') && str_contains($o, 'data-grund="rot"') && str_contains($o, 'data-exsudat="mittel viel"') && str_contains($o, 'data-produkt="Beispielschaum &quot;10&quot;"') && !str_contains($o, '<form') && str_contains($o, 'ersetzt keine ärztliche Entscheidung'), 'Auswahl ohne Formular: nichts geht an den Server');

// ---- T2med-Vorlagen --------------------------------------------------------------------------------------------------------------------
$o = seite('/qm/vorlagen?g=Diagnosen', 'anna');
check(str_contains($o, 'data-copy="${Diagnosen.alleAkuten():Akutdiagnosen}"') && str_contains($o, 'mit 2 Spalten') && str_contains($o, 'max</code> höchstens so viele'), 'Platzhalter mit Tabelle und Angaben');
$o = seite('/qm/vorlagen?q=geburts+patient', 'anna');
check(str_contains($o, 'Patient.geburtsdatum') && !str_contains($o, '<code>${Hausarzt') && str_contains(seite('/qm/vorlagen?q=%3Cb%3Exyz', 'anna'), 'Suche: &lt;b&gt;xyz'), 'Suche über alle Gruppen');
$odt = aufruf('/qm/vorlagen/testseite.odt?g=Arzt', 'anna', 'lesen');
check(str_starts_with($odt, 'PK') && str_contains($odt, 'mimetypeapplication/vnd.oasis.opendocument.text'), 'Testseite als ODT, Art der Datei steht vorn');
check(!str_contains(seite('/qm/vorlagen/briefe?neu=1', 'anna'), 'vorl-neu"') && abgelehnt(tut('/qm/vorlagen/briefe', 'vorl-neu', ['titel' => 'x', 'anfang' => 'arzt'], 'anna')), 'anlegen nur mit „schreiben“');
$ort = ort(tut('/qm/vorlagen/briefe?neu=1', 'vorl-neu', ['titel' => 'Überweisung', 'anfang' => 'arzt'], 'ben', 'lesen,schreiben'));
$v = (int)$eins('SELECT id FROM t2vorlagen');
check(str_contains($ort, "/vorlagen/briefe?v=$v&aendern=1"), 'gleich weiter im Bearbeiten');
$o = seite("/qm/vorlagen/briefe?v=$v&aendern=1", 'ben', 'lesen,schreiben');
check(strpos($o, 'value="speichern"') < strpos($o, 'value="hoch-0"') && str_contains($o, 'value="neu-text"') && str_contains($o, 'name="b[3][text]"'), 'Enter speichert nur; Bausteine mit Feldern');
check(str_contains(seite("/qm/vorlagen/briefe?v=$v", 'anna'), 'gibt es nicht mehr') && str_contains(aufruf("/qm/vorlagen/odt?v=$v", 'anna', 'lesen'), '#CODE=404'), 'Entwurf sieht das Team nicht');
$o = seite("/qm/vorlagen/briefe?v=$v", 'erika', 'lesen,vidieren');
check(preg_match('/name="stand" value="([0-9a-f]{32})"/', $o, $m) === 1 && str_contains($o, 'nichts gefunden') && !str_contains($o, 'vorl-loeschen'), 'Freigeben mit geprüften Platzhaltern');
tut('/qm/vorlagen/briefe', 'vorl-frei', ['v' => $v, 'stand' => $m[1]], 'erika', 'lesen,vidieren');
check(str_contains(seite("/qm/vorlagen/briefe?v=$v", 'anna'), 'Freigegeben am') && str_starts_with(aufruf("/qm/vorlagen/odt?v=$v", 'anna', 'lesen'), 'PK'), 'freigegeben: alle laden herunter');
$pruefe = static fn(string $roh, array $k): string => aufruf('/qm/vorlagen/pruefen', 'anna', 'lesen', null, $roh, $k);
check(str_contains($pruefe('${Patient.vorname}', []), '#CODE=403'), 'Prüfen nur mit der Marke der Sitzung');
$o = $pruefe('<script>${Patient.vornahme}', $csrf);
check(str_contains($o, '#CODE=200') && str_contains($o, 'Patient.vorname}') && !str_contains($o, '<script>'), 'Text geprüft: ' . $o);
check(str_contains($pruefe("PK\x03\x04kaputt", $csrf), '#CODE=422') && str_contains($pruefe((string)substr($odt, 0, strrpos($odt, "\n#CODE")), $csrf), 'nichts gefunden'), 'Datei: kaputte abgelehnt, eigene Testseite ohne Fund');
check(glob(ORDNER . '/daten/tmp/odt-*') === [], 'keine Zwischendatei bleibt liegen');
echo "OK Seiten Fortbildung, Wundbehandlung und T2med-Vorlagen\n";
