<?php
declare(strict_types=1);
// Reiter „Forum“ der Verwaltung über den echten Eingang (public/index.php), zusammen mit dem Forum selbst: einschalten, Eintritt nur mit zweitem Faktor, Personen, Texte, Export, Sicherung.
//   php lizenzserver/tests/forum-verwaltung.php
namespace Praxisherz\Forum;

require __DIR__ . '/forum-hilfe.php';
use Praxisherz\Lizenzserver\{ForumVerwaltung, Totp};
foreach (['Totp', 'ForumVerwaltung'] as $k) require_once __DIR__ . '/../src/' . $k . '.php';

const TOTP = 'ABCDEFGHABCDEFGH';
$w = new Webspace('/forum', [], false);
$d = $w->d;
$port = $w->port + 1;
$w->server(dirname(__DIR__) . '/public', $port, dirname(__DIR__) . '/public/index.php');
$keks = $w->ordner . '/verwaltung.txt';
$html = $kopf = '';
$hole = static function (string $pfad, ?array $post = null) use ($port, $keks, &$html, &$kopf): string {
    $c = curl_init('http://127.0.0.1:' . $port . '/verwaltung' . $pfad);
    $kopf = '';
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $keks, CURLOPT_COOKIEFILE => $keks, CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '', CURLOPT_HEADERFUNCTION => static function ($c, string $z) use (&$kopf): int { $kopf .= $z; return strlen($z); }]);
    if ($post !== null) curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    $html = (string)curl_exec($c);
    curl_close($c);
    return $html;
};
$tun = static function (string $aktion, array $felder = []) use ($hole, &$html): string {
    if (!preg_match('/name="csrf" value="([0-9a-f]{32})"/', $html, $m)) { $hole('/forum'); preg_match('/name="csrf" value="([0-9a-f]{32})"/', $html, $m); }
    return $hole('/forum', ['csrf' => $m[1] ?? '', 'aktion' => $aktion] + $felder);
};
$hat = static function (string ...$t) use (&$html): bool { foreach ($t as $x) if (!str_contains($html, $x)) return false; return true; };

// Ohne Anmeldung nichts
$hole('/forum');
pruefe(!$hat('Praxen und Personen'), 'Reiter nur mit Anmeldung');
foreach (['forum-eintritt', 'forum-export', 'forum-sicherung', 'forum-aus'] as $a) { $tun($a, ['passwort' => PASSWORT]); pruefe(!$hat('Praxen und Personen') && !str_contains($kopf, 'attachment') && !$hat('name="marke"'), "$a ohne Anmeldung"); }
$tun('anmelden', ['passwort' => PASSWORT]);
$hole('/forum');
pruefe($hat('aria-current="page">Forum', 'ausgeschaltet', 'Im Text „Datenschutzhinweis“ steht noch eine eckige Klammer.', 'Die Zwei-Faktor-Anmeldung ist nicht eingerichtet') && !$hat('Praxen und Personen') && !$hat('Export und Sicherung'), 'Reiter Forum');

// Ohne zweiten Faktor: nur ausschalten und vorbereiten
foreach (array_diff(ForumVerwaltung::AKTIONEN, ['forum-aus', 'forum-einstellen', 'forum-text']) as $a) {
    $tun($a, ['id' => 1, 'passwort' => PASSWORT, 'grund' => 'x', 'beitraege' => '1', 'kennung' => '1-0', 'was' => 'daten']);
    pruefe($hat('Bitte zuerst unter Einstellungen die Zwei-Faktor-Anmeldung einrichten') && !str_contains($kopf, 'attachment'), "$a nur mit zweitem Faktor");
}

// Einschalten erst, wenn alles da ist
$ein = ['adresse' => $w->adresse(), 'impressum' => 'https://praxis.example.org/impressum', 'an' => '1', 'passwort' => PASSWORT];
$tun('forum-einstellen', $ein);
pruefe($hat('lässt sich noch nicht einschalten', 'Zwei-Faktor-Anmeldung ist nicht') && !$w->config()['forum']['an'], 'Klammern sperren das Einschalten');
$tun('forum-text', ['name' => 'datenschutz', 'text' => "Verantwortlich: Praxis Beispiel, Musterweg 1.\r\n<b>x</b>"]);
$tun('forum-text', ['name' => 'kontakt', 'text' => 'Schreiben Sie an forum@example.org.']);
pruefe($hat('Text gespeichert') && !$hat('eckige Klammer.'), 'Texte ausgefüllt');
$w->config(['totp' => TOTP] + $w->config());
$tun('forum-einstellen', ['passwort' => 'falsch-falsch', 'impressum' => 'https://praxis.example.org/neu', 'adresse' => 'https://forum.example.org'] + $ein);
pruefe($hat('<details open><summary>Einstellungen', 'value="https://praxis.example.org/neu"', 'value="https://forum.example.org"', 'name="an" value="1" checked') && !$hat('falsch-falsch'), 'nach falschem Passwort bleiben die Eingaben, das Passwort nie');
pruefe(!$w->config()['forum']['an'], 'nur mit Passwort');
foreach (['http://forum.example.org/x?y', 'javascript:alert(1)', "https://example.org/\nX: y", 'https://example.org/"><b>'] as $a) { $tun('forum-einstellen', ['adresse' => $a] + $ein); pruefe($w->config()['forum']['adresse'] === $w->adresse(), 'Adresse abgelehnt: ' . $a); }
$tun('forum-einstellen', $ein);
pruefe($hat('Das Forum ist eingeschaltet') && $w->config()['forum']['an'] === true, 'eingeschaltet');
$tun('forum-text', ['name' => 'kontakt', 'text' => 'An [Adresse].', 'neu' => '1']);
pruefe($hat('An [Adresse].</textarea>') && substr_count($html, '<details open>') === 1, 'abgelehnter Text bleibt im Feld');
pruefe($hat('eckige') && str_contains((new Texte($d))->text('kontakt'), 'forum@example.org'), 'im Betrieb keine Klammern mehr');
$b = new Browser($w);
$b->holen('?s=datenschutz');
pruefe($b->hat('Musterweg 1', '&lt;b&gt;x&lt;/b&gt;'), 'Text im Forum, maskiert');

// Eintritt nur mit zweitem Faktor
$tun('forum-eintritt');
pruefe(preg_match('/action="([^"]+)"><input type="hidden" name="aktion" value="eintritt"><input type="hidden" name="marke" value="([0-9a-f]{64})"/', $html, $m) === 1 && $m[1] === $w->adresse() . '/', 'Formular zum Forum');
pruefe(str_contains($kopf, "form-action 'self' http://127.0.0.1:" . $w->port . ';'), 'nur dieses Ziel erlaubt');
$hg = new Browser($w);
$hg->holen('', ['aktion' => 'eintritt', 'marke' => $m[2]]);
pruefe($hg->hat('Meldungen', 'id="liste"'), 'als Herausgeber im Forum');
$hole('/forum');
pruefe(!str_contains($kopf, 'form-action \'self\' http'), 'danach wieder eng');

// Personen
$paul = $w->anmelden('paul@vorlage.example.org', 'Paul Vorlage');
$paul->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'hilfe', 'titel' => 'Frage zum Drucker', 'text' => 'Quittenbaum im Text']);
$pid = $d->zahl("SELECT id FROM konten WHERE name='Paul Vorlage'");
$hole('/forum');
pruefe($hat('Praxis Vorlage', 'Paul Vorlage', 'paul@vorlage.example.org', '1 Themen'), 'Personen je Praxis');
$tun('forum-sperren', ['id' => $pid, 'grund' => '']);
pruefe($d->eins('SELECT stand FROM konten WHERE id=?', $pid)['stand'] === 'aktiv', 'Sperren nur mit Grund');
$w->post();
$tun('forum-sperren', ['id' => $pid, 'grund' => 'Werbung <b>']);
$paul->holen('');
$post = $w->post();
pruefe($hat('gesperrt: Werbung &lt;b&gt;') && $paul->draussen() && count($post) === 1 && $post[0]['an'] === 'paul@vorlage.example.org', 'gesperrt, E-Mail geht beim nächsten Aufruf des Forums hinaus');
$tun('forum-entsperren', ['id' => $pid]);
pruefe($d->eins('SELECT stand FROM konten WHERE id=?', $pid)['stand'] === 'aktiv', 'entsperrt');
$tun('forum-zuordnen', ['id' => 2, 'neu' => 1]);
pruefe($hat('Das geht nur von einer Praxis ohne Freischaltung'), 'zwei aktive Praxen lassen sich nicht zusammenlegen');
$protokoll = $hole('/protokoll');
pruefe(str_contains($protokoll, 'Forum: Konto ' . $pid . ' gesperrt.') && !str_contains($protokoll, 'Paul') && !str_contains($protokoll, 'vorlage.example.org') && !str_contains($protokoll, 'Werbung'), 'Protokoll nur mit Nummern');

// Export und Sicherung
$hole('/forum');
$tun('forum-export', ['passwort' => 'falsch-falsch']);
pruefe(!str_contains($kopf, 'attachment'), 'Export nur mit Passwort');
$hole('/forum');
$x = $tun('forum-export', ['passwort' => PASSWORT]);
$j = json_decode($x, true);
pruefe(is_array($j) && str_contains($x, 'Quittenbaum') && str_contains($x, 'paul@vorlage.example.org') && !array_intersect(array_keys($j), ['sitzungen', 'anmeldungen', 'eintritte', 'bremse', 'post']), 'Export ohne Codes und Sitzungen');
$hole('/forum');
$x = $tun('forum-sicherung', ['passwort' => PASSWORT]);
file_put_contents($w->ordner . '/kopie.sqlite', $x);
$kopie = new \PDO('sqlite:' . $w->ordner . '/kopie.sqlite');
pruefe(str_starts_with($x, 'SQLite format 3') && $kopie->query('PRAGMA integrity_check')->fetchColumn() === 'ok' && (int)$kopie->query('SELECT COUNT(*) FROM themen')->fetchColumn() === 1, 'Sicherung ist eine vollständige Datenbank');
pruefe(array_values(array_diff((array)scandir($w->ordner . '/daten'), ['.', '..', 'config.php', 'lizenzen.sqlite', 'lizenzen.sqlite-wal', 'lizenzen.sqlite-shm', 'forum.sqlite', 'forum.sqlite-wal', 'forum.sqlite-shm', 'cache', '.htaccess'])) === [], 'keine Reste im Datenordner: ' . implode(' ', (array)scandir($w->ordner . '/daten')));

// Entfernen, neu bestätigen, Abmelden, Ausschalten
$paul = $w->anmelden('paul@vorlage.example.org', '', false);
$hole('/forum');
$tun('forum-text', ['name' => 'regeln', 'text' => 'Bitte freundlich bleiben.', 'neu' => '1']);
$paul->holen('');
pruefe($paul->hat('Die Regeln haben sich geändert', 'freundlich bleiben'), 'neu bestätigen lassen');
$tun('forum-text', ['name' => 'regeln', 'vorgabe' => '1']);
pruefe(str_contains((new Texte($d))->text('regeln'), 'Keine Patientendaten'), 'Vorgabe wieder da');
// Gescheiterter Versand ist zu sehen
$hole('/forum');
pruefe(!$hat('gehen seit'), 'Versand in Ordnung');
file_put_contents($w->ordner . '/post.txt.fehler', '');
$b->senden('', ['aktion' => 'code', 'email' => 'leitung@probe.example.org']);
$hole('/forum');
pruefe($hat('E-Mails gehen seit', '(1 Versuch)') && !$hat('leitung@probe'), 'gescheiterter Versand steht im Reiter');
unlink($w->ordner . '/post.txt.fehler');
$d->tun('UPDATE post SET frei=0');
$b->holen('');
$hole('/forum');
pruefe(!$hat('gehen seit'), 'danach wieder in Ordnung');

// Daten einer Person, auch gesperrt; Kennung nach dem Entfernen
$tun('forum-sperren', ['id' => $pid, 'grund' => 'Probe']);
$x = $tun('forum-daten', ['id' => $pid]);
pruefe(str_contains($kopf, 'attachment') && str_contains($x, 'Quittenbaum') && str_contains($x, 'paul@vorlage.example.org'), 'Daten einer gesperrten Person');
$hole('/forum');
$tun('forum-entsperren', ['id' => $pid]);
$w->praxen([['nr' => 1, 'praxis' => 'Praxis Probe', 'email' => 'leitung@probe.example.org', 'seit' => 1], ['nr' => 2, 'praxis' => 'Praxis Vorlage', 'email' => 'paul@vorlage.example.org', 'seit' => 1], ['nr' => 5, 'praxis' => 'Praxis Neubau', 'email' => 'nora@neu.example.org', 'seit' => 1]]);
$w->post();
$nora = $w->anmelden('nora@neu.example.org', 'Nora Neubau');
$nora->senden('?s=neu', ['aktion' => 'thema', 'bereich' => 'hilfe', 'titel' => 'Frage von Nora', 'text' => 'Kastanienallee im Text']);
$nid = $d->zahl("SELECT id FROM konten WHERE name='Nora Neubau'");
$w->post();
$hole('/forum');
$tun('forum-entfernen', ['id' => $nid]);
$b->holen('');
$post = $w->post();
pruefe(count($post) === 1 && $post[0]['an'] === 'nora@neu.example.org' && preg_match('/^' . $nid . '-[0-9a-f]{12}$/m', $post[0]['text'], $k) === 1, 'entfernte Person bekommt eine Kennung');
$tun('forum-kennung', ['kennung' => $nid . '-000000000000', 'was' => 'daten']);
pruefe($hat('Diese Kennung gibt es nicht', 'value="' . $nid . '-000000000000"'), 'falsche Kennung');
$x = $tun('forum-kennung', ['kennung' => ' ' . $k[0], 'was' => 'daten']);
pruefe(str_contains($kopf, 'attachment') && str_contains($x, 'Kastanienallee'), 'Daten zur Kennung');
$hole('/forum');
$tun('forum-kennung', ['kennung' => $k[0], 'was' => 'texte', 'passwort' => 'falsch-falsch']);
pruefe($hat('Passwort falsch') && str_contains($w->roh(), 'Kastanienallee'), 'Texte löschen nur mit Passwort');
$tun('forum-kennung', ['kennung' => $k[0], 'was' => 'texte', 'passwort' => PASSWORT]);
pruefe($hat('Die Texte sind gelöscht') && !str_contains($w->roh(), 'Kastanienallee'), 'Texte zur Kennung gelöscht');

// Sperre ohne Konto
$tun('forum-sperren', ['id' => $pid, 'grund' => 'Dauerwerbung']);
$tun('forum-entfernen', ['id' => $pid, 'beitraege' => '1']);
pruefe($hat('Passwort falsch') && $d->eins('SELECT stand FROM konten WHERE id=?', $pid)['stand'] === 'gesperrt', 'Entfernen mit Texten nur mit Passwort');
$tun('forum-entfernen', ['id' => $pid, 'beitraege' => '1', 'passwort' => PASSWORT]);
pruefe($hat('Gesperrte Adressen ohne Konto', 'Dauerwerbung') && !$hat('paul@vorlage.example.org'), 'Sperre bleibt ohne Adresse stehen');
$x = $w->anmelden('paul@vorlage.example.org', '', false);
pruefe($x->hat('Ihr Zugang ist gesperrt'), 'gelöschtes Konto hebt die Sperre nicht auf');
$hole('/forum');
pruefe($hat('paul@vorlage.example.org', 'gesperrt: Dauerwerbung') && !$hat('Gesperrte Adressen ohne Konto'), 'der neue Versuch ist bei der Praxis zu sehen');
$d->tun("DELETE FROM konten WHERE email='paul@vorlage.example.org'");
$tun('forum-sperre-weg', ['id' => $d->zahl('SELECT id FROM sperren')]);
pruefe($hat('Die Sperre ist aufgehoben') && !$hat('Gesperrte Adressen ohne Konto'), 'Sperre aufgehoben');
$paul->holen('');
pruefe($paul->draussen() && !str_contains($w->roh(), 'Quittenbaum') && !str_contains($w->roh(), 'Paul Vorlage'), 'Konto und Texte weg');
$hg->holen('');
pruefe($hg->hat('id="liste"'), 'Herausgeber noch im Forum');
$tun('abmelden');
$hg->holen('');
pruefe($hg->draussen(), 'Abmelden in der Verwaltung beendet auch das Forum');
$tun('anmelden', ['passwort' => PASSWORT]);
pruefe(!$hat('Praxen und Personen'), 'zweiter Schritt nötig');
$tun('zweit-app', ['code' => Totp::code(TOTP, intdiv(time(), 30))]);
$hole('/forum');
pruefe($hat('Praxen und Personen'), 'wieder angemeldet');
// Fristen laufen auch bei ausgeschaltetem Forum
$d->tun('INSERT INTO bremse (wer, zeit) VALUES (?,?)', str_repeat('a', 64), time() - 3 * 86400);
$d->wertSetzen('aufgeraeumt', 0);
$tun('forum-aus');
pruefe($d->eins('SELECT 1 FROM bremse WHERE wer=?', str_repeat('a', 64)) === null, 'Fristen laufen beim Öffnen des Reiters');
$b->holen('');
pruefe($hat('Das Forum ist ausgeschaltet') && $b->code === 503, 'sofort ausgeschaltet');
$tun('forum-eintritt');
pruefe($hat('zuerst einschalten'), 'kein Eintritt, solange es aus ist');

$log = array_filter(file($w->ordner . '/log.txt', FILE_IGNORE_NEW_LINES) ?: [], static fn(string $z): bool => preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|Forum: /', $z) === 1 && !preg_match('/E-Mail \(code\)/', $z));
pruefe($log === [], 'keine PHP-Meldungen: ' . implode("\n", array_slice($log, 0, 8)));
schluss('Forum in der Verwaltung');
