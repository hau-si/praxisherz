<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Kalender“ (nginx → php-fpm als ph-kalender). Die Basis hat die Anmeldung vorher geprüft (auth_request) und Benutzer, Rolle und
 * Rechte als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKalender\{ArtenListe, Aktionen, AnlassKi, Anliegen, Ansicht, AusfallAnsicht, Belegt, BuchungAnsicht, Dienstplan, Druck, EinstAnsicht, Einladung, Frei, Hinweise, JahrAnsicht, Karte, KlaerungAnsicht, LaborAnsicht, Laborauftrag, Laborliste, Mehrere, Menue, Oeffnung, Online, PersonenAnsicht, RecallTermin, TagAnsicht, TagZeiten, Telefonliste, Terminarten, Termine, Terminlink, VergebenAnsicht, WartelisteTabelle, WartendeAnsicht, WocheAnsicht, Zeit, ZeitenAnsicht, Zeitsperre};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = kal_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

$json = static function (array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
$zeichen = static fn(string $text): string => substr(hash_hmac('sha256', 'meldung:' . $text, kal_modul()->csrf()), 0, 32);
/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung; Texte nur mit Unterschrift der Sitzung, nie mit Angaben zum Patienten. */
$weiter = static function (string $ziel, string $ok = '', string $fehler = '') use ($base, $zeichen): never {
    $text = mb_substr($fehler !== '' ? $fehler : $ok, 0, 400);
    [$ort, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
    if ($text !== '') $ort .= (str_contains($ort, '?') ? '&' : '?') . http_build_query([($fehler !== '' ? 'fehler' : 'ok') => $text, 's' => $zeichen($text)]);
    $GLOBALS['kal_ort'] = $base . $ort . ($anker !== '' ? '#' . $anker : '');   // für die Seitentests
    header('Location: ' . $GLOBALS['kal_ort'], true, 303);
    exit;
};

try {
    $k = kal_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit; sie enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $r = ['kalender' => $k->recht('kalender'), 'absagen_alle' => $k->recht('absagen_alle'), 'sperren' => $k->recht('sperren'), 'einstellen' => $k->recht('einstellen')];
    if (!$r['kalender'] && !$r['einstellen']) $k->verweigern();
    $wer = $k->name() !== '' ? $k->name() : $k->benutzer();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    Dienstplan::bereicheMerken($k);
    try { Menue::abgelaufen(); } catch (Throwable) { }                                               // steht der Dienst, wird die Zeit trotzdem frei
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if ($rel === '/hinweise') {
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        $json(['hinweise' => Hinweise::liste($k, $r, $base)]);
    }
    if ($rel === '/patient-karte') {
        if (!$r['kalender'] || $fremd) $json(['error' => 'Nicht erlaubt.'], 403);
        PraxisherzKarte::beantworten($k, static fn(array $p, string $v): array => Karte::zeilen($k, $base, $p, $v), aktionen: Karte::aktionen($k, $wer), mehrzahl: 'Termine', uebersicht: static fn(array $p): array => Karte::uebersicht($k, $base, $p),
            nur: ['angebot' => static fn(array $p): ?array => Anliegen::angebot($k, $base, $p)]);
    }
    // Online angebotene Zeit für das Team holen; danach fragt die Seite jede halbe Sekunde nach. Ohne Angaben zum Patienten
    if ($rel === '/online/holen' || $rel === '/online/stand') {
        if (!$r['kalender'] || $fremd) $json(['error' => 'Nicht erlaubt.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $art = is_string($_POST['art'] ?? null) ? $_POST['art'] : '';
        $beginn = is_string($_POST['beginn'] ?? null) && ctype_digit($_POST['beginn']) && strlen($_POST['beginn']) < 12 ? (int)$_POST['beginn'] : 0;
        try { $json($rel === '/online/holen' ? Online::holen($k, $art, $beginn, $wer) : Online::stand($k, $art, $beginn)); }
        catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage()], 422); }
    }
    // Kleine Abfragen des Skripts. Der Patient geht nur im Körper einer POST-Anfrage, nie in der Adresse.
    if (in_array($rel, ['/patient', '/frei', '/wunsch', '/stand', '/zeit-lage'], true)) {
        if (!$r['kalender'] || $fremd) $json(['error' => 'Nicht erlaubt.'], 403);
        if ($methode !== ($rel === '/patient' ? 'POST' : 'GET')) $json(['error' => 'Falsche Anfrage.'], 405);
        if ($rel === '/stand') $json(['stand' => TagAnsicht::stand($k)]);
        $f = static fn(array $von, string $n): string => is_string($von[$n] ?? null) ? $von[$n] : '';
        if (in_array($rel, ['/frei', '/wunsch'], true)) Frei::laengerAus($_GET);
        // Was liegt in der Zeit, die gesperrt werden soll?
        if ($rel === '/zeit-lage') try { $json(['text' => Zeitsperre::vorschau($_GET, Oeffnung::paket($k))]); } catch (InvalidArgumentException $e) { $json(['text' => $e->getMessage(), 'fehler' => true]); }
        if ($rel === '/frei') {
            if (($am = Zeit::tag($f($_GET, 'tag'))) === null) $json(['error' => 'Bitte einen Tag wählen.'], 422);
            $json(VergebenAnsicht::freieZeiten($k, $f($_GET, 'art'), $am, ctype_digit($f($_GET, 'ohne')) ? (int)$f($_GET, 'ohne') : 0, (int)$f($_GET, 'bei')));
        }
        if ($rel === '/wunsch') $json(VergebenAnsicht::wunschZeiten($k, $f($_GET, 'art'), $f($_GET, 'text'), $f($_GET, 'haelfte'), $f($_GET, 'tage'), ctype_digit($f($_GET, 'ohne')) ? (int)$f($_GET, 'ohne') : 0, (int)$f($_GET, 'bei')));
        if (!$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try { $json(VergebenAnsicht::auskunft($k, is_array($_POST['patient'] ?? null) ? $_POST['patient'] : [], $f($_POST, 'handy'), $f($_POST, 'art'), ctype_digit($f($_POST, 'termin')) ? (int)$f($_POST, 'termin') : 0)); }
        catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage()], 422); }
    }
    // KI-Suche „Worum geht es?“: nur das getippte Stichwort, nie der Patient
    if ($rel === '/anlass-ki') {
        if (!$r['kalender'] || $fremd) $json(['error' => 'Nicht erlaubt.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $f = static fn(string $n): string => is_string($_POST[$n] ?? null) ? $_POST[$n] : '';
        try {
            if ($f('schritt') === 'stand') $json(AnlassKi::stand($k, $f('job')));
            if ($f('schritt') === 'weg') { AnlassKi::weg($k, $f('job')); $json(['stand' => 'weg']); }
            $json(['job' => AnlassKi::fragen($k, $f('text'))]);
        } catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage()], 422); }
        catch (RuntimeException) { $json(['error' => 'Die KI antwortet gerade nicht. Bitte den Anlass aus der Liste wählen.'], 503); }
    }
    // Was bedeuten diese Zeiten oder Pausen? Schreibt nie; am einzelnen Tag darf es, wer dort andere Zeiten einträgt
    if ($rel === '/zeiten-probe') {
        if ($fremd || !($r['einstellen'] || ($r['kalender'] && ($_POST['regel'] ?? '') === 'tag'))) $json(['error' => 'Nicht erlaubt.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $json(ZeitenAnsicht::probe($k, $_POST));
    }
    // Mehrere Termine auf einmal: Vorschlag für die Zeiten, schreibt nie und enthält nichts über den Patienten
    if ($rel === '/mehrere') {
        if (!$r['kalender'] || $fremd) $json(['error' => 'Nicht erlaubt.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        Frei::laengerAus($_POST);
        try { $zeilen = Mehrere::vorschlag($k, $_POST); $json(['zeilen' => $zeilen] + Mehrere::dazu($k, $zeilen)); } catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage()], 422); }
    }
    // Termin am Anliegen (Modul Telefon): Der Browser schickt nur den Code der Übergabe, nie Angaben zum Patienten
    if ($rel === '/anliegen') {
        if (!$r['kalender'] || $fremd) $json(['error' => 'Nicht erlaubt.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 8192), true);
        $in = is_array($in) ? $in : [];
        $login = $k->benutzer();
        try {
            $json(match ($in['aktion'] ?? '') {
                'vergeben' => Anliegen::vergeben($k, $in, $login, $wer),
                'stand' => Anliegen::stand($k, $in['kennung'] ?? null, $login, $in['code'] ?? null),
                'zurueck' => Anliegen::zurueck($k, $in['termin'] ?? null, $login, $wer),
                'da' => ['da' => Anliegen::da()],
                'link' => Terminlink::ausAnliegen($k, $in, $login, $wer),
                'link-zurueck' => Terminlink::anliegenZurueck($k, $in, $login, $wer),
                'andere' => ['seite' => $base . '/vergeben?vorgang=' . Anliegen::merken($k, $in['code'] ?? null, $login)],
                default => throw new InvalidArgumentException('Unbekannter Schritt.'),
            });
        } catch (Belegt $e) { $json(['error' => str_replace('Diese Zeit ist nicht mehr', 'Diese Zeit ist gerade nicht mehr', $e->getMessage()) . ' Es wurde nichts vergeben.', 'weg' => true], 409); }
        catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage(), 'weg' => $e instanceof PraxisherzKalender\Schon], 422); }
    }
    // Telefonliste: wer gerade anruft und was schon erledigt ist; ohne Patient, ohne Telefonnummer
    if ($rel === '/telefonliste/stand') {
        if (!$r['kalender'] || $fremd) $json(['error' => 'Nicht erlaubt.'], 403);
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        $json(['zeilen' => (object)Telefonliste::stand($k->benutzer()), 'bereiche' => Telefonliste::bereiche()]);
    }
    // Zeile beanspruchen, bevor der Browser wählt
    if ($rel === '/telefonliste/rufen') {
        if (!$r['kalender'] || $fremd) $json(['error' => 'Nicht erlaubt.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 2048), true);
        $e = Telefonliste::rufen(is_int($in['zeile'] ?? null) ? $in['zeile'] : 0, $k->benutzer(), $wer, ($in['trotzdem'] ?? false) === true);
        $json($e['gut'] ? $e : ['error' => $e['text']] + $e, $e['gut'] ? 200 : 409);
    }
    if ($rel === '/aktion') {
        if ($methode !== 'POST') $weiter('/');
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); exit("Sitzung abgelaufen. Bitte die Seite neu laden.\n"); }
        $zurueck = (Zeit::tag($_POST['von_tag'] ?? null) !== null) ? '/?tag=' . $_POST['von_tag'] : (($r['einstellen'] && !$r['kalender']) || Aktionen::recht(is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : '') === 'einstellen' ? '/einstellungen' : '/');
        try { [$text, $ziel, $teils] = Aktionen::tun($k, $_POST, $k->benutzer(), $wer) + [2 => false]; }
        catch (InvalidArgumentException | Belegt $e) { $weiter(Aktionen::zurueck($_POST, $e) ?: $zurueck, '', $e instanceof InvalidArgumentException && $e->getCode() === ArtenListe::STEHT_DA ? '' : $e->getMessage()); }
        Anliegen::abgleichen($k);
        try { Online::schritt($k); } catch (Throwable $e) { error_log('kalender online: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }      // der Dienst holt es nach
        RecallTermin::melden($k);
        Einladung::melden($k);
        Laborauftrag::abgleichen($k);
        $teils ? $weiter($ziel, '', $text) : $weiter($ziel, $text);
    }
    $seite = Ansicht::SEITEN[$rel] ?? Ansicht::WEITERE[$rel] ?? null;
    if ($seite === null) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("Seite nicht gefunden.\n"); }
    if ($rel === '/' && !$r['kalender']) $weiter('/einstellungen');
    if (!$r[$seite[array_key_last($seite)]]) $k->verweigern();

    $g = static fn(string $n): string => is_string($_GET[$n] ?? null) ? $_GET[$n] : '';
    $zahl = static fn(string $n): int => ctype_digit($g($n)) && strlen($g($n)) < 12 ? (int)$g($n) : 0;
    $meldung = '';
    $tag = Zeit::tag($g('tag')) ?? Zeit::heute();
    $rueck = in_array($rel, ['/', '/woche', '/einstellungen', '/telefonliste', '/warteliste', '/klaeren'], true) && $r['kalender'] ? Ansicht::rueck($k, $tag, trim($rel, '/')) : '';
    foreach (['ok' => ['notice', 'status'], 'fehler' => ['error', 'alert']] as $f => [$klasse, $rolle]) if ($g($f) !== '' && hash_equals($zeichen($g($f)), $g('s'))) {
        $m = $f === 'ok' && $rueck !== '' ? Ansicht::rest($g($f)) : $g($f);
        if ($m !== '') $meldung = '<p class="' . $klasse . '" role="' . $rolle . '">' . kal_h($m) . '</p>';
    }
    $trotz = in_array($g('trotz'), ['einschieben', 'mehr'], true) ? $g('trotz') : '';
    if ($rel === '/druck') {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        exit(Druck::seite($k, $tag));
    }
    if ($rel === '/terminliste') {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        exit(Druck::fuerPatient($k, $zahl('id'), $g('nur') === '1'));
    }
    // Ohne Tag der nächste Praxistag: Dafür wird heute vorbereitet
    $labortag = Zeit::tag($g('tag')) ?? ($rel === '/laborliste' || $rel === '/laborliste/druck' ? Laborliste::vorgabe($k) : $tag);
    if (in_array($rel, ['/labor', '/laborliste', '/laborliste/druck'], true)) Laborauftrag::abgleichen($k);
    if ($rel === '/laborliste/druck') {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        exit(Laborliste::druck($k, $labortag));
    }
    if ($rel === '/aushang') {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        exit(WartendeAnsicht::aushang($k));
    }
    if ($rel === '/telefonliste/druck') {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        exit(AusfallAnsicht::druck($k));
    }
    if ($rel === '/labor' && (!($t = Termine::eins($k, $zahl('id'))) || !in_array($t['stand'], [...Termine::OFFEN, 'fertig'], true))) $weiter($t ? '/?tag=' . $t['tag'] : '/', '', 'Diesen Termin gibt es nicht mehr.');
    if ($rel === '/verlegen' || $rel === '/angaben') {
        $t = Termine::eins($k, $zahl('id'));
        if (!$t || !in_array($t['stand'], $rel === '/verlegen' ? ['gebucht', 'vorgemerkt'] : Termine::OFFEN, true)) $weiter($t ? '/?tag=' . $t['tag'] . '&id=' . $t['id'] : '/', '', $t ? 'Das geht nicht mehr: Der Termin ist ' . Termine::STAENDE[$t['stand']] . '.' : 'Diesen Termin gibt es nicht mehr.');
    }
    if (in_array($rel, ['/', '/woche', '/jahr'], true)) Ansicht::$tag = Zeit::tag($g('tag')) ?? '';
    TagZeiten::$offen = $g('andere') !== '';
    PersonenAnsicht::$offen = $g('person');
    ArtenListe::$schritt = $g('schritt');
    $inhalt = match ($rel) {
        '/' => TagAnsicht::seite($k, $tag, $zahl('id'), $zahl('nochmal'), $g('sperren'), $g('seite')),
        '/woche' => WocheAnsicht::seite($k, $tag),
        '/jahr' => JahrAnsicht::seite($k, Zeit::tag($g('tag'))),
        '/vergeben' => VergebenAnsicht::vergeben($k, $g('art'), $zahl('beginn'), $trotz, $g('vorgang'), $zahl('bei'), $zahl('anlass'), ['recall' => $g('recall'), 'recall_fuer' => $g('fuer'), 'wunsch' => $g('wunsch')], array_filter(['besuch' => in_array($g('besuch'), ['erst', 'zweit'], true) ? $g('besuch') : '', 'vers' => in_array($g('vers'), ['gesetzlich', 'hzv', 'privat'], true) ? $g('vers') : ''])),
        '/verlegen' => VergebenAnsicht::verlegen($k, $t, $trotz, $zahl('beginn'), $g('bei'), $g('klaerung') === '1' ? $g('seite') : null),
        '/angaben' => VergebenAnsicht::aendern($t),
        '/links' => BuchungAnsicht::links($k),
        '/warteliste' => WartelisteTabelle::seite($k),
        '/zahlen' => WartendeAnsicht::auswertung($g('art')),
        '/ausfall' => AusfallAnsicht::formular($k, $_GET),
        '/telefonliste' => AusfallAnsicht::telefonliste($k, $_GET),
        '/klaeren' => KlaerungAnsicht::seite($k),
        '/labor' => LaborAnsicht::werte($k, $t, $g('seite') === 'laborliste' ? 'laborliste' : ''),
        '/laborliste' => Laborliste::seite($k, $labortag),
        default => EinstAnsicht::seite($k, $g('art'), $g('mehr'), $zahl('zeile'), $g('neu'), $g('wochen')),
    };
    $inhalt = $rueck . $meldung . Ansicht::sicherungshalt($k, $rel) . VergebenAnsicht::patientKopf($rel, $t ?? []) . ($rel === '/' ? Ansicht::zumAnliegen($k, $zahl('id')) : '') . $inhalt;
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo $k->rahmen('Kalender', Ansicht::kopfzeile($rel) . $inhalt, ['kopf' => Ansicht::kopf(), 'roh' => true]);
} catch (Throwable $e) {
    error_log('kalender: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine());      // nie der Text: er könnte Angaben enthalten
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); }
    echo "Gerade nicht möglich. Bitte noch einmal versuchen.\n";
}
