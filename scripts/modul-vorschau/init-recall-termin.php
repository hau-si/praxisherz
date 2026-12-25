<?php
// Termin aus dem Recall in der Vorschau (tests/browser/test_recall_termin.py), nach init.php, init-recall.php und der Kasse: zweite Terminart „Ultraschall“, Max Mustermann hat eine
// abgeschlossene Untersuchung mit Kontrolle in sechs Monaten, im Kalender ein längerer Anlass und die Warteliste, zum Abdomen sind zwei Leistungen der Kasse hinterlegt. Alles erfunden. Aufruf: php scripts/modul-vorschau/init-recall-termin.php <Module> <Kasse>
date_default_timezone_set('Europe/Berlin');
[, $module, $kasse] = $argv;
$root = dirname(__DIR__, 2);
require_once $root . '/core/php/modul/Praxisherz.php';
require_once $root . '/modules/kalender/src/bootstrap.php';
require_once $root . '/modules/sono/src/bootstrap.php';
use PraxisherzKalender\{Aktionen, Speicher, Terminarten, Warteliste};
use PraxisherzSono\{Bausteine, Speicher as SonoSpeicher};
Speicher::$data = "$module/kalender";
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$module/verbindungen", "$module/schluessel");
$art = Terminarten::speichern($k, '', ['name' => 'Ultraschall', 'dauer' => '20', 'aktiv' => '1', 'farbe' => '7', 'symbol' => 'sono-abdomen', 'hinweis' => '']);
Terminarten::zeitenSpeichern($k, $art, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-10'));
// Stichwortsuche, längerer Anlass und Warteliste neben „Offen im Recall“
Aktionen::tun(new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin'], "$module/verbindungen", "$module/schluessel"), ['aktion' => 'anlass-speichern', 'aktiv' => '1', 'symbol' => 'sono-abdomen', 'pos' => '50', 'name' => 'Großer Ultraschall', 'terminart' => $art, 'dauer' => '40', 'woerter' => 'Bauch, Leber'], 'anna', 'Anna');
Warteliste::einstellen('vorschlagen', '60');
SonoSpeicher::$data = "$module/sono";
$pdo = SonoSpeicher::pdo();
$id = (int)$pdo->query("SELECT id FROM studien WHERE nummer = '4711' AND art = 'abdomen' AND status = 'uebertragen' ORDER BY erstellt DESC LIMIT 1")->fetchColumn();
$pdo->prepare('UPDATE studien SET recall = ? WHERE id = ?')->execute([json_encode(['kennung' => '0123456789abcdef', 'termin' => date('Y-m-d', strtotime('+180 days')), 'zeit' => time(), 'art' => 'abdomen']), $id]);
$q = new PDO("sqlite:" . (glob("$kasse/*.sqlite") ?: glob("$kasse/*.db") ?: [''])[0]);
$ids = $q->query('SELECT id, label, goae_code FROM services WHERE active = 1 ORDER BY label LIMIT 2')->fetchAll(PDO::FETCH_ASSOC);
if (!is_dir("$module/austausch/kasse_sono")) mkdir("$module/austausch/kasse_sono", 0755, true);
file_put_contents("$module/austausch/kasse_sono/leistungen.json", json_encode(['format' => 1, 'leistungen' => array_map(static fn(array $s): array => ['id' => $s['id'], 'name' => $s['label'], 'code' => $s['goae_code']], $ids)], JSON_UNESCAPED_UNICODE));
$v = Bausteine::vorlage('abdomen');
Bausteine::speichern('abdomen', ['titel' => $v['titel'], 'normal' => $v['normal'], 'werte' => $v['werte'], 'organ' => array_map(static fn($o) => ['id' => $o['id'], 'name' => $o['name'], 'nur' => $o['nur'], 'text' => Bausteine::alsText($o)], $v['organe']),
    'selbst_da' => '1', 'selbst' => array_column($ids, 'id')], 'Vorschau');
echo json_encode(['studie' => $id, 'art' => $art, 'leistungen' => array_column($ids, 'label')], JSON_UNESCAPED_UNICODE);
