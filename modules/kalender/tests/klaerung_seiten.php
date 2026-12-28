<?php
declare(strict_types=1);
// „Termine klären“ auf den Seiten: Kasten oben am Tag, Seite /klaeren leer und voll, jeder Knopf als gewöhnliches Formular, „Andere Zeit“, Rückgängig, Rechte, kein Patient in Adressen und Meldungen.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 10:02 Uhr.
require __DIR__ . '/seitenhilfe.php';
use PraxisherzKalender\{Anliegen, Besetzung, Hinweise, Klaerung, Online, Ressourcen, Speicher, Terminarten, Termine, Zeit};

foreach (['personal', 'telefon', 'homepage'] as $o) @mkdir("$dir/$o", 0770);
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']], 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => false]]);
Speicher::$data = "$dir/daten"; Besetzung::$ordner = "$dir/personal"; Online::$austausch = "$dir/homepage"; Anliegen::$austausch = "$dir/telefon"; Zeit::$jetzt = uhr('2027-01-12', '10:02');
$GLOBALS['kal_test_modul'] = $k = modul($dir);
$B = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $B, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12'));
$P = Ressourcen::arbeitsplatz(3, 'Labor'); Ressourcen::bedarfSpeichern($k, $B, [], [], false, $P);
$labor = static function (array $weg) use ($dir): void {
    $w = $j = []; for ($i = 0, $t = '2027-01-12'; $i < 60; $i++, $t = Zeit::plus($t, 1)) { $w[Zeit::montag($t)] = 'plan'; if (Zeit::wochentag($t) < 6) $j[$t] = in_array($t, $weg, true) ? 1 : 0; }
    file_put_contents("$dir/personal/dienste.json", json_encode(['format' => 1, 'von' => '2027-01-12', 'bis' => '2028-02-16', 'standard' => true, 'wochen' => $w, 'muster' => [[3 => [[480, 720, 1]]], new stdClass()], 'tage' => $j]));
};
$labor([]);
$neu = static fn(string $tag, string $uhr, string $name, string $handy = '0170 1234567'): int => Termine::vergeben($k, ['terminart' => $B, 'beginn' => uhr($tag, $uhr), 'patient' => ['nummer' => '', 'vorname' => $name, 'nachname' => 'Klaermuster', 'geburtsdatum' => '1970-04-01'], 'handy' => $handy, 'schon' => 1], 'Carla Muster')['id'];
$stand = static fn(int $id): string => (string)Speicher::zeile('SELECT stand FROM termine WHERE id = ?', [$id])['stand'];
/** Felder des Formulars mit dieser Aktion (das wievielte), wie der Browser sie ohne Skript schickt */
$formular = static function (string $h, string $aktion, int $n = 0): array {
    $d = new DOMDocument(); @$d->loadHTML('<?xml encoding="utf-8">' . $h);
    $f = [];
    foreach ($d->getElementsByTagName('form') as $x) { $w = []; foreach ($x->getElementsByTagName('input') as $i) $w[] = rawurlencode($i->getAttribute('name')) . '=' . rawurlencode($i->getAttribute('value')); parse_str(implode('&', $w), $p); if (($p['aktion'] ?? '') === $aktion) { check(strtolower($x->getAttribute('method')) === 'post' && $x->getElementsByTagName('button')->length > 0, "$aktion: Formular mit Knopf"); $f[] = $p; } }
    check(isset($f[$n]), "$aktion Nr. $n steht auf der Seite");
    return $f[$n];
};
$name = static fn(array $a): bool => (bool)preg_match('/Klaermuster|Anna|Berta|0170/', $a['ort']);

$h = anfrage('/klaeren'); check($h['code'] === 200 && str_contains($h['html'], 'Es gibt nichts zu klären.') && !str_contains($h['html'], 'kal-kl-kopf'), 'leere Seite');
$a = $neu('2027-01-14', '10:00', 'Anna'); $b = $neu('2027-01-14', '10:10', 'Berta', ''); $c = $neu('2027-01-15', '10:00', 'Chris'); $labor(['2027-01-14', '2027-01-15']);
$h = anfrage('/')['html'];
check(substr_count($h, 'kal-kl-kopf') === 1 && str_contains($h, 'Donnerstag 14. Januar: Labor nicht besetzt') && str_contains($h, 'Alle 2 verlegen') && str_contains($h, 'anrufen, keine Handynummer') && preg_match('~Noch 1 Termin klären\.</strong>.*?/klaeren#k~s', $h) === 1 && !str_contains($h, 'Patienten wählen selbst'), 'am Tag der früheste Kasten, sonst Verweise');
check(!str_contains($h, 'style="') && preg_match('~data-loeschen="Termin absagen\?"~', $h) === 1 && preg_match('~data-loeschen="2 Termine absagen\?"~', $h) === 1, 'Rückfragen, keine style-Attribute');
$s = anfrage('/klaeren')['html']; check(substr_count($s, 'kal-kl-kopf') === 2 && substr_count($s, '<strong>') >= 3, 'alle Kästen');
// MFA ohne „Arzt fällt aus“: einzeln ja, alle auf einmal nein
$s = anfrage('/klaeren', null, 'kalender')['html']; check(!str_contains($s, 'klaerung-alle') && str_contains($s, 'klaerung-verlegen') && str_contains($s, 'klaerung-lassen'), 'nur einzeln');
$r = $tun($formular($h, 'klaerung-alle'), 'kalender'); check($stand($a) === 'gebucht' && str_contains($r['ort'], 'fehler='), $r['ort'] . 'auch nicht am Knopf vorbei');
check(anfrage('/klaeren', null, 'einstellen')['code'] !== 200 || !str_contains(anfrage('/klaeren', null, 'einstellen')['html'], 'Klaermuster'), 'ohne Recht nichts zu sehen');
// Verlegen, wie gezeigt, und zurück
$f = $formular($h, 'klaerung-verlegen'); $r = $tun($f, 'kalender'); check($stand($a) === 'verlegt' && !$name($r), $r['ort']);
$h = anfrage($r['ort'] === '' ? '/' : substr($r['ort'], strlen('/kalender')))['html']; check(preg_match('~<span data-kal-p>Klaermuster, Anna</span><span class="kal-statt" aria-hidden="true">•••••</span>: Do 14\.01\., 10:00 auf \w\w \d\d\.\d\d\., \d\d:\d\d verlegt\.~u', $h) === 1 && str_contains($h, 'Die Nachricht geht in etwa') && str_contains($h, 'Rückgängig'), 'Leiste mit Rückgängig');
$r = $tun($f, 'kalender'); check(Speicher::zahl('SELECT COUNT(*) FROM termine') === 4, 'zweimal geklickt: einmal verlegt');
$r = $tun($formular($h, 'klaerung-zurueck'), 'kalender'); check($text($r) === 'Zurückgenommen. Es ging keine Nachricht hinaus.' && $stand($a) === 'gebucht', $text($r));
// Alle, Absagen, So lassen
$h = anfrage('/')['html']; $r = $tun($formular($h, 'klaerung-alle')); check($stand($a) === 'verlegt' && $stand($b) === 'verlegt' && !$name($r), 'beide'); $h = anfrage('/klaeren')['html']; check(str_contains($h, '2 Termine verlegt.') && str_contains($h, '/telefonliste'), 'einer wird angerufen');
$l = anfrage('/telefonliste'); check($l['code'] === 200 && str_contains($l['html'], 'Neue Zeit sagen') && str_contains($l['html'], 'Klaermuster, Berta'), 'Telefonliste');
$l = anfrage('/telefonliste?druck=1'); check($l['code'] === 200, 'Druck'); $r = $tun($formular($h, 'klaerung-zurueck')); check($stand($b) === 'gebucht' && str_starts_with($r['ort'], '/kalender/klaeren'), $r['ort']);
$h = anfrage('/klaeren')['html']; $r = $tun($formular($h, 'klaerung-absagen'), 'kalender'); check($stand($a) === 'abgesagt' && $stand($b) === 'gebucht', 'nur dieser'); $h = anfrage('/klaeren')['html']; $tun($formular($h, 'klaerung-zurueck'), 'kalender'); check($stand($a) === 'gebucht', 'zurückgeholt');
$h = anfrage('/klaeren')['html']; $r = $tun($formular($h, 'klaerung-lassen', 1), 'kalender'); $h = anfrage('/klaeren')['html']; check(substr_count($h, 'kal-kl-kopf') === 1 && preg_match('~<span data-kal-p>Klaermuster, Chris</span>.{0,90}: Fr 15\.01\., 10:00 bleibt, wie er ist\.~u', $h) === 1 && $stand($c) === 'gebucht', 'bleibt');
// „Andere Zeit“: Vorgewählt ist derselbe Vorschlag wie im Kasten, nie eine Zeit von heute; der Hinweis zu nahen Zeiten steht daneben
$x = Klaerung::vorschlaege($k, [$a])[$a]; $h = anfrage("/verlegen?id=$a&klaerung=1")['html']; check(preg_match('~name="beginn" value="' . $x['beginn'] . '"[^>]* checked~', $h) === 1 && substr_count((string)preg_replace('~<div class="kal-zeiten" data-kal-h="(vm|nm)".*?</div>~s', '', $h), ' checked data-wann') <= 1 && str_contains($h, 'Beginnt der neue Termin in der nächsten Stunde, geht keine Nachricht hinaus'), 'Vorschlag vorgewählt');
check(!str_contains(anfrage("/verlegen?id=$b&klaerung=1")['html'], 'in der nächsten Stunde') && !str_contains(anfrage("/verlegen?id=$a")['html'], 'in der nächsten Stunde'), 'ohne Nachricht kein Hinweis');
// Veraltete Seite: nichts verlegt steht als Fehler da, nicht als Erfolg
$h = anfrage('/klaeren')['html']; $f = $formular($h, 'klaerung-verlegen'); Speicher::tun('UPDATE termine SET fassung = fassung + 1 WHERE id = ?', [$a]); $r = $tun($f, 'kalender'); check($stand($a) === 'gebucht' && str_contains($r['ort'], 'fehler=') && str_starts_with($text($r), 'Der Termin wurde inzwischen geändert.') && str_contains(anfrage(substr($r['ort'], strlen('/kalender')))['html'], '<p class="error" role="alert">'), $r['ort']);
// „Andere Zeit“: gewöhnliche Auswahl, aber als Schritt mit Rückgängig
$v = anfrage("/verlegen?id=$a&klaerung=1&seite=klaeren&tag=2027-01-19"); check($v['code'] === 200, 'Auswahl'); $f = $formular($v['html'], 'klaerung-verlegen');
$r = $tun(['beginn' => (string)uhr('2027-01-19', '08:20')] + $f, 'kalender'); check($stand($a) === 'verlegt' && Speicher::zahl('SELECT beginn FROM termine WHERE ersetzt = ? ORDER BY id DESC', [$a]) === uhr('2027-01-19', '08:20') && str_starts_with($r['ort'], '/kalender/klaeren') && glob("$dir/ausgang/*") === [], json_encode($r['ort']) . $text($r));
check(!preg_match('/Klaermuster|Anna|Berta/', (string)json_encode(Hinweise::liste($k, ['kalender' => true, 'einstellen' => true], '/kalender'))), 'kein Name in den Hinweisen');
$f = array_diff_key($formular(anfrage('/klaeren')['html'], 'klaerung-verlegen'), ['praxisherz-csrf' => 1]); anfrage('/aktion', $f, 'kalender'); check($stand($b) === 'gebucht', 'ohne Marke des Rahmens nichts');
echo "Kalender: „Termine klären“, Seiten in Ordnung.\n";
