<?php
declare(strict_types=1);
// Seite „Terminzeiten“ und andere Zeiten am Tag: jedes Formular mit Aktion und Knopf, Wortlaut, Rechte, Fehler, Satz mit Zahlen. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 10:02 Uhr.
require __DIR__ . '/seitenhilfe.php';
use PraxisherzKalender\{Besetzung, Oeffnung, Speicher, Terminarten, Termine, Zeit, Zeitplaene, Zeitplan};

verbinden($dir, [['id' => 'u1', 'art' => 'urlaub', 'von' => '2027-02-08', 'bis' => '2027-02-19', 'titel' => 'Praxisurlaub']], [['datum' => '2027-01-18', 'name' => 'Feiertag']]);
Speicher::$data = "$dir/daten"; $k = modul($dir); Zeit::$jetzt = uhr('2027-01-12', '10:02');
$inhalt = static fn(string $html): string => substr($html, (int)strpos($html, '<main'));
$html = static fn(string $pfad, string $rechte = 'kalender,absagen_alle,einstellen'): string => $inhalt(anfrage($pfad, null, $rechte)['html']);
/** Nur Text, Leerraum zusammengezogen */
$klar = static fn(string $h): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('/<\/?(li|p|div|small|span|summary|option|h\d|button|a|label)\b[^>]*>/', ' ', $h)), ENT_QUOTES)));
/** Formulare der Seite: Aktion → Felder und Text der Knöpfe */
$formulare = static function (string $h): array {
    $o = [];
    preg_match_all('/<form method="post" action="\/kalender\/aktion"[^>]*>(.*?)<\/form>/s', $h, $x);
    foreach ($x[1] as $f) { preg_match_all('/ name="([^"]+)"/', $f, $n); preg_match('/name="aktion" value="([^"]+)"/', $f, $a); preg_match_all('/<button[^>]*>(.*?)<\/button>/s', $f, $b); $o[] = ['aktion' => $a[1] ?? '', 'felder' => $n[1], 'knopf' => array_map('strip_tags', $b[1]), 'html' => $f]; }
    return $o;
};
$form = static fn(string $h, string $aktion): array => array_values(array_filter($formulare($h), static fn(array $f): bool => $f['aktion'] === $aktion))[0] ?? ['felder' => [], 'knopf' => [], 'html' => ''];
$probe = static function (array $in, string $rechte = 'kalender,einstellen', array $server = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF]): array { $a = anfrage('/zeiten-probe', $in, $rechte, $server); return ['code' => $a['code']] + (array)json_decode($a['html'], true); };

// ==== Neue Praxis: gleich das Wochenformular, sonst nichts ================================================================
$h = $html('/einstellungen?art=akut');
$f = $form($h, 'zeiten-speichern');
check(str_contains($klar($h), 'Wann? Tragen Sie ein, wann es Akuttermine gibt.') && $f['knopf'] === ['Zeiten speichern'] && count(preg_grep('/^zeit\[/', $f['felder'])) === 7 && !str_contains($h, 'Andere Zeiten') && !str_contains($h, 'Mehr zu dieser Terminart') && !in_array('hoechstens', $f['felder'], true), 'neue Praxis');
$a = $tun(['aktion' => 'zeiten-speichern', 'art' => 'akut', 'zeile' => (string)Zeitplan::normal('akut', Zeit::heute()), 'zeit' => WOCHE]);
check(str_starts_with($text($a), 'Zeiten gespeichert.') && str_ends_with($a['ort'], '#zeiten'), $text($a) . $a['ort']);

// ==== Eine Zeile ==========================================================================================================
$h = $html('/einstellungen?art=akut');
$jede = Zeitplan::normal('akut', Zeit::heute());
check(str_contains($klar($h), 'Wann? Andere Zeiten Jede Woche Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00 · 60 Zeiten') && !str_contains($h, 'oberste passende Zeile') && !str_contains($h, 'gilt heute') && !str_contains($h, 'Zeile löschen?') && !str_contains($h, 'name="zeit['), 'eine ruhige Zeile: ' . mb_substr($klar($h), 0, 400));
check(str_contains($h, 'href="/kalender/einstellungen?art=akut&amp;zeile=' . $jede . '#zeile"') || str_contains($h, 'href="/kalender/einstellungen?art=akut&zeile=' . $jede . '#zeile"'), 'Stift');
check(str_contains($klar($h), 'Bitte in T2med sperren: Akuttermin, Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00 In T2med gesperrt'), 'Hinweis T2med');
// „Mehr“: feste Reihenfolge; reine Akutpraxis sieht nichts über Personen oder Abgeben
preg_match_all('/<details class="kal-mehr" id="([a-z]+)"[^>]*><summary><strong>([^<]+)<\/strong><span class="muted">([^<]*)/', $h, $x);
check(array_slice($x[2], 0, 4) === ['Name, Dauer und Hinweise', 'Pausen und Luft', 'Höchstzahl', 'Wenn wir unterbesetzt sind'] && array_slice($x[3], 0, 4) === ['5 Minuten', 'keine', 'ohne Grenze', 'alle Zeiten bleiben'] && !preg_match('/abgeben|Wer oder was|Personen und Geräte/', $klar($h)), 'Mehr: ' . json_encode([$x[2], $x[3]], JSON_UNESCAPED_UNICODE));
$h = $html('/einstellungen?art=akut&zeile=' . $jede);
$f = $form($h, 'zeiten-speichern');
check($f['knopf'] === ['Zeiten speichern'] && str_contains($f['html'], 'name="zeit[mo]" value="10:00–11:00"') && str_contains($klar($f['html']), 'Das sind 60 Termine in der Woche. Zeiten speichern Abbrechen') && !in_array('hoechstens', $f['felder'], true), 'Jede Woche ändern: ' . $klar($f['html']));
Terminarten::zeitenSpeichern($k, 'akut', WOCHE, 6);
check(in_array('hoechstens', $form($html('/einstellungen?art=akut&zeile=' . $jede), 'zeiten-speichern')['felder'], true), 'eine vorhandene Höchstzahl je Zeitraum bleibt sichtbar');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);

// ==== Andere Zeiten =======================================================================================================
$h = $html('/einstellungen?art=akut&neu=wahl');
check(preg_match_all('/<a class="vg-chip" href="[^"]*neu=([a-z_]+)#zeile">([^<]+)</', $h, $x) === 6 && $x[2] === ['an einem Tag', 'nach dem Praxisurlaub', 'vor dem Praxisurlaub', 'am Quartalsanfang', 'am Quartalsende', 'ab einem Datum'] && str_contains($klar($h), 'Wann gelten die anderen Zeiten?'), 'sechs Chips');
foreach (['tag' => ['ab', 'zeiten'], 'nach_urlaub' => ['zahl', 'einheit', 'zeit[mo]'], 'vor_urlaub' => ['zahl', 'einheit', 'zeit[mo]'], 'quartal_anfang' => ['zahl', 'einheit', 'zeit[mo]'], 'quartal_ende' => ['zahl', 'einheit', 'zeit[mo]'], 'ab' => ['ab', 'zeit[mo]']] as $neu => $felder) {
    $f = $form($h = $html('/einstellungen?art=akut&neu=' . $neu), 'zeitplan-speichern');
    check(!array_diff($felder, $f['felder']) && $f['knopf'] === ['Speichern'] && count($f['felder']) === count(array_unique($f['felder'])) && preg_match('/<a class="vg-chip on" aria-current="true" href="[^"]*neu=' . $neu . '#zeile">/', $h) === 1, "Formular $neu: " . implode(',', $f['felder']));
}
$f = $klar($form($html('/einstellungen?art=akut&neu=nach_urlaub'), 'zeitplan-speichern')['html']);
check(str_contains($f, 'Nach dem Praxisurlaub für die ersten Wochen Praxistage') && str_contains($f, 'Das sind 60 Termine in der Woche. Nächstes Mal: Mo 22. bis Fr 26. Februar.'), $f);
check(str_contains($klar($form($html('/einstellungen?art=akut&neu=vor_urlaub'), 'zeitplan-speichern')['html']), 'Vor dem Praxisurlaub für die letzten Wochen Praxistage') && str_contains($klar($form($html('/einstellungen?art=akut&neu=ab'), 'zeitplan-speichern')['html']), 'Bis dahin bleibt alles, wie es ist.'), 'Wortlaut');
$f = $form($html('/einstellungen?art=akut&neu=tag'), 'zeitplan-speichern')['html'];
check(str_contains($f, 'name="ab" value="2027-01-12"') && str_contains($f, 'name="zeiten" value="10:00–11:00"') && str_contains($klar($f), 'Das sind 12 Termine an diesem Tag, so viele wie sonst.'), 'Tag vorbelegt: ' . $klar($f));

// Speichern, Liste, Marke, Mülleimer
$a = $tun(['aktion' => 'zeitplan-speichern', 'art' => 'akut', 'regel' => 'nach_urlaub', 'zahl' => '1', 'zeit' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-11')]);
check($text($a) === 'Andere Zeiten gespeichert.', $text($a));
$tun(['aktion' => 'zeitplan-speichern', 'art' => 'akut', 'regel' => 'tag', 'ab' => '2027-01-13', 'zeiten' => '8-9, 16-17']);
$h = $html('/einstellungen?art=akut');
check(str_contains($klar($h), 'Es gilt immer die oberste passende Zeile. Mi 13. Januar 08:00–09:00, 16:00–17:00 Nach dem Praxisurlaub 1 Woche lang Mo–Fr 08:00–11:00 Nächstes Mal: Mo 22. bis Fr 26. Februar. Sonst jede Woche gilt heute Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00 · 60 Zeiten'), 'Liste: ' . mb_substr($klar($h), 0, 700));
check(substr_count($h, 'gilt heute') === 1 && substr_count($h, 'data-loeschen="Zeile löschen?"') === 2 && $form($h, 'zeitplan-loeschen')['felder'] !== [], 'genau eine gilt heute; „Jede Woche“ ohne Mülleimer');
$nach = (int)Speicher::zeile("SELECT id FROM zeitplaene WHERE regel = 'nach_urlaub'")['id'];
check(str_contains($html('/einstellungen?art=akut&neu=wahl'), 'zeile=' . $nach . '#zeile">nach dem Praxisurlaub</a>'), 'was es schon gibt, öffnet die vorhandene Zeile');
$f = $form($html('/einstellungen?art=akut&zeile=' . $nach), 'zeitplan-speichern');
check(str_contains($f['html'], 'name="zeile" value="' . $nach . '"') && str_contains($f['html'], 'name="zeit[mi]" value="08:00–11:00"') && str_contains($klar($f['html']), 'Das sind 180 Termine in der Woche statt 60.'), 'vorhandene Zeile offen');
// Fehler: dieselbe Zeile steht wieder offen da
$a = $tun(['aktion' => 'zeitplan-speichern', 'art' => 'akut', 'regel' => 'nach_urlaub', 'zeile' => (string)$nach, 'zahl' => '1', 'zeit' => ['mi' => 'abends']]);
check(str_starts_with($text($a), 'Mittwoch: ') && str_contains($a['ort'], '&zeile=' . $nach) && str_ends_with($a['ort'], '#zeile') && Zeitplan::text(Zeitplan::zeiten($nach), true) === 'Mo–Fr 08:00–11:00', $text($a) . $a['ort']);
$a = $tun(['aktion' => 'zeitplan-speichern', 'art' => 'akut', 'regel' => 'normal', 'ab' => '2027-01-12', 'zeit' => WOCHE]);
check(str_contains($a['ort'], '&neu=ab') && str_starts_with($text($a), 'Bitte ein Datum ab morgen wählen.'), $a['ort']);
$a = $tun(['aktion' => 'zeiten-speichern', 'art' => 'akut', 'zeile' => (string)$jede, 'zeit' => ['mo' => 'x']]);
check(str_contains($a['ort'], '&zeile=' . $jede) && str_starts_with($text($a), 'Montag: '), $a['ort']);
// Ab einem Datum: Hinweis bei „Jede Woche“
$tun(['aktion' => 'zeitplan-speichern', 'art' => 'akut', 'regel' => 'normal', 'ab' => '2027-02-01', 'zeit' => ['mo' => '10-12']]);
$h = $html('/einstellungen?art=akut&zeile=' . $jede);
check(str_contains($klar($h), 'Ab 1. Februar jede Woche Mo 10:00–12:00') && str_contains($klar($h), 'Gilt bis 31. Januar. Ab 1. Februar gelten schon andere Zeiten.'), 'zweiter Stand');
// Mehr als fünf Tage klappen ein
foreach (['14', '15', '19', '20', '21', '22'] as $t) $tun(['aktion' => 'zeitplan-speichern', 'art' => 'akut', 'regel' => 'tag', 'ab' => "2027-01-$t", 'zeiten' => '8-9']);
$h = $html('/einstellungen?art=akut');
check(str_contains($klar($h), 'und 2 weitere Tage Do 21. Januar') && str_contains($klar($h), 'Mo Di Do Fr 10:00–11:00'), 'weitere Tage zum Aufklappen');
foreach (Speicher::zeilen("SELECT id FROM zeitplaene WHERE regel <> 'normal' OR ab <> ''") as $z) { $a = $tun(['aktion' => 'zeitplan-loeschen', 'zeile' => (string)$z['id']]); check($text($a) === 'Zeile gelöscht. Vergebene Termine bleiben.', $text($a)); }
check(str_starts_with($text($tun(['aktion' => 'zeitplan-loeschen', 'zeile' => (string)$jede])), '„Jede Woche“ lässt sich nicht löschen.'), '„Jede Woche“ bleibt');

// ==== Satz mit Zahlen beim Tippen =========================================================================================
$anzahl = Speicher::zahl('SELECT COUNT(*) FROM zeitplaene');
$p = $probe(['aktion' => 'zeitplan-speichern', 'art' => 'akut', 'regel' => 'nach_urlaub', 'zahl' => '1', 'zeit' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-11')]);
check($p['code'] === 200 && $klar($p['texte']['akut']) === 'Das sind 180 Termine in der Woche statt 60 . Nächstes Mal: Mo 22. bis Fr 26. Februar.' || $klar($p['texte']['akut']) === 'Das sind 180 Termine in der Woche statt 60. Nächstes Mal: Mo 22. bis Fr 26. Februar.', $klar($p['texte']['akut'] ?? ''));
$p = $probe(['regel' => 'tag', 'ab' => '2027-01-13', 'zeiten' => ['akut' => '8-9, 16-17']], 'kalender');
check($p['code'] === 200 && str_contains($p['texte']['akut'], '<strong>24 Termine an diesem Tag statt 12</strong>'), 'am Tag auch ohne „einstellen“');
check(str_contains($probe(['regel' => 'tag', 'ab' => '2027-01-13', 'zeiten' => ['akut' => '<b>8']])['texte']['akut'], 'kal-probefehler') && !str_contains($probe(['regel' => 'tag', 'ab' => '2027-01-13', 'zeiten' => ['akut' => '<b>8']])['texte']['akut'], '<b>8'), 'Fehler an derselben Stelle, entschärft');
check($probe(['regel' => 'normal', 'art' => 'akut', 'zeit' => WOCHE], 'kalender')['code'] === 403 && $probe(['regel' => 'tag', 'ab' => '2027-01-13', 'zeiten' => ['akut' => '8-9']], 'kalender', [])['code'] === 403 && $probe(['regel' => 'normal', 'art' => 'akut', 'zeit' => WOCHE], 'einstellen', ['HTTP_X_PRAXISHERZ_CSRF' => CSRF, 'HTTP_SEC_FETCH_SITE' => 'cross-site'])['code'] === 403 && anfrage('/zeiten-probe')['code'] === 405, 'Rechte und Schutz');
$p = $probe(['aktion' => 'art-puffer', 'art' => 'akut', 'puffer_vor' => '0', 'puffer_nach' => '5', 'takt' => '', 'luft_an' => '1', 'luft' => '3']);
check(str_contains($klar($p['texte']['puffer']), 'Mo 10:00–11:00: 6 Termine') && str_contains($klar($p['texte']['puffer']), '10:00, 10:10, 10:20 … Der Patient sieht nur den Beginn.') && ($p['luft'][0] ?? '') === '10:00–11:00 Uhr: 6 Zeiten, 1 davon Luft (10:30).', json_encode($p, JSON_UNESCAPED_UNICODE));
check(str_contains($klar($probe(['aktion' => 'art-puffer', 'art' => 'akut', 'puffer_vor' => '7'])['texte']['puffer']), 'Zeit davor: bitte 0 bis 60 Minuten in 5er-Schritten.'), 'falsche Pause');
check(Speicher::zahl('SELECT COUNT(*) FROM zeitplaene') === $anzahl && (int)Terminarten::eine('akut')['puffer_nach'] === 0, 'die Vorschau schreibt nie');

// ==== Mehr zu dieser Terminart ============================================================================================
$f = $form($h = $html('/einstellungen?art=akut&mehr=luft'), 'art-puffer');
check(!array_diff(['puffer_vor', 'puffer_nach', 'takt', 'luft_an', 'luft'], $f['felder']) && $f['knopf'] === ['Speichern'] && str_contains($h, 'id="luft" open') && str_contains($f['html'], 'name="takt" min="5" max="240" step="5" value="" placeholder="5"') && str_contains($klar($f['html']), 'Ein Termin beginnt alle'), 'Pausen und Luft: ' . $klar($f['html']));
$a = $tun(['aktion' => 'art-puffer', 'art' => 'akut', 'mehr' => 'luft', 'puffer_vor' => '0', 'puffer_nach' => '5', 'takt' => '', 'luft_an' => '1', 'luft' => '5']);
check(str_ends_with($a['ort'], '#luft') && str_contains($klar($html('/einstellungen?art=akut&mehr=luft')), 'Pausen und Luft 5 Minuten danach, Luft nach je 5 Terminen') && (int)Terminarten::eine('akut')['takt'] === 10, 'Wert in Worten');
$tun(['aktion' => 'art-puffer', 'art' => 'akut', 'mehr' => 'luft', 'puffer_vor' => '0', 'puffer_nach' => '0', 'takt' => '', 'luft' => '5']);
check((int)Terminarten::eine('akut')['luft'] === 0 && (int)Terminarten::eine('akut')['takt'] === 5, 'Haken weg: keine Luft');
$f = $form($html('/einstellungen?art=akut&mehr=knapp'), 'art-knapp');
check(substr_count($f['html'], 'name="knapp"') === 3 && $f['knopf'] === ['Speichern'] && str_contains($klar($f['html']), 'alle Zeiten bleiben nur jede zweite Zeit keine') && str_contains($klar($f['html']), 'Von 12 Zeiten am Montag bleiben 6. Vergebene Termine bleiben.'), 'unterbesetzt: ' . $klar($f['html']));
check(!str_contains($html('/?tag=2027-01-14'), 'tag-besetzung'), 'ohne Einstellung kein Knopf am Tag');
$tun(['aktion' => 'art-knapp', 'art' => 'akut', 'mehr' => 'knapp', 'knapp' => '50']);
check(str_contains($klar($html('/einstellungen?art=akut')), 'Wenn wir unterbesetzt sind nur jede zweite Zeit'), 'gespeichert');

// ==== Am Tag ==============================================================================================================
$h = $html('/?tag=2027-01-13');
$f = $form($h, 'tag-zeiten');
check(in_array('zeiten[akut]', $f['felder'], true) && $f['knopf'] === ['Speichern'] && str_contains($f['html'], 'value="08:00–09:00"') && str_contains($klar($h), 'Zeit sperren Andere Zeiten an diesem Tag') && $form($h, 'tag-besetzung')['knopf'] === ['Unterbesetzt'], 'Fußzeile');
$a = $tun(['aktion' => 'tag-zeiten', 'tag' => '2027-01-13', 'von_tag' => '2027-01-13', 'zeiten' => ['akut' => '8-9, 16-17']], 'kalender');
check($text($a) === 'Zeiten für diesen Tag gespeichert.' && str_contains($a['ort'], '/kalender/?tag=2027-01-13'), $text($a));
$h = $html('/?tag=2027-01-13');
check(str_contains($klar($h), 'Andere Zeiten an diesem Tag : Akuttermin 08:00–09:00, 16:00–17:00 (sonst 08:00–09:00). Carla Muster Wieder wie immer') || str_contains($klar($h), 'Andere Zeiten an diesem Tag: Akuttermin 08:00–09:00, 16:00–17:00 (sonst 08:00–09:00). Carla Muster Wieder wie immer'), 'Streifen: ' . mb_substr($klar($h), 0, 900));
check(str_contains($klar($h), '08:00–09:00, 16:00–17:00 Uhr · Andere Zeiten · 24 frei') && $form($h, 'tag-wie-immer')['knopf'] === ['Wieder wie immer'] && str_contains($klar($html('/woche')), 'Andere Zeiten'), 'Kopfzeile und Woche');
$a = $tun(['aktion' => 'tag-zeiten', 'tag' => '2027-01-13', 'von_tag' => '2027-01-13', 'zeiten' => ['akut' => 'frühs']]);
check(str_contains($a['ort'], '&andere=1') && str_ends_with($a['ort'], '#andere') && str_contains($html('/?tag=2027-01-13&andere=1'), 'id="andere" open'), 'nach einem Fehler offen');
check($text($tun(['aktion' => 'tag-wie-immer', 'tag' => '2027-01-13', 'von_tag' => '2027-01-13'], 'kalender')) === 'Es gelten wieder die gewohnten Zeiten.' && !str_contains($html('/?tag=2027-01-13'), 'Wieder wie immer'), 'zurück');
$tun(['aktion' => 'tag-besetzung', 'tag' => '2027-01-14', 'von_tag' => '2027-01-14', 'wie' => 'knapp'], 'kalender');
$h = $html('/?tag=2027-01-14');
check((str_contains($klar($h), 'Unterbesetzt : Akuttermin nur jede zweite Zeit. Carla Muster Aufheben') || str_contains($klar($h), 'Unterbesetzt: Akuttermin nur jede zweite Zeit. Carla Muster Aufheben')) && str_contains($klar($h), '10:05 unterbesetzt Trotzdem eintragen') && str_contains($klar($h), '· 6 frei') && str_contains($klar($html('/woche')), 'unterbesetzt'), 'Unterbesetzt: ' . mb_substr($klar($h), 0, 900));
check(str_contains($klar($html('/vergeben?art=akut&beginn=' . uhr('2027-01-14', '10:05'))), 'Wir sind an diesem Tag unterbesetzt. Diese Zeit bleibt sonst frei. Trotzdem um 10:05 vergeben.'), 'Rückfrage beim Vergeben');
$tun(['aktion' => 'tag-besetzung', 'tag' => '2027-01-14', 'von_tag' => '2027-01-14', 'wie' => ''], 'kalender');
check(Besetzung::knapp('2027-01-14')['quelle'] === '', 'aufgehoben');
foreach (['2027-01-11' => 'vorbei', '2027-02-10' => 'Urlaub'] as $t => $was) check(!preg_match('/tag-zeiten|tag-besetzung/', $html('/?tag=' . $t)), "$was: keine Knöpfe");
check(!str_contains($html('/?tag=2027-01-13', 'einstellen'), 'tag-zeiten') && $text($tun(['aktion' => 'tag-zeiten', 'tag' => '2027-01-13', 'zeiten' => ['akut' => '8-9']], 'einstellen')) === 'Dafür fehlt das Recht.' && $text($tun(['aktion' => 'zeitplan-speichern', 'art' => 'akut', 'regel' => 'tag', 'ab' => '2027-01-13', 'zeiten' => ''], 'kalender')) === 'Dafür fehlt das Recht.', 'Rechte');

// ==== T2med: Der Knopf am Tag bestätigt genau die gezeigte Zeile ==========================================================
$f = $form($html('/'), 't2med-gesperrt');
preg_match('/name="posten\[\]" value="([^"]+)"/', $f['html'], $x);
check($f['knopf'] === ['In T2med gesperrt'] && !str_contains($html('/', 'kalender'), 't2med-gesperrt'), 'Hinweis am Tag nur mit „einstellen“');
$a = $tun(['aktion' => 't2med-gesperrt', 'posten' => ['1.:falsch'], 'von_tag' => '2027-01-12']);
check($text($a) === 'Die Zeiten haben sich geändert, bitte noch einmal ansehen.' && str_contains($html('/'), 't2med-gesperrt'), 'alter Stand');
$a = $tun(['aktion' => 't2med-gesperrt', 'posten' => [$x[1]], 'von_tag' => '2027-01-12']);
check($text($a) === 'Gemerkt: in T2med gesperrt.' && !str_contains($html('/'), 't2med-gesperrt') && !str_contains($html('/einstellungen'), 'Bitte in T2med sperren'), 'bestätigt');
// Vergebener Termin außerhalb: Die Meldung sagt es
Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-15', 'uhr' => '10:00', 'patient' => MAX], 'x');
check(str_contains($klar($probe(['regel' => 'tag', 'ab' => '2027-01-15', 'zeiten' => ['akut' => '8-9']])['texte']['akut']), '1 vergebener Termin liegt dann außerhalb und bleibt: Fr 15.01., 10:00.'), 'vorher');
check($text($tun(['aktion' => 'tag-zeiten', 'tag' => '2027-01-15', 'von_tag' => '2027-01-15', 'zeiten' => ['akut' => '8-9']])) === 'Zeiten für diesen Tag gespeichert. Bitte klären: Ein vergebener Termin passt nicht mehr dazu.', 'nachher');
echo "Kalender: Seite „Terminzeiten“, andere Zeiten und Unterbesetzt am Tag in Ordnung.\n";
