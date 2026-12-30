<?php
declare(strict_types=1);
// Modul qm, Seiten: Schwarzes Brett, Diskussionen, Wissen, Markierungen und Anhänge – Rechte, Aktionen, Hinweise, Ausdruck. Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
$morgen = date('Y-m-d', (int)strtotime('+10 days'));
$alles = 'lesen,schreiben,vidieren,vorlegen';

// ---- Startseite: Kacheln und Brett -------------------------------------------------------------------------------------------
$o = seite('/qm/', 'anna');
check(str_contains($o, 'class="qm-kacheln"') && str_contains($o, 'id="brett"') && str_contains($o, 'Zurzeit hängt nichts.'), 'Kacheln und Brett auf der ersten Seite');
foreach (['/qm/brett', '/qm/diskussion', '/qm/wissen', '/qm/wissen/markierungen'] as $s) {
    check(str_contains(aufruf($s, 'ben', ''), '#CODE=403'), "$s: ohne Recht kein Zugang");
    seite($s, 'anna');
}

// ---- Vorschlag, Aushängen, Bestätigen -------------------------------------------------------------------------------------------
$b = ['titel' => 'Fest <b>am</b> Freitag', 'text' => 'Bitte eintragen.', 'bis' => $morgen, 'lesen' => '1'];
$a = tut('/qm/brett', 'brett-neu', $b, 'anna');
$id = (int)db()->query('SELECT id FROM brett')->fetchColumn();
check(str_contains(ort($a), 'ok=brett-vorschlag') && $id > 0, 'Vorschlag gespeichert');
check(!str_contains(seite('/qm/brett?ansicht=vorschlag', 'ben'), 'Freitag') && !str_contains(seite("/qm/brett?m=$id", 'ben'), 'Freitag'), 'andere sehen den Vorschlag nicht');
check(abgelehnt(tut('/qm/brett', 'brett-aushaengen', ['m' => $id], 'anna')), 'aushängen braucht das Recht');
tut('/qm/brett', 'brett-aushaengen', ['m' => $id], 'erika', $alles);
$o = seite('/qm/', 'ben');
check(str_contains($o, 'Fest &lt;b&gt;am&lt;/b&gt; Freitag') && str_contains($o, 'value="brett-gelesen"'), 'hängt auf der ersten Seite, Bestätigen mit einem Klick');
$h = aufruf('/qm/hinweise', 'ben', 'lesen');
check(str_contains($h, 'neue Mitteilung') && !str_contains($h, 'Freitag'), 'Hinweis ohne Inhalt');
check(str_contains(ort(tut('/qm/', 'brett-gelesen', ['m' => $id], 'ben')), '#brett') && !str_contains(seite('/qm/', 'ben'), 'value="brett-gelesen"'), 'bestätigt');
check(str_contains(seite("/qm/brett?m=$id", 'erika', $alles), 'Ben Beispiel') , 'wer gelesen hat, sieht die leitende Person');

// ---- Anhang: roh hochladen, ausliefern, Rechte ---------------------------------------------------------------------------------------
$pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$kopf = ['HTTP_X_PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_X_QM_ART' => 'brett', 'HTTP_X_QM_BEZUG' => (string)$id, 'HTTP_X_QM_UPLOAD' => str_repeat('a', 32), 'HTTP_X_QM_AB' => '0', 'HTTP_X_QM_GROESSE' => (string)strlen($pdf), 'HTTP_X_QM_NAME' => 'Einladung.pdf'];
check(str_contains(aufruf('/qm/datei/hochladen', 'ben', 'lesen', null, $pdf, $kopf), '#CODE=403'), 'an fremde Mitteilungen hängt niemand etwas');
check(str_contains(aufruf('/qm/datei/hochladen', 'erika', $alles, null, $pdf, ['HTTP_X_PRAXISHERZ_CSRF' => 'x'] + $kopf), '#CODE=403'), 'CSRF beim Hochladen');
check(str_contains(aufruf('/qm/datei/hochladen', 'erika', $alles, null, $pdf, $kopf), '"fertig":true'), 'PDF angehängt');
$f = (int)db()->query('SELECT id FROM dateien')->fetchColumn();
check(str_contains(aufruf("/qm/datei/$f", 'ben', 'lesen'), '%PDF-1.4') && str_contains(seite("/qm/brett?m=$id", 'ben'), "/qm/datei/$f"), 'Anhang lesbar');
check(abgelehnt(tut("/qm/brett?m=$id", 'datei-loeschen', ['datei' => $f], 'ben')), 'löschen nur mit Recht');
db()->exec("UPDATE brett SET stand = 'vorschlag'");
check(str_contains(aufruf("/qm/datei/$f", 'ben', 'lesen'), '#CODE=404'), 'Anhang eines fremden Vorschlags bleibt zu');

// ---- Diskussion ----------------------------------------------------------------------------------------------------------------------
$a = tut('/qm/diskussion', 'dis-neu', ['titel' => 'Urlaub zu Ostern', 'text' => 'Wie teilen wir auf?'], 'anna');
$d = (int)db()->query('SELECT id FROM diskussionen')->fetchColumn();
check(str_contains(ort($a), "d=$d"), 'Thema begonnen');
tut('/qm/diskussion', 'dis-schreiben', ['d' => $d, 'text' => 'Mein <i>Vorschlag</i>'], 'ben');
tut('/qm/diskussion', 'dis-umfrage', ['d' => $d, 'frage' => 'Welche Woche?', 'antworten' => "Erste\nZweite", 'anonym' => '1'], 'anna');
$o = seite("/qm/diskussion?d=$d", 'ben');
check(str_contains($o, 'Mein &lt;i&gt;Vorschlag') && str_contains($o, 'name="wahl"') && !str_contains($o, 'value="dis-abschliessen"') && !str_contains($o, '<progress'), 'mitlesen und abstimmen, kein Zwischenstand, kein Abschluss');
check(str_contains($o, 'unter-reiter') && str_contains($o, 'Diskussionen'), 'zweiter Reiter der Teambesprechung');
check(abgelehnt(tut('/qm/diskussion', 'dis-abschliessen', ['d' => $d, 'ergebnis' => 'x'], 'ben')), 'abschließen nicht für alle');
tut('/qm/diskussion', 'dis-abschliessen', ['d' => $d, 'ergebnis' => 'Los entscheidet.'], 'anna');
check(str_contains(seite("/qm/diskussion?d=$d", 'ben'), 'Los entscheidet.') && abgelehnt(tut('/qm/diskussion', 'dis-dokument', ['d' => $d], 'anna')), 'Ergebnis lesen alle, Entwurf braucht „schreiben“');
check(str_contains(ort(tut('/qm/diskussion', 'dis-dokument', ['d' => $d], 'erika', $alles)), '/qm/dokument/'), 'Ergebnis als Entwurf');

// ---- Wissen, Markierungen ----------------------------------------------------------------------------------------------------------------
$w = ['titel' => 'Neue Regel zur Kühlkette', 'text' => 'Zusammengefasst.', 'fuer_uns' => 'Zweimal täglich ablesen.', 'quelle' => 'Beispielquelle'];
check(abgelehnt(tut('/qm/wissen', 'wissen-speichern', $w, 'anna')), 'schreiben braucht das Recht');
tut('/qm/wissen', 'wissen-speichern', $w, 'erika', $alles);
$o = seite('/qm/wissen', 'anna');
check(str_contains($o, 'Was heißt das für uns?') && str_contains($o, 'nicht verbindlich') && !str_contains($o, 'neu=1'), 'lesen alle, als nicht verbindlich gekennzeichnet');
tut('/qm/wissen/markierungen', 'markierung-speichern', ['name' => 'Rückruf', 'wann' => 'Nach dem Telefonat'], 'erika', $alles);
check(str_contains(seite('/qm/wissen/markierungen', 'anna'), 'Rückruf') && str_contains(aufruf('/qm/wissen/markierungen/druck', 'anna', 'lesen'), 'Praxis Dr. med. Erika Beispiel'), 'Legende und Ausdruck');
echo "Schwarzes Brett, Diskussionen, Wissen (Seiten): ok\n";
