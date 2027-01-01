<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Seiten des Moduls: Router, Rechte, Sitzungsschutz, Weiterleitung, Hinweise, feste Dateien. Jede Anfrage in einem eigenen Prozess mit open_basedir wie im Betrieb.
require __DIR__ . '/seitenhilfe.php';
use PraxisherzKalender\{Online, Pflege, Speicher, Terminarten, Termine, Zeit};

verbinden($dir);
Speicher::$data = "$dir/daten";
$k = modul($dir);
$inhalt = static fn(string $html): string => substr($html, (int)strpos($html, '<main'));

// ---- Leer: ein freundlicher Satz und der Weg dorthin, sonst nichts
foreach (['/', '/woche', '/vergeben'] as $s) {
    $h = $inhalt(anfrage($s)['html']);
    check(str_contains($h, 'Noch keine Terminzeiten') && str_contains($h, '/kalender/einstellungen#zeiten">') && str_contains($h, 'Terminzeiten eintragen</a>') && !str_contains($h, 'kal-schnell') && !str_contains($h, 'kal-form'), "leer: $s");
}
$h = $inhalt(anfrage('/', null, 'kalender')['html']);
check(str_contains($h, 'noch keine Terminzeiten eingetragen') && !str_contains($h, '/einstellungen'), 'leer, ohne Recht auf Einstellungen: kein Knopf');
check(str_contains(anfrage('/')['html'], '/kalender/assets/kalender.css?v=') && str_contains(anfrage('/')['html'], '/kalender/assets/kalender.js?v='), 'Dateien des Moduls');
$a = anfrage('/einstellungen');
check($a['code'] === 200 && str_contains($a['html'], 'Akuttermin') && !str_contains($a['html'], '10:00') && str_contains($a['html'], 'data-loeschen="Anlass löschen?"') && substr_count($a['html'], 'name="zeit[') === 7, 'Einstellungen: keine Zeiten vorgegeben');
// Nichts zeigen, was es noch nicht gibt; ohne das Modul Homepage steht bei „Online buchen“ nur der Grund
check(!str_contains($a['html'], 'homepage_anteil') && str_contains($a['html'], 'Dafür braucht es das Modul Homepage'), 'online geht erst mit dem Modul Homepage');
check(!preg_match('/Serie/i', strip_tags($inhalt($a['html']))) && preg_match('~name="modus" value="" checked~', $a['html']) === 1, 'Einstellungen nennen nur, was schon geht; Warteliste ab Werk aus');
check(preg_match('~<h2>Erinnerung und SMS</h2><span class="muted">Aus<~', $a['html']) === 1 && preg_match('~<h2>Verpasste Termine</h2><span class="muted">Aus<~', $a['html']) === 1, 'Erinnerung und Zähler sind aus, bis die Praxis sie einschaltet');

// ---- Einstellen, vergeben, abhaken – nur über die Formulare
$a = $tun(['aktion' => 'zeiten-speichern', 'art' => 'akut', 'zeit' => WOCHE, 'hoechstens' => '']);
check($a['code'] === 303 && str_ends_with($a['ort'], '#zeiten') && $text($a) === 'Zeiten gespeichert.', json_encode($a));
check(str_contains(anfrage('/einstellungen')['html'], '10:00–11:00'), 'Zeiten stehen im Formular');
$h = $inhalt(anfrage('/')['html']);
check(substr_count($h, 'class="kal-z frei"') === 24 && str_contains($h, '/kalender/vergeben?beginn=' . uhr('2027-01-12', '10:05') . '"'), 'heute und morgen je 12 Zeiten, die laufende (10:00 um 10:02) ist noch zu haben: ' . substr_count($h, 'class="kal-z frei"'));
check(str_contains($h, 'Nächster freier Termin: Akuttermin') && str_contains($h, 'Heute, 10:00') && str_contains($h, '10:00 eintragen</button>') && str_contains($h, 'Lieber Mi 08:00</button>') && str_contains($h, 'Heute, Dienstag 12. Januar') && str_contains($h, 'Morgen, Mittwoch 13. Januar'), 'Schnellleiste und Überschriften');
check(substr_count($h, 'kal-jetzt"><span>10:02') === 1 && !str_contains(anfrage('/?tag=2027-01-13')['html'], 'kal-jetzt"><span>'), 'Linie „jetzt“ nur heute');
check(!str_contains($h, 'Allen absagen') && !preg_match('/Warteliste|Serie|Erinner|Online|Homepage/', strip_tags($h)), 'ohne Termine nichts abzusagen; nur, was schon geht');
// Patientenkopf: überall gleich hinter dem Seitenkopf, vor allem anderen; ohne Zeiten und in den Einstellungen keiner
$kopf = '~</header><div class="pk-platz%s"><div data-kal-patient class="pk-gleich"[^>]*></div><noscript>.*?</noscript><section class="kal-verdeckt".*?</section></div>%s~s';
check(preg_match(sprintf($kopf, '', '(?:<div class="kal-hinweis.*)?<section class="card kal-schnell"'), $h) === 1 && preg_match(sprintf($kopf, ' kal-nur-mit', '<section class="card kal-woche"'), anfrage('/woche')['html']) === 1
    && preg_match(sprintf($kopf, '', '<div class="kal-zwei">'), anfrage('/vergeben')['html']) === 1 && !str_contains(anfrage('/einstellungen')['html'], 'pk-platz'), 'Patientenkopf über die ganze Breite');
$formular = $inhalt(anfrage('/vergeben?beginn=' . uhr('2027-01-12', '10:05'))['html']);
check(preg_match('/name="kennung" value="([0-9a-f]{32})"/', $formular, $m) === 1 && preg_match('/value="' . uhr('2027-01-12', '10:05') . '" checked data-wann="Di 12.01., 10:05 Uhr"/', $formular) === 1, 'Formular mit der gewählten Zeit');
check(substr_count($formular, 'data-kal-h="nm" hidden><p') === 1 && str_contains($formular, 'nachmittags nichts frei') && str_contains($formular, '<p data-kal-text="Guten Tag, Ihr Termin ist am {{Wochentag, Datum und Zeit.}}. Ihre Praxis Dr. Beispiel">Guten Tag, Ihr Termin ist am <span data-kal-satzzeit>…</span>. Ihre Praxis Dr. Beispiel</p>'), 'Tageszeiten und Wortlaut der SMS');
$in = ['aktion' => 'vergeben', 'terminart' => 'akut', 'beginn' => (string)uhr('2027-01-12', '10:05'), 'kennung' => $m[1], 'patient' => ['nachname' => '<b>Mustermann</b>', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01'], 'anliegen' => ['3'], 'anlass' => '"><script>x</script>', 'handy' => '0151 23456789', 'sms' => '1'];
$a = $tun($in);
check($text($a) === 'Termin vergeben.' && !preg_match('/Muster|0151|Fieber/', $a['ort']), 'Adresse ohne Patientendaten: ' . $a['ort']);
$h = anfrage(substr($a['ort'], strlen('/kalender')))['html'];
check(str_contains($h, '&lt;b&gt;Mustermann') && !str_contains($h, '<b>Mustermann') && !str_contains($h, '<script>x') && str_contains($h, 'geb. 01.04.1970') && str_contains($h, 'Rückgängig') && str_contains($h, 'Ist da') && str_contains($h, 'Termin vergeben.') && str_contains($h, 'class="kal-z gebucht wahl') && str_contains($h, 'Arzt fällt aus</a>'), 'Tag nach dem Vergeben');
check($text($tun($in)) === 'Dieser Termin steht schon in der Liste.' && str_contains($text($tun(['kennung' => ''] + $in)), 'nicht mehr frei'), 'zweiter Klick und belegte Zeit');
// Nach einem Fehler zurück auf die Seite des Formulars: belegte Zeit bietet das Einschieben an, sonst nichts
$a = $tun(['kennung' => '', 'von_seite' => 'vergeben'] + $in);
check(str_starts_with($a['ort'], '/kalender/vergeben?art=akut&beginn=' . $in['beginn'] . '&trotz=einschieben&') && !preg_match('/Muster|1970|0151/', $a['ort']), 'belegt → vergeben: ' . $a['ort']);
$h = $inhalt(anfrage(substr($a['ort'], strlen('/kalender')))['html']);
check(str_contains($h, 'nicht mehr frei') && str_contains($h, 'value="" checked data-kal-zeit data-kal-ein') && str_contains($h, 'value="10:05" data-kal-uhr') && str_contains($h, 'name="einschieben" value="1" data-kal'), 'Einschieben angeboten');
check(str_contains($formular, 'name="einschieben" value="1" disabled'), 'sonst nie von selbst einschieben');
$a = $tun(['kennung' => '', 'von_seite' => 'vergeben', 'patient' => ['nachname' => ''], 'beginn' => (string)uhr('2027-01-12', '10:10')] + $in);
check(str_contains($a['ort'], '/vergeben?art=akut&beginn=') && !str_contains($a['ort'], 'trotz') && str_contains($text($a), 'Patienten wählen'), 'ohne Patient: ' . $a['ort']);
$id = (int)Speicher::zeile('SELECT id FROM termine')['id'];

// ---- Verlegen, Angaben, Woche, Druck
$h = $inhalt(anfrage("/verlegen?id=$id")['html']);
check(str_contains($h, 'Di 12.01., 10:05 Uhr') && !str_contains($h, 'value="' . $in['beginn'] . '"') && str_contains($h, 'name="fassung"') && str_contains($h, 'SMS an 0151 23456789') && str_contains($h, 'Ihr Termin ist jetzt am <span data-kal-satzzeit>…</span>. Der bisherige Termin entfällt. Ihre Praxis Dr. Beispiel</p>') && str_contains($h, 'nicht beim Patienten hinterlegt'), 'Verlegen: andere Zeiten als die eigene');
check(preg_match('~</header><div class="pk-platz"><section class="patient-karte.*?</section><section class="kal-verdeckt".*?</section></div><div class="kal-zwei">~s', $h) === 1 && substr_count($h, 'pk-platz') === 1, 'Verlegen: Patient im Kopf');
$a = $tun(['aktion' => 'verlegen', 'id' => (string)$id, 'fassung' => '1', 'von_seite' => 'verlegen', 'beginn' => (string)uhr('2027-01-13', '08:10')]);
check($text($a) === 'Termin verlegt. Die SMS mit der alten Zeit wurde noch angehalten.' && str_contains($a['ort'], 'tag=2027-01-13'), json_encode($a));
check(anfrage("/verlegen?id=$id")['code'] === 303 && str_contains(anfrage('/verlegen?id=999')['ort'], 'fehler='), 'Verlegen eines verlegten oder unbekannten Termins');
// „Termin verlegt.“ steht schon neben „Rückgängig“: darunter nur, was noch zu wissen ist
$oben = $inhalt(anfrage(substr($a['ort'], strlen('/kalender')))['html']);
check(str_contains($oben, 'data-rueck=') && substr_count($oben, 'Termin verlegt') === 1 && str_contains($oben, '<p class="notice" role="status">Die SMS mit der alten Zeit'), 'Meldung nicht doppelt');
$r = Speicher::zeile('SELECT id FROM rueck');
check($text($tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id'], 'zurueck' => '2027-01-12'])) === 'Zurückgenommen. Die SMS zum Termin ging noch nicht hinaus. Bitte neu schicken.' && Termine::eins($k, $id)['uhr'] === '10:05', 'Rückgängig');
$h = $inhalt(anfrage("/angaben?id=$id")['html']);
check(preg_match('/name="anliegen\[\]" value="3" checked/', $h) === 1 && str_contains($h, 'value="0151 23456789"') && str_contains($h, '&quot;&gt;&lt;script&gt;'), 'Angaben vorbelegt');
check($text($tun(['aktion' => 'angaben', 'id' => (string)$id, 'von_seite' => 'angaben', 'anliegen' => ['1'], 'au' => '1', 'au_vor' => '1', 'au_tage' => '3', 'handy' => '0151 23456789', 'notiz' => 'Kommt mit Rollstuhl'])) === 'Angaben gespeichert.' && Termine::eins($k, $id)['au'] === ['ab' => '2027-01-11', 'tage' => 3], 'AU „1 Tag vorher“');
$a = $tun(['aktion' => 'angaben', 'id' => (string)$id, 'von_seite' => 'angaben', 'au' => '1', 'au_vor' => '4', 'au_tage' => '3']);
check(str_starts_with($a['ort'], "/kalender/angaben?id=$id&fehler=") && str_contains($text($a), 'höchstens 3 Tage'), 'AU 4 Tage vorher geht nicht');
$h = $inhalt(anfrage('/')['html']);
check(str_contains($h, 'AU ab 11.01. für 3 Tage (bis 13.01.)') && str_contains($h, 'Kommt mit Rollstuhl') && str_contains($h, 'data-loeschen="Termin absagen?"') && str_contains($h, "/verlegen?id=$id"), 'Zeile mit Marken und Menü');
$h = $inhalt(anfrage('/woche')['html']);
check(substr_count($h, 'class="kal-wspalte') === 5 && substr_count($h, 'class="frei"') === 48 && str_contains($h, '11. bis 15. Januar 2027') && preg_match('/class="belegt gebucht"[^>]*title="10:05 &lt;b&gt;Mustermann/', $h) === 1, 'Woche: ' . substr_count($h, 'class="frei"'));
$h = anfrage('/druck?tag=2027-01-12')['html'];
check(str_contains($h, 'Praxis Dr. Beispiel') && str_contains($h, '&lt;b&gt;Mustermann') && substr_count($h, 'class="frei"') === 11 && str_contains($h, 'data-drucken') && !preg_match('/<script(?! src)/', $h) && !str_contains($h, '0151'), 'Druck ohne Handynummern');

// ---- Kleine Abfragen des Skripts
$j = static fn(array $a): array => (array)json_decode($a['html'], true);
$max = ['patient' => ['nachname' => '<b>Mustermann</b>', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01'], 'praxisherz-csrf' => CSRF];
$a = $j(anfrage('/patient', $max));
check($a['handy'] === '' && count($a['termine']) === 1 && $a['termine'][0]['wann'] === 'Di 12.01., 10:05 Uhr' && $a['fremd'] === null, json_encode($a));
check($j(anfrage('/patient', ['patient' => ['nachname' => 'Anders', 'vorname' => 'Ada', 'geburtsdatum' => '1980-01-01']] + $max))['termine'] === [], 'anderer Patient');
check(anfrage('/patient', ['praxisherz-csrf' => 'x'] + $max)['code'] === 403 && anfrage('/patient')['code'] === 405 && anfrage('/patient', $max, 'einstellen')['code'] === 403 && anfrage('/patient', ['patient' => 'x'] + $max)['code'] === 422, 'Abfrage zum Patienten nur mit Sitzungsmarke und Recht');
$a = $j(anfrage('/frei?art=akut&tag=2027-01-12&ohne=0'));
check(count($a['zeiten']) === 11 && $a['zeiten'][0]['uhr'] === '10:00' && $j(anfrage('/frei?art=akut&tag=2027-01-16'))['text'] === 'An diesem Tag gibt es keine Terminzeiten.' && anfrage('/frei?art=akut&tag=quatsch')['code'] === 422, 'freie Zeiten eines Tages');
// ---- Wunschzeit und Termin am Anliegen des Telefons: Rechte, Sitzungsmarke, nie Angaben zu anderen
$a = anfrage('/wunsch?art=akut&text=' . rawurlencode('in 6 Wochen'));
check(count($j($a)['tage']) > 1 && $j($a)['beste'] > 0 && !str_contains($a['html'], 'Mustermann') && $j(anfrage('/wunsch?art=akut&text=irgendwann'))['fehler'] !== '' && anfrage('/wunsch?art=akut&text=', null, 'einstellen')['code'] === 403, 'freie Zeiten zur Wunschzeit: ' . substr($a['html'], 0, 300));
$kopf = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF];
check(anfrage('/anliegen', [], 'einstellen', $kopf)['code'] === 403 && anfrage('/anliegen', [], 'kalender')['code'] === 403 && anfrage('/anliegen', null, 'kalender', $kopf)['code'] === 405 && anfrage('/anliegen', [], 'kalender', $kopf + ['HTTP_SEC_FETCH_SITE' => 'cross-site'])['code'] === 403, 'Termin am Anliegen nur mit Recht, Marke und von hier');
check(anfrage('/anliegen', [], 'kalender', $kopf)['code'] === 422, 'ohne Schritt geschieht nichts');
$h = $inhalt(anfrage('/vergeben?vorgang=' . str_repeat('a', 32))['html']);
check(str_contains($h, 'Die Angaben aus dem Telefon sind nicht mehr da.') && !str_contains($h, 'name="vorgang"'), 'abgelaufen: sagt es und gehört zu keinem Anliegen');
$vor = $j(anfrage('/stand'))['stand'];
check($tun(['aktion' => 'stand', 'id' => $id, 'stand' => 'da'])['code'] === 303 && Termine::eins($k, $id)['stand'] === 'da', 'Ist da');
check($j(anfrage('/stand'))['stand'] !== $vor && $j(anfrage('/stand'))['stand'] === $j(anfrage('/stand'))['stand'], 'Prüfwert ändert sich mit jeder Änderung');
check(str_contains($inhalt(anfrage('/')['html']), 'da 10:02') && str_contains(anfrage('/')['html'], 'Doch nicht da') && anfrage("/verlegen?id=$id")['code'] === 303, 'ist da: nicht mehr verlegen');
check(str_contains($inhalt(anfrage('/')['html']), '<button class="primary small">Fertig') && !str_contains($h = $inhalt(anfrage('/?sperren=10:20-10:40')['html']), '<button class="primary small">Fertig') && str_contains($h, '<button class="primary">Sperren'), 'ein grüner Knopf je Karte: beim Sperren „Sperren“');
$h = $inhalt(anfrage('/ausfall?von=2027-01-12')['html']);
check(str_contains($h, '1 Patient ist schon da') && str_contains($h, 'Es muss kein Termin abgesagt werden.') && !str_contains($h, 'kein Termin vergeben'), 'Arzt fällt aus: nur noch Wartende, kein Widerspruch: ' . strip_tags($h));
// Gefälschte Meldung wird nicht angezeigt
check(!str_contains(anfrage('/?ok=Bitte+anrufen&s=0')['html'], 'Bitte anrufen'), 'Meldung nur mit Unterschrift');

// ---- Arzt fällt aus: nur mit Recht, sagt vorher, wer eine Nachricht bekommt; Zurückholen, auch wenn die Zeit inzwischen vergeben ist
$t2 = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-13', '08:00'), 'patient' => MAX, 'handy' => '0151 23456789'], 'Carla')['id'];
$t3 = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-13', '08:05'), 'patient' => ['nachname' => 'Ohnehandy']], 'Carla')['id'];
$h = $inhalt(anfrage('/?tag=2027-01-13')['html']);
check(preg_match('~class="kal-zahlen-zeile">.*href="/kalender/ausfall\?von=2027-01-13">.*Arzt fällt aus</a></div>~s', $h) === 1 && !str_contains($h, 'Allen absagen'), 'Knopf oben neben den Zahlen');
check(!str_contains(anfrage('/?tag=2027-01-13', null, 'kalender')['html'], 'Arzt fällt aus') && str_contains(anfrage('/ausfall', null, 'kalender')['html'], 'Dafür fehlt Ihnen das Recht. Bitte den Admin fragen.'), 'nur mit Recht zu sehen');
$h = $inhalt(anfrage('/ausfall?von=2027-01-13')['html']);
check(str_contains($h, '<strong>2 Termine</strong> an 1 Tag') && str_contains($h, '1 bekommt eine SMS · <strong>1 bitte anrufen</strong>') && str_contains($h, '2 Termine absagen</button>') && str_contains($h, 'Mi 13.01., ganzer Tag') && preg_match('/name="sperren" value="1" checked/', $h) === 1, 'Vorschau: ' . strip_tags($h));
check(Termine::eins($k, $t2)['stand'] === 'gebucht' && Speicher::zahl('SELECT COUNT(*) FROM ausfaelle') === 0, 'Ansehen ändert nichts');
preg_match_all('/<input type="hidden" name="([a-z]+)" value="([^"]*)"/', (string)strstr($h, 'value="ausfall-eintragen"'), $m);
$a = $tun(['aktion' => 'ausfall-eintragen', 'weiter' => 'anruf', 'ids' => [(string)$t2]] + array_combine($m[1], $m[2]));
check($a['ort'] === '/kalender/?tag=2027-01-13' && Termine::eins($k, $t2)['stand'] === 'abgesagt' && Termine::eins($k, $t3)['stand'] === 'gebucht', 'nur, wer angehakt ist: ' . json_encode($a['ort']));
$h = $inhalt(anfrage('/')['html']); check(str_contains($h, '1 Termin abgesagt.') && str_contains($h, 'Die Nachricht geht in etwa 3 Minuten hinaus.') && str_contains($h, 'value="ausfall-rueck"'), 'Kasten mit „Rückgängig“ auf der Tagesseite');
check(!str_contains(anfrage('/', null, 'kalender')['html'], 'value="ausfall-rueck"') && str_contains(anfrage('/woche')['html'], '1 Termin abgesagt.'), '„Rückgängig“ nur mit Recht, Kasten auch in der Woche');
check(str_contains($inhalt(anfrage('/?tag=2027-01-13')['html']), '1 abgesagt</summary>'), 'Abgesagte bleiben sichtbar');
$ohneSms = $inhalt(anfrage('/?tag=2027-01-13&id=' . $t2)['html']);
check(str_contains($ohneSms, '<details class="kal-weg" open>') && !str_contains($ohneSms, 'Absage ohne SMS'), 'Liste aufgeklappt, SMS ist unterwegs');
Speicher::tun('UPDATE nachrichten SET stand = \'zurueck\' WHERE termin = ?', [$t2]);
check(str_contains($inhalt(anfrage('/?tag=2027-01-13')['html']), 'Absage ohne SMS'), 'wen man noch anrufen muss, steht dabei');
$frueher = Zeit::$jetzt; Zeit::$jetzt = uhr('2027-01-12', '10:03');      // nach dem Ausfall vergeben; der Tag blieb für neue Termine offen
Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-13', '08:00'), 'patient' => ['nachname' => 'Schneller']], 'Carla');
Zeit::$jetzt = $frueher;
$a = $tun(['aktion' => 'zurueckholen', 'id' => (string)$t2, 'von_tag' => '2027-01-13']);
$h = $inhalt(anfrage(substr($a['ort'], strlen('/kalender')))['html']);
check(str_contains($a['ort'], "nochmal=$t2") && str_contains($h, 'Trotzdem einschieben') && $tun(['aktion' => 'zurueckholen', 'id' => (string)$t2, 'einschieben' => '1'])['code'] === 303 && Termine::eins($k, $t2)['stand'] === 'gebucht', 'Zurückholen auf eine vergebene Zeit');

// ---- Tag für neue Termine sperren: unauffällig unten, deutlich oben, ein Klick hebt es auf
$h = $inhalt(anfrage('/?tag=2027-01-15')['html']);
check(str_contains($h, '<button class="link"') && str_contains($h, 'Tag für neue Termine sperren</button>') && !str_contains($h, 'kal-sperre"') && !str_contains($h, 'Allen absagen'), 'sperren auch ohne Absagen');
check(!str_contains(anfrage('/?tag=2027-01-16')['html'], 'Tag für neue Termine sperren') && !str_contains(anfrage('/?tag=2027-01-11')['html'], 'Tag für neue Termine sperren'), 'nicht an Tagen ohne Terminzeiten und nicht nachträglich');
$vor = $j(anfrage('/stand'))['stand'];
$a = $tun(['aktion' => 'tag-sperren', 'tag' => '2027-01-15', 'von_tag' => '2027-01-15'], 'kalender');
check(str_starts_with($a['ort'], '/kalender/?tag=2027-01-15&') && $text($a) === 'Der Tag ist für neue Termine gesperrt.' && $j(anfrage('/stand'))['stand'] !== $vor, 'gesperrt; andere PCs laden neu');
$h = strstr($inhalt(anfrage('/?tag=2027-01-15')['html']), 'kal-naechster', true);
check(str_contains($h, '<strong>Für neue Termine gesperrt</strong>') && str_contains($h, 'Aufheben</button>') && str_contains($h, '/vergeben?art=akut&amp;beginn=' . uhr('2027-01-15', '10:00') . '&amp;trotz=einschieben') && !str_contains($h, 'Tag für neue Termine sperren') && !str_contains($h, 'class="kal-z frei"') && str_contains($h, '<strong>0 frei</strong>') && str_contains($h, 'kein Termin vergeben'), 'gesperrter Tag');
$h = $inhalt(anfrage('/vergeben?art=akut&beginn=' . uhr('2027-01-15', '10:00') . '&trotz=einschieben')['html']);
check(str_contains($h, 'value="10:00" data-kal-uhr') && str_contains($h, 'name="tag" value="2027-01-15"') && str_contains($h, 'name="einschieben" value="1" data-kal'), 'Trotzdem einschieben: Tag und Uhrzeit stehen schon da');
check($j(anfrage('/frei?art=akut&tag=2027-01-15')) === ['text' => 'Für neue Termine gesperrt. Einschieben geht trotzdem.', 'zeiten' => []], 'freie Zeiten am gesperrten Tag');
$h = $inhalt(anfrage('/woche?tag=2027-01-15')['html']);
check(substr_count($h, '<p class="kal-wzu">Für neue Termine gesperrt</p>') === 1 && !str_contains($h, 'beginn=' . uhr('2027-01-15', '10:00')), 'Woche');
check(str_contains(anfrage('/druck?tag=2027-01-15')['html'], 'Für neue Termine gesperrt'), 'Druck');
check($text($tun(['aktion' => 'tag-freigeben', 'tag' => '2027-01-15'], 'kalender')) === 'Der Tag ist wieder offen für neue Termine.' && str_contains($inhalt(anfrage('/?tag=2027-01-15')['html']), 'class="kal-z frei"'), 'aufgehoben');
check($text($tun(['aktion' => 'tag-sperren', 'tag' => '2027-01-15'], 'einstellen')) === 'Dafür fehlt das Recht.' && $text($tun(['aktion' => 'tag-sperren', 'tag' => ['x']])) === 'Bitte den Tag angeben.' && str_contains($text($tun(['aktion' => 'tag-sperren', 'tag' => '2027-01-11'])), 'schon vorbei'), 'Recht und Eingaben');

// ---- Zweite Terminart mit 30 Minuten, nur über die Einstellungen
$a = $tun(['aktion' => 'art-speichern', 'art' => '', 'name' => 'Gespräch', 'dauer' => '30', 'farbe' => '4', 'symbol' => 'herz']);
check(preg_match('/art=(t[0-9a-f]{10})/', $a['ort'], $n) === 1, json_encode($a));
$tun(['aktion' => 'zeiten-speichern', 'art' => $n[1], 'zeit' => ['do' => '14-16']]);
$h = $inhalt(anfrage('/')['html']);
check(substr_count($h, 'data-kal-art>') === 2 && str_contains($h, 'data-kal-fuer="' . $n[1] . '"') && str_contains($h, 'Do 14.01. 14:00 eintragen'), 'Schnellleiste mit zwei Terminarten');
$h = $inhalt(anfrage('/woche')['html']);
check(substr_count($h, '</b> frei<svg') === 4 && str_contains($h, 'kal-wblock pf-4'), 'Woche: lange Termine als Zeilen');
check(str_contains($inhalt(anfrage('/vergeben?art=' . $n[1])['html']), 'Gespräch · 30 Min.') && str_starts_with($tun(['aktion' => 'zeiten-speichern', 'art' => $n[1], 'zeit' => ['do' => 'abends']])['ort'], '/kalender/einstellungen?art=' . $n[1] . '&fehler='), 'Vergeben und Fehler bei der richtigen Terminart');

// ---- Geschlossen: nichts frei, der Termin steht unter „klären“
verbinden($dir, [['id' => 'e1', 'art' => 'urlaub', 'titel' => 'Praxisurlaub', 'von' => '2027-01-13', 'bis' => '2027-01-13']]);
$h = $inhalt(anfrage('/?tag=2027-01-13')['html']);
check(str_contains($h, 'Geschlossen</span>') && !preg_match('/<h2>Morgen.*?class="kal-z frei".*?kal-naechster/s', $h) && str_contains($h, 'Mittwoch 13. Januar: geschlossen (Praxisurlaub)') && preg_match('~card kal-kl"(.*?)</section>~s', $h, $m) === 1 && substr_count($m[1], '<li>') === 1 && !str_contains($m[1], "id=$t3#"), 'geschlossener Tag; was bei „Arzt fällt aus“ bewusst stehen blieb, steht nicht noch einmal da');
check(str_contains($inhalt(anfrage('/woche')['html']), 'Geschlossen: '), 'Woche zeigt den geschlossenen Tag');
// Paket „zeiten“ fehlt: Seiten gehen weiter, das Team wird gewarnt
check(!str_contains($h, 'sind hier nicht bekannt'), 'mit Paket keine Warnung');
file_put_contents("$dir/verb/kalender.json", '{}');
check(str_contains($inhalt(anfrage('/')['html']), 'Urlaub, Feiertage und geschlossene Stunden sind hier nicht bekannt') && anfrage('/woche')['code'] === 200 && anfrage('/vergeben')['code'] === 200, 'ohne Paket: Warnung');
unlink("$dir/verb/kalender.json");
check(anfrage('/')['code'] === 200, 'ohne jede Verbindung');
verbinden($dir);

// ---- Rechte und Sitzungsschutz (Gegenproben)
check(anfrage('/', null, '')['code'] === 403, 'ohne Recht');
check(anfrage('/einstellungen', null, 'kalender')['code'] === 403 && !str_contains(anfrage('/', null, 'kalender')['html'], '/kalender/einstellungen'), 'MFA ohne Einstellungen');
check(str_ends_with(anfrage('/', null, 'einstellen')['ort'], '/einstellungen') && anfrage('/patient-karte', [], 'einstellen')['code'] === 403 && anfrage('/druck', null, 'einstellen')['code'] === 403 && anfrage('/woche', null, 'einstellen')['code'] === 403, 'nur einstellen: keine Patienten');
check($text($tun(['aktion' => 'zeiten-speichern', 'art' => 'akut', 'zeit' => []], 'kalender')) === 'Dafür fehlt das Recht.' && Terminarten::zeitenText('akut') !== '', 'Zeiten nur mit Recht');
check($text($tun(['aktion' => 'ausfall-eintragen'], 'kalender')) === 'Dafür fehlt das Recht.' && $text($tun(['aktion' => 'alle-absagen', 'tag' => '2027-01-12'])) === 'Unbekannte Aktion.', 'Arzt fällt aus nur mit Recht');
check(anfrage('/aktion', ['praxisherz-csrf' => 'falsch'] + $in)['code'] === 403 && anfrage('/aktion', $in)['code'] === 403, 'ohne Sitzungsmarke');
check($tun($in, 'kalender', ['HTTP_SEC_FETCH_SITE' => 'cross-site'])['code'] === 403, 'von einer fremden Seite');
check($text($tun(['aktion' => ['x']])) === 'Unbekannte Aktion.' && $text($tun(['aktion' => 'gibtesnicht'])) === 'Unbekannte Aktion.', 'unbekannte Aktion');
foreach ([['beginn' => ['x']], ['beginn' => '-1'], ['terminart' => 'gibtesnicht'], ['patient' => 'x'], ['anliegen' => 'x'], ['handy' => ['x']], ['au' => 1, 'au_ab' => ['x'], 'au_tage' => ['x']]] as $falsch) check($tun($falsch + ['kennung' => ''] + $in)['code'] === 303, 'verbogene Eingabe: ' . json_encode($falsch));
check(anfrage('/gibtesnicht')['code'] === 404 && anfrage('/assets/../index.php')['code'] === 404 && anfrage('/assets/kalender.php')['code'] === 404, 'unbekannte Seite');
check(str_contains(anfrage('/assets/kalender.css', null, '')['html'], '.kal-liste'), 'feste Datei');
$s = anfrage('/links'); check($s['code'] === 200 && str_contains($s['html'], '<h1>Terminlinks</h1>') && str_contains($s['html'], 'wurde kein Terminlink verschickt') && anfrage('/links', null, 'einstellen')['code'] === 403, 'Seite „Terminlinks“, nur mit Recht');
$mehrere = static fn(?array $p, string $rechte = 'kalender', array $server = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF]): array => anfrage('/mehrere', $p, $rechte, $server);
check($mehrere([])['code'] === 200 && json_decode($mehrere([])['html'], true) === ['zeilen' => []] && $mehrere([], 'einstellen')['code'] === 403 && $mehrere([], 'kalender', [])['code'] === 403 && $mehrere(null)['code'] === 405, 'Vorschlag für mehrere Termine: Recht, Sitzung, nur POST');
$n = Speicher::zahl('SELECT COUNT(*) FROM termine');
check(str_contains($text($tun(['mehr' => ['1', '2'], 'kennung' => ''] + $in)), 'Es wurde noch nichts eingetragen') && Speicher::zahl('SELECT COUNT(*) FROM termine') === $n, 'mehrere Zeiten auf einmal, die es nicht gibt: nichts');

// ---- Hinweise: ohne Patientendaten
$a = anfrage('/hinweise');
$d = json_decode($a['html'], true);
check(array_column($d['hinweise'], 'titel') === ['Termine heute', 'Terminzeiten in T2med'] && !preg_match('/Muster|Fieber/', $a['html']), $a['html']);
// ---- Handynummer: hinterlegt, noch nicht, eine andere – Antwort für das Formular, Warnung und Rückfrage am Termin
use Praxisherz\Core\Verzeichnis;
mkdir("$dir/patienten"); mkdir("$dir/meldungen");
$schreiben = static function () use ($dir) { Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); };
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; PraxisherzPatienten::verzeichnis();
$schreiben();
Verzeichnis::speichern(0, ['nummer' => '4712', 'vorname' => 'Karin', 'nachname' => 'Musterfrau', 'geburt' => '1965-03-02', 'handy' => '0171 2345678'], 'patient');
Verzeichnis::speichern(0, ['nummer' => '4713', 'vorname' => 'Pia', 'nachname' => 'Beispiel', 'geburt' => '1980-05-02'], 'patient');
$karin = ['nummer' => '4712', 'vorname' => 'Karin', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1965-03-02'];
$pia = ['nummer' => '4713', 'vorname' => 'Pia', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-02'];
$frage = static fn(array $p, string $handy = '', array $mehr = []): array => $j(anfrage('/patient', $mehr + ['patient' => $p, 'handy' => $handy, 'art' => 'akut', 'praxisherz-csrf' => CSRF]));
$a = $frage($karin);
check($a['handy'] === '0171 2345678' && $a['nummer']['eigen'] && $a['texte']['eigen']['text'] === 'Guten Tag, Ihr Termin ist am {{Wochentag, Datum und Zeit.}}. Nur für akute Beschwerden, keine anderen Anliegen. Ihre Praxis Dr. Beispiel' && $a['texte']['sonst']['text'] === 'Guten Tag, Ihr Termin ist am {{Wochentag, Datum und Zeit.}}. Ihre Praxis Dr. Beispiel' && $a['was']['eigen'] === 'Tag und Uhrzeit', json_encode($a, JSON_UNESCAPED_UNICODE));
$b = $frage($karin, '0151 23456789');
check(!$b['nummer']['eigen'] && !$b['nummer']['eintragen'] && $b['nummer']['anders'] === '0171 2345678' && $b['nummer']['lesbar'] === '0151 23456789', 'andere Nummer: ' . json_encode($b['nummer']));
check($frage($pia, '0151 23456789')['nummer']['eintragen'] === true && $frage($pia)['nummer'] === null && $frage(['nachname' => 'Beispiel', 'vorname' => 'Jonas', 'geburtsdatum' => '1985-03-02'], '0151 23456789')['nummer']['eintragen'] === false, 'eintragen nur mit Eintrag im Verzeichnis');
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'nennen' => ['name', 'termin']]]);
check($frage($karin)['was'] === ['eigen' => 'Name, Terminart, Tag und Uhrzeit', 'sonst' => 'Tag und Uhrzeit'], 'Schnellleiste sagt, was die SMS nennt');
$x = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-14', '10:00'), 'patient' => $karin, 'handy' => '0151 23456789'], 'Carla')['id'];
$h = $inhalt(anfrage('/?tag=2027-01-14')['html']);
check(substr_count($h, 'Andere Nummer als hinterlegt:</strong> 0151 23456789 statt 0171 2345678') === 2 && str_contains($h, 'data-frage="An die andere Nummer senden?"') && str_contains($h, 'name="sms" value="1"> Bestätigung per SMS') && str_contains($h, 'title="Text: Guten Tag, Ihr Termin ist am Donnerstag, 14. Januar um 10:00 Uhr. Ihre Praxis Dr. Beispiel"'), 'Menü am Termin warnt und fragt');
$h = $inhalt(anfrage("/verlegen?id=$x")['html']);
check(str_contains($h, 'name="anders" value="' . $b['nummer']['marke'] . '" form="kal-form"') && str_contains($h, 'data-kal-frage="An die andere Nummer senden?"') && !str_contains($h, 'checked> SMS an') && str_contains($h, 'Ihr Termin ist jetzt am <span'), 'Verlegen warnt und fragt');
check(str_contains($text($tun(['aktion' => 'sms', 'id' => $x])), 'andere Handynummer') && $text($tun(['aktion' => 'sms', 'id' => $x, 'anders' => $b['nummer']['marke']])) === 'SMS wird verschickt.', 'SMS nur nach der Warnung');
$h = $inhalt(anfrage("/angaben?id=$x")['html']);
check(str_contains($h, 'data-kal-nummer data-termin="' . $x . '"') && $frage([], '0171 2345678', ['termin' => (string)$x])['nummer']['eigen'] === true && isset($frage([], '', ['termin' => '99999'])['error']), 'Angaben ändern fragt nach der Nummer am Termin');
Termine::absagen($k, $x, 'x');
$a = $tun(['aktion' => 'vergeben', 'terminart' => 'akut', 'beginn' => (string)uhr('2027-01-14', '10:00'), 'patient' => $pia, 'handy' => '0151 23456789', 'stimmt' => '+4915123456789', 'sms' => '1']);
check($text($a) === 'Termin vergeben. Handynummer beim Patienten eingetragen.' && !preg_match('/0151|4915|Pia|4713/', $a['ort']) && count(glob("$dir/meldungen/*.json")) === 1, 'eingetragen: ' . $a['ort']);
verbinden($dir);
// ---- Akuttermine online: einschalten, Tagesliste, holen, klären, anhalten
Zeit::$jetzt = uhr('2027-01-12', '10:02');
mkdir("$dir/homepage", 0770);
Online::$austausch = "$dir/homepage";
$h = $inhalt(anfrage('/einstellungen')['html']);
check(str_contains($h, 'name="homepage_anteil"') && str_contains($h, 'Diese Zeiten sind in T2med gesperrt: <strong>Mo 10:00–11:00') && str_contains($h, 'Online-Buchung einschalten</button>') && substr_count($h, 'value="woerter-entfernen"') > 30, 'Einstellungen „Online buchen“ und Wörter');
check(str_contains($h, 'Heute 12 Zeiten: <strong>6 online, 6 sofort für Sie.</strong>') || preg_match('/(Heute|Morgen) \d+ Zeiten: <strong>/', $h) === 1, 'Beispiel zum Anteil');
$ein = ['aktion' => 'online-speichern', 'art' => 'akut', 'online' => '1', 'vorlauf_tage' => '0', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'woerter' => '1'];
$a = $tun($ein);
check(str_ends_with($a['ort'], '#online') && $text($a) === 'Zum Einschalten bitte beide Haken setzen.', 'ohne Haken: ' . $text($a));
check($tun($ein, 'kalender')['code'] === 303 && !Online::arten() && $text($tun(['gesperrt' => '1'] + $ein, 'kalender')) !== '' && !Online::arten(), 'nur mit dem Recht „einstellen“');
check(str_contains($text($tun(['gesperrt' => '1'] + $ein)), 'eingeschaltet') && soll()['buchen'] === true, 'eingeschaltet');
$h = $inhalt(anfrage('/')['html']);
check(str_contains($h, 'Noch kein Kontakt zur Homepage') && str_contains($h, '>Anhalten</button>'), 'Tagesseite: Zustand und Notschalter');
Speicher::zuruecksetzen();
bote(); Online::schritt($k); bote();
$h = $inhalt(anfrage('/')['html']);
$n = count(angebot());
check($n > 0 && substr_count($h, 'class="kal-z frei online"') === $n + count(angebot('2027-01-13')) && substr_count($h, 'Holen und vergeben</button>') === $n && str_contains($h, 'Online buchbar. Letzter Kontakt zur Homepage 10:02.') && str_contains($h, $n . ' online angeboten'), 'Tagesliste zeigt online angebotene Zeiten: ' . $n);
$erste = angebot()[0];
$h = $inhalt(anfrage('/vergeben?art=akut&beginn=' . uhr('2027-01-12', '10:50'))['html']);
check(str_contains($h, 'Früher: Heute, ' . $erste), 'Vergeben nennt die frühere online angebotene Zeit');
check(substr_count($inhalt(anfrage('/woche')['html']), 'class="online" title=') === $n + count(angebot('2027-01-13')), 'Woche');
// Holen: nur POST mit Sitzungsmarke und Recht
$b = ['praxisherz-csrf' => CSRF, 'art' => 'akut', 'beginn' => (string)uhr('2027-01-12', $erste)];
check(anfrage('/online/holen')['code'] === 405 && anfrage('/online/holen', ['praxisherz-csrf' => 'x'] + $b)['code'] === 403 && anfrage('/online/holen', $b, 'einstellen')['code'] === 403 && anfrage('/online/holen', ['art' => 'nichts'] + $b)['code'] === 422 && in_array($erste, angebot(), true), 'geschützt');
check($j(anfrage('/online/holen', $b))['stand'] === 'wartet' && !in_array($erste, angebot(), true), 'wird geholt');
bote();
$a = $j(anfrage('/online/stand', $b));
check($a['stand'] === 'geholt' && $a['wann'] === "Di 12.01., $erste Uhr", json_encode($a));
check(str_contains($inhalt(anfrage('/vergeben?art=akut&beginn=' . $b['beginn'])['html']), 'value="' . $b['beginn'] . '" checked'), 'geholte Zeit steht zur Wahl');
// Gebucht: Marken, Freitext in Anführungszeichen, zu klären; der Hinweis nennt nie den Patienten
$zeit = angebot('2027-01-13')[1];
$bu = bucht($zeit, ['fuer' => 'kind', 'text' => '<i>Husten</i>', 'nachname' => 'Neumann', 'vorname' => 'Mia', 'geburtsdatum' => '2019-05-06'], '2027-01-13');
$h = $inhalt(anfrage('/?tag=2027-01-13')['html']);
check(!str_contains($h, 'Neumann'), 'die Seite selbst holt nichts ab');
Speicher::zuruecksetzen(); Online::schritt($k);
$h = $inhalt(anfrage('/?tag=2027-01-13')['html']);
check(str_contains($h, '<span class="tag blau">online</span>') && str_contains($h, 'für das Kind') && str_contains($h, '„&lt;i&gt;Husten&lt;/i&gt;“') && str_contains($h, 'Nummer vom Patienten angegeben') && !str_contains($h, '<i>Husten'), 'Zeile des Termins');
check(str_contains($h, 'Bitte klären</h2>') && str_contains($h, 'Neumann, Mia</span><span class="kal-statt" aria-hidden="true">•••••</span> steht so nicht im Verzeichnis') && str_contains($h, 'nie bestätigen'), 'zu klären');
$a = anfrage('/hinweise');
check(str_contains($a['html'], 'Online-Buchung klären') && !preg_match('/Neumann|Mia|Husten|2019/', $a['html']), 'Hinweis ohne Patient');
$id2 = (int)Speicher::zeile('SELECT id FROM klaeren WHERE erledigt = 0')['id'];
check($tun(['aktion' => 'klaeren-erledigt', 'id' => (string)$id2, 'von_tag' => '2027-01-13'], 'einstellen')['code'] === 303 && Speicher::zahl('SELECT COUNT(*) FROM klaeren WHERE erledigt = 0') === 1, 'nur mit dem Recht „kalender“');
$a = $tun(['aktion' => 'klaeren-erledigt', 'id' => (string)$id2, 'von_tag' => '2027-01-13'], 'kalender');
check($a['ort'] === '/kalender/?tag=2027-01-13' && Speicher::zeile('SELECT wer FROM klaeren WHERE id = ?', [$id2])['wer'] === 'Carla Muster' && !str_contains(anfrage('/')['html'], 'Bitte klären</h2>'), 'erledigt');
$t3 = (int)Speicher::zeile('SELECT termin FROM online_eingang WHERE buchung = ?', [$bu])['termin'];
check($text($tun(['aktion' => 'angaben', 'id' => (string)$t3, 'von_seite' => 'angaben', 'anlass' => 'Husten', 'handy' => '0170 1234567'])) === 'Angaben gespeichert.' && Termine::eins($k, $t3)['fuer'] === 'kind', 'Angaben ändern behält „für das Kind“');
// Anhalten: ein Klick, jeder mit dem Recht „kalender“
$a = $tun(['aktion' => 'online-anhalten', 'von_tag' => '2027-01-12'], 'kalender');
$h = $inhalt(anfrage('/', null, 'kalender')['html']);
check($a['code'] === 303 && soll()['buchen'] === false && str_contains($h, 'Online-Buchung angehalten seit 10:02 (Carla Muster)') && str_contains($h, 'Wieder einschalten</button>'), 'angehalten');
check(str_contains(anfrage('/hinweise')['html'], 'Online-Buchung angehalten') && $text($tun(['aktion' => 'online-weiter', 'von_tag' => '2027-01-12'], 'kalender')) === 'Online-Buchung läuft wieder.' && soll()['buchen'] === true, 'und weiter');
Speicher::zuruecksetzen();
Speicher::setzen('online_halt', json_encode(['name' => '', 'zeit' => Zeit::$jetzt, 'grund' => 'zurueckgesetzt']));
$h = $inhalt(anfrage('/', null, 'kalender')['html']);
check(str_contains($h, 'älteren Stand') && !str_contains($h, 'Wieder einschalten') && !str_contains($h, 'Geprüft, weiter') && str_contains($text($tun(['aktion' => 'online-weiter', 'von_tag' => '2027-01-12'], 'kalender')), 'nur, wer'), 'zurückgesetzt: prüfen, wer einstellen darf');
check(str_contains($inhalt(anfrage('/')['html']), 'Geprüft, weiter</button>') && $text($tun(['aktion' => 'online-geprueft', 'von_tag' => '2027-01-12'])) === 'Online-Buchung läuft wieder.', 'geprüft');
// Wörter: ergänzen, entfernen, Schlagwörter am Anlass
$a = $tun(['aktion' => 'woerter-ergaenzen', 'liste' => 'notfall', 'woerter' => 'Herzrasen, atemnot']);
check(str_ends_with($a['ort'], '#woerter') && $text($a) === 'Ein Wort ergänzt.' && in_array('Herzrasen', soll()['texte']['notfall'], true), $text($a));
check($text($tun(['aktion' => 'woerter-entfernen', 'liste' => 'notfall', 'wort' => 'Herzrasen'])) === 'Wort entfernt.' && !in_array('Herzrasen', soll()['texte']['notfall'], true) && str_contains($text($tun(['aktion' => 'woerter-ergaenzen', 'liste' => 'notfall', 'woerter' => 'ab'])), 'zu kurz'), 'entfernt');
check(str_contains($inhalt(anfrage('/einstellungen')['html']), 'Zuletzt geändert am 12.01., 10:02 von Carla Muster'), 'Name und Zeit an der Liste');
$tun(['aktion' => 'anlass-speichern', 'id' => '3', 'name' => 'Fieber', 'symbol' => 'thermometer', 'pos' => '2', 'aktiv' => '1', 'woerter' => 'Hitze, frösteln']);
check(array_column(soll()['texte']['anlaesse'], 'woerter', 'id')[3] === ['frösteln', 'Hitze'], 'Schlagwörter: ' . json_encode(array_column(soll()['texte']['anlaesse'], 'woerter', 'id')[3] ?? null));
$tun(['aktion' => 'anlass-speichern', 'id' => '3', 'name' => 'Fieber', 'symbol' => 'thermometer', 'pos' => '2', 'aktiv' => '1']);
check(count(array_column(soll()['texte']['anlaesse'], 'woerter', 'id')[3]) === 2, 'Schalter lässt die Schlagwörter stehen');
// ---- Zeit sperren, Luft, „Warum nicht online?“, Uhrzeit der Freigabe
$do = '2027-01-28';
$h = $inhalt(anfrage("/?tag=$do")['html']);
check(str_contains($h, "/kalender/?tag=$do&amp;sperren=1#sperren") || str_contains($h, "/kalender/?tag=$do&sperren=1#sperren"), 'Knopf „Zeit sperren“');
check(str_contains($h, 'class="kal-warum"') && str_contains($h, 'noch nicht online</summary>') && str_contains($h, '/kalender/einstellungen#online">Einstellung ansehen</a>'), 'an der freien Zeit steht, warum sie nicht online ist');
check(!str_contains($inhalt(anfrage("/?tag=$do", null, 'kalender')['html']), 'Einstellung ansehen'), 'ohne Recht auf Einstellungen kein Link');
$h = $inhalt(anfrage("/?tag=$do&sperren=10:20-10:40")['html']);
check(str_contains($h, 'id="sperren"') && str_contains($h, 'name="von" step="300" required value="10:20"') && str_contains($h, 'name="bis" step="300" required value="10:40"') && preg_match('/value="einmal" checked/', $h) === 1 && str_contains($h, 'ohne Patientennamen') && substr_count($h, 'data-kal-grund="') === 4 && preg_match('/<form[^>]*data-kal-zsperre.*name="aktion" value="zeit-sperren".*<button class="primary">Sperren/s', $h) === 1, 'Formular, vorbelegt');
check(!str_contains($inhalt(anfrage('/?tag=2027-01-11&sperren=1')['html']), 'id="sperren"') && !str_contains($inhalt(anfrage('/?tag=2027-01-16&sperren=1')['html']), 'id="sperren"'), 'nicht für Vergangenes und Tage ohne Termine');
$tun(['aktion' => 'vergeben', 'terminart' => 'akut', 'beginn' => (string)uhr($do, '10:25'), 'kennung' => bin2hex(random_bytes(16)), 'patient' => ['nachname' => 'Beispiel']]);
$j = json_decode(anfrage("/zeit-lage?tag=$do&von=10:20&bis=10:40&wie=einmal")['html'], true);
check($j === ['text' => '1 Termin liegt darin und bleibt: 10:25.'], json_encode($j, JSON_UNESCAPED_UNICODE));
check((json_decode(anfrage("/zeit-lage?tag=$do&von=10:40&bis=10:20")['html'], true)['fehler'] ?? false) === true && anfrage("/zeit-lage?tag=$do&von=10:20&bis=10:40", null, 'einstellen')['code'] === 403, 'Prüfung und Recht');
$s = ['aktion' => 'zeit-sperren', 'tag' => $do, 'von_tag' => $do, 'von' => '10:20', 'bis' => '10:40', 'wie' => 'woche', 'grund' => '<b>Team</b>'];
check(anfrage('/aktion', $s)['code'] === 403 && $tun($s, 'einstellen')['code'] !== 200 && Speicher::zahl('SELECT COUNT(*) FROM zeitsperren') === 0, 'nur mit Marke und Recht');
$a = $tun(['von' => '10:40', 'bis' => '10:20'] + $s);
check(str_contains($a['ort'], 'sperren=1') && str_contains($a['ort'], 'fehler=') && str_contains($a['ort'], '#sperren'), 'nach einem Fehler steht das Formular wieder da: ' . $a['ort']);
$a = $tun($s);
check($text($a) === 'Zeit gesperrt.' && !str_contains($a['ort'], 'Team'), 'Grund steht nicht in der Adresse: ' . $a['ort']);
$h = $inhalt(anfrage(substr($a['ort'], strlen('/kalender')))['html']);
check(str_contains($h, 'Gesperrt bis 10:40</strong> &lt;b&gt;Team&lt;/b&gt;') && !str_contains($h, '<b>Team') && str_contains($h, 'jeden Donnerstag ab 28.01.') && str_contains($h, 'Nur am Do 28.01.</button>') && str_contains($h, 'Ganz, jede Woche</button>') && str_contains($h, 'Rückgängig') && str_contains($h, 'Jeden Donnerstag ab 28.01., 10:20–10:40 gesperrt.') && !str_contains((string)strstr($h, 'kal-naechster', true), '>10:30</span>'), 'eine Zeile mit Grund und „Freigeben“');
$w = $inhalt(anfrage("/woche?tag=$do")['html']);
check(substr_count($w, 'class="sperre"') === 1 && str_contains($w, '10:20–10:40 &lt;b&gt;Team') && str_contains($w, 'seite=woche') && str_contains($w, 'kal-worte'), 'in der Woche zusammengefasst');
check(str_contains(anfrage("/druck?tag=$do")['html'], 'gesperrt bis 10:40: &lt;b&gt;Team'), 'im Ausdruck');
$e = $inhalt(anfrage('/einstellungen')['html']);
check(str_contains($e, 'id="gesperrt"') && str_contains($e, 'Jeden Donnerstag ab 28.01., 10:20–10:40') && str_contains($e, 'name="seite" value="einstellungen"'), 'Liste in den Einstellungen');
check(!str_contains(anfrage('/einstellungen', null, 'einstellen')['html'], 'value="zeit-freigeben"'), 'freigeben nur mit dem Recht „kalender“');
$sid = (string)Speicher::zahl('SELECT id FROM zeitsperren');
$a = $tun(['aktion' => 'zeit-freigeben', 'id' => $sid, 'von_tag' => $do, 'tag' => $do, 'wie' => 'einmal']);
check(!str_contains($inhalt(anfrage("/?tag=$do")['html']), 'Gesperrt bis') && str_contains($inhalt(anfrage('/?tag=2027-02-04')['html']), 'Gesperrt bis 10:40') && str_contains($inhalt(anfrage('/einstellungen')['html']), 'nicht am Do 28.01.'), 'nur dieses Mal frei');
$a = $tun(['aktion' => 'zeit-freigeben', 'id' => $sid, 'von_tag' => $do, 'seite' => 'einstellungen']);
check(str_contains($a['ort'], '/einstellungen') && str_contains($inhalt(anfrage(substr($a['ort'], strlen('/kalender')))['html']), 'Rückgängig') && str_contains($inhalt(anfrage('/einstellungen')['html']), 'keine einzelne Zeit gesperrt'), 'aus den Einstellungen, mit „Rückgängig“ dort: ' . $a['ort']);
// Luft: Schalter und Zahl; aus = 0, auch wenn die Zahl noch dasteht
$art = ['aktion' => 'art-speichern', 'art' => 'akut', 'name' => 'Akuttermin', 'dauer' => '5', 'aktiv' => '1', 'luft' => '5'];
$tun($art + ['luft_an' => '1']);
$e = $inhalt(anfrage('/einstellungen')['html']);
check((int)Terminarten::eine('akut')['luft'] === 5 && str_contains($e, '10:00–11:00 Uhr: 12 Zeiten, 2 davon Luft (10:25, 10:55).') && preg_match('/name="luft_an" value="1" checked/', $e) === 1, 'Luft nach je fünf');
$h = $inhalt(anfrage("/?tag=$do")['html']);
check(str_contains($h, 'Luft <small>soll frei bleiben') && str_contains($h, ' · 1 Luft'), 'steht als Luft im Tag');
check(str_contains(anfrage('/vergeben?art=akut&beginn=' . uhr($do, '10:55'))['html'], 'Diese Zeit soll als Luft frei bleiben. Trotzdem um 10:55 vergeben.'), 'mit Rückfrage zu vergeben');
check(str_contains($inhalt(anfrage("/woche?tag=$do")['html']), 'class="luft"'), 'Woche zeigt Luft');
check(str_contains($text($tun(['luft' => '2'] + $art + ['luft_an' => '1'])), '3') && (int)Terminarten::eine('akut')['luft'] === 5, 'Grenze');
$tun($art);
check((int)Terminarten::eine('akut')['luft'] === 0, 'Schalter aus');
// Einstellungen: feste Bereiche mit Zustand; „Mehr zu dieser Terminart“ mit eigenem Formular je Zeile, die nach dem Speichern offen bleibt
$a = $tun(['aktion' => 'art-speichern', 'art' => 'akut', 'mehr' => 'luft', 'luft' => '4', 'luft_an' => '1']);
$e = $inhalt(anfrage(substr($a['ort'], strlen('/kalender')))['html']);
check(str_contains($a['ort'], '/einstellungen?art=akut&mehr=luft') && str_ends_with($a['ort'], '#luft') && str_contains($e, 'id="luft" open') && str_contains($e, 'id="name"><summary>') && str_contains($e, 'Luft nach je 4 Terminen</span>'), 'Zeile bleibt offen: ' . $a['ort']);
check((int)Terminarten::eine('akut')['luft'] === 4 && (int)Terminarten::eine('akut')['aktiv'] === 1 && Terminarten::eine('akut')['name'] === 'Akuttermin', 'jede Zeile speichert nur ihre Felder');
$a = $tun(['aktion' => 'art-speichern', 'art' => 'akut', 'mehr' => 'name', 'name' => 'Akuttermin', 'dauer' => '7']);
check(str_ends_with($a['ort'], '#name') && (int)Terminarten::eine('akut')['dauer'] === 5 && (int)Terminarten::eine('akut')['luft'] === 4, 'auch nach einem Fehler');
$tun($art);
preg_match_all('/<details class="fold" id="([a-z]+)"[^>]*><summary><h2>([^<]+)<\/h2><span class="muted">([^<]*)</', $e, $m);
check($m[1] === ['zeiten', 'online', 'telefonmenue', 'erinnerung', 'anlaesse', 'woerter', 'gesperrt', 'personen', 'zaehler', 'anzeige', 'aufbewahrung'] && !in_array('', $m[3], true) && end($m[3]) === Pflege::tage() . ' Tage', json_encode([$m[1], $m[3]], JSON_UNESCAPED_UNICODE));
check(preg_match('/id="erinnerung".*id="absagelink".*id="verzug".*id="anlaesse"/s', $e) === 1 && substr_count($e, 'id="absagelink"') === 1, 'Link zum Absagen und „Wir liegen zurück“ stehen bei den SMS');
// Freigabe
$e = $inhalt(anfrage('/einstellungen')['html']);
check(substr_count($e, 'name="freigabe" value="') === 3 && str_contains($e, 'name="freigabe_abend"') && str_contains($e, 'name="freigabe_tag"'), 'drei Möglichkeiten');
// ---- Keine Inline-Styles, kein Skript im Text (CSP)
foreach (['/', '/woche', '/vergeben', "/angaben?id=$id", "/verlegen?id=$t2", '/?tag=2027-01-14', '/?tag=2027-01-28&sperren=1', '/einstellungen', '/einstellungen?art=neu'] as $s) check(!preg_match('/<main[^>]*>.*(?: style="| on[a-z]+="|<script(?! src| type="application\/json))/s', anfrage($s)['html']), "CSP: $s");
// ---- Haken und Einrichtungs-Überblick
$lauf = static function (string $datei, string ...$arg) use ($dir, $wurzel): array {
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', dirname(__DIR__) . "/lib/$datei", ...$arg], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $r, null, ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PATH' => (string)getenv('PATH')]);
    $aus = (string)stream_get_contents($r[1]);
    return [proc_close($p), $aus];
};
foreach (['install', 'update', 'health', 'busy', 'remove', 'pflege'] as $h) check($lauf('haken.php', $h)[0] === 0, "Haken $h: " . $lauf('haken.php', $h)[1]);
check($lauf('haken.php', 'gibtesnicht')[0] === 2, 'unbekannter Haken');
$u = json_decode($lauf('ueberblick.php')[1], true);
check(array_column($u['items'], 'state') === ['done', 'open'] && $u['auskunft']['fristen'][0]['link'] === '/kalender/einstellungen#aufbewahrung', json_encode($u, JSON_UNESCAPED_UNICODE));
echo "Kalender, Seiten: in Ordnung.\n";
