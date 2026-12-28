<?php
declare(strict_types=1);
// Forum mit erfundenen Beispielen samt Verwaltung zum Ansehen und für den Browser-Test (tests/browser/test_forum.py). Läuft, bis die Eingabe endet:
//   php lizenzserver/tests/forum-vorschau.php
// Erste Zeile: JSON mit den Adressen, dem Ordner (post.txt = verschickte E-Mails, praxen.json = freigeschaltete Praxen) und dem Zugang zur Verwaltung.
namespace Praxisherz\Forum;

require __DIR__ . '/forum-hilfe.php';

const TOTP = 'JBSWY3DPEHPK3PXPJBSWY3DP';
$w = new Webspace('/forum', ['totp' => TOTP]);
$verwaltung = $w->port + 1;
$w->server(dirname(__DIR__) . '/public', $verwaltung, dirname(__DIR__) . '/public/index.php');
$w->praxen([['nr' => 1, 'praxis' => 'Praxis Probe', 'email' => 'carla@probe.example.org', 'seit' => 1], ['nr' => 2, 'praxis' => 'Praxis Vorlage', 'email' => 'paul@vorlage.example.org', 'seit' => 1], ['nr' => 3, 'praxis' => 'Praxis Muster', 'email' => 'mia@muster.example.org', 'seit' => 1]]);

$d = $w->d;
$wer = [];
foreach ([1 => ['Praxis Probe', 'carla@probe.example.org', 'Carla Beispiel'], 2 => ['Praxis Vorlage', 'paul@vorlage.example.org', 'Paul Vorlage'], 3 => ['Praxis Muster', 'mia@muster.example.org', 'Mia Muster']] as $nr => [$praxis, $email, $name]) {
    $d->tun('INSERT INTO praxen (nr, name) VALUES (?,?)', $nr, $praxis);
    $id = (new Konten($d))->anlegen($nr, $email, 'aktiv');
    $d->tun('UPDATE konten SET name=?, regeln=1, regeln_zeit=? WHERE id=?', $name, time(), $id);
    $wer[$nr] = (new Konten($d))->eins($id);
}
$texte = new Texte($d);
foreach (array_keys(Texte::NAMEN) as $n) if (str_contains($texte->text($n), '[')) $texte->setzen($n, (string)preg_replace('/\[[^\]]*\]/', 'Praxis Beispiel, forum@example.org', $texte->text($n)), false);
$t = new Themen($d);
$vor = static function (int $sekunden, int $thema) use ($d): void {        // alles bisher Geschriebene dieses Themas zurückdatieren
    $d->tun('UPDATE beitraege SET zeit=zeit-? WHERE thema=?', $sekunden, $thema);
    $d->tun('UPDATE themen SET zeit=zeit-?, letzte_zeit=letzte_zeit-? WHERE id=?', $sekunden, $sekunden, $thema);
};
$a = $t->anlegen($wer[2], 'vorlagen', 'QM-Vorlage Hygieneplan', "Wir haben unseren Hygieneplan neu gegliedert:\n\n- Hände\n- Flächen\n- Geräte\n\nWer möchte die Gliederung ausprobieren?", false);
$vor(6 * 86400, $a);
$a = $t->anlegen($wer[3], 'wuensche', 'Kalender: Farbe je Terminart', 'Vorsorge grün, Labor blau. Dann sieht man den Tag auf einen Blick.', false);
foreach ([1, 2, 3] as $nr) $t->stimme($wer[$nr], $a, true);
$t->antworten($wer[1], $a, 'Ja, gern auch für Hausbesuche.', false);
$vor(2 * 86400, $a);
$a = $t->anlegen($wer[3], 'hilfe', 'Kürzel für Hausbesuche in Bayern?', 'Welche Kürzel nutzen Sie für Hausbesuche?', false);
$t->antworten($wer[2], $a, 'Wir nehmen HB und dahinter den Ort.', false);
$vor(86400, $a);
$a = $t->anlegen($wer[1], 'hilfe', 'Bondrucker druckt den Zettel doppelt', 'Seit gestern kommt jeder Terminzettel zweimal. Woran liegt das?', true);
$b = $t->antworten($wer[2], $a, "Unter Einstellungen steht „Zweiter Zettel“ auf an. Ausschalten, dann passt es.\n\nSiehe auch https://praxis.example.org/hilfe/drucker", false);
$t->antworten($wer[1], $a, 'Das war es, danke.', false);
$t->loesung($wer[1], $b);
$vor(300, $a);
$lang = $t->anlegen($wer[3], 'hilfe', 'Tipps für die Anmeldung', 'Was hat sich bei Ihnen bewährt?', false);
for ($i = 1; $i < 130; $i++) $d->tun('INSERT INTO beitraege (thema, konto, text, such, zeit) VALUES (?,?,?,?,?)', $lang, $wer[$i % 3 + 1]['id'], "Tipp Nummer $i: erst fragen, dann tippen.", "tipp nummer $i", time());
$d->tun('UPDATE themen SET letzter=? WHERE id=?', $d->neu(), $lang);
$vor(9 * 86400, $lang);
$d->tun('DELETE FROM bremse');
@unlink($w->ordner . '/post.txt');

echo json_encode(['forum' => $w->adresse() . '/', 'verwaltung' => "http://127.0.0.1:$verwaltung/verwaltung", 'ordner' => $w->ordner, 'lang' => $lang, 'passwort' => PASSWORT, 'totp' => TOTP], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
while (fgets(STDIN) !== false);
