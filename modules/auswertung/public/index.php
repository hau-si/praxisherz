<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Auswertung“ (nginx → php-fpm als ph-auswertung). Die Basis hat die Anmeldung vorher geprüft (auth_request) und Benutzer, Rolle und
 * Rechte als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzAuswertung\{Ansicht, Bescheid, Bogenangaben, BescheidAnsicht, BescheidTeile, BescheidWerte, CsvQuelle, Einlesen, EinlesenAnsicht, Einst, EinstAnsicht, Gruppen, Hinweise, Konflikt, Quartal, Regeln, Speicher, StartAnsicht, Vergleich, ZiffernAnsicht, ZuschlagAnsicht, Angaben, Regelstand, Empfang, Huelle, Lieferung, Listenzahlen, Sicherung, SicherungAnsicht, Patienten, PatientenAnsicht, HinweisEmpfang, Lieferstand, Fenster, RegelEinst, RegelAnsicht, Ziffernsuche, Auslassen, Rechnungen, Termine, Uebergabe, Export, Kennzahlen, Marken, Pruefzeit, Zahl, ChronikerListe, Dmp, DmpListe, NochNie, RegelListe, Pruefstatistik, VergleichAnsicht, Warnung, Preisliste, Nachmelden, NachmeldenAnsicht, Qualifikationen, Erfahrung, Kuerzung};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = aw_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

$json = static function (array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
$zeichen = static fn(string $text): string => substr(hash_hmac('sha256', 'meldung:' . $text, aw_modul()->csrf()), 0, 32);
/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung; Texte nur mit Unterschrift der Sitzung. */
$weiter = static function (string $ziel, string $ok = '', string $fehler = '') use ($base, $zeichen): never {
    $text = mb_substr($fehler !== '' ? $fehler : $ok, 0, 400);
    [$ort, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
    if ($text !== '') $ort .= (str_contains($ort, '?') ? '&' : '?') . http_build_query([($fehler !== '' ? 'fehler' : 'ok') => $text, 's' => $zeichen($text)]);
    $GLOBALS['aw_ort'] = $base . $ort . ($anker !== '' ? '#' . $anker : '');   // für die Seitentests
    header('Location: ' . $GLOBALS['aw_ort'], true, 303);
    exit;
};
$koerper = static function (int $max): string {
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) throw new InvalidArgumentException('Die Datei ist zu groß.');
    return (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, $max + 1);
};

try {
    $k = aw_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit; sie enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    // Agent auf dem T2med-Server (nur der gewählte Rechner) und Fenster „Offene Ziffern“ an den PCs: eigene Eingänge, von der Basis geprüft. Ohne Benutzer und Rechte, deshalb nichts anderes erreichbar.
    if (($_SERVER['PRAXISHERZ_OEFFENTLICH'] ?? '') !== '') {
        if ($_SERVER['PRAXISHERZ_OEFFENTLICH'] === 'starter' && $methode === 'POST') $json(Fenster::starter(), 409);
        $fenster = $path === '/agent/auswertung/fenster';
        if ($_SERVER['PRAXISHERZ_OEFFENTLICH'] !== 'agent' || ($path !== '/agent/auswertung' && !$fenster) || $methode !== 'POST') $json(['error' => 'Nicht erlaubt.'], 403);
        $pc = json_decode(rawurldecode((string)($_SERVER['PRAXISHERZ_ARBEITSPLATZ'] ?? '')), true);
        try {
            $in = json_decode($koerper($fenster ? Fenster::MAX : Empfang::MAX), true, 8);
            if ($fenster) $json(Fenster::antwort($k, (string)($pc['id'] ?? ''), $_SERVER, is_array($in) ? $in : []));
            $json(Empfang::antwort($k, (string)($pc['id'] ?? ''), Empfang::basis($_SERVER), is_array($in) ? $in : []));
        } catch (InvalidArgumentException) { $json(['error' => 'Ungültige Anfrage.'], 422); }
    }
    Einst::landAbgleichen($k);      // Bundesland der Praxis; schreibt nur, wenn es neu ist
    $r = ['ansehen' => $k->recht('ansehen'), 'einlesen' => $k->recht('einlesen'), 'patienten' => $k->recht('patienten'), 'betraege' => $k->recht('betraege'), 'aerzte' => $k->recht('aerzte'), 'admin' => $k->istAdmin()];
    // Ausgeschaltet oder anderer Rechner: die Hinweise je Patient sind mit der nächsten Anfrage weg, gleich von wem
    $basis = Empfang::basis($_SERVER); if (($basis['hinweise'] === '' || !Patienten::gilt($basis['hinweise'])) && (Patienten::da() || Einst::lesen('hinweise.fehler') !== null && $basis['hinweise'] === '')) HinweisEmpfang::weg();
    if ($basis['hinweise'] === '') Bogenangaben::weg(); else Bogenangaben::holen($k, true);
    Rechnungen::gilt($basis['rechnungen']);
    if ($methode === 'GET' && !isset($_SERVER['HTTP_X_PRAXISHERZ_HINTERGRUND'])) Lieferstand::melden($k);      // vergleicht nur; schreibt nach Ausschalten, Löschen oder einem Update
    Listenzahlen::nachDerAntwort($k, $methode === 'POST' && $rel === '/aktion');      // Zahlen je Liste für die Zuständigen; ohne Änderung höchstens einmal je Stunde
    Auslassen::$auch = ($_GET['aus'] ?? $_POST['aus'] ?? '') === '1';
    if ($rel === '/patient-karte') PraxisherzKarte::beantworten($k, static function (array $p) use ($k, $r): array {
        if (!$r['patienten'] || !Patienten::da() || ($n = Patienten::zurNummer($k, (string)$p['nummer'])) === null) return [];
        $z = PatientenAnsicht::fragen($k, $n);
        return $z === 0 ? [] : [PraxisherzKarte::zeile($z === 1 ? 'Eine Frage zur Abrechnung' : $z . ' Fragen zur Abrechnung', '/patienten?p=' . $n . '#aw-patient', 'statistik', '', 'Abrechnung prüfen')];
    }, mehrzahl: 'Hinweise');
    if (!$r['ansehen'] && !$r['einlesen'] && !$r['patienten']) $k->verweigern();
    $wer = $k->name() !== '' ? $k->name() : $k->benutzer();
    Ansicht::$r = $r;
    Ansicht::$patienten = $r['patienten'] && Patienten::stand() !== null;
    Ansicht::$csrf = $k->csrf();
    // Listen in der Adresse (q[]=…) kennt keine Seite: wie nicht angegeben behandeln statt eines Fehlers
    $_GET = array_filter($_GET, 'is_string');
    // Beträge ausblenden, Kacheln oder Tabelle: je Browser gemerkt, nur auf Klick
    foreach (['betraege' => ['an', 'aus'], 'sicht' => ['kacheln', 'tabelle']] as $n => $werte) if ($rel === '/uebersicht' && $methode === 'GET' && in_array($_GET[$n] ?? null, $werte, true)) {
        setcookie('aw_' . $n, $_GET[$n], ['expires' => time() + 31536000, 'path' => $base . '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']); $_COOKIE['aw_' . $n] = $_GET[$n]; $gemerkt = true;
    }
    Zahl::$geld = $r['betraege'] && ($_COOKIE['aw_betraege'] ?? '') !== 'aus'; Ansicht::$tabelle = ($_COOKIE['aw_sicht'] ?? '') === 'tabelle';
    if ($gemerkt ?? false) { $GLOBALS['aw_ort'] = $base . '/uebersicht' . (($x = array_filter(array_intersect_key($_GET, ['q' => 1, 'k' => 1]), 'is_string')) ? '?' . http_build_query($x) : ''); header('Location: ' . $GLOBALS['aw_ort'], true, 303); exit; }
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if ($rel === '/hinweise') {
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        $json(['hinweise' => Hinweise::liste($r, $base, $basis, method_exists($k, 'zustaendigZeigt') ? $k->zustaendigZeigt() : [])]);
    }
    if ($rel === '/sicherung/stand') $json(['stand' => SicherungAnsicht::kennung(Empfang::basis($_SERVER))]);
    if ($rel === '/patienten/stand') $json($r['patienten'] ? ['stand' => PatientenAnsicht::kennung($basis)] : ['error' => 'Dafür fehlt das Recht.'], $r['patienten'] ? 200 : 403);
    if ($rel === '/patienten/finden') {      // Suche: der Text steht im Körper, nie in der Adresse
        if (!Ansicht::$patienten || $fremd) $json(['error' => 'Dafür fehlt das Recht.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode($koerper(2000), true); $json(PatientenAnsicht::suchen($k, is_array($in) ? array_filter($in, 'is_string') : []));
    }
    if ($rel === '/einlesen/summen' || $rel === '/einlesen/pruefen' || $rel === '/einlesen/uebernehmen' || $rel === '/einlesen/pruefstelle') {
        if (!$r['einlesen'] || $fremd) $json(['error' => 'Dafür fehlt das Recht.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            if ($rel === '/einlesen/summen') {      // Summen-Datei vom T2med-Server, von Hand hierher gebracht
                if (Sicherung::uebernehmen(Lieferung::lesen($koerper(Huelle::MAX_KLAR)))['alt']) throw new InvalidArgumentException('Diese Summen sind älter als die Zahlen, die schon da sind.');
                Einst::weg('sicherung.fehler');
                $json(['ziel' => $base . '/sicherung?' . http_build_query(['ok' => $t = 'Summen übernommen.', 's' => $zeichen($t)])]);
            }
            if ($rel === '/einlesen/pruefstelle') {      // PDF der Prüfungsstelle: bleibt im Speicher, übernommen werden nur Zahlen
                $x = Pruefstatistik::pruefen($koerper(Pruefstatistik::MAX)); $da = Pruefstatistik::speichern($x, $wer); Einlesen::aufraeumen();
                $json(['ziel' => $base . '/einlesen?' . http_build_query(['ok' => $t = Pruefstatistik::ARTEN[$x['art']] . ', ' . Quartal::name($x['quartal']) . ($da ? ': ersetzt.' : ': übernommen.'), 's' => $zeichen($t)]) . '#pruefstelle']);
            }
            if ($rel === '/einlesen/pruefen') {
                $zeit = (string)($_SERVER['HTTP_X_AUSWERTUNG_ZEIT'] ?? '');      // wann die Datei entstand (Angabe des Browsers)
                $json(Einlesen::pruefen(new CsvQuelle($koerper(CsvQuelle::MAX)), $k->benutzer(), ctype_digit($zeit) && strlen($zeit) < 12 ? (int)$zeit : 0));
            }
            $in = json_decode($koerper(20000), true);
            $dateien = is_array($in) && is_array($in['dateien'] ?? null) ? array_values(array_filter($in['dateien'], 'is_array')) : [];
            $e = Speicher::schreiben(static function () use ($in, $dateien, $k, $wer): array {
                if (!Einst::gefragt()) {
                    if (!is_string($in['fach'] ?? null)) throw new InvalidArgumentException('Bitte die Fachrichtung wählen.');
                    Einst::fachSetzen($in['fach']);
                }
                return Einlesen::uebernehmen($dateien, $k->benutzer(), $wer);
            });
            Einlesen::aufraeumen();
            $json(['ziel' => $base . ($r['ansehen'] ? '/?' . http_build_query(['q' => $e['quartal'], 'lauf' => $e['lauf']]) : '/einlesen')]);
        } catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage()], 422); }
        catch (Konflikt $e) { $json(['error' => $e->getMessage()], 409); }
    }
    if ($rel === '/bescheide/lesen') {      // ein PDF je Anfrage, gespeichert werden nur Zahlen
        if (!$r['einlesen'] || !$r['betraege'] || $fremd) $json(['error' => 'Dafür fehlt das Recht.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try { $x = Bescheid::einlesen($koerper(Bescheid::MAX), $wer); Einlesen::aufraeumen(); $json(['ergebnisse' => array_map(BescheidAnsicht::ergebnis(...), $x)]); }
        catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage()], 422); }
    }
    if ($rel === '/aktion') {
        if ($methode !== 'POST') { http_response_code(405); exit("Nur POST.\n"); }
        $f = static fn(string $n): string => is_string($_POST[$n] ?? null) ? $_POST[$n] : '';
        $aktion = $f('aktion');
        $recht = ['geprueft' => 'ansehen', 'geprueft-weg' => 'ansehen', 'zurueck' => 'einlesen', 'entfernen' => 'einlesen', 'pruefstelle-weg' => 'einlesen', 'bescheid-weg' => 'einlesen', 'bescheid-arzt' => 'admin', 'bescheid-werte' => 'admin', 'bescheid-erfahrung' => 'admin', 'bescheid-erfahrung-aus' => 'admin', 'bescheid-abzug' => 'admin', 'bescheid-abzug-auto' => 'admin', 'warn-gelb' => 'admin', 'sicherung-weg' => 'einlesen', 'paket' => 'admin', 'land' => 'admin', 'hinweise' => 'admin', 'personen' => 'admin', 'je-benutzer' => 'admin', 'gruppe' => 'admin', 'gruppe-weg' => 'admin', 'gruppen-vorgabe' => 'admin', 'aufbewahrung' => 'admin', 'angaben-kv' => 'admin', 'angaben-hzv' => 'admin', 'fragen' => 'admin', 'betraege' => 'admin', 'betrag-zurueck' => 'admin', 'quartal' => 'admin',
            'laut-patient' => 'patienten', 'hinweis-geprueft' => 'patienten', 'hinweis-aus' => 'patienten', 'hinweis-immer' => 'patienten', 'hinweis-jahr' => 'patienten', 'hinweis-wieder' => 'patienten', 'nachmelden-fertig' => 'patienten', 'nachmelden-nicht' => 'patienten', 'nachmelden-wieder' => 'patienten', 'suche-merken' => 'patienten', 'suche-weg' => 'patienten', 'uebergeben' => 'patienten', 'vormerken-alle' => 'patienten', 'dmp-weiter' => 'patienten', 'dmp-merken' => 'patienten', 'termine' => 'admin', 'qualifikationen' => 'admin', 'qualifikation-weg' => 'admin', 'qualifikationen-fertig' => 'admin', 'qualifikationen-nachweis' => 'admin', 'ziffer-weg' => 'patienten', 'ziffer-wieder' => 'patienten', 'regel' => 'admin', 'regel-angaben' => 'admin', 'hinweise-wenig' => 'admin', 'marke' => 'einlesen', 'marke-weg' => 'einlesen', 'vergleich' => 'admin', 'pruefzeit-arzt' => 'admin', 'preis' => 'admin', 'preis-weg' => 'admin'][$aktion] ?? null;
        if ($fremd || $recht === null || !$r[$recht] || str_starts_with($aktion, 'bescheid-') && !$r['betraege']) $k->verweigern();
        $q = Quartal::gueltig($f('q')) ? $f('q') : '';
        $mehrere = is_array($_POST['p'] ?? null); $angehakt = array_values(array_filter((array)($_POST['p'] ?? []), 'is_string'));      // Listen: p[] der Angehakten, bei einem Knopf in der Zeile nur p
        if ($recht === 'patienten') $_POST = array_filter($_POST, 'is_string');
        $heim = match (true) { str_starts_with($aktion, 'bescheid-') => '/bescheide' . ($q !== '' ? '?q=' . $q : ''), $aktion === 'fragen' => '/zuschlaege?ansicht=fragen' . ($q !== '' ? '&q=' . $q : ''), in_array($aktion, ['uebergeben', 'vormerken-alle', 'dmp-weiter', 'dmp-merken'], true) => Ziffernsuche::heim($_POST), $aktion === 'termine' => '/einstellungen#termine', str_starts_with($aktion, 'qualifikation') => '/einstellungen' . (preg_match('/^(praxis|offen|a[0-9a-f]{8})$/D', $f('arzt')) && $aktion === 'qualifikationen' ? '?qo=' . $f('arzt') : '') . '#qualifikationen', str_starts_with($aktion, 'preis') => '/einstellungen#preise', str_starts_with($aktion, 'marke') => '/uebersicht?' . http_build_query(['q' => $q] + (isset(Kennzahlen::REIHEN[$f('k')]) ? ['k' => $f('k')] : [])), in_array($aktion, ['vergleich', 'pruefzeit-arzt', 'warn-gelb'], true) => '/einstellungen#uebersicht', str_starts_with($aktion, 'hinweis-') || $aktion === 'laut-patient' => PatientenAnsicht::zurueck($_POST), str_starts_with($aktion, 'nachmelden-') => NachmeldenAnsicht::ziel($k, $_POST), str_starts_with($aktion, 'suche-') => '/patienten/suche' . ($q !== '' ? '?q=' . $q : ''), str_starts_with($aktion, 'ziffer-') => '/patienten/uebersicht' . ($q !== '' ? '?q=' . $q : '') . '#nochnie', $aktion === 'hinweise-wenig' => '/patienten', $aktion === 'regel-angaben' => '/patienten/regeln#angaben', $aktion === 'regel' => '/patienten/regeln?auf=' . rawurlencode($f('auf')) . '#' . rawurlencode($f('auf')), in_array($aktion, ['geprueft', 'geprueft-weg', 'zurueck'], true) => '/' . ($q !== '' ? '?q=' . $q : ''), $aktion === 'entfernen' => '/einlesen#bestand', $aktion === 'pruefstelle-weg' => '/einlesen#pruefstelle', $aktion === 'sicherung-weg' => '/sicherung', $aktion === 'quartal' => '/zuschlaege?ansicht=zahlen' . ($q !== '' ? '&q=' . $q : ''), default => '/einstellungen' . ($q !== '' ? '?q=' . $q : '') . '#' . (['paket' => 'paket', 'land' => 'paket', 'hinweise' => 'hinweise', 'personen' => 'personen', 'je-benutzer' => 'personen', 'aufbewahrung' => 'aufbewahrung', 'angaben-kv' => 'zuschlaege', 'angaben-hzv' => 'hzvpauschalen', 'betraege' => 'betraege', 'betrag-zurueck' => 'betraege'][$aktion] ?? 'gruppen') };
        if (!$k->csrfGueltig($f('praxisherz-csrf'))) $weiter($heim, '', 'Sitzung abgelaufen. Bitte noch einmal versuchen.');
        $a = is_array($_POST['a'] ?? null) ? $_POST['a'] : [];
        $eins = static function (string $n, array $werte) use ($f): int { if (!ctype_digit($f($n)) || !in_array((int)$f($n), $werte, true)) throw new InvalidArgumentException('Bitte einen Wert aus der Liste wählen.'); return (int)$f($n); };
        try {
            if (str_starts_with($aktion, 'hinweis-')) {
                if (!Ansicht::$patienten || !in_array($q, Patienten::quartale(), true) || !preg_match('/^[0-9a-f]{20}$/D', $f('p')) || !preg_match('/^[a-z0-9-]{1,60}$/D', $f('regel'))) throw new InvalidArgumentException('Diesen Hinweis gibt es nicht mehr.');
                if ($aktion === 'hinweis-wieder') { Patienten::wieder($f('p'), $f('regel'), $q); $weiter($heim, 'Wieder offen.'); }
                $danach = PatientenAnsicht::naechster($k, $_POST);
                Patienten::erledigen($k, $f('p'), $f('regel'), $q, ['hinweis-geprueft' => 'geprueft', 'hinweis-aus' => 'quartal', 'hinweis-immer' => 'immer', 'hinweis-jahr' => 'jahr'][$aktion], $wer);
                $weiter(PatientenAnsicht::danach($k, ['naechster' => $danach] + $_POST), $aktion === 'hinweis-geprueft' ? 'Geprüft.' : 'Ausgeblendet.');
            }
            if (str_starts_with($aktion, 'nachmelden-')) {
                if (!Quartal::gueltig($f('nq')) || !preg_match('/^[0-9a-f]{20}$/D', $f('nk')) || !preg_match('/^[A-Za-z0-9_]{2,40}\.20\d\d-[1-4](\.[a-p]{16})?$/D', $f('nu'))) throw new InvalidArgumentException('Diese Aufgabe gibt es nicht mehr.');
                $folgender = NachmeldenAnsicht::folgender($k, $_POST);
                Nachmelden::setzen($f('nq'), $f('nk'), $f('art'), ['nachmelden-fertig' => 'erledigt', 'nachmelden-nicht' => 'unnoetig', 'nachmelden-wieder' => 'offen'][$aktion], $aktion === 'nachmelden-nicht' ? $f('grund') : '', $wer, $f('nu'));
                $ziel = NachmeldenAnsicht::ziel($k, $_POST, $folgender);
                $weiter($ziel, ['nachmelden-fertig' => 'Erledigt.', 'nachmelden-nicht' => 'Als nicht nötig vermerkt.', 'nachmelden-wieder' => 'Wieder offen.'][$aktion] . ($f('von') !== 'patient' && str_contains($ziel, 'p=') && !str_contains($ziel, 'p=' . $f('p')) ? NachmeldenAnsicht::NAECHSTER : ''));
            }
            switch ($aktion) {
                case 'suche-merken':
                    $s = ['g' => isset(Patienten::paket()['suche'][$f('g')]) ? $f('g') : '', 'z' => implode(', ', RegelEinst::ziffern($f('z'), 'Ziffern')), 'art' => in_array($f('art'), ['frueher', 'moeglich'], true) ? $f('art') : '', 'da' => $f('da') === '1'];
                    if ($s['g'] === '' && $s['z'] === '') throw new InvalidArgumentException('Bitte zuerst etwas suchen.');
                    RegelEinst::merken($f('name'), $s); $weiter('/patienten/suche?' . http_build_query(['q' => $q, 'da' => $s['da'] ? '1' : ''] + $s), 'Suche gemerkt.');
                case 'uebergeben':
                    if (!Ansicht::$patienten || !$angehakt) throw new InvalidArgumentException('Bitte zuerst Patienten anhaken.');
                    $weiter($heim, Uebergabe::schicken($k, $angehakt, $f('ziel'), preg_match('/^(-1|\d{1,8})$/D', $f('anlass')) ? (int)$f('anlass') : PHP_INT_MIN, $wer));
                case 'dmp-weiter': case 'dmp-merken':
                    if (!Ansicht::$patienten || !$angehakt) throw new InvalidArgumentException('Bitte zuerst Patienten anhaken.');
                    $weiter($heim . ($mehrere && $aktion === 'dmp-weiter' ? '&oben=1' : ''), $aktion === 'dmp-weiter' ? Dmp::weiter($k, $angehakt, $f('ziel'), $wer) : Dmp::merken($k, $angehakt[0], explode(':', $f('tun'))[0], explode(':', $f('tun'))[1] ?? '', $wer));
                case 'laut-patient':
                    if (!Ansicht::$patienten || !preg_match('/^[0-9a-f]{20}$/D', $f('p')) || ($p = Patienten::eins($k, $f('p'))) === null) throw new InvalidArgumentException('Dieser Patient ist nicht mehr dabei.');
                    if ($anders = Bogenangaben::eintragen($k, (string)$p['nr'], $_POST, $wer)) Patienten::rechnen($k);
                    $weiter($heim, $anders ? 'Gespeichert. Die Hinweise und Abstände rechnen damit.' : 'Nichts geändert.');
                case 'vormerken-alle': $weiter($heim, Uebergabe::alle($k, $f('g'), $wer));
                case 'termine': Termine::speichern($k, $f('an') === '1', array_values(array_filter((array)($_POST['mit'] ?? []), 'is_string'))); $weiter($heim, $f('an') === '1' ? 'Gespeichert. Gilt ab dem nächsten Lesen der Sicherung.' : 'Ausgeschaltet.');
                case 'suche-weg': RegelEinst::vergessen($f('id')); $weiter($heim, 'Suche gelöscht.');
                case 'ziffer-weg': case 'ziffer-wieder': NochNie::schalten($f('ziffer'), $aktion === 'ziffer-wieder'); $weiter($heim, $aktion === 'ziffer-weg' ? 'Ausgeblendet.' : 'Steht wieder da.');
                case 'regel': RegelEinst::schalten($f('regel'), $f('an') === '1'); Patienten::rechnen($k); $weiter($heim, $f('an') === '1' ? 'Eingeschaltet.' : 'Ausgeschaltet.');
                case 'qualifikationen': $n = Qualifikationen::speichern($f('arzt'), $_POST); Patienten::rechnen($k); $weiter('/einstellungen?qo=' . $n . '#qualifikationen', 'Gespeichert.');
                case 'qualifikation-weg': Qualifikationen::entfernen($f('arzt')); Patienten::rechnen($k); $weiter($heim, 'Entfernt.');
                case 'qualifikationen-fertig': Qualifikationen::fertig($f('fertig') === '1'); Patienten::rechnen($k); $weiter($heim, 'Gespeichert.');
                case 'qualifikationen-nachweis': $n = Qualifikationen::uebernehmen($f('arzt'), $f('partner'), array_values(array_filter((array)($_POST['w'] ?? []), 'is_string')), array_filter((array)($_POST['p'] ?? []), 'is_string')); Patienten::rechnen($k); $weiter($heim, $n === 1 ? 'Eine Qualifikation übernommen.' : $n . ' Qualifikationen übernommen.');
                case 'regel-angaben': RegelEinst::angaben(is_array($_POST['eigene'] ?? null) ? $_POST['eigene'] : []); Patienten::rechnen($k); $weiter($heim, 'Gespeichert.');
                case 'hinweise-wenig': Einst::setzen('hinweise.wenig', true); Einst::weg('hinweise.fehler'); $weiter($heim, 'Der neue Stand wird beim nächsten Mal übernommen.');
                case 'geprueft': if ($q === '' || !isset(Einlesen::bestand()[$q])) throw new InvalidArgumentException('Dieses Quartal ist nicht mehr da.'); Regeln::abhaken(new Vergleich($q, new Gruppen()), $f('kennung'), $wer); $weiter($heim, 'Als geprüft vermerkt.');
                case 'geprueft-weg': Regeln::aufheben($f('kennung')); $weiter($heim . ($q !== '' ? '&h=' . rawurlencode($f('kennung')) : ''), 'Vermerk aufgehoben.');
                case 'zurueck': $n = Einlesen::zuruecknehmen($f('lauf')); $weiter($r['ansehen'] ? '/' : '/einlesen', $n === 1 ? 'Rückgängig gemacht.' : $n . ' Dateien rückgängig gemacht.');
                case 'entfernen': $weiter($heim, ['datei' => 'Der vorige Stand gilt wieder.', 'sicherung' => 'Entfernt. Jetzt gelten die Zahlen aus der Sicherung.'][Einlesen::entfernen(ctype_digit($f('id')) && strlen($f('id')) < 12 ? (int)$f('id') : 0)] ?? 'Entfernt.');
                case 'sicherung-weg': Sicherung::loeschen(); $weiter($heim, 'Zahlen aus der Sicherung gelöscht.');
                case 'paket': Speicher::schreiben(static function () use ($f): void { $gleich = Einst::fach() === $f('fach'); Einst::fachSetzen($f('fach')); if ($gleich && $f('mit_vertraegen') === '1') Einst::vertraegeSetzen(is_array($_POST['vertrag'] ?? null) ? $_POST['vertrag'] : []); }); Patienten::rechnen($k); $weiter($heim, 'Gespeichert.');
                case 'land': Einst::landSetzen($k); Patienten::rechnen($k); $weiter($heim, 'Umgestellt auf ' . Einst::landName() . '.');
                case 'hinweise': $s = $eins('schwelle', Einst::SCHWELLEN); $m = $eins('mindest', Einst::MINDEST); Einst::setzen('schwelle', $s); Einst::setzen('mindest', $m); if ($f('mit_dmp') === '1') Einst::setzen('dmp.zaehler', $f('dmp') === '1'); $weiter($heim, 'Gespeichert.');
                case 'personen': Einst::personenSetzen(is_array($_POST['name'] ?? null) ? $_POST['name'] : [], $k->personen()); $weiter($heim, 'Gespeichert.');
                case 'je-benutzer':
                    $an = $f('an') === '1';
                    Speicher::schreiben(static function () use ($an): void { Einst::setzen('je_benutzer', $an); if (!$an) { Speicher::tun("DELETE FROM anteile WHERE art = 'benutzer'"); Speicher::tun('DELETE FROM vorschau'); } });
                    $weiter($heim, $an ? 'Eingeschaltet. Gilt für Dateien, die Sie ab jetzt einlesen.' : 'Ausgeschaltet, die Zahlen je Benutzer sind gelöscht.');
                case 'gruppe': Gruppen::speichern($f('id'), $f('name'), mb_substr($f('muster'), 0, 20000)); $weiter($heim, 'Gespeichert.');
                case 'gruppe-weg': Gruppen::entfernen($f('id')); $weiter($heim, 'Leistung gelöscht. Ihre Ziffern stehen jetzt unter „Sonstige“.');
                case 'gruppen-vorgabe': Einst::weg('gruppen'); $weiter($heim, 'Die Vorgabe gilt wieder.');
                case 'angaben-kv': case 'angaben-hzv': Angaben::speichern(substr($aktion, 8), $a); $weiter($heim, 'Gespeichert.');
                case 'fragen': $n = Angaben::fragenSpeichern($a); $weiter($heim, $n === 0 ? '' : 'Gespeichert.', $n === 0 ? 'Es ist noch nichts ausgewählt.' : '');
                case 'quartal': if ($q === '' || !isset(Einlesen::bestand()[$q])) throw new InvalidArgumentException('Dieses Quartal ist nicht mehr da.'); Angaben::quartalSpeichern($q, $a, Regelstand::hzv($q)); $weiter($heim, 'Gespeichert.');
                case 'betraege': case 'betrag-zurueck':
                    $stand = in_array($f('teil'), ['kv', 'hzv'], true) && $q !== '' ? Regelstand::fuer($f('teil'), $q) : null;
                    if ($stand === null) throw new InvalidArgumentException('Für dieses Quartal gibt es keine Regeln.');
                    if ($aktion === 'betraege') Angaben::betraegeSpeichern($stand->daten, $a, $q); else Angaben::betragZurueck($stand->daten, $f('schluessel'), $q);
                    $weiter($heim, $aktion === 'betraege' ? 'Gespeichert.' : 'Die Vorgabe gilt wieder.');
                case 'preis': Preisliste::speichern($f('ort'), $f('ziffer'), $f('betrag'), $f('ab')); $weiter($heim, 'Gespeichert.');
                case 'preis-weg': Preisliste::loeschen($f('schluessel'), $f('ab')); $weiter($heim, 'Gelöscht.');
                case 'marke': Marken::speichern($f('id'), $f('ab'), $f('text')); $weiter($heim, $f('id') === '' ? 'Marke gesetzt.' : 'Gespeichert.');
                case 'marke-weg': Marken::loeschen($f('id')); $weiter($heim, 'Marke gelöscht.');
                case 'pruefzeit-arzt': Pruefzeit::schalten($f('an') === '1'); $weiter($heim, $f('an') === '1' ? 'Eingeschaltet.' : 'Ausgeschaltet, die Tage je Arzt sind gelöscht.');
                case 'warn-gelb': Einst::setzen('warn_gelb', $eins('gelb', Warnung::GELB)); $weiter($heim, 'Gespeichert.');
                case 'pruefstelle-weg': $weiter($heim, isset(Pruefstatistik::ARTEN[$f('art')]) && $q !== '' && Pruefstatistik::entfernen($q, $f('art')) ? 'Entfernt.' : 'Diese Statistik ist nicht mehr da.');
                case 'bescheid-weg': $weiter($heim, isset(Bescheid::ARTEN[$f('art')]) && $q !== '' && Bescheid::entfernen($q, $f('art'), $f('vertrag'), $f('stelle')) ? 'Gelöscht.' : 'Dieser Bescheid ist nicht mehr da.');
                case 'bescheid-arzt': BescheidTeile::waehlen($f('stelle'), $f('arzt')); $weiter($heim . '#vergleich', 'Gespeichert.');
                case 'bescheid-werte': $n = BescheidWerte::uebernehmen(array_values(array_filter((array)($_POST['w'] ?? []), 'is_string'))); Patienten::rechnen($k); $weiter($heim, $n === 1 ? 'Ein Wert übernommen.' : $n . ' Werte übernommen.');
                case 'bescheid-erfahrung': $n = Erfahrung::setzen($f('teil'), $f('p'), $wer); $weiter($heim . '#erfahrung', Erfahrung::name($f('teil')) . ': ' . Erfahrung::prozent($n) . ' gilt für Quartale ohne Bescheid.');
                case 'bescheid-abzug': if (trim($f('p')) === '') throw new InvalidArgumentException('Bitte eine Zahl eintragen, 0 = kein Abzug.'); $n = Kuerzung::setzen($f('teil'), $f('p'), $wer); $weiter($heim . '#abzug', 'Gespeichert: ' . number_format($n / 10, 1, ',', '') . ' % Abzug für Quartale ohne Nachweis.');
                case 'bescheid-abzug-auto': Kuerzung::setzen($f('teil'), '', $wer); $weiter($heim . '#abzug', 'Der Abzug wird wieder automatisch geschätzt.');
                case 'bescheid-erfahrung-aus': $n = (Erfahrung::gespeichert()[$f('teil')]['p'] ?? null) !== null; Erfahrung::ausschalten($f('teil'), $wer); $weiter($heim . '#erfahrung', $n ? 'Ausgeschaltet.' : 'Wird nicht verwendet.');
                case 'vergleich': Angaben::vergleichSpeichern($f('wert'), $f('vq')); $weiter($heim, 'Gespeichert.');
                case 'aufbewahrung': Einst::setzen('aufheben', $eins('aufheben', Einst::AUFHEBEN)); Einlesen::aufraeumen(); $weiter($heim, 'Gespeichert.');
            }
        } catch (InvalidArgumentException $e) { $weiter($heim, '', $e->getMessage()); }
    }
    if ($methode !== 'GET' && $methode !== 'HEAD') { http_response_code(405); exit("Nur GET.\n"); }
    if (in_array($rel, ['/uebersicht.xlsx', '/uebersicht.pdf'], true)) {
        if (!$r['ansehen']) $k->verweigern();
        if (($q = Ansicht::quartal(Einlesen::bestand(), $_GET['q'] ?? null)) === null) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("Noch keine Zahlen.\n"); }
        [$inhalt, $art, $name] = Export::datei(substr($rel, 12), $q, (string)($k->praxis()['name'] ?? ''));
        header('Content-Type: ' . $art); header('Content-Disposition: attachment; filename="' . $name . '"'); header('Cache-Control: no-store'); header('Content-Length: ' . strlen($inhalt)); echo $inhalt; exit;
    }
    if (in_array($rel, ['/vergleich.xlsx', '/vergleich.pdf'], true)) {
        if (!$r['ansehen']) $k->verweigern();
        $w = Quartal::gueltig($_GET['q'] ?? null) && isset(VergleichAnsicht::bestand()[$_GET['q']]) ? Warnung::stand($_GET['q']) : null;
        if ($w === null) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("Dafür gibt es keinen Vergleich.\n"); }
        [$inhalt, $art, $name] = VergleichAnsicht::ausgabe(substr($rel, 11), $w, (string)($k->praxis()['name'] ?? ''));
        header('Content-Type: ' . $art); header('Content-Disposition: ' . ($art === 'application/pdf' ? 'inline' : 'attachment') . '; filename="' . $name . '"'); header('Cache-Control: no-store'); header('Content-Length: ' . strlen($inhalt)); echo $inhalt; exit;
    }
    if ($rel === '/patienten/chroniker.csv' || $rel === '/patienten/ohne-termin.csv') {
        if (!Ansicht::$patienten || $fremd) $k->verweigern();
        [$inhalt, $name] = $rel === '/patienten/ohne-termin.csv' ? DmpListe::csv($k) : ChronikerListe::csv($k, $_GET);
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $name . '"'); header('Cache-Control: no-store'); header('Content-Length: ' . strlen($inhalt)); echo $inhalt; exit;
    }
    if ($rel === '/' && (Ansicht::$patienten || !$r['ansehen'] && !$r['einlesen']) && !array_intersect_key($_GET, ['q' => 1, 'h' => 1, 'lauf' => 1])) $rel = '/patienten'; elseif ($rel === '/uebersicht') $rel = '/';
    if ($rel === '/' && !$r['ansehen']) { $GLOBALS['aw_ort'] = $base . '/einlesen'; header('Location: ' . $GLOBALS['aw_ort'], true, 303); exit; }
    $recht = str_starts_with($rel, '/patienten') && in_array($rel, ['/patienten', '/patienten/uebersicht', '/patienten/suche', '/patienten/listen', '/patienten/nachmelden', '/patienten/regeln'], true) ? 'patienten' : ['/' => 'ansehen', '/ziffern' => 'ansehen', '/zuschlaege' => 'ansehen', '/einlesen' => 'einlesen', '/bescheide' => 'betraege', '/sicherung' => $r['ansehen'] ? 'ansehen' : 'einlesen', '/einstellungen' => 'admin'][$rel] ?? null;
    if ($recht === null) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("Diese Seite gibt es nicht.\n"); }
    if (!$r[$recht] || $recht === 'betraege' && !$r['ansehen'] && !$r['einlesen']) $k->verweigern();
    if ($rel === '/') Einlesen::aufraeumen();
    $html = match (true) { $recht !== 'patienten' => '', $rel === '/patienten/regeln' => RegelAnsicht::regeln($k, $_GET), $rel === '/patienten/nachmelden' => NachmeldenAnsicht::nachmelden($k, $_GET), !Ansicht::$patienten => PatientenAnsicht::ohne($basis), $rel === '/patienten/uebersicht' => RegelListe::seite($k, $_GET), $rel === '/patienten/suche' => Ziffernsuche::suche($k, $_GET), $rel === '/patienten/listen' => Ziffernsuche::listen($k, $_GET), default => PatientenAnsicht::seite($k, $_GET) };
    if ($recht !== 'patienten') $html = match ($rel) { '/' => StartAnsicht::seite($k, $_GET), '/ziffern' => ZiffernAnsicht::seite($_GET), '/zuschlaege' => ZuschlagAnsicht::seite($k, $_GET), '/einlesen' => EinlesenAnsicht::seite($k, $_GET), '/sicherung' => SicherungAnsicht::seite($k, $_GET), '/bescheide' => BescheidAnsicht::seite($_GET), default => EinstAnsicht::seite($k, $_GET) };
    $meldung = '';
    foreach (['ok' => 'notice', 'fehler' => 'error'] as $n => $klasse) if (is_string($_GET[$n] ?? null) && is_string($_GET['s'] ?? null) && hash_equals($zeichen($_GET[$n]), $_GET['s'])) $meldung = '<p class="' . $klasse . '" role="' . ($n === 'ok' ? 'status' : 'alert') . '">' . aw_h($_GET[$n]) . '</p>';
    // Lange Listen: Nach einem Klick in einer Zeile bleibt die Seite stehen, die Meldung schwebt kurz unten (core.js, stelleHalten)
    if ($rel === '/patienten/listen' && str_contains($meldung, 'class="notice"')) $meldung = str_replace(['<p ', '</p>'], ['<div ', '</div>'], $meldung);
    // Die Seite zeigt schon den nächsten Patienten: Die Meldung über den vorigen steht über seiner Karte und wandert nicht an deren Knöpfe
    if ($rel === '/patienten/nachmelden' && str_contains($meldung, NachmeldenAnsicht::NAECHSTER)) { $html = str_replace('id="aw-patient">', 'id="aw-patient"><div class="notice" role="status" data-stelle-neu>' . strip_tags($meldung) . '</div>', $html); $meldung = ''; }
    if ($meldung !== '') $html = (string)preg_replace('~</header>~', '</header>' . str_replace(['\\', '$'], ['\\\\', '\\$'], $meldung), $html, 1);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo $k->rahmen('Auswertung', $html . Ansicht::fuss(), ['kopf' => Ansicht::kopf(), 'roh' => true]);
} catch (Throwable $e) {
    error_log('Auswertung: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());      // nie der Text: Er könnte Angaben aus der Datei enthalten
    if (PHP_SAPI === 'cli') fwrite(STDERR, $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine() . "\n");
    if (str_starts_with($rel, '/einlesen/') || $rel === '/bescheide/lesen' || $path === '/agent/auswertung' || in_array($rel, ['/hinweise', '/sicherung/stand', '/patienten/stand', '/patienten/finden', '/patient-karte'], true)) $json(['error' => 'Das hat nicht geklappt. Bitte noch einmal versuchen.'], 500);
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Das hat nicht geklappt. Bitte die Seite neu laden.\n");
}
