<?php
declare(strict_types=1);
// Nur für tests/core/test_dmp_durchspiel.py (auto_prepend_file): Die echten Programme der Module und der Basis laufen unverändert, sehen aber eine vorgestellte Uhr und statt
// /var, /etc und /run die gleichen Pfade unter einem Testordner. Die Namen der Ordner stehen nur im Code der Module; hier kommt nur der Testordner davor.
(static function (): void {
    $uhr = (int)getenv('SPIEL_UHR'); $bk = (string)getenv('SPIEL_BRIEFKASTEN');
    foreach (['Praxisherz\Core', 'Praxisherz\Briefkasten', 'PraxisherzAuswertung', 'PraxisherzKalender', 'PraxisherzFragebogen'] as $raum) eval("namespace $raum;
        function time(): int { return \\time() + $uhr; }
        function date(string \$f, ?int \$t = null): string { return \\date(\$f, \$t ?? time()); }
        function strtotime(string \$s, ?int \$b = null): int|false { return \\strtotime(\$s, \$b ?? time()); }
        function filemtime(string \$f): int|false { \$t = \\filemtime(\$f); return \$t === false ? false : \$t + $uhr; }
        function touch(string \$f, ?int \$t = null): bool { return \\touch(\$f, (\$t ?? time()) - $uhr); }
        function curl_init(?string \$u = null): \\CurlHandle|false { return \\curl_init(\$u === null ? null : str_replace('https://bogen.example.org', '$bk', \$u)); }");
})();
if (($rolle = (string)getenv('SPIEL_ROLLE')) === '') return;          // Briefkasten: nur die Uhr
date_default_timezone_set('Europe/Berlin');
// Von open_basedir abgelehnte Zugriffe fallen auch dann auf, wenn der Code sie mit „@“ verschweigt. Ausgenommen sind erlaubte
// Ordner, die es nicht gibt (Partner nicht installiert): PHP meldet dann jede Datei darin.
set_error_handler(static function (int $art, string $text): bool {
    if (preg_match('/open_basedir restriction in effect\. File\((.+?)\) is not/', $text, $m) !== 1) return false;
    if (!array_filter(explode(':', (string)ini_get('open_basedir')), static fn(string $o): bool => str_starts_with($m[1] . '/', rtrim($o, '/') . '/'))) fwrite(STDERR, "Nicht erlaubt: $m[1]\n");
    return false;
});
$repo = dirname(__DIR__, 2);
require_once "$repo/core/php/bootstrap.php";
if ($rolle !== 'core') { require_once "$repo/core/php/modul/Praxisherz.php"; require_once "$repo/modules/$rolle/src/bootstrap.php"; }
Praxisherz\Core\Zeiten::$heute = date('Y-m-d', time() + (int)getenv('SPIEL_UHR'));
foreach (['core' => ['Praxisherz\Core\Verzeichnis' => ['ordner', 'meldungen'], 'Praxisherz\Core\Recall' => ['ausgang', 'tagesstand', 'meldungen', 'sono', 'dokumente', 'auswertung', 'kalender']],
    'auswertung' => ['PraxisherzAuswertung\Termine' => ['austausch'], 'PraxisherzAuswertung\Rechnungen' => ['austausch'], 'PraxisherzAuswertung\Bogenangaben' => ['austausch'], 'PraxisherzAuswertung\Pakete' => ['geladen', 'bestand']],
    'kalender' => array_fill_keys(['PraxisherzKalender\Online', 'PraxisherzKalender\NaechsteTermine', 'PraxisherzKalender\Bon', 'PraxisherzKalender\Terminbogen', 'PraxisherzKalender\Anliegen', 'PraxisherzKalender\Laborauftrag'], ['austausch']) + ['PraxisherzKalender\Besetzung' => ['ordner']],
    'fragebogen' => array_map(static fn(array $p): array => $p, ['PraxisherzFragebogen\Kurzbogen' => ['austausch', 'kalender'], 'PraxisherzFragebogen\Bewertung' => ['austausch', 'austauschQm'], 'PraxisherzFragebogen\Lehranmeldung' => ['austausch'],
        'PraxisherzFragebogen\Vorsorge' => ['austausch'], 'PraxisherzFragebogen\Rechnungsversand' => ['austausch'], 'PraxisherzFragebogen\Pad' => ['austausch'], 'PraxisherzFragebogen\Zusatz' => ['ordner', 'bestand']])][$rolle] as $klasse => $felder)
    foreach ($felder as $f) $klasse::$$f = getenv('SPIEL_ORDNER') . $klasse::$$f;
if ($rolle !== 'core') {
    $o = (string)getenv('SPIEL_ORDNER');
    $GLOBALS[['auswertung' => 'aw_test_modul', 'kalender' => 'kal_test_modul', 'fragebogen' => 'fb_test_modul'][$rolle]] = new PraxisherzModul($rolle, ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter',
        'PRAXISHERZ_RECHTE' => 'dmp,patienten,kalender,einstellen,absagen_alle', 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'PRAXISHERZ_PRAXIS' => rawurlencode('{"name":"Praxis Beispiel"}'),
        'PRAXISHERZ_MENUE' => rawurlencode('{"basis":["recall"]}')], "$o/etc/praxisherz/verbindungen/module", "$o/etc/praxisherz/schluessel", "$o/var/lib/praxisherz/drucker/status.json");
}
unset($rolle, $repo, $klasse, $felder, $f, $o);
