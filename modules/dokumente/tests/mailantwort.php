<?php
declare(strict_types=1);
// Modul Dokumente: dem Absender eines Dokuments per E-Mail antworten (MailAntwort) und Wegwahl (AntwortFeld): Vorwahl, Rechte, neutraler Betreff, Rückgängig, Fehler. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzDokumente\{Ansicht, Antwort, AntwortAnsicht, AntwortFeld, Dokumente, Faxen, MailAntwort, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $teil): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $teil), "Meldung „{$teil}“ statt: " . $e->getMessage()); return; } check(false, "keine Meldung „{$teil}“"); }
$dir = sys_get_temp_dir() . '/dokumente-mailantwort-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'tel', 'aus'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['nachrichten' => ['ausgang' => "$dir/aus", 'mail' => true, 'sms' => false]]));
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/tel";
$k = $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_PRAXIS' => rawurlencode('{"name":"Praxis Beispiel"}')], "$dir/verbindungen", "$dir/schluessel");
Ansicht::$csrf = 'x';
Ansicht::$login = 'anna';
Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'admin' => false, 'fax' => true];
$wer = ['login' => 'anna', 'name' => 'Anna Muster'];
dk_verzeichnis("$dir/patienten", [['name' => 'Heim Beispiel', 'fax' => '030 5550177', 'email' => 'heim@example.org', 'telefon' => '030 5550170']]);
$neu = static function (string $quelle, string $herkunft, array $mehr = []): array {
    static $n = 0;
    $id = Dokumente::anlegen($quelle, dk_text_pdf([['Anfrage ' . ++$n]]), $herkunft);
    Dokumente::setzen($id, $mehr + ['absender' => 'Heim Beispiel', 'status' => 'offen', 'seiten' => 1]);
    return Dokumente::eins($id);
};

// Vorwahl: E-Mail bei E-Mail, sonst Fax
$e = $neu('email', 'heim@example.org');
$a = AntwortFeld::zu($e, $k);
check(array_keys($a['wege']) === ['fax', 'mail'] && $a['wahl'] === 'mail' && $a['wege']['mail']['name'] === 'Heim Beispiel' && $a['wege']['mail']['hinterlegt'], 'E-Mail: Antwort per E-Mail vorgewählt');
$h = AntwortFeld::schreibfeld($e, $k);
check(str_contains($h, 'Per E-Mail senden') && str_contains($h, 'keine Befunde oder Diagnosen') && !str_contains($h, 'PDF anhängen') && !str_contains($h, 'data-frage') && !str_contains($h, 'style='), 'E-Mail: ohne Anhang, Adresse hinterlegt');
$fremd = $neu('email', 'unbekannt@example.org');
check(str_contains(AntwortFeld::schreibfeld($fremd, $k), 'data-frage="Adresse nicht hinterlegt'), 'nicht hinterlegt: Rückfrage');
check(AntwortFeld::zu($neu('email', 'noreply@example.org'), $k) === null && AntwortFeld::zu($neu('scan', 'scan-1.pdf'), $k) === null, '„noreply“ und Scan: kein „Antworten“');
Ansicht::$r['fax'] = false;
check(AntwortFeld::knopf($e, $k) . AntwortFeld::schreibfeld($e, $k) === '', 'ohne Recht kein Knopf');
Ansicht::$r['fax'] = true;

// Senden: neutraler Betreff, ohne Dokument; Doppelklick ist einer
$kontakt = AntwortFeld::kontakt($e);
wirft(fn() => MailAntwort::senden($k, $e, $kontakt, 'Text', 'alt@example.org', md5('0'), $wer, 0, false), 'andere E-Mail-Adresse');
wirft(fn() => MailAntwort::senden($k, $e, $kontakt, '  ', 'heim@example.org', md5('0'), $wer, 0, false), 'Text fehlt');
check(!glob("$dir/aus/*") && MailAntwort::liste((int)$e['id']) === [], 'nichts gesendet, nichts vermerkt');
$nr = MailAntwort::senden($k, $e, $kontakt, 'Wir rufen an.', 'heim@example.org', md5('1'), $wer, 60, true);
check(MailAntwort::senden($k, $e, $kontakt, 'Wir rufen an.', 'heim@example.org', md5('1'), $wer, 60, true) === $nr && count(glob("$dir/aus/*.json")) === 1 && !glob("$dir/aus/*.anhang"), 'Doppelklick: eine E-Mail ohne Anhang');
$m = json_decode((string)file_get_contents(glob("$dir/aus/*.json")[0]), true);
check($m['an'] === ['heim@example.org'] && $m['betreff'] === 'Ihre Nachricht an Praxis Beispiel' && str_starts_with($m['text'], 'Wir rufen an.'), 'Betreff neutral: ' . json_encode($m));
check(Dokumente::eins((int)$e['id'])['status'] === 'erledigt' && AntwortFeld::knopf(Dokumente::eins((int)$e['id']), $k) === '', 'erledigt; solange sie unterwegs ist, keine zweite');
wirft(fn() => MailAntwort::zurueck($k, $nr, ['login' => 'bernd', 'name' => 'Bernd']), 'nicht rückgängig');
check(MailAntwort::zurueck($k, $nr, $wer) === (int)$e['id'] && !glob("$dir/aus/*") && Dokumente::eins((int)$e['id'])['status'] === 'offen' && MailAntwort::liste((int)$e['id']) === [], '„Rückgängig“: nichts hinaus, Dokument wieder offen');

// Gesendet und gescheitert
$ergebnis = static function (string $stand, string $meldung) use ($dir): void {
    $f = glob("$dir/aus/*.json")[0];
    unlink($f);
    file_put_contents("$dir/aus/" . basename($f, '.json') . '.ergebnis', json_encode(['stand' => $stand, 'meldung' => $meldung]));
};
$nr = MailAntwort::senden($k, $e, $kontakt, 'Zweite Antwort.', 'heim@example.org', md5('2'), $wer, 0, true);
$ergebnis('fehler', 'Server antwortet nicht');
MailAntwort::abgleichen($k);
$d = Dokumente::eins((int)$e['id']);
check(MailAntwort::eine($nr)['stand'] === 'fehler' && $d['status'] === 'offen' && str_contains(AntwortFeld::mailStand($d), 'Antwort per E-Mail nicht gesendet') && str_contains(AntwortFeld::mailStand($d), 'Zweite Antwort.'), 'gescheitert: Dokument wieder offen, Text steht da');
check((int)array_column(Dokumente::liste('offen'), 'kim_fehler', 'id')[(int)$e['id']] === 1, 'Marke „Antwort prüfen“ in der Liste');
MailAntwort::abhaken($nr, (int)$e['id'], $wer);
check((int)array_column(Dokumente::liste('offen'), 'kim_fehler', 'id')[(int)$e['id']] === 0, 'abgehakt');
$nr = MailAntwort::senden($k, $e, $kontakt, 'Dritte Antwort.', 'heim@example.org', md5('3'), $wer, 0, false);
$ergebnis('gesendet', 'E-Mail verschickt.');
MailAntwort::abgleichen($k, (int)$e['id']);
check(MailAntwort::eine($nr)['stand'] === 'gesendet' && Dokumente::eins((int)$e['id'])['status'] === 'offen', 'gesendet');
// Auf ein Dokument aus einer E-Mail per Fax: Nummer aus dem Verzeichnis, Kopf ohne „Fax“, Auswahl der Wege darüber
$d = Dokumente::eins((int)$e['id']);
check(Antwort::empfaenger($d) === ['name' => 'Heim Beispiel', 'nummer' => '49305550177'] && str_contains((string)json_encode(Antwort::kopfEigen($d, 'Praxis Beispiel'), JSON_UNESCAPED_UNICODE), 'Antwort auf Ihre E-Mail vom'), 'Fax an die Nummer aus dem Verzeichnis');
$h = AntwortAnsicht::seite($d, $k);
check(str_contains($h, 'dk-faxwege') && str_contains($h, 'data-weg="fax" aria-pressed="true"') && str_contains($h, 'Heim Beispiel') && !str_contains($h, 'style='), 'Fax-Modus mit Auswahl der Wege');
check(!Antwort::moeglich(Dokumente::eins((int)$fremd['id'])), 'ohne Faxnummer im Verzeichnis kein Fax');
// Standardweg aus dem Verzeichnis geht vor, aber nur, wenn es ihn gibt
$weg = static fn(string $w): array => ['rid' => 1, 'bid' => 1, 'pos' => 0, 'name' => 'Heim Beispiel', 'bereich' => '', 'fax' => '0305550177', 'kim' => '', 'email' => 'heim@example.org', 'telefon' => '', 'antwortweg' => $w];
$f = $neu('fax', '0305550177');
foreach (['' => 'fax', 'mail' => 'mail', 'kim' => 'fax'] as $wunsch => $wahl) {
    Faxen::$wege = static fn(): array => [$weg($wunsch)];
    check(AntwortFeld::zu($f, $k)['wahl'] === $wahl, "Fax, Standardweg „{$wunsch}“: $wahl");
    check(str_contains(AntwortFeld::knopf($f, $k), $wahl === 'fax' ? 'antwort=1' : 'data-antwort-auf') && substr_count(AntwortFeld::knopf($f, $k), 'Antworten<') === 1, 'Fax vorgewählt: der Klick führt gleich zum Schreiben auf dem Fax');
}
Faxen::$wege = null;
echo "dokumente: Antworten per E-Mail ok\n";
