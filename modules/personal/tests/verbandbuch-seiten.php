<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: Verbandbuch über public/index.php – Leiste, Rechte, Adressen ohne Inhalt, Rückgängig, Druck, Einstellungen. Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
// Akten für Anna und eine Person ohne Konto
aufruf($dir, '/personal/team', 'erika', '', 'admin', $post(['aktion' => 'ma-speichern', 'id' => '0', 'vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'eintritt' => '2020-03-01']));

// ---- Verbandbuch: Leiste höchstens fünf Knöpfe, Rechte, nichts Inhaltliches in Adressen, Druck, Einstellungen ----
$knoepfe = static function (string $o): array { preg_match('#<nav class="start-tools".*?</nav>#s', $o, $m); preg_match_all('#href="(/personal/[a-z]*)"#', $m[0] ?? '', $x); return $x[1]; };
foreach (['eigenes', 'eigenes,terminal', 'eigenes,terminal,urlaub', 'eigenes,gespraeche', 'eigenes,akte', 'eigenes,verbandbuch', 'eigenes,akte,verbandbuch', ALLE . ',verbandbuch,bewerbungen'] as $rechte) {
    $o = aufruf($dir, '/personal/', 'anna', $rechte);
    $leiste = in_array('/personal/verbandbuch', $knoepfe($o), true);
    check(count($knoepfe($o)) <= 5, "höchstens fünf Knöpfe mit „{$rechte}“: " . implode(' ', $knoepfe($o)));
    check($leiste xor str_contains($o, 'Unfall passiert?'), "genau ein Weg zum Verbandbuch auf der ersten Seite mit „{$rechte}“");
    $o = aufruf($dir, '/personal/verbandbuch', 'anna', $rechte);
    check(str_contains($o, '#CODE=200') && count($knoepfe($o)) <= 5 && str_contains($o, '<h1>Verbandbuch</h1>') && str_contains($o, 'value="nadel"') && !str_contains($o, ' style="'), "Verbandbuch mit „{$rechte}“");
}
$o = aufruf($dir, '/personal/verbandbuch', 'erika', '', 'admin');
check(str_contains($o, 'class="unter-reiter"') && str_contains($o, 'href="/personal/verbandbuch" class="on" aria-current="page"') && substr_count($o, 'href="/personal/team" aria-current="page"') === 1, 'Leitung: Ansicht unter Team');
check(str_contains(aufruf($dir, '/personal/team', 'erika', '', 'admin'), '<a href="/personal/verbandbuch">Verbandbuch'), 'Reiter unter Team');
check(str_contains(aufruf($dir, '/personal/verbandbuch', 'anna', ''), '#CODE=403'), 'ohne Zugang zum Modul nichts');
$o = aufruf($dir, '/personal/verbandbuch', 'anna', 'eigenes');
check(str_contains($o, 'autocomplete="off" data-nicht-merken') && str_contains($o, 'Mir</label>') && !str_contains($o, 'href="/personal/einstellungen') && str_contains($o, 'Sie sehen nur Ihre eigenen Einträge'), 'Formular der MFA');
preg_match_all('/name="liste\[([a-z]+)\]" value="([0-9a-f]+)"/', $o, $m);
preg_match('/name="wem" value="(ma:\d+)" required checked/', $o, $ich);
$vb = static fn(array $x = []): array => $post($x + ['aktion' => 'verband-eintragen', 'marke' => bin2hex(random_bytes(16)), 'art' => 'nadel', 'wem' => $ich[1], 'tag' => date('Y-m-d'), 'um' => '00:00', 'hilfe_um' => '00:00', 'ort' => '-', 'ort_name' => 'Laborgeheim',
    'hergang' => 'Hergangsgeheim <b>', 'verletzung' => 'Stichgeheim', 'hilfe' => 'Hilfegeheim', 'helfer' => 'k:erika', 'zeugen' => '', 'liste' => array_combine($m[1], $m[2]), 's' => ['nadel' => [1 => '1']]]);
$z = static fn(): int => (int)db($dir)->query('SELECT COUNT(*) FROM verbandbuch')->fetchColumn();
check(str_contains(aufruf($dir, '/personal/verbandbuch', 'anna', 'eigenes', 'mitarbeiter', array_diff_key($vb(), ['praxisherz-csrf' => 1])), '#CODE=403') && $z() === 0, 'ohne CSRF-Marke nichts');
$o = aufruf($dir, '/personal/verbandbuch', 'anna', 'eigenes', 'mitarbeiter', $vb(['verletzung' => '']));
check(str_contains($o, '#CODE=422') && ort($o) === '' && str_contains($o, 'role="alert">Welche Verletzung fehlt.') && str_contains($o, 'Hergangsgeheim &lt;b&gt;') && str_contains($o, 'value="Laborgeheim"') && str_contains($o, 'name="s[nadel][1]" value="1" checked') && $z() === 0, 'Fehler: Formular bleibt gefüllt, ohne Weiterleitung');
$o = aufruf($dir, '/personal/verbandbuch', 'anna', 'eigenes', 'mitarbeiter', $vb());
check(preg_match('#^/personal/verbandbuch\?e=(\d+)&rueck=\1$#D', ort($o), $x) === 1 && $z() === 1, 'Adresse enthält nur die Nummer: ' . ort($o));
$vid = (int)$x[1];
$o = aufruf($dir, ort($o), 'anna', 'eigenes');
check(str_contains($o, 'class="rueck"') && str_contains($o, 'value="verband-zurueck"') && str_contains($o, 'Hergangsgeheim &lt;b&gt;') && str_contains($o, '1 von 6 erledigt') && str_contains($o, 'Bleibt vertraulich gespeichert, bis '), 'Eintrag mit „Rückgängig“');
$ohneSuche = static fn(string $s): string => (string)preg_replace('~<script type="application/json" id="menu-suchindex">.*?</script>~s', '', $s);     // Suchwörter der Hilfe stehen auf jeder Seite
foreach (["/personal/verbandbuch?e=$vid", "/personal/verbandbuch?rueck=$vid", "/personal/verbandbuch-druck?e=$vid", '/personal/hinweise', '/personal/'] as $u) check(!preg_match('/geheim|verband-zurueck|offene Schritte/', $ohneSuche(aufruf($dir, $u, 'ben', 'eigenes'))), "$u: andere sehen nichts");
check(!str_contains($ohneSuche(aufruf($dir, "/personal/verbandbuch?e=$vid", 'ben', ALLE)), 'geheim') && str_contains(aufruf($dir, "/personal/verbandbuch-druck?e=$vid", 'ben', ALLE), '#CODE=404'), 'auch die übrigen Leitungsrechte zeigen nichts');
check(str_contains(aufruf($dir, "/personal/verbandbuch?e=$vid", 'ben', 'eigenes,verbandbuch'), 'Hergangsgeheim') && str_contains(aufruf($dir, "/personal/verbandbuch?e=$vid", 'erika', '', 'admin'), 'Hergangsgeheim'), 'mit dem Recht alle');
$o = aufruf($dir, "/personal/verbandbuch-druck?e=$vid", 'anna', 'eigenes');
check(str_contains($o, '#CODE=200') && str_contains($o, '<title>Verbandbuch-Eintrag</title>') && str_contains($o, '<i>✕</i>Nadelstich') && str_contains($o, '<i></i>Sturz') && str_contains($o, 'Hergangsgeheim &lt;b&gt;') && str_contains($o, 'data-nw-drucken') && !str_contains($o, ' style="'), 'Druck, Titel ohne Inhalt');
$h = array_values(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'anna', 'eigenes')), static fn(array $x): bool => str_contains($x['titel'], 'Verbandbuch')));
check(count($h) === 1 && !preg_match('/Anna|Nadel|geheim/', json_encode($h)) && $h[0]['link'] === '/personal/verbandbuch', 'Startseite: nur dass etwas offen ist');
check(array_filter(hinweise(aufruf($dir, '/personal/hinweise', 'ben', 'eigenes,verbandbuch')), static fn(array $x): bool => str_contains($x['titel'], 'Verbandbuch')) !== [], 'auch für Berechtigte');
// Rückgängig: weg, Formular wieder gefüllt; nur durch die eintragende Person
check(str_contains(ort(aufruf($dir, '/personal/verbandbuch', 'ben', 'eigenes', 'mitarbeiter', $post(['aktion' => 'verband-zurueck', 'id' => (string)$vid]))), 'fehler=') && $z() === 1, 'fremdes „Rückgängig“ abgelehnt');
$o = aufruf($dir, '/personal/verbandbuch', 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'verband-zurueck', 'id' => (string)$vid]));
check(str_contains($o, '#CODE=200') && $z() === 0 && str_contains($o, 'Hergangsgeheim &lt;b&gt;') && str_contains($o, 'value="nadel" required checked') && str_contains($o, 'value="Laborgeheim"'), '„Rückgängig“ füllt das Formular wieder');
// Für eine andere Person: danach nicht mehr sichtbar, die Meldung sagt es
$o = aufruf($dir, '/personal/verbandbuch', 'anna', 'eigenes', 'mitarbeiter', $vb(['wem' => 'k:erika']));
check(preg_match('#^/personal/verbandbuch\?ok=verband-fremd&rueck=(\d+)$#D', ort($o), $x) === 1 && !str_contains($ohneSuche(aufruf($dir, "/personal/verbandbuch?e=$x[1]", 'anna', 'eigenes')), 'geheim') && str_contains(aufruf($dir, ort($o), 'anna', 'eigenes'), 'Sehen können den Eintrag nur'), 'für andere eingetragen');
$eid = (int)$x[1];
// Schritte, Tag, Nachtrag
$tu = static fn(string $wer, string $rechte, array $d): string => ort(aufruf($dir, "/personal/verbandbuch?e=$eid", $wer, $rechte, 'mitarbeiter', $post($d + ['id' => (string)$eid])));
foreach ([['aktion' => 'verband-haken', 's' => '0', 'an' => '1'], ['aktion' => 'verband-tag', 's' => '3', 'wann' => '2030-01-01'], ['aktion' => 'verband-nachtrag', 'text' => 'Nachtragsgeheim']] as $d) check(!preg_match('/ok=|\?e=\d+$/', $x = $tu('anna', ALLE, $d)) && ($x === '' || str_contains($x, 'fehler=')), $d['aktion'] . ' ohne Recht am fremden Eintrag');
check($tu('ben', 'verbandbuch', ['aktion' => 'verband-haken', 's' => '0', 'an' => '1']) === "/personal/verbandbuch?e=$eid" && $tu('ben', 'verbandbuch', ['aktion' => 'verband-tag', 's' => '3', 'wann' => '2030-01-01']) === "/personal/verbandbuch?e=$eid"
    && $tu('ben', 'verbandbuch', ['aktion' => 'verband-nachtrag', 'text' => 'Nachtragsgeheim']) === "/personal/verbandbuch?e=$eid&ok=verband-nachtrag", 'mit Recht: Adressen ohne Inhalt');
// Abgelehnter Nachtrag: Der Text steht wieder im offenen Feld, nie in der Adresse
$o = aufruf($dir, "/personal/verbandbuch?e=$eid", 'ben', 'verbandbuch', 'mitarbeiter', $post(['aktion' => 'verband-nachtrag', 'id' => (string)$eid, 'text' => "Lang\x0bgeheim <b>"]));
check(str_contains($o, '#CODE=422') && ort($o) === '' && str_contains($o, 'role="alert">Nachtrag: unzulässige Zeichen.') && str_contains($o, 'class="vb-ergaenzen offen"') && str_contains($o, 'geheim &lt;b&gt;</textarea>'), 'abgelehnter Nachtrag bleibt im Feld');
$o = aufruf($dir, "/personal/verbandbuch?e=$eid", 'anna', 'eigenes', 'mitarbeiter', $post(['aktion' => 'verband-nachtrag', 'id' => (string)$eid, 'text' => 'x']));
check(str_contains($o, 'Diesen Eintrag gibt es hier nicht.') && !preg_match('/geheim|vb-ergaenzen/', $ohneSuche($o)), 'Nachtrag am fremden Eintrag zeigt nichts davon');
$o = aufruf($dir, "/personal/verbandbuch?e=$eid", 'ben', 'verbandbuch');
check(!str_contains($o, 'vb-ergaenzen offen') && preg_match_all('/name="punkt" value="[0-9]+"/', $o) === 2, 'Tage zweier Nachkontrollen sind für „Eingaben behalten“ unterscheidbar');
check(str_contains($o, 'Nachtragsgeheim') && str_contains($o, 'Nachtrag · Ben Beispiel') && str_contains($o, '2 von 6 erledigt') && str_contains($o, 'value="2030-01-01"') && !str_contains($o, 'data-loeschen'), 'Nachtrag mit Name, kein Löschknopf');
check(str_contains(aufruf($dir, "/personal/verbandbuch-druck?e=$eid", 'ben', 'verbandbuch'), 'Nachtragsgeheim'), 'Nachtrag im Druck');
// Einstellungen: nächste Schritte nur mit dem Recht
$o = aufruf($dir, '/personal/einstellungen', 'ben', 'verbandbuch');
check(str_contains($o, 'id="verbandbuch" data-symbol="pflaster"') && substr_count($o, 'value="verband-schritte"') === 5 && !str_contains($o, 'Auf Vorgabe zurücksetzen'), 'Einstellungen des Verbandbuchs');
check(!str_contains(aufruf($dir, '/personal/einstellungen', 'ben', ALLE), 'verband-schritte'), 'ohne das Recht nicht zu sehen');
$schritte = $post(['aktion' => 'verband-schritte', 'art' => 'sturz', 'text' => ['Praxisleitung informiert', 'Betriebsarzt'], 'nummer' => ['', '01234 000020'], 'tag' => ['', '']]);
check(str_contains(ort(aufruf($dir, '/personal/einstellungen', 'ben', ALLE, 'mitarbeiter', $schritte)), 'fehler='), 'Schritte nur mit Recht');
check(ort(aufruf($dir, '/personal/einstellungen', 'ben', 'verbandbuch', 'mitarbeiter', $schritte)) === '/personal/einstellungen?vb=sturz&ok=verband-schritte#vb-sturz' && str_contains(aufruf($dir, '/personal/einstellungen?vb=sturz', 'ben', 'verbandbuch'), 'data-frage="Vorgabe wiederherstellen?"'), 'Schritte gespeichert');
check(str_contains(aufruf($dir, '/personal/verbandbuch', 'anna', 'eigenes'), 'data-vb-anrufen="01234000020"'), 'Schritt mit Anrufknopf');
check(!preg_match('/geheim/', (string)file_get_contents("$dir/daten/personal.db")), 'nichts lesbar in der Datenbank');

// Der tägliche Haken löscht nach fünf Jahren und schreibt nichts davon ins Protokoll
$vorher = $z();
db($dir)->exec('INSERT INTO verbandbuch (marke, erstellt, inhalt) VALUES (\'alt\', ' . strtotime('-6 years') . ", 'x')");
exec('PRAXISHERZ_SUITE_HILFE=' . escapeshellarg(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php') . ' PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' ' . escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin ' . escapeshellarg(dirname(__DIR__) . '/lib/haken.php') . ' erinnern 2>&1', $aus, $rc);
check($vorher > 0 && $z() === $vorher && (int)db($dir)->query("SELECT COUNT(*) FROM verbandbuch WHERE marke = 'alt'")->fetchColumn() === 0, 'Haken löscht Altes: ' . implode(' ', $aus));
check(!str_contains(strtolower(implode("\n", $aus)), 'verband'), 'Protokoll nennt das Verbandbuch nicht');

echo "personal: Seiten des Verbandbuchs in Ordnung\n";
