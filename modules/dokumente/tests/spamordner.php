<?php
declare(strict_types=1);
// Modul Dokumente: Spamordner des IMAP-Postfachs (mit abrufen, nur lesen) und eigene Spam-Entscheidungen auf dem Server nachziehen,
// damit der Spamfilter des Anbieters mitlernt. Das Abrufprogramm ist nachgestellt (lib/postabruf.py hat eigene Tests). Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Dokumente, Faxen, Mailarchiv, Post, PostAnsicht, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$python = is_executable('/usr/bin/python3') ? '/usr/bin/python3' : trim((string)shell_exec('command -v python3'));
if ($python === '') { echo "dokumente: Spamordner übersprungen (python3 fehlt)\n"; exit(0); }
foreach (['/usr/bin/qpdf', '/usr/bin/pdftotext'] as $p) if (!is_executable($p)) { echo "dokumente: Spamordner übersprungen ($p fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-spam-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ax'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", '{}');
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/ax";
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
PraxisherzDokumente\Ansicht::$csrf = 'x';
// Telefon bereit (Schlüssel für die Übergabe der Anliegen)
$tk = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
file_put_contents("$dir/ax/telefon-schluessel.pem", openssl_pkey_get_details($tk)['key']);

// Nachgestelltes Abrufprogramm: Antwort je Modus und Ordner aus antworten.json, jeder Auftrag landet (ohne Passwort) in auftraege.jsonl
file_put_contents("$dir/programm.py", <<<'PY'
import json, sys, os
a = json.loads(sys.stdin.read())
d = os.path.dirname(os.path.abspath(__file__))
a.pop('passwort', None)
with open(os.path.join(d, 'auftraege.jsonl'), 'a') as f:
    f.write(json.dumps(a) + '\n')
antworten = json.load(open(os.path.join(d, 'antworten.json')))
schluessel = a['modus'] + ('-spam' if a.get('spam_suchen') else '')
print(json.dumps(antworten.get(schluessel, {'ok': False, 'fehler': 'unerwartet'})))
PY);
Post::$programm = [$python, '-I', '-B', "$dir/programm.py"];
$antworten = static function (array $a) use ($dir): void { file_put_contents("$dir/antworten.json", json_encode($a)); @unlink("$dir/auftraege.jsonl"); };
$auftraege = static function () use ($dir): array { return array_map(fn($z) => json_decode($z, true), array_filter(explode("\n", (string)@file_get_contents("$dir/auftraege.jsonl")))); };
$msg = static fn(string $id, string $betreff, string $text): array => ['von' => 'werbung@example.org', 'name' => 'Angebote Beispiel', 'betreff' => $betreff, 'zeit' => time() - 60, 'dienst' => '', 'dateien' => [],
    'stand' => 'ok', 'text' => $text, 'gesperrt' => [], 'echt' => [], 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []], 'antwort_id' => $id, 'an' => ['praxis@example.org'], 'bezug' => ''];

// ---- Einstellungen ----------------------------------------------------------------------------------------------
$id = '0a0b0c0d';
$fach = ['id' => $id, 'art' => 'email', 'name' => 'Praxis', 'adresse' => 'praxis@example.org', 'host' => 'imap.example.org', 'passwort' => 'geheim-nur-im-test'];
dk_postfaecher("$dir/verbindungen/dokumente.json", [$fach, ['id' => '0e0f0a0b', 'protokoll' => 'pop3', 'port' => 995] + $fach]);
$umgang = ['anliegen' => '1', 'spam_abruf' => '1', 'spam_lernen' => '1', 'spam_ordner' => ''];
Post::abgleichen();
Post::umgangSpeichern($id, $umgang);
Post::umgangSpeichern('0e0f0a0b', $umgang);
$p = Post::eins($id);
check($p['spam_abruf'] && $p['spam_lernen'] && $p['spam_ordner'] === '', 'Spamordner-Einstellungen gespeichert');
check(str_contains(PostAnsicht::fold($id), 'name="spam_abruf"') && str_contains(PostAnsicht::fold($id), 'name="spam_lernen"'), 'Einstellungen im Formular');
check(!Post::eins('0e0f0a0b')['spam_abruf'] && !str_contains(PostAnsicht::fold('0e0f0a0b'), 'spam_abruf'), 'mit POP3 kein Spamordner');
dk_postfaecher("$dir/verbindungen/dokumente.json", [$fach]);
Post::abgleichen();
$alle = json_decode(Speicher::wert('post'), true); $alle[0]['erst'] = false; Speicher::setzen('post', json_encode($alle));

// ---- Abruf: Eingang und Spamordner ------------------------------------------------------------------------------
$antworten([
    'abruf' => ['ok' => true, 'alle' => ['77.3'], 'nachrichten' => [['kennung' => '77.3'] + $msg('<a1@example.org>', 'Rabatt nur heute', 'Jetzt kaufen.')], 'geloescht' => [], 'ordner' => 'INBOX'],
    'abruf-spam' => ['ok' => true, 'alle' => ['79.5'], 'nachrichten' => [['kennung' => '79.5'] + $msg('<s1@example.org>', 'Gewinn!', 'Sie haben gewonnen.')], 'geloescht' => [], 'ordner' => 'Junk'],
]);
check(Post::abruf(Post::eins($id), $k) === 2, 'eine E-Mail aus dem Eingang, eine aus dem Spamordner');
$spamAuftrag = array_values(array_filter($auftraege(), fn($a) => !empty($a['spam_suchen'])))[0] ?? [];
check(($spamAuftrag['ordner'] ?? 'x') === '' && ($spamAuftrag['weg'] ?? ['x']) === [] && !empty($spamAuftrag['mit_text']), 'Spamordner wird gesucht und nie gelöscht');
check(Post::eins($id)['spam_ort'] === 'Junk' && str_contains(PostAnsicht::fold($id), 'Gefunden: „Junk“'), 'gefundener Spamordner gemerkt und gezeigt');
$such = static function (string $mid): array { foreach (Speicher::pdo()->query('SELECT * FROM dokumente WHERE mail_ordner > 0')->fetchAll(PDO::FETCH_ASSOC) as $d) if (Mailarchiv::mail($d)['antwort_id'] === $mid) return $d; return []; };
$e = $such('<a1@example.org>'); $s = $such('<s1@example.org>');
check($e && (int)$e['mail_ordner'] === Mailarchiv::fest('eingang') && Mailarchiv::mail($e)['ort'] === 'INBOX' && Mailarchiv::mail($e)['server'] === '77.3', 'E-Mail aus dem Eingang mit Ort auf dem Server');
check($s && (int)$s['mail_ordner'] === Mailarchiv::fest('spam') && Mailarchiv::mail($s)['ort'] === 'Junk', 'E-Mail aus dem Spamordner liegt im Archiv unter „Spam“');
check(Post::abruf(Post::eins($id), $k) === 0, 'gemerkt: kein zweites Mal');

// ---- Als Spam markiert: auf dem Server in den Spamordner -------------------------------------------------------------
Mailarchiv::verschieben((int)$e['id'], (string)Mailarchiv::fest('spam'), 'Anna Muster');
check(isset(json_decode(Speicher::wert('post_verschieben', '{}'), true)[(string)$e['id']]), 'Verschieben vorgemerkt');
$antworten(['verschieben' => ['ok' => true, 'erledigt' => [(string)$e['id']], 'fehlt' => [], 'ziel' => [(string)$e['id'] => 'Junk']]]);
check(Post::verschiebenLauf(Post::eins($id), $k) === 1, 'auf dem Server verschoben');
$j = $auftraege()[0]['auftraege'][0] ?? [];
check(($j['msgid'] ?? '') === '<a1@example.org>' && ($j['von'] ?? '') === 'INBOX' && ($j['nach'] ?? '') === 'Junk' && ($j['kennung'] ?? '') === '77.3', 'Auftrag mit Message-ID, Kennung, von und nach');
check(Mailarchiv::mail(Dokumente::eins((int)$e['id']))['ort'] === 'Junk' && json_decode(Speicher::wert('post_verschieben'), true) === [], 'neuer Ort gemerkt, nichts mehr vorgemerkt');
check(str_contains(json_encode(Dokumente::verlauf((int)$e['id']), JSON_UNESCAPED_UNICODE), 'Auf dem Server in den Ordner „Junk“ gelegt'), 'im Verlauf vermerkt');
// Im Spamordner wieder gefunden: kein zweites Anliegen, nur der neue Ort
$antworten([
    'abruf' => ['ok' => true, 'alle' => [], 'nachrichten' => [], 'geloescht' => [], 'ordner' => 'INBOX'],
    'abruf-spam' => ['ok' => true, 'alle' => ['79.5', '79.6'], 'nachrichten' => [['kennung' => '79.6'] + $msg('<a1@example.org>', 'Rabatt nur heute', 'Jetzt kaufen.')], 'geloescht' => [], 'ordner' => 'Junk'],
]);
$vorher = (int)Speicher::pdo()->query('SELECT COUNT(*) FROM dokumente')->fetchColumn();
check(Post::abruf(Post::eins($id), $k) === 0 && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM dokumente')->fetchColumn() === $vorher, 'selbst verschobene E-Mail kommt nicht doppelt');
check(Mailarchiv::mail(Dokumente::eins((int)$e['id']))['server'] === '79.6', 'neue Kennung gemerkt');

// ---- Kein Spam: zurück in den Eingang des Servers -------------------------------------------------------------------
Mailarchiv::verschieben((int)$s['id'], (string)Mailarchiv::fest('eingang'), 'Anna Muster');
$antworten(['verschieben' => ['ok' => true, 'erledigt' => [(string)$s['id']], 'fehlt' => [], 'ziel' => [(string)$s['id'] => 'INBOX']]]);
Post::verschiebenLauf(Post::eins($id), $k);
$j = $auftraege()[0]['auftraege'][0] ?? [];
check(($j['von'] ?? '') === 'Junk' && ($j['nach'] ?? '') === 'INBOX' && empty($j['nach_spam']), '„Kein Spam“ legt die E-Mail zurück in den Ordner des Postfachs');
// Auf dem Server schon gelöscht: vermerkt, nicht wieder versucht
Mailarchiv::verschieben((int)$s['id'], (string)Mailarchiv::fest('spam'), 'Anna Muster');
$antworten(['verschieben' => ['ok' => true, 'erledigt' => [], 'fehlt' => [(string)$s['id']], 'ziel' => []]]);
Post::verschiebenLauf(Post::eins($id), $k);
check(json_decode(Speicher::wert('post_verschieben'), true) === [] && str_contains(json_encode(Dokumente::verlauf((int)$s['id']), JSON_UNESCAPED_UNICODE), 'nicht mehr gefunden'), 'fehlende Nachricht vermerkt');
// Ohne Haken: nichts auf dem Server
Post::umgangSpeichern($id, ['spam_lernen' => ''] + $umgang);
Mailarchiv::verschieben((int)$s['id'], (string)Mailarchiv::fest('eingang'), 'Anna Muster');
check(json_decode(Speicher::wert('post_verschieben', '{}'), true) === [], 'ohne Haken wird nichts vorgemerkt');
// Fehler beim Spamordner: eigene Meldung, der Eingang läuft weiter
Post::umgangSpeichern($id, $umgang);
$antworten(['abruf' => ['ok' => true, 'alle' => [], 'nachrichten' => [], 'geloescht' => [], 'ordner' => 'INBOX'], 'abruf-spam' => ['ok' => false, 'fehler' => 'Im Postfach wurde kein Spamordner gefunden.']]);
Post::abruf(Post::eins($id), $k);
check(!empty(Post::eins($id)['stand']['ok']) && str_contains(Post::eins($id)['spam_meldung'], 'kein Spamordner'), 'Fehler beim Spamordner stört den Eingang nicht');
// Abbruch mitten im Spamordner: Fertiges ist da, die schuldige Nachricht kommt ans Ende und wird nach drei Versuchen gemeldet
file_put_contents("$dir/abbruch.py", <<<'PY'
import json, sys, os
a = json.loads(sys.stdin.read())
d = os.path.dirname(os.path.abspath(__file__))
if not a.get('spam_suchen'):
    print(json.dumps({'ok': True, 'alle': [], 'nachrichten': [], 'geloescht': [], 'ordner': 'INBOX'}))
    sys.exit()
with open(os.path.join(d, 'zuletzt.jsonl'), 'a') as f:
    f.write(json.dumps([a['zuletzt'], '79.9' in a['kennt']]) + '\n')
if '79.8' not in a['kennt']:
    print(json.dumps({'nachricht': json.load(open(os.path.join(d, 'fertig.json')))}))
if '79.9' not in a['kennt']:
    print(json.dumps({'beginnt': '79.9'}))
print(json.dumps({'ok': False, 'fehler': 'Die Verbindung brach beim Abruf ab.'}))
PY);
file_put_contents("$dir/fertig.json", json_encode(['kennung' => '79.8'] + $msg('<s8@example.org>', 'Noch ein Gewinn', 'Erfundener Text.')));
Post::$programm = [$python, '-I', '-B', "$dir/abbruch.py"];
check(Post::abruf(Post::eins($id), $k) === 1 && $such('<s8@example.org>') !== [], 'vor dem Abbruch Fertiges kommt an');
foreach ([2, 3, 4] as $_) check(Post::abruf(Post::eins($id), $k) === 0, 'nichts doppelt');
check(array_map(fn($z) => json_decode($z, true), file("$dir/zuletzt.jsonl")) === [[[], false], [['79.9'], false], [['79.9'], false], [[], true]] && (Post::ansehen()[$id]['defekt'] ?? 0) === 1, 'nach drei Versuchen gemeldet und übersprungen: ' . file_get_contents("$dir/zuletzt.jsonl"));
check(!str_contains(Speicher::wert('post_verschieben', '') . (string)@file_get_contents("$dir/auftraege.jsonl"), 'geheim-nur-im-test'), 'Passwort nie im Klartext gespeichert');

echo "dokumente: Spamordner ok\n";
