<?php
declare(strict_types=1);
// Modul Dokumente: E-Mail-Archiv mit Ordnern (aufnehmen, Ordner, verschieben, KI-Einordnung mit nachgestellter Schnittstelle, Vorschläge,
// Rechnungsausgang, Abgleich mit dem Telefon, Antworten, Seite). Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Anliegen, Ansicht, Dokumente, Faxen, Ki, MailAnsicht, Mailarchiv, Mailpdf, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
foreach (['/usr/bin/gs', '/usr/bin/qpdf', '/usr/bin/pdftotext'] as $p) if (!is_executable($p)) { echo "dokumente: E-Mail-Archiv übersprungen ($p fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-mail-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ax', 'ki', 'ablage', 'nachrichten', 'quelle'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['ki' => ['ausgang' => "$dir/ki", 'anbieter' => [['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'modell' => 'llama3.1:8b', 'modell_ton' => '', 'bereit' => true]]],
    'ablage' => ['ausgang' => "$dir/ablage", 'ziele' => [['id' => 'nas1', 'name' => 'Praxis-NAS']]], 'nachrichten' => ['ausgang' => "$dir/nachrichten", 'mail' => true, 'sms' => false]]));
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/ax";
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_CSRF' => str_repeat('b', 64)], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];

// ---- PDF der E-Mail ----
$pdf = Mailpdf::bauen(['Von' => 'Max Mustermann <max@example.org>', 'Betreff' => 'Größe (Test)'], str_repeat("Eine Zeile mit Umlauten äöü und Klammern (so).\n", 130));
file_put_contents("$dir/probe.pdf", $pdf);
exec('/usr/bin/pdftotext ' . escapeshellarg("$dir/probe.pdf") . ' -', $aus);
check(str_starts_with($pdf, '%PDF-') && str_contains(implode("\n", $aus), 'Betreff: Größe (Test)') && str_contains(implode("\n", $aus), 'Klammern (so)') && PraxisherzDokumente\Verarbeitung::seitenZahl("$dir/probe.pdf") === 3, 'E-Mail als PDF mit drei Seiten');

// ---- Feste Ordner, eigene Ordner ----
$eingang = Mailarchiv::fest('eingang'); $rechnungen = Mailarchiv::fest('rechnungen'); $werbung = Mailarchiv::fest('werbung');
check($eingang > 0 && $rechnungen > 0 && $werbung > 0 && count(Mailarchiv::ordner()) === 4 && Mailarchiv::fest('spam') > 0, 'vier feste Ordner');
$kollegen = Mailarchiv::ordnerAnlegen(' Kollegen ');
$kardio = Mailarchiv::ordnerAnlegen('Kardiologie', $kollegen);
check(array_column(Mailarchiv::ordner(), 'name') === ['Eingang', 'Rechnungen', 'Werbung', 'Spam', 'Kollegen', 'Kardiologie'] && Mailarchiv::ordnerEins($kardio)['tiefe'] === 1, 'eigene Ordner mit Unterordner');
wirft(fn() => Mailarchiv::ordnerAnlegen('kollegen'), 'doppelter Name');
wirft(fn() => Mailarchiv::ordnerAnlegen('Tiefer', $kardio), 'nur eine Unterebene');
wirft(fn() => Mailarchiv::ordnerAnlegen('Unter Eingang', $eingang), 'nicht unter dem Eingang');
wirft(fn() => Mailarchiv::ordnerLoeschen($rechnungen), 'fester Ordner bleibt');
wirft(fn() => Mailarchiv::ordnerUmbenennen($werbung, 'Reklame'), 'fester Ordner behält den Namen');
Mailarchiv::ordnerUmbenennen($kollegen, 'Kollegen und Kliniken');

// ---- Aufnehmen: über die Übergabe ans Telefon (wie der Abruf) ----
$tk = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
file_put_contents("$dir/ax/telefon-schluessel.pem", openssl_pkey_get_details($tk)['key']);
file_put_contents("$dir/quelle/0123456789abcdef.pdf", Mailpdf::bauen(['Rechnung' => '2026-1187'], 'Betrag 184,20 EUR'));
$neu = function (array $n, int $zeit) use ($dir): int {
    $info = null;
    check(Anliegen::uebergeben($n, "$dir/quelle", $zeit, $info) && is_array($info), 'Übergabe ans Telefon');
    return Mailarchiv::aufnehmen($info, $zeit);
};
$jetzt = time();
$m1 = $neu(['von' => 'Max@Example.org', 'name' => 'Max Mustermann', 'betreff' => 'Atemnot seit gestern', 'text' => "Guten Morgen,\nseit gestern bekomme ich schlecht Luft.", 'antwort_id' => '<a1@example.org>', 'an' => ['praxis@example.org'], 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 300);
$m2 = $neu(['von' => 'rechnung@labor.example.org', 'name' => 'Labor Beispiel GmbH', 'betreff' => 'Rechnung 2026-1187', 'text' => 'Anbei unsere Rechnung.', 'dateien' => [['datei' => '0123456789abcdef.pdf', 'name' => 'Rechnung-1187.pdf']], 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 200);
$m3 = $neu(['von' => 'news@pharma.example.org', 'name' => 'Pharma News', 'betreff' => 'Neue Fortbildung', 'text' => 'Jetzt anmelden und sparen.', 'spam' => ['punkte' => 1, 'spam' => false, 'gruende' => []]], $jetzt - 100);
check($m1 > 0 && $m2 > 0 && $m3 > 0, 'drei E-Mails im Archiv');
$d1 = Dokumente::eins($m1);
check($d1['quelle'] === 'mail' && $d1['status'] === 'offen' && (int)$d1['mail_ordner'] === $eingang && $d1['absender'] === 'Max Mustermann' && $d1['betreff'] === 'Atemnot seit gestern' && (int)$d1['seiten'] === 1
    && str_contains($d1['text'], 'schlecht Luft') && is_file(Dokumente::pfad($d1)), 'E-Mail ist ein offenes Dokument im Eingang: ' . json_encode([$d1['status'], $d1['mail_ordner'], $d1['seiten']]));
$mm = Mailarchiv::mail($d1);
check($mm['von'] === 'max@example.org' && preg_match('/_mail-[0-9a-f]{12}$/', $mm['kennung']) && $mm['telefon'] === 'offen' && $mm['antwort_id'] === '<a1@example.org>', 'Angaben zur E-Mail: ' . json_encode($mm));
check(count(Mailarchiv::mail(Dokumente::eins($m2))['anhaenge']) === 1 && Mailarchiv::anhangPfad($m2, 1) !== null && Mailarchiv::anhangPfad($m2, 2) === null, 'Anhang liegt beim Archiv');
// Anhang beim Anliegen und im Archiv: eine Datei, zwei Namen. Löschen oder Ersetzen auf der einen Seite lässt die andere, wie sie ist
$ordner = "$dir/daten/anliegen/doppelt"; mkdir($ordner, 0700, true);
file_put_contents("$ordner/1.pdf", $inhalt = dk_text_pdf([['Anhang doppelt']]));
file_put_contents("$ordner/1.original", 'Original');
$mz = Mailarchiv::aufnehmen(['von' => 'max@example.org', 'betreff' => 'Doppelt', 'text' => 'Siehe Anhang', 'kennung' => 'doppelt', 'ordner' => $ordner, 'anhaenge' => [['nr' => 1, 'name' => 'a.pdf']]], time());
$archiv = "$dir/daten/mailanhang/$mz/1.pdf";
clearstatcache();
check(fileinode($archiv) === fileinode("$ordner/1.pdf") && stat($archiv)['nlink'] === 2 && is_file(substr($archiv, 0, -4) . '.original'), 'Anhang belegt nur einmal Platz');
foreach (glob("$ordner/*") as $f) unlink($f);
check(file_get_contents($archiv) === $inhalt && file_get_contents(substr($archiv, 0, -4) . '.original') === 'Original', 'Archiv bleibt, wenn das Anliegen aufgeräumt ist');
check(Speicher::verweisen($archiv, "$ordner/1.pdf") && Speicher::verweisen($archiv, "$ordner/1.pdf") && !Speicher::verweisen("$dir/gibtesnicht", "$ordner/2.pdf"), 'vorhandenes Ziel wird ersetzt');
Dokumente::setzen($mz, ['status' => 'papierkorb']); Dokumente::loeschen($mz);
check(!is_file($archiv) && file_get_contents("$ordner/1.pdf") === $inhalt, 'und umgekehrt');
check(str_starts_with(Dokumente::titel($d1), 'E-Mail: Atemnot seit gestern'), 'Titel einer E-Mail');
// Nicht im Posteingang, aber in dessen Suche; Zahlen getrennt
check(Dokumente::liste('offen') === [] && count(Dokumente::liste('offen', 'Atemnot')) === 1 && Dokumente::zahlen('anna')['offen'] === 0, 'E-Mails stehen nicht im Posteingang, die Suche findet sie');
$z = Mailarchiv::zahlen();
check($z['eingang'] === 3 && $z['dringend'] === 0 && ($z['ordner'][$eingang] ?? 0) === 3, 'Zahlen: ' . json_encode($z));
check(array_column(Mailarchiv::liste((string)$eingang), 'id') === [$m3, $m2, $m1] && array_column(Mailarchiv::liste((string)$eingang, 'labor rechnung'), 'id') === [$m2], 'Liste und Suche');
// Die Aufbereitung fasst E-Mails nicht an
check(PraxisherzDokumente\Verarbeitung::lauf() === 0 && Dokumente::eins($m1)['status'] === 'offen', 'keine Aufbereitung für E-Mails');

// ---- KI: einordnen, Vorschlag, dringend ----
Ki::speichern($k, ['anbieter' => 'a1b2c3d4']);
check(Ki::an($k), 'KI an');
$gesendet = [];
$antworten = [
    'Atemnot' => ['art' => 'patient', 'tags' => ['Atemnot', 'Termin heute'], 'dringend' => true, 'dringend_grund' => 'Atemnot seit gestern', 'zusammenfassung' => 'Patient berichtet über Atemnot und bittet um Termin.', 'ordner' => '', 'antworten' => ['Bitte kommen Sie heute in die Praxis.', 'kurz']],
    'Rechnung' => ['art' => 'rechnung', 'tags' => ['Labor', '184,20 €', 'x', 'zu viel'], 'dringend' => false, 'zusammenfassung' => 'Rechnung des Labors.', 'ordner' => 'Rechnungen', 'antworten' => []],
    'Fortbildung' => ['art' => 'werbung', 'tags' => [], 'dringend' => false, 'zusammenfassung' => 'Werbung für eine Fortbildung.', 'ordner' => '', 'antworten' => ['Wird verworfen, weil Werbung.']]];
PraxisherzModul::$kiNachbau = function (array $auftrag) use (&$gesendet, $antworten): string {
    $gesendet[] = $auftrag;
    foreach ($antworten as $wort => $a) if (str_contains((string)($auftrag['text'] ?? ''), $wort)) return "```json\n" . json_encode($a, JSON_UNESCAPED_UNICODE) . "\n```";
    return 'Unsinn';
};
check(Mailarchiv::sortieren() === 'vorschlag', 'Vorgabe: vorschlagen');
[$ok, $fehler, $wartet] = Mailarchiv::kiLauf($k);
check($ok === 3 && $fehler === 0 && !$wartet, "KI-Lauf: $ok/$fehler");
$hinaus = (string)json_encode($gesendet, JSON_UNESCAPED_UNICODE);
check(str_contains($hinaus, 'schlecht Luft') && str_contains($hinaus, 'Kollegen und Kliniken') && str_contains($hinaus, '"json":true'), 'Betreff, Text und Ordnernamen gehen an die KI');
foreach (['max@example.org', 'Max Mustermann', 'rechnung@labor', 'Labor Beispiel GmbH'] as $geheim) check(!str_contains($hinaus, $geheim), "Absender geht nicht an die KI ($geheim)");
$d1 = Dokumente::eins($m1); $mm = Mailarchiv::mail($d1);
check((int)$d1['dringend'] === 1 && $d1['dringend_grund'] === 'Atemnot seit gestern' && $d1['zusammenfassung'] !== '' && $mm['art'] === 'patient' && $mm['tags'] === ['Atemnot', 'Termin heute']
    && $mm['antworten'] === ['Bitte kommen Sie heute in die Praxis.'] && $mm['vorschlag'] === 0 && (int)$d1['mail_ordner'] === $eingang, 'Patientenanliegen: dringend, Tags, bleibt im Eingang: ' . json_encode($mm));
check(Mailarchiv::mail(Dokumente::eins($m2))['vorschlag'] === $rechnungen && count(Mailarchiv::mail(Dokumente::eins($m2))['tags']) === 3 && Mailarchiv::mail(Dokumente::eins($m3))['vorschlag'] === $werbung
    && Mailarchiv::mail(Dokumente::eins($m3))['antworten'] === [] && (int)Dokumente::eins($m2)['mail_ordner'] === $eingang, 'Rechnung und Werbung: nur Vorschlag, noch im Eingang');
check(Mailarchiv::zahlen()['dringend'] === 1 && array_column(Mailarchiv::liste('dringend'), 'id') === [$m1] && Mailarchiv::liste((string)$eingang)[0]['id'] === $m1, 'Dringendes zählt und steht oben');
check(count(Dokumente::liste('vidieren', '', 'erika')) === 1, 'dringende E-Mail liegt bei den Ärzten unter „Zu vidieren“');
check(Mailarchiv::kiLauf($k) === [0, 0, false], 'jede E-Mail nur einmal');
// Vorschläge: einzeln verwerfen, alle übernehmen
check(count(Mailarchiv::vorschlaege()) === 2, 'zwei Vorschläge');
Mailarchiv::vorschlagWeg($m3);
check(Mailarchiv::vorschlaegeAnwenden(0, 'Anna Muster') === 1 && (int)Dokumente::eins($m2)['mail_ordner'] === $rechnungen && (int)Dokumente::eins($m3)['mail_ordner'] === $eingang, 'Vorschlag übernommen bzw. verworfen');
// Das Telefon erfährt, dass die Rechnung einsortiert ist
$k2 = Mailarchiv::mail(Dokumente::eins($m2));
check(is_file("$dir/ax/zurueck/" . $k2['kennung'] . '.json') && $k2['telefon'] === 'zurueck' && !is_file("$dir/ax/zurueck/" . $mm['kennung'] . '.json'), 'Rücknahme im Telefon nur für die einsortierte E-Mail');
check(json_decode((string)file_get_contents("$dir/ax/zurueck/" . $k2['kennung'] . '.json'), true)['kennung'] === $k2['kennung'] && !array_diff_key(json_decode((string)file_get_contents("$dir/ax/zurueck/" . $k2['kennung'] . '.json'), true), ['kennung' => 1, 'ab' => 1]), 'Rücknahme enthält nur die Kennung (und ab wann)');
// Bis das Telefon den Wunsch gelesen hat, gilt sie weiter als Anliegen; behält das Telefon sie („bleibt“), wird sie nur dort beantwortet
$ruecken = "$dir/ax/zurueck/" . $k2['kennung'] . '.json';
$kopfT = ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'user', 'PRAXISHERZ_CSRF' => str_repeat('b', 64)];
$kT = new PraxisherzModul('dokumente', $kopfT + ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/telefon/' => 'Telefon'], 'ids' => ['/telefon/' => 'telefon']]))], "$dir/verbindungen", "$dir/schluessel");
$kOhne = new PraxisherzModul('dokumente', $kopfT, "$dir/verbindungen", "$dir/schluessel");
check(Mailarchiv::imTelefon($kT, $k2) === 'link' && Mailarchiv::imTelefon($kOhne, $k2) === 'ohne', 'Wunsch noch nicht gelesen: weiter ein Anliegen');
check(str_contains(wirft(fn() => Mailarchiv::antworten($kOhne, $m2, 'Guten Tag', $anna, 'Praxis', false), 'ohne Telefon-Zugang keine zweite Antwort'), 'im Telefon'), 'Grund genannt');
$inhaltR = (string)file_get_contents($ruecken);
touch($ruecken, time() - 90000); clearstatcache();
check(Mailarchiv::imTelefon($kT, $k2) === '', 'einen Tag lang nicht gelesen: Antwort hier möglich');
unlink($ruecken);
check(Mailarchiv::imTelefon($kT, $k2) === '' && Mailarchiv::imTelefon($kOhne, $k2) === '', 'vom Telefon zurückgenommen: Antwort hier möglich');
@mkdir("$dir/ax/mail-stand");
$ordnerVor = (int)Dokumente::eins($m2)['mail_ordner'];
Dokumente::erledigen($m2, 'Anna Muster');
file_put_contents("$dir/ax/mail-stand/" . $k2['kennung'] . '-0a1b2c3d.json', json_encode(['kennung' => $k2['kennung'], 'stand' => 'bleibt', 'zeit' => time(), 'name' => '']));
check(Mailarchiv::telefonStand() === 1 && Mailarchiv::mail(Dokumente::eins($m2))['telefon'] === 'offen' && Dokumente::eins($m2)['status'] === 'erledigt' && (int)Dokumente::eins($m2)['mail_ordner'] === $ordnerVor
    && Mailarchiv::imTelefon($kT, Mailarchiv::mail(Dokumente::eins($m2))) === 'link', '„bleibt“: weiter im Telefon, Erledigtes bleibt erledigt');
// Wer im Telefon Anliegen lesen darf, sagt das Telefon
file_put_contents("$dir/ax/anliegen-personen.json", json_encode(['personen' => ['erika']]));
check(Mailarchiv::imTelefon($kT, Mailarchiv::mail(Dokumente::eins($m2))) === 'ohne' && Mailarchiv::zaehler($kT) === Mailarchiv::zahlen(), 'ohne das Recht im Telefon: Hinweis statt Link, E-Mails zählen hier');
file_put_contents("$dir/ax/anliegen-personen.json", json_encode(['personen' => ['anna', 'erika']]));
$zv = Mailarchiv::zahlen(); $zz = Mailarchiv::zaehler($kT);
check($zv['eingang'] > 0 && $zz['eingang'] === 0 && $zz['dringend'] === 0 && $zz['ordner'] === $zv['ordner'] && Mailarchiv::zaehler($kOhne) === $zv, 'Anliegen des Telefons zählen am Knopf nicht noch einmal: ' . json_encode([$zv, $zz]));
unlink("$dir/ax/anliegen-personen.json");
// alles zurück auf den Stand vor diesem Abschnitt
Dokumente::oeffnen($m2, 'Anna Muster');
Dokumente::setzen($m2, ['mail' => (string)json_encode(['telefon' => 'zurueck'] + json_decode((string)Dokumente::eins($m2)['mail'], true), JSON_UNESCAPED_UNICODE)]);
file_put_contents($ruecken, $inhaltR);
// Fehlerhafte Antwort der KI: Versuch gezählt, E-Mail bleibt
Speicher::setzen('mail_sortieren', 'auto');
$m4 = $neu(['von' => 'kv@example.org', 'name' => 'KV Beispielland', 'betreff' => 'Rundschreiben', 'text' => 'Bitte beachten.', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 50);
check(Mailarchiv::kiLauf($k)[1] === 1 && Dokumente::eins($m4)['ki_stand'] === 'fehler' && (int)Dokumente::eins($m4)['ki_versuche'] === 1, 'unlesbare Antwort zählt als Versuch');
// Automatisch: Werbung wandert von selbst
$m5 = $neu(['von' => 'angebote@example.org', 'name' => 'Angebote', 'betreff' => 'Fortbildung im Januar', 'text' => 'Rabatt.', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 40);
Mailarchiv::einordnen($k, $m5);
check((int)Dokumente::eins($m5)['mail_ordner'] === $werbung && Mailarchiv::mail(Dokumente::eins($m5))['vorschlag'] === 0, 'Einstellung „selbst einsortieren“');
check(Mailarchiv::auswerten('{"art": "unbekannt", "dringend": "ja", "tags": "x"}') === ['art' => 'sonstiges', 'tags' => ['x'], 'dringend' => false, 'grund' => '', 'zusammenfassung' => '', 'ordner' => '', 'antworten' => []], 'Antwort der KI wird geprüft');

// ---- Verschieben, Erledigt, Papierkorb ----
check(Mailarchiv::verschieben($m4, (string)$kardio, 'Anna Muster') === 'Kardiologie' && (int)Dokumente::eins($m4)['mail_ordner'] === $kardio, 'in einen Unterordner');
check(Mailarchiv::verschieben($m4, 'erledigt', 'Anna Muster') === 'Erledigt' && Dokumente::eins($m4)['status'] === 'erledigt' && array_column(Mailarchiv::liste('erledigt'), 'id') === [$m4] && Mailarchiv::liste((string)$kardio) === [], 'erledigt');
Mailarchiv::verschieben($m4, (string)$kollegen, 'Anna Muster');
check(Dokumente::eins($m4)['status'] === 'offen' && (int)Dokumente::eins($m4)['mail_ordner'] === $kollegen, 'aus „Erledigt“ in einen Ordner = wieder offen');
Mailarchiv::verschieben($m5, 'papierkorb', 'Anna Muster');
check(Dokumente::eins($m5)['status'] === 'papierkorb' && array_column(Mailarchiv::liste('papierkorb'), 'id') === [$m5], 'Papierkorb');
wirft(fn() => Mailarchiv::verschieben($m4, '99999', 'Anna Muster'), 'unbekannter Ordner');
wirft(fn() => Mailarchiv::verschieben(99999, 'erledigt', 'Anna Muster'), 'unbekannte E-Mail');
check(Mailarchiv::ordnerLoeschen($kollegen) === 1 && (int)Dokumente::eins($m4)['mail_ordner'] === $eingang && Mailarchiv::ordnerEins($kardio) === null, 'Ordner löschen: E-Mails zurück in den Eingang, Unterordner weg');
// Erledigte E-Mails bleiben (Archiv), auch nach der Aufbewahrungsfrist des Posteingangs
Mailarchiv::verschieben($m4, 'erledigt', 'Anna Muster');
Speicher::pdo()->exec('UPDATE dokumente SET erledigt = ' . ($jetzt - 400 * 86400) . " WHERE id = $m4");
Dokumente::aufraeumen();
check(Dokumente::eins($m4) !== null, 'erledigte E-Mails werden nicht nach 30 Tagen gelöscht');

// ---- Rechnungsausgang ----
check(str_contains(Mailarchiv::exportHindernis($k), 'noch nicht gewählt'), 'ohne Ziel kein Export');
wirft(fn() => Mailarchiv::rechnungsZielSpeichern($k, 'fremd', 'Rechnungen'), 'unbekanntes Ziel');
wirft(fn() => Mailarchiv::rechnungsZielSpeichern($k, 'nas1', '../etc') ?? throw new RuntimeException('x'), 'Unterordner mit ..');
Mailarchiv::rechnungsZielSpeichern($k, 'nas1', 'Buchhaltung/Rechnungen');
check(Mailarchiv::exportHindernis($k) === '' && Mailarchiv::exportieren($k, $m2, 'Anna Muster') === 1, 'Export');
$jobs = glob("$dir/ablage/*.json") ?: [];
$job = json_decode((string)file_get_contents($jobs[0] ?? ''), true);
check(count($jobs) === 1 && $job['ziel'] === 'nas1' && $job['ordner'] === 'Buchhaltung/Rechnungen' && preg_match('/^\d{4}-\d{2}-\d{2}_Labor-Beispiel-GmbH_Rechnung-2026-1187\.pdf$/', $job['name'])
    && str_starts_with((string)file_get_contents(substr($jobs[0], 0, -5) . '.daten'), '%PDF-'), 'Auftrag an die Ablage: ' . json_encode($job, JSON_UNESCAPED_UNICODE));
check(Mailarchiv::mail(Dokumente::eins($m2))['export'] > 0, 'als exportiert vermerkt');
// Alle markierten auf einmal: nur, was noch nicht dort ist; Papierkorb und Unbekanntes nie, der Rest geht trotzdem
$m = Mailarchiv::exportierenMehrere($k, [$m2, $m4, $m5, $m4, 99999], 'Anna Muster');
check($m['n'] === 1 && $m['schon'] === 1 && count($m['fehler']) === 2 && str_contains($m['fehler'][0], 'Papierkorb') && count(glob("$dir/ablage/*.json")) === 2 && Mailarchiv::mail(Dokumente::eins($m4))['export'] > 0, 'mehrere: ' . json_encode($m, JSON_UNESCAPED_UNICODE));
check(Mailarchiv::exportierenMehrere($k, [$m2, $m4], 'Anna Muster') === ['n' => 0, 'schon' => 2, 'fehler' => []] && count(glob("$dir/ablage/*.json")) === 2, 'nichts doppelt');
Dokumente::setzen($m4, ['mail' => (string)json_encode(['art' => 'termin', 'export' => 0] + Mailarchiv::mail(Dokumente::eins($m4)))]);
check(Mailarchiv::exportierenMehrere($k, [$m4], 'Anna Muster')['fehler'][0] !== '' && count(glob("$dir/ablage/*.json")) === 2, 'Patientenanliegen nie zur Buchhaltung');
// Anhang als eigenes Dokument in den Posteingang
$dok = Mailarchiv::anhangInEingang($m2, 1, 'Anna Muster');
check($dok > 0 && Dokumente::eins($dok)['quelle'] === 'email' && (int)Dokumente::eins($dok)['mail_ordner'] === 0 && count(Dokumente::liste('offen')) === 1, 'Anhang liegt im Posteingang');
wirft(fn() => Mailarchiv::anhangInEingang($m2, 1, 'Anna Muster'), 'nicht doppelt');

// ---- PDF-Anhänge neu geschrieben: nur die Seiten bleiben (Skripte, eingebettete Dateien, Startbefehle, Links weg) ----
$V = PraxisherzDokumente\Verarbeitung::class;
$lesbar = static function (string $pdf) use ($dir): array {
    file_put_contents("$dir/p.pdf", $pdf);
    exec('/usr/bin/qpdf --json=2 --json-key=qpdf ' . escapeshellarg("$dir/p.pdf"), $j); exec('/usr/bin/pdftotext ' . escapeshellarg("$dir/p.pdf") . ' -', $t);
    return [preg_match('/JavaScript|app\.alert|EmbeddedFile|Launch|cmd\.exe|daten\.exe|OpenAction/', implode("\n", $j)) === 1, implode(' ', $t)];
};
$boese = dk_boese_pdf();
check($lesbar($boese)[0], 'Testdatei hat Skript und eingebettete Datei');
$s = $V::sauber($boese);
check($s !== null && !$s['rechnung'] && $lesbar($s['pdf']) === [false, $lesbar($s['pdf'])[1]] && str_contains($lesbar($s['pdf'])[1], 'Rechnung 2026-1187') && str_contains($lesbar($s['pdf'])[1], 'Feldinhalt'), 'nur Aussehen und Text bleiben, auch ausgefüllte Felder');
sleep(1);
check($V::sauber($boese)['pdf'] === $s['pdf'], 'gleiche Datei, gleiches Ergebnis (Doppelte fallen weiter auf)');
check($V::sauber(dk_boese_pdf('factur-x.xml', false))['rechnung'] === true && $V::sauber(dk_boese_pdf('factur-x.xml', true))['rechnung'] === false && $V::sauber(dk_boese_pdf('factur-x.exe', false))['rechnung'] === false, 'E-Rechnung nur ohne Skript und nur mit XML');
check($V::sauber("%PDF-1.4\nkaputt") === null, 'nicht lesbar');
file_put_contents("$dir/offen.pdf", $boese);
exec('/usr/bin/qpdf --allow-weak-crypto --encrypt geheim geheim 256 -- ' . escapeshellarg("$dir/offen.pdf") . ' ' . escapeshellarg("$dir/zu.pdf"));
check($V::sauber((string)file_get_contents("$dir/zu.pdf")) === null, 'mit Kennwort geschützt: bleibt ungeprüft');
foreach (['aaaaaaaaaaaaaaaa' => dk_boese_pdf('factur-x.xml', false), 'bbbbbbbbbbbbbbbb' => (string)file_get_contents("$dir/zu.pdf"), 'cccccccccccccccc' => $boese] as $n => $x) file_put_contents("$dir/quelle/$n.pdf", $x);
$m6 = $neu(['von' => 'rechnung@labor.example.org', 'name' => 'Labor Beispiel GmbH', 'betreff' => 'E-Rechnung', 'text' => 'Anbei.', 'dateien' => array_map(static fn(string $n): array => ['datei' => $n . '.pdf', 'name' => $n[0] . '.pdf'], ['aaaaaaaaaaaaaaaa', 'bbbbbbbbbbbbbbbb', 'cccccccccccccccc']),
    'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt);
$a = Mailarchiv::mail(Dokumente::eins($m6))['anhaenge'];
check(array_column($a, 'sauber') === [true, false, true] && array_column($a, 'rechnung') === [true, false, false] && !$lesbar((string)file_get_contents(Mailarchiv::anhangPfad($m6, 1)))[0] && !$lesbar((string)file_get_contents(Mailarchiv::anhangPfad($m6, 3)))[0], 'Anhänge im Archiv: ' . json_encode($a));
Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'fax' => false, 'admin' => false];
$h = MailAnsicht::seite('', ['id' => (string)$m6], [], $k);
check(substr_count($h, '>E-Rechnung</span>') === 1 && substr_count($h, '>Nicht bereinigt</span>') === 1, 'Hinweise am Anhang');
array_map('unlink', glob("$dir/ablage/*") ?: []);
$pdfs = Mailarchiv::anhangPfad($m6, 2);
Dokumente::setzen($m6, ['mail' => (string)json_encode(['anhaenge' => [$a[0]]] + Mailarchiv::mail(Dokumente::eins($m6)))]);
Mailarchiv::exportieren($k, $m6, 'Anna Muster');
check(file_get_contents((glob("$dir/ablage/*.daten") ?: [''])[0]) === dk_boese_pdf('factur-x.xml', false), 'E-Rechnung: das Original geht in den Rechnungsausgang');
// Was vor der Bereinigung ankam, wird vor dem ersten Öffnen neu geschrieben
copy("$dir/offen.pdf", $pdfs);
Dokumente::setzen($m6, ['mail' => (string)json_encode(['anhaenge' => [['nr' => 2, 'name' => 'alt.pdf', 'groesse' => 1, 'seiten' => 1]]] + Mailarchiv::mail(Dokumente::eins($m6)))]);
check(Mailarchiv::anhangZeigen($m6, 2) === $pdfs && !$lesbar((string)file_get_contents($pdfs))[0] && Mailarchiv::mail(Dokumente::eins($m6))['anhaenge'][0]['sauber'] === true && Mailarchiv::anhangZeigen($m6, 9) === null, 'früherer Anhang vor dem Öffnen bereinigt');
Mailarchiv::anhaengeLoeschen($m6);
check(!is_dir(dirname($pdfs)), 'gelöscht samt Original');
Dokumente::setzen($m6, ['status' => 'papierkorb']);
array_map('unlink', glob("$dir/ablage/*") ?: []);

// ---- Stand aus dem Telefon ----
@mkdir("$dir/ax/mail-stand", 0770);
$kenn = Mailarchiv::mail(Dokumente::eins($m1))['kennung'];
file_put_contents("$dir/ax/mail-stand/$kenn-aa.json", json_encode(['kennung' => $kenn, 'stand' => 'antwort', 'zeit' => $jetzt, 'name' => 'Carla Beispiel', 'text' => 'Bitte kommen Sie um 10:30 Uhr.']));
file_put_contents("$dir/ax/mail-stand/$kenn-bb.json", json_encode(['kennung' => $kenn, 'stand' => 'erledigt', 'zeit' => $jetzt + 1, 'name' => '']));
file_put_contents("$dir/ax/mail-stand/unsinn.json", '{"kennung": "../x", "stand": "erledigt"}');
check(Mailarchiv::telefonStand() === 2 && glob("$dir/ax/mail-stand/*.json") === [], 'Stand aus dem Telefon übernommen');
$d1 = Dokumente::eins($m1); $mm = Mailarchiv::mail($d1);
check($d1['status'] === 'erledigt' && count($mm['verlauf']) === 1 && $mm['verlauf'][0]['text'] === 'Bitte kommen Sie um 10:30 Uhr.' && $mm['telefon'] === 'erledigt' && count(Mailarchiv::liste('alle', '10:30')) === 1, 'Antwort aus dem Telefon steht im Archiv und in der Suche');
file_put_contents("$dir/ax/mail-stand/$kenn-cc.json", json_encode(['kennung' => $kenn, 'stand' => 'offen', 'zeit' => $jetzt + 2]));
Mailarchiv::telefonStand();
check(Dokumente::eins($m1)['status'] === 'offen', 'im Telefon wieder geöffnet');

// ---- Ganzes Anliegen zwischen Telefon und Dokumente (Zusage vom 20.12.2026) ----
$karte = static function (int $id) use ($k): string { Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'fax' => false, 'admin' => false]; return MailAnsicht::seite('', ['id' => (string)$id], [], $k); };
Anliegen::wiederAnbieten();
check(is_dir("$dir/ax/wieder") && !Anliegen::wiederMoeglich(), 'nimmt Anliegen an; ob das Telefon es kann, ist noch offen');
file_put_contents("$dir/ax/mail-stand/$kenn-dd.json", json_encode(['kennung' => $kenn, 'stand' => 'abgegeben', 'zeit' => $jetzt + 3, 'name' => 'Carla Beispiel', 'patient' => ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711'], 'notizen' => ['Carla: ruft morgen an']]));
Mailarchiv::telefonStand();
$d1 = Dokumente::eins($m1);
check([$d1['p_nachname'], $d1['p_nummer'], $d1['p_stand'], $d1['status']] === ['Mustermann', '4711', 'telefonbuch', 'offen'] && Mailarchiv::imTelefon($k, Mailarchiv::mail($d1)) === ''
    && str_contains(implode('|', array_column(Dokumente::verlauf($m1), 'text')), 'Notiz aus dem Telefon: Carla: ruft morgen an'), 'aus dem Telefon übernommen: hier zu beantworten, mit Patient und Notiz');
check(!str_contains($karte($m1), 'mail-telefon') && str_contains(wirft(fn() => Mailarchiv::ansTelefon($m1, 'Anna Muster'), 'Telefon kann es nicht'), 'gerade nicht'), 'ältere Fassung des Telefons: kein Knopf');
touch("$dir/ax/wieder/bereit");
check(str_contains($karte($m1), 'Als Anliegen ins Telefon geben'), 'Knopf „Als Anliegen ins Telefon geben“');
array_map('unlink', glob("$dir/ax/anfragen/*") ?: []);
Mailarchiv::verschieben($m1, 'erledigt', 'Anna Muster');
Mailarchiv::ansTelefon($m1, 'Anna Muster');
$roh = json_decode((string)file_get_contents("$dir/ax/anfragen/$kenn.json.enc"), true);
openssl_private_decrypt(base64_decode($roh['ek']), $sk, $tk, OPENSSL_PKCS1_OAEP_PADDING);
$p = json_decode((string)openssl_decrypt(base64_decode($roh['ct']), 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, base64_decode($roh['iv']), base64_decode($roh['tag']), 'praxisherz-vorgang-v2'), true)['payload'];
check($p['mail_kennung'] === $kenn && $p['email'] === 'max@example.org' && $p['nachname'] === 'Mustermann' && $p['geburtsdatum'] === '1970-04-01' && str_contains($p['anliegen'], 'schlecht Luft') && $p['antwort_id'] === '<a1@example.org>' && $p['spam']['spam'] === false, 'dieselbe Nachricht, verschlüsselt: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
check(json_decode((string)file_get_contents("$dir/ax/wieder/$kenn.json"), true) === ['kennung' => $kenn] && Dokumente::eins($m1)['status'] === 'offen' && (int)Dokumente::eins($m1)['mail_ordner'] === $eingang && Mailarchiv::imTelefon($k, Mailarchiv::mail(Dokumente::eins($m1))) !== '', 'wieder ein Anliegen des Telefons');
wirft(fn() => Mailarchiv::ansTelefon($m1, 'Anna Muster'), 'nicht zweimal');
wirft(fn() => Mailarchiv::ansTelefon($m6, 'Anna Muster'), 'nicht aus dem Papierkorb');
array_map('unlink', [...glob("$dir/ax/anfragen/*") ?: [], ...glob("$dir/ax/wieder/*") ?: []]);

// Abgegeben, aber hier nicht (mehr) vorhanden: zurück ans Telefon statt still verloren; aus dem Papierkorb kommt sie heraus
$fremd = '20261220_081000_mail-ffffffffffff';
file_put_contents("$dir/ax/mail-stand/$fremd-aa.json", json_encode(['kennung' => $fremd, 'stand' => 'abgegeben', 'zeit' => $jetzt, 'name' => 'Carla Beispiel']));
Mailarchiv::telefonStand();
check(json_decode((string)file_get_contents("$dir/ax/wieder/$fremd.json"), true) === ['kennung' => $fremd, 'grund' => 'fehlt'], 'unbekannte E-Mail geht ans Telefon zurück');
unlink("$dir/ax/wieder/$fremd.json");
$weg6 = Dokumente::eins($m6); $k6 = Mailarchiv::mail($weg6)['kennung'];
check($weg6['status'] === 'papierkorb' && $k6 !== '', 'Voraussetzung: im Papierkorb');
file_put_contents("$dir/ax/mail-stand/$k6-aa.json", json_encode(['kennung' => $k6, 'stand' => 'abgegeben', 'zeit' => $jetzt, 'name' => 'Carla Beispiel']));
Mailarchiv::telefonStand();
check(Dokumente::eins($m6)['status'] === 'offen' && !glob("$dir/ax/mail-stand/$k6-*"), 'aus dem Papierkorb geholt und offen: ' . Dokumente::eins($m6)['status']);
Dokumente::setzen($m6, ['status' => 'papierkorb', 'vor_papierkorb' => $weg6['vor_papierkorb'], 'mail_ordner' => $weg6['mail_ordner'], 'mail' => $weg6['mail']]);

// ---- Antworten aus Dokumente ----
wirft(fn() => Mailarchiv::antworten($k, $m3, '', $anna, 'Praxis Dr. Beispiel', false), 'leerer Text');
$m4 = $neu(['von' => 'kollege@example.org', 'name' => 'Dr. Erika Beispiel', 'betreff' => 'Rückfrage', 'text' => 'Können Sie den Befund schicken?', 'antwort_id' => '<b2@example.org>', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 10);
check(str_contains(wirft(fn() => Mailarchiv::antworten($k, $m4, 'x', $anna, 'Praxis', false), 'offenes Anliegen'), 'im Telefon'), 'auch ohne Zugang zum Telefon gesperrt, solange das Anliegen dort offen ist');
unlink("$dir/ax/telefon-schluessel.pem");       // ohne Modul Telefon
Mailarchiv::antworten($k, $m4, "Guten Tag,\n\nder Befund kommt per Fax.", $anna, 'Praxis Dr. Beispiel', true);
file_put_contents("$dir/ax/telefon-schluessel.pem", openssl_pkey_get_details($tk)['key']);
$auftraege = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/nachrichten/*.json") ?: []);
check(count($auftraege) === 1 && $auftraege[0]['an'] === ['kollege@example.org'] && $auftraege[0]['betreff'] === 'Re: Rückfrage' && str_contains($auftraege[0]['text'], "Mit freundlichen Grüßen\nIhr Praxisteam")
    && ($auftraege[0]['antwort_auf'] ?? '') === '<b2@example.org>', 'Antwort geht über die Basis: ' . json_encode($auftraege, JSON_UNESCAPED_UNICODE));
check(Dokumente::eins($m4)['status'] === 'erledigt' && Mailarchiv::mail(Dokumente::eins($m4))['verlauf'][0]['wo'] === 'dokumente', 'beantwortet und erledigt');
// „Rückgängig“: nichts verschickt, die E-Mail liegt wieder am alten Ort (samt Wiedervorlage), der Text steht wieder im Antwortfeld
$m5 = $neu(['von' => 'kollege2@example.org', 'name' => 'Dr. Bernd Beispiel', 'betreff' => 'Zweite Rückfrage', 'text' => 'Haben Sie Zeit?', 'antwort_id' => '<b5@example.org>', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 9);
unlink("$dir/ax/telefon-schluessel.pem");
Dokumente::setzen($m5, ['wieder' => '2027-01-04', 'wieder_notiz' => 'anrufen']);
$v5 = Dokumente::eins($m5); $da = glob("$dir/nachrichten/*.json") ?: [];
Mailarchiv::antworten($k, $m5, 'Ja, morgen.', $anna, 'Praxis Dr. Beispiel', true, 12);
['rest' => $rest, 'job' => $job] = Mailarchiv::antwortRest($k, $m5);
check($rest === 10 && Mailarchiv::antwortRest($k, $m5, time() + 12)['rest'] === 0 && Dokumente::eins($m5)['status'] === 'erledigt' && isset(json_decode((string)file_get_contents("$dir/nachrichten/$job.json"), true)['ab']), 'Antwort wartet');
wirft(fn() => Mailarchiv::antwortZurueck($k, $m4, $job, $anna), 'fremde Kennung');
wirft(fn() => Mailarchiv::antwortZurueck($k, $m5, '', $anna), 'ohne Kennung');
check(Mailarchiv::antwortZurueck($k, $m5, $job, $anna) === (string)$v5['mail_ordner'], 'zurück am alten Ort');
$n5 = Dokumente::eins($m5); $mm = Mailarchiv::mail($n5);
check(array_diff_key($n5, ['mail' => 1, 'geaendert' => 1]) === array_diff_key($v5, ['mail' => 1, 'geaendert' => 1]) && $mm['verlauf'] === [] && $mm['entwurf'] === 'Ja, morgen.' && $mm['telefon'] === Mailarchiv::mail($v5)['telefon']
    && (glob("$dir/nachrichten/*.json") ?: []) === $da && !is_file("$dir/ax/zurueck/" . $mm['kennung'] . '.json'), 'alles wie vorher: ' . json_encode($n5, JSON_UNESCAPED_UNICODE));
Mailarchiv::antworten($k, $m5, 'Ja, morgen um 9.', $anna, 'Praxis Dr. Beispiel', false, 12);
$job = Mailarchiv::antwortRest($k, $m5)['job'];
unlink("$dir/nachrichten/$job.json");
check(str_contains(wirft(fn() => Mailarchiv::antwortZurueck($k, $m5, $job, $anna), 'schon verschickt'), 'Zu spät') && count(Mailarchiv::mail(Dokumente::eins($m5))['verlauf']) === 1 && Mailarchiv::mail(Dokumente::eins($m5))['entwurf'] === '', 'zu spät: Antwort bleibt im Verlauf');
file_put_contents("$dir/ax/telefon-schluessel.pem", openssl_pkey_get_details($tk)['key']);
// Stand aus dem Telefon mit Wartezeit („ab“) bleibt liegen, damit das Telefon ihn noch löschen kann
$sd = "$dir/ax/mail-stand/" . $mm['kennung'] . '-ab.json';
foreach ([[60, 0, true], [500, 1, false], [-1, 1, false]] as [$s, $soll, $bleibt]) {
    file_put_contents($sd, json_encode(['kennung' => $mm['kennung'], 'stand' => 'antwort', 'zeit' => time(), 'name' => 'Carla', 'text' => "T$s", 'ab' => time() + $s]));
    check(Mailarchiv::telefonStand() === $soll && is_file($sd) === $bleibt, "ab $s Sekunden");
}

// ---- Alte Werbung ----
Mailarchiv::verschieben($m3, (string)$werbung, 'Anna Muster');
check(Mailarchiv::aufraeumen($jetzt) === 0 && Mailarchiv::aufraeumen($jetzt + 31 * 86400) === 1 && Dokumente::eins($m3)['status'] === 'papierkorb', 'Werbung nach 30 Tagen in den Papierkorb');
// Endgültig löschen nimmt die Anhänge mit
Mailarchiv::verschieben($m2, 'papierkorb', 'Anna Muster');
Dokumente::loeschen($m2);
check(Dokumente::eins($m2) === null && !is_dir("$dir/daten/mailanhang/$m2"), 'Löschen entfernt die Anhänge');

// ---- Rückgängig: Ort merken und zurücklegen ----
$m7 = $neu(['von' => 'amt@example.org', 'name' => 'Amt Beispielstadt', 'betreff' => 'Bescheid', 'text' => 'Anbei der Bescheid.', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 4);
$kv = Mailarchiv::ordnerAnlegen('Kassen und KV');
check(Mailarchiv::ort($m7) === (string)$eingang, 'Ort: Eingang');
Mailarchiv::verschieben($m7, (string)$kv, 'Anna Muster');
check(Mailarchiv::ort($m7) === (string)$kv, 'Ort: Ordner');
Mailarchiv::verschieben($m7, 'erledigt', 'Anna Muster');
check(Mailarchiv::ort($m7) === 'erledigt', 'Ort: erledigt');
Mailarchiv::verschieben($m7, (string)$eingang, 'Anna Muster');
check(Mailarchiv::ort($m7) === (string)$eingang && Dokumente::eins($m7)['status'] === 'offen', 'zurück in den Eingang');

// ---- Regeln nach Absender ----
wirft(fn() => Mailarchiv::regelAnlegen('', '', $kv), 'leere Regel');
wirft(fn() => Mailarchiv::regelAnlegen('ab', '', $kv), 'zu kurze Regel');
wirft(fn() => Mailarchiv::regelAnlegen('amt@example.org', '', $eingang), 'Regel in den Eingang');
wirft(fn() => Mailarchiv::regelAnlegen('amt@example.org', '', Mailarchiv::fest('spam')), 'Regel in den Spam');
$r1 = Mailarchiv::regelAnlegen(' KV.Example.org ', '', $kv);
$r2 = Mailarchiv::regelAnlegen('', 'Mahnung', $rechnungen);
wirft(fn() => Mailarchiv::regelAnlegen('kv.example.org', '', $kv), 'doppelte Regel');
check(count(Mailarchiv::regeln()) === 2 && Mailarchiv::regeln()[0]['absender'] === 'kv.example.org' && Mailarchiv::regelFuer('rundbrief@kv.example.org', 'KV', 'Neues') !== null
    && Mailarchiv::regelFuer('max@example.org', 'Max', 'Frage') === null && Mailarchiv::regelFuer('x@example.org', '', 'Zweite MAHNUNG')['ordner'] === $rechnungen, 'Regeln passen nach Absender oder Betreff');
$vorKi = count($gesendet);
$m8 = $neu(['von' => 'rundbrief@kv.example.org', 'name' => 'KV Beispielland', 'betreff' => 'Neues zur Abrechnung', 'text' => 'Bitte lesen.', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 3);
check((int)Dokumente::eins($m8)['mail_ordner'] === $kv && Mailarchiv::mail(Dokumente::eins($m8))['telefon'] === 'zurueck' && count($gesendet) === $vorKi, 'Regel sortiert sofort ein, ohne KI, und nimmt das Anliegen im Telefon zurück');
Mailarchiv::regelLoeschen($r1);
check(count(Mailarchiv::regeln()) === 1 && Mailarchiv::regelFuer('rundbrief@kv.example.org', 'KV', 'Neues') === null, 'Regel gelöscht');
// Ordner der Regel gelöscht: die Regel greift nicht mehr
$weg = Mailarchiv::ordnerAnlegen('Vorübergehend');
Mailarchiv::regelAnlegen('voruebergehend@example.org', '', $weg);
Mailarchiv::ordnerLoeschen($weg);
check(Mailarchiv::regelFuer('voruebergehend@example.org', '', '') === null, 'Regel ohne Ordner greift nicht');

// ---- Automatischer Export von Rechnungen ----
array_map('unlink', glob("$dir/ablage/*") ?: []);
Mailarchiv::rechnungsZielSpeichern($k, 'nas1', 'Rechnungen', true);
$m9 = $neu(['von' => 'buchhaltung@example.org', 'name' => 'Lieferant Beispiel', 'betreff' => 'Zweite Mahnung', 'text' => 'Bitte zahlen Sie.', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 2);
check((int)Dokumente::eins($m9)['mail_ordner'] === $rechnungen && Mailarchiv::mail(Dokumente::eins($m9))['export'] > 0 && count(glob("$dir/ablage/*.json") ?: []) === 1, 'Regel + automatischer Export: Rechnung liegt im Rechnungsausgang');
Mailarchiv::verschieben($m9, (string)$eingang, 'Anna Muster');
Mailarchiv::verschieben($m9, (string)$rechnungen, 'Anna Muster');
check(count(glob("$dir/ablage/*.json") ?: []) === 1, 'jede Rechnung nur einmal von selbst');
Mailarchiv::rechnungsZielSpeichern($k, '', 'Rechnungen', true);
check(Speicher::wert('mail_rechnung_auto') === '', 'ohne Ziel kein automatischer Export');
Mailarchiv::rechnungsZielSpeichern($k, 'nas1', 'Rechnungen', false);

// ---- Spam im Archiv ----
$spamOrdner = Mailarchiv::fest('spam');
$vorKi = count($gesendet);
$m10 = $neu(['von' => 'gewinn@example.org', 'name' => 'Gewinnspiel', 'betreff' => 'Sie haben gewonnen', 'text' => 'Klicken Sie hier.', 'spam' => ['punkte' => 9, 'spam' => true, 'gruende' => ['typische Werbewörter']]], $jetzt - 1);
$ms = Mailarchiv::mail(Dokumente::eins($m10));
check($m10 > 0 && (int)Dokumente::eins($m10)['mail_ordner'] === $spamOrdner && str_contains($ms['kennung'], '_mails-'), 'Spam liegt im Ordner Spam');
check(Mailarchiv::kiLauf($k)[0] >= 0 && Dokumente::eins($m10)['ki_stand'] === '' && !str_contains((string)json_encode(array_slice($gesendet, $vorKi)), 'gewonnen'), 'Spam geht nie an die KI');
check(!in_array($m10, array_column(Mailarchiv::liste((string)$eingang), 'id'), true) && Mailarchiv::liste('alle', 'gewonnen') === [] && array_column(Mailarchiv::liste((string)$spamOrdner), 'id') === [$m10], 'Spam nicht im Eingang und nicht in der Suche');
Mailarchiv::spamEntscheidung($ms['kennung'], false);
check((int)Dokumente::eins($m10)['mail_ordner'] === $eingang, '„Kein Spam“ im Telefon holt die E-Mail in den Eingang');
Mailarchiv::spamEntscheidung($ms['kennung'], true);
check((int)Dokumente::eins($m10)['mail_ordner'] === $spamOrdner, '„Als Spam“ im Telefon legt sie zurück');
Mailarchiv::spamEntscheidung('../x', true);
wirft(fn() => Mailarchiv::ordnerAnlegen('Unter Spam', $spamOrdner), 'kein Unterordner im Spam');
check(Mailarchiv::aufraeumen($jetzt + 31 * 86400) >= 1 && Dokumente::eins($m10)['status'] === 'papierkorb', 'Spam nach 30 Tagen in den Papierkorb');

// ---- Seite ----
Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'fax' => false, 'admin' => true];
Ansicht::$csrf = str_repeat('b', 64);
Ansicht::$login = 'anna';
Speicher::setzen('mail_sortieren', 'vorschlag');
$m6 = $neu(['von' => 'rechnung@sani.example.org', 'name' => 'Sanitätshaus Beispiel', 'betreff' => 'Rechnung 55', 'text' => 'Rechnung anbei.', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 5);
Mailarchiv::einordnen($k, $m6);
$s = MailAnsicht::seite('', ['id' => (string)$m6], [], $k);
check(str_contains($s, 'data-dk-ordner') && str_contains($s, 'data-dk-ziel="' . $rechnungen . '"') && str_contains($s, 'data-dk-ziel="papierkorb"') && str_contains($s, 'draggable="true" data-dk-mail="' . $m6 . '"')
    && str_contains($s, 'Vorschlag der KI') && str_contains($s, 'Alle so einsortieren') && str_contains($s, 'value="mail-vorschlag"') && str_contains($s, 'In den Rechnungsausgang') && str_contains($s, 'value="an-arzt"')
    && str_contains($s, 'value="wiedervorlage"') && str_contains($s, 'value="aufgabe"') && str_contains($s, 'Sanitätshaus Beispiel'), 'Seite: Ordner, Ziehen, Vorschlag, Rechnungsausgang, Aktionen des Dokuments');
check(!preg_match('/style="|onclick=|<style/i', $s) && !str_contains($s, 'value="drehen"'), 'keine Inline-Stile, kein Drehen bei E-Mails');
// Anrede in den Texten der Praxis: Frau/Herr nur beim zugeordneten Patienten, der selbst geschrieben hat
$m7 = $neu(['von' => 'max@example.org', 'name' => 'Max Mustermann', 'betreff' => 'Frage', 'text' => 'Eine Frage.', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $jetzt - 4);
$telefonKey = (string)file_get_contents("$dir/ax/telefon-schluessel.pem"); unlink("$dir/ax/telefon-schluessel.pem");      // ohne Modul Telefon wird hier geantwortet
$cfgVor = (string)file_get_contents("$dir/verbindungen/dokumente.json");
file_put_contents("$dir/verbindungen/dokumente.json", json_encode($mitText = ['texte' => ['nennen' => ['name'], 'liste' => [['id' => 'abcd1234', 'titel' => 'Termin', 'text' => '{{anrede}}, bitte rufen Sie an.', 'art' => 'alle', 'wege' => ['mail'], 'orte' => ['dokumente']]]]] + json_decode($cfgVor, true)));
$kT = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $kT;
mkdir("$dir/vz"); $z = 'Praxisherz\\Core\\Verzeichnis'; require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
$z::$ordner = "$dir/vz"; $z::$nurLesen = false; $z::zuruecksetzen();
$maxRid = $z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'nummer' => '4711', 'geschlecht' => 'male'], 'patient', 'Test');
$z::zuruecksetzen(); PraxisherzPatienten::$ordner = "$dir/vz";
$text = static function (array $f) use ($m7, $kT): string {
    Dokumente::setzen($m7, $f);
    return preg_match('/data-dk-antwort="([^"]*bitte rufen Sie an\.)"/', MailAnsicht::seite('', ['id' => (string)$m7], [], $kT), $x) ? $x[1] : '';
};
$pt = ['p_vorname' => 'Max', 'p_nachname' => 'Mustermann', 'p_geb' => '1970-04-01', 'p_nummer' => '4711', 'p_stand' => 'telefonbuch'];
check($text($pt) === 'Guten Tag, bitte rufen Sie an.', 'Adresse nicht beim Patienten hinterlegt: ohne Anrede und Namen aus dem Verzeichnis');
check(str_contains(MailAnsicht::seite('', ['id' => (string)$m7], [], $kT), 'data-frage="Adresse nicht hinterlegt – senden?"'), 'nicht hinterlegt: Senden fragt nach');
$z::$nurLesen = false; $z::zuruecksetzen();
$z::speichern($maxRid, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'nummer' => '4711', 'geschlecht' => 'male', 'email' => 'max@example.org'], 'patient', 'Test');
$z::zuruecksetzen();
check($text($pt) === 'Guten Tag Herr Mustermann, bitte rufen Sie an.', 'zugeordneter Patient: ' . $text($pt));
check(!str_contains(MailAnsicht::seite('', ['id' => (string)$m7], [], $kT), 'Adresse nicht hinterlegt'), 'hinterlegt: Senden ohne Rückfrage');
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['texte' => ['nennen' => []] + $mitText['texte']] + $mitText));
$kT = $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
check(preg_match('/data-dk-antwort="([^"]*bitte rufen Sie an\.)"/', MailAnsicht::seite('', ['id' => (string)$m7], [], $kT), $x) === 1 && $x[1] === 'Guten Tag, bitte rufen Sie an.', 'Vorgabe: auch hinterlegt ohne Namen');
file_put_contents("$dir/verbindungen/dokumente.json", json_encode($mitText));
$kT = $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
check($text(['p_stand' => 'ki'] + $pt) === 'Guten Tag Max Mustermann, bitte rufen Sie an.', 'nur von der KI erkannt: neutral');
check($text(['p_vorname' => 'Lena', 'p_nummer' => ''] + $pt) === 'Guten Tag, bitte rufen Sie an.', 'ein Angehöriger schreibt: ohne Namen');
// Der Absender ist ein Heim: Über dem Antwortfeld steht, wem die Adresse gehört
$mVon = Mailarchiv::mail((array)Dokumente::eins($m7))['von'];
$mSeite = static fn(): string => MailAnsicht::seite('', ['id' => (string)$m7], [], $kT);
check($mVon !== '' && !str_contains($mSeite(), 'ph-fremd'), 'eigene Adresse: kein Hinweis');
$z::$nurLesen = false; $z::zuruecksetzen(); $z::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '', 'fax' => '', 'email_fest' => $mVon, 'kim' => ''], 'fest', 'Test'); $z::zuruecksetzen();
check(str_contains($mSeite(), 'Die E-Mail-Adresse gehört SH Beispiel, nicht dem Patienten.'), 'Heim: Hinweis an der Antwort');
file_put_contents("$dir/verbindungen/dokumente.json", $cfgVor); file_put_contents("$dir/ax/telefon-schluessel.pem", $telefonKey);
$GLOBALS['dk_test_modul'] = $k; PraxisherzPatienten::$ordner = null;
Dokumente::setzen($m7, ['status' => 'papierkorb']);
$s = MailAnsicht::seite('', ['o' => 'erledigt'], [], $k);
check(str_contains($s, 'Rückfrage') && str_contains($s, 'Antwort der Praxis') && str_contains($s, 'der Befund kommt per Fax'), 'Erledigt zeigt die Antwort');
$s = MailAnsicht::seite('', ['q' => 'atemnot'], [], $k);
check(str_contains($s, 'in allen Ordnern') && str_contains($s, 'Atemnot seit gestern') && str_contains($s, '<span class="tag err">Dringend</span>'), 'Suche über alle Ordner, dringend markiert');
check(str_contains(MailAnsicht::regelnFold(), 'value="mail-regel"') && str_contains(MailAnsicht::regelnFold(), 'value="mail-regel-weg"') && str_contains(MailAnsicht::rechnungenFold($k), 'name="auto"') && str_contains(MailAnsicht::regelnFold(), 'Betreff enthält „mahnung“'), 'Einstellungen: Regeln und automatischer Export');
check(str_contains(MailAnsicht::einstFold($k), 'value="mail-einst"') && !str_contains(MailAnsicht::einstFold($k), 'name="ziel"') && str_contains(MailAnsicht::rechnungenFold($k), 'value="mail-rechnung"') && str_contains(MailAnsicht::rechnungenFold($k), 'Praxis-NAS')
    && str_contains(MailAnsicht::regelnFold(), 'id="mail-regeln"'), 'Einstellungen: Sortieren, Regeln und Rechnungen je für sich');
// Jede Einstellung ändert nur ihre eigenen Felder
Speicher::setzen('mail_werbung_tage', '12');
Mailarchiv::rechnungsZielSpeichern($k, 'nas1', 'Buchhaltung', true);
Mailarchiv::sortierenSpeichern('auto');
check(Mailarchiv::rechnungsZiel() === ['nas1', 'Buchhaltung'] && Speicher::wert('mail_rechnung_auto') === '1' && Mailarchiv::sortieren() === 'auto' && Speicher::wert('mail_werbung_tage') === '12', 'Sortieren lässt Rechnungen und Löschfrist stehen');
Mailarchiv::rechnungsZielSpeichern($k, 'nas1', 'Rechnungen', false);
check(Mailarchiv::sortieren() === 'auto' && Speicher::wert('mail_werbung_tage') === '12', 'Rechnungen lassen Sortieren und Löschfrist stehen');
wirft(fn() => Mailarchiv::sortierenSpeichern('raten'), 'unbekannte Wahl beim Sortieren');
$h = Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'admin' => false], 'anna', '/dokumente');
check(count(array_filter($h, fn($x) => str_contains($x['titel'], 'E-Mail') && $x['link'] === '/dokumente/emails')) === 1, 'Hinweis auf E-Mails im Eingang');

// ---- Der Wortlaut liegt nur einmal in der Datenbank (Spalte text); im JSON steht seine Stelle. Passt er nicht mehr zum Text, steht er ganz im JSON. ----
Speicher::setzen('mail_sortieren', 'aus');
$wortlaut = "Grüße aus Müßigbrod 😀,\n\"Zitat\" und Pfad a/b\\c\nBetreff wiederholt\n\nBetreff wiederholt";
$roh = static fn(int $id): string => (string)Speicher::pdo()->query("SELECT mail FROM dokumente WHERE id = $id")->fetchColumn();
$sucht = static fn(string $q): array => array_map(intval(...), array_column(Mailarchiv::liste('alle', $q), 'id'));
$n1 = $neu(['von' => 'einmal@example.org', 'name' => 'Erika Einmal', 'betreff' => 'Betreff wiederholt', 'text' => $wortlaut], $jetzt);
$voll = Mailarchiv::mail(Dokumente::eins($n1));
check($voll['inhalt'] === $wortlaut && !str_contains($roh($n1), 'Zitat') && json_decode($roh($n1), true)['inhalt'] === [19, mb_strlen($wortlaut)], 'Wortlaut nur einmal, gelesen wie bisher: ' . $roh($n1));
// eine sehr lange, eine ohne Text und eine, deren Wortlaut ganz im JSON steht
$n2 = $neu(['von' => 'lang@example.org', 'name' => 'Lang', 'betreff' => '', 'text' => str_repeat('Zeile mit äöü. ', 6000) . 'Schlusswort'], $jetzt);
$n3 = $neu(['von' => 'leer@example.org', 'name' => 'Leer', 'betreff' => 'Ohne Text', 'text' => ''], $jetzt);
$n4 = $neu(['von' => 'anders@example.org', 'name' => 'Anders', 'betreff' => 'Anders', 'text' => 'Wortlaut im JSON'], $jetzt);
Dokumente::setzen($n4, ['text' => 'ganz anderer Text']);
check(Mailarchiv::mail(Dokumente::eins($n2))['inhalt'] === mb_substr(str_repeat('Zeile mit äöü. ', 6000) . 'Schlusswort', 0, \PraxisherzDokumente\Anliegen::TEXT_MAX) && Mailarchiv::mail(Dokumente::eins($n3))['inhalt'] === ''
    && Mailarchiv::mail(Dokumente::eins($n4))['inhalt'] === 'Wortlaut im JSON' && str_contains($roh($n4), 'Wortlaut im JSON'), 'lang, ohne Text und ersetzter Text');
$treffer = array_map($sucht, ['Müßigbrod', 'a/b\\c', '"Zitat"', 'Wortlaut', '😀', 'einmal@example.org']);
check($treffer[0] === [$n1] && $treffer[1] === [$n1] && $treffer[2] === [$n1] && $treffer[3] === [$n4] && $treffer[4] === [$n1], 'Suche findet beide Formen: ' . json_encode($treffer));
// Speichern anderer Angaben, eine Antwort und ein geteiltes PDF verlieren den Wortlaut nicht
Mailarchiv::serverOrt($n1, 'INBOX', '1.2');
check(Mailarchiv::mail(Dokumente::eins($n1))['inhalt'] === $wortlaut && !str_contains($roh($n1), 'Zitat') && !str_contains($roh($n1), 'stelle'), 'andere Angaben gespeichert');
Dokumente::setzen($n1, ['text' => Dokumente::eins($n1)['text'] . "\n\nAntwort der Praxis:\nJa."]);
check(Mailarchiv::mail(Dokumente::eins($n1))['inhalt'] === $wortlaut && !str_contains($roh($n1), 'Zitat'), 'Antwort hinten angehängt');
Dokumente::setzen($n1, ['text' => "Vorspann\n" . $wortlaut]);
check(Mailarchiv::mail(Dokumente::eins($n1))['inhalt'] === $wortlaut && !str_contains($roh($n1), 'Zitat'), 'verschoben: neue Stelle');
Dokumente::setzen($n1, ['text' => 'Text aus dem PDF', 'seiten' => 1]);
check(Mailarchiv::mail(Dokumente::eins($n1))['inhalt'] === $wortlaut && str_contains($roh($n1), 'Zitat'), 'ersetzter Text: Wortlaut zurück im JSON');
// Jemand ersetzt den Text (PDF geteilt), während ein anderer die E-Mail schon gelesen hat und danach Angaben oder eine Antwort speichert
$mailSetzen = new ReflectionMethod(Mailarchiv::class, 'mailSetzen');
foreach ([false, true] as $mitText) {
    $wortlaut .= ' (gleichzeitig)';
    $mehr = $mitText ? ['text' => "Betreff wiederholt\n$wortlaut\n\nAntwort der Praxis:\nJa."] : [];
    $n5 = $neu(['von' => 'gleichzeitig@example.org', 'name' => 'Gleich', 'betreff' => 'Betreff wiederholt', 'text' => $wortlaut, 'antwort_id' => '<g' . count($mehr) . '@example.org>'], $jetzt);
    $gelesen = Mailarchiv::mail(Dokumente::eins($n5));
    Dokumente::setzen($n5, ['text' => 'Ein ganz anderer, langer Text aus dem PDF, in dem der Wortlaut nicht mehr vorkommt']);
    $mailSetzen->invoke(null, $n5, ['telefon' => 'erledigt'] + $gelesen, $mehr);
    $m = Mailarchiv::mail(Dokumente::eins($n5));
    check($m['inhalt'] === $wortlaut && $m['telefon'] === 'erledigt', 'Wortlaut nach gleichzeitigem Ersetzen: ' . $m['inhalt']);
}
$zweite = new PDO('sqlite:' . Speicher::$data . '/dokumente.db', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 0]);
$darf = static function () use ($zweite): bool { try { $zweite->exec('BEGIN IMMEDIATE'); $zweite->exec('ROLLBACK'); return true; } catch (PDOException) { return false; } };
check($darf() && Mailarchiv::gesperrt($darf) === false && $darf(), 'zwischen Lesen und Schreiben kommt kein anderer Schreiber dazu, danach ist frei');
try { Mailarchiv::gesperrt(static function () use ($n5): void { Dokumente::setzen($n5, ['betreff' => 'halb']); throw new RuntimeException('Abbruch'); }); } catch (RuntimeException) { }
check(Dokumente::eins($n5)['betreff'] === 'Betreff wiederholt' && $darf(), 'Abbruch nimmt alles zurück und gibt frei');
// KI und Telefon bekommen den Wortlaut wie bisher
$gesendet = [];
try { Mailarchiv::einordnen($k, $n2, 1); } catch (RuntimeException | InvalidArgumentException) { /* die nachgestellte KI kennt diese E-Mail nicht */ }
check(str_contains((string)($gesendet[0]['text'] ?? ''), 'Zeile mit äöü.') && mb_strlen((string)$gesendet[0]['text']) > 5900, 'an die KI geht derselbe Text');

echo "dokumente: E-Mail-Archiv ok\n";
