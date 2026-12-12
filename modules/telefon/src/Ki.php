<?php
declare(strict_types=1);
namespace KienzleTelefon;

/**
 * KI-Zusammenfassung eines Anliegens (Wunsch des Nutzers 10.12.2026): auf Knopfdruck am Anliegen geht nur das eigentliche Anliegen
 * (Aufnahme bzw. Text von Medikamenten, Fachrichtung, Grund, Anliegen) an einen KI-Dienst – nie Name, Geburtsdatum, Rückruf- oder
 * Anrufernummer. Anbieter: OpenAI (extern, nur nach bestätigter Datenschutz-Warnung) oder ein KI-Server im Praxisnetz mit
 * OpenAI-kompatibler Schnittstelle (z. B. Ollama, LM Studio, vLLM). Das Ergebnis steht verschlüsselt als Kommentar am Anliegen.
 *
 * Einstellungen in <daten>/ki.json (Schlüssel verschlüsselt mit Zweck „ki“); Inhalte kommen nie ins Protokoll.
 */
final class Ki {
    public const ANBIETER = ['aus' => 'Aus', 'lokal' => 'Eigener KI-Server im Praxisnetz', 'ionos' => 'IONOS AI Model Hub (extern, Rechenzentrum in Deutschland)',
        'openai' => 'OpenAI (extern, USA)'];
    public const TON = ['lokal' => 'Text von Whisper auf diesem Server (Aufnahme bleibt hier)', 'anbieter' => 'Aufnahme an den KI-Dienst schicken (dort umwandeln)'];
    public const OPENAI = 'https://api.openai.com/v1';
    /** OpenAI-kompatible Schnittstelle des IONOS AI Model Hub (docs.ionos.com, Stand 12/2026; Abrechnung je Token, AV-Vertrag mit IONOS nötig). */
    public const IONOS = 'https://openai.inference.de-txl.ionos.com/v1';
    /** Vorschläge; die gültigen Namen zeigt die Modellliste im IONOS-Konto (nicht gegen IONOS geprüft). */
    public const MODELLE_IONOS = ['meta-llama/Llama-3.3-70B-Instruct', 'mistralai/Mistral-Small-24B-Instruct', 'meta-llama/Meta-Llama-3.1-8B-Instruct'];
    public const MODELLE_TEXT = ['gpt-4.1-mini', 'gpt-4.1', 'gpt-4o-mini', 'gpt-5-mini'];
    public const MODELLE_TON = ['gpt-4o-mini-transcribe', 'gpt-4o-transcribe', 'whisper-1'];
    public const MODELLE_LOKAL = ['llama3.1:8b', 'qwen2.5:7b', 'mistral-nemo'];
    /** Felder, die das Anliegen selbst tragen (alles andere – Person, Nummern – geht nie hinaus). */
    public const FELDER = ['medikamente', 'fachrichtung', 'grund', 'anliegen'];
    public const PROMPT = "Sie unterstützen das Team einer Arztpraxis. Fassen Sie das telefonisch aufgesprochene Anliegen in höchstens drei kurzen Sätzen auf Deutsch zusammen.\n"
        . "Nennen Sie die Art (Rezept, Überweisung, Termin, Rückruf oder Sonstiges), bei Rezepten Medikament, Stärke und Packungsgröße, bei Überweisungen die Fachrichtung, "
        . "bei Terminen den Wunschzeitraum, und ob es dringend klingt.\nErfinden Sie nichts; Unklares kennzeichnen Sie mit „unklar“. Nennen Sie keine Namen.";
    public const WARNUNG = 'Bei einem externen Dienst (IONOS, OpenAI oder ein Server außerhalb des Praxisnetzes) verlassen Aufnahmen bzw. Texte des Anliegens die Praxis und werden '
        . 'in einem Rechenzentrum außerhalb Ihrer Kontrolle verarbeitet (bei OpenAI möglicherweise außerhalb der EU). Auch ohne Namen sind darin Gesundheitsdaten (z. B. Medikamente, Beschwerden), und Stimme oder Angaben können eine Person erkennbar machen. '
        . 'Vor dem Einschalten brauchen Sie: einen Vertrag zur Auftragsverarbeitung (Art. 28 DSGVO) mit dem Anbieter samt geeigneter Garantien für Übermittlungen in Drittländer, '
        . 'eine Rechtsgrundlage für Gesundheitsdaten (Art. 9 DSGVO, ggf. Einwilligung) und die Wahrung der ärztlichen Schweigepflicht (§ 203 StGB), einen Eintrag im Verzeichnis der '
        . 'Verarbeitungstätigkeiten, die Information der Patientinnen und Patienten (Datenschutzhinweise) und eine Prüfung, ob eine Datenschutz-Folgenabschätzung nötig ist. '
        . 'Fragen Sie im Zweifel Ihre Datenschutzbeauftragte bzw. Ihren Datenschutzbeauftragten. Ein KI-Server im eigenen Praxisnetz vermeidet die Übermittlung.';
    /** Automatisch an die KI (Wunsch des Nutzers 10.12.2026): neue Anliegen ohne Knopfdruck, Dienst kienzle-telefon-ki (jede Minute). */
    public const AUTOMATISCH = ['' => 'Nein, nur auf Knopfdruck am Anliegen', 'zusammenfassen' => 'Neue Anliegen automatisch zusammenfassen',
        'text' => 'Aufnahmen neuer Anliegen automatisch in Text umwandeln', 'beides' => 'Beides: in Text umwandeln und zusammenfassen'];
    public const AUTO_VERSUCHE = 3;      // je Anliegen und Art; danach nur noch per Knopf
    public const AUTO_PAUSE = 300;       // Sekunden zwischen zwei Versuchen
    public const AUTO_JE_LAUF = 4;       // höchstens so viele Anfragen je Lauf
    public const MAX_PROMPT = 4000;
    public const ZEIT = 50;   // Sekunden je Anfrage; die Seite wartet darauf
    private const MAX_TON = 24 * 1024 * 1024;

    /** @var callable|null Nur Tests: fn(string $url, array $kopf, string|array $koerper): array{0:int,1:string} */
    public static $http = null;

    private static function datei(): string { return Anlage::$data . '/ki.json'; }
    /** Marke für den Dienst kienzle-telefon-ki (ConditionPathExists): nur da, wenn die KI an ist und automatisch gesendet wird. */
    public static function autoMarke(): string { return Anlage::$data . '/ki-auto.an'; }
    private static function autoStand(): string { return Anlage::$data . '/ki-auto.json'; }

    public static function leer(): array {
        return ['anbieter' => 'aus', 'url' => '', 'schluessel' => '', 'modell_text' => 'gpt-4.1-mini', 'modell_ton' => 'gpt-4o-mini-transcribe', 'ton' => 'lokal',
            'prompt' => '', 'bestaetigt' => null, 'automatisch' => '', 'auto_seit' => 0];
    }

    public static function laden(): array {
        $d = json_decode((string)@file_get_contents(self::datei()), true);
        $e = self::leer();
        if (is_array($d)) foreach ($e as $k => $v) if (array_key_exists($k, $d) && ($v === null ? is_array($d[$k]) || $d[$k] === null : gettype($d[$k]) === gettype($v))) $e[$k] = $d[$k];
        return $e;
    }

    public static function an(): bool { $e = self::laden(); return $e['anbieter'] !== 'aus' && (!self::extern($e) || is_array($e['bestaetigt'])); }

    public static function prompt(array $e): string { return trim((string)$e['prompt']) !== '' ? (string)$e['prompt'] : self::PROMPT; }

    /** Basisadresse der Schnittstelle (ohne Schrägstrich am Ende). */
    public static function basis(array $e): string {
        return match ($e['anbieter']) { 'openai' => self::OPENAI, 'ionos' => self::IONOS, default => rtrim((string)$e['url'], '/') };
    }

    /** Verlassen Daten die Praxis? OpenAI immer; ein eigener Server nur, wenn seine Adresse kein privates Netz ist. */
    public static function extern(array $e): bool {
        if (in_array($e['anbieter'], ['openai', 'ionos'], true)) return true;
        if ($e['anbieter'] !== 'lokal') return false;
        $host = (string)parse_url((string)$e['url'], PHP_URL_HOST);
        $host = trim($host, '[]');
        if ($host === 'localhost') return false;
        if (filter_var($host, FILTER_VALIDATE_IP)) return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        // Namen: nur interne Endungen gelten als Praxisnetz
        return !preg_match('/\.(internal|lan|local|home\.arpa|intern)$/i', $host);
    }

    /** Formular speichern. Externe Anbieter nur mit bestätigter Datenschutz-Warnung. Liefert die Meldung. */
    public static function speichern(\KienzleModul $k, array $p): string {
        $alt = self::laden();
        $e = $alt;
        $anbieter = (string)($p['anbieter'] ?? 'aus');
        if (!isset(self::ANBIETER[$anbieter])) throw new \InvalidArgumentException('Bitte einen Anbieter wählen.');
        $e['anbieter'] = $anbieter;
        $e['url'] = trim((string)($p['url'] ?? ''));
        if ($anbieter === 'lokal') {
            $u = parse_url($e['url']);
            if (!is_array($u) || !in_array($u['scheme'] ?? '', ['http', 'https'], true) || ($u['host'] ?? '') === '' || isset($u['user']) || isset($u['query']) || isset($u['fragment']) || strlen($e['url']) > 200)
                throw new \InvalidArgumentException('Adresse des KI-Servers wie http://192.0.2.20:11434/v1 eingeben.');
            if (($u['scheme'] ?? '') === 'http' && self::extern($e)) throw new \InvalidArgumentException('Server außerhalb des Praxisnetzes nur mit https.');
        }
        foreach (['modell_text' => 'Modell für die Zusammenfassung', 'modell_ton' => 'Modell für die Umwandlung in Text'] as $f => $was) {
            $v = trim((string)($p[$f] ?? ''));
            if ($v === '' && $f === 'modell_text' && $anbieter !== 'aus') throw new \InvalidArgumentException($was . ' fehlt.');
            if ($v !== '' && !preg_match('#^[A-Za-z0-9._:/@-]{1,80}$#D', $v)) throw new \InvalidArgumentException($was . ': nur Buchstaben, Ziffern und . _ : / - @.');
            $e[$f] = $v;
        }
        $e['ton'] = isset(self::TON[(string)($p['ton'] ?? '')]) ? (string)$p['ton'] : 'lokal';
        if ($e['ton'] === 'anbieter' && $e['modell_ton'] === '') throw new \InvalidArgumentException('Modell für die Umwandlung in Text fehlt.');
        $prompt = str_replace("\r", '', trim((string)($p['prompt'] ?? '')));
        if (mb_strlen($prompt) > self::MAX_PROMPT) throw new \InvalidArgumentException('Anweisung an die KI: höchstens ' . self::MAX_PROMPT . ' Zeichen.');
        $e['prompt'] = $prompt === self::PROMPT ? '' : $prompt;
        $s = trim((string)($p['schluessel'] ?? ''));
        if (!empty($p['schluessel_entfernen'])) $e['schluessel'] = '';
        elseif ($s !== '') {
            if (!preg_match('/^[A-Za-z0-9_.-]{8,300}$/D', $s)) throw new \InvalidArgumentException('API-Schlüssel: nur Buchstaben, Ziffern und - _ .');
            $e['schluessel'] = $k->verschluesseln($s, 'ki');
        }
        if (in_array($anbieter, ['openai', 'ionos'], true) && $e['schluessel'] === '')
            throw new \InvalidArgumentException('Für ' . ($anbieter === 'ionos' ? 'IONOS bitte den API-Schlüssel (Token aus dem IONOS-Konto)' : 'OpenAI bitte den API-Schlüssel') . ' eingeben.');
        // Datenschutz: externer Dienst nur mit ausdrücklicher Bestätigung; bei Wechsel des Ziels erneut.
        $meldung = 'Gespeichert.';
        if (self::extern($e)) {
            $ziel = self::basis($e);
            if (!is_array($alt['bestaetigt']) || ($alt['bestaetigt']['ziel'] ?? '') !== $ziel) {
                if (empty($p['datenschutz'])) throw new \InvalidArgumentException('Externer KI-Dienst: Bitte zuerst die Datenschutz-Hinweise lesen und bestätigen (Auftragsverarbeitung, Rechtsgrundlage, Schweigepflicht).');
                $e['bestaetigt'] = ['von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => time(), 'ziel' => $ziel];
                $meldung = 'Gespeichert. Ihre Bestätigung der Datenschutz-Hinweise ist mit Name und Zeit vermerkt.';
            }
        } else {
            $e['bestaetigt'] = null;
        }
        $auto = (string)($p['automatisch'] ?? '');
        $e['automatisch'] = isset(self::AUTOMATISCH[$auto]) && $anbieter !== 'aus' ? $auto : '';
        if (in_array($e['automatisch'], ['text', 'beides'], true) && $e['modell_ton'] === '') throw new \InvalidArgumentException('Für das automatische Umwandeln fehlt das Modell für die Umwandlung in Text.');
        // Nur Anliegen ab dem Einschalten gehen automatisch hinaus, nie der Bestand.
        $e['auto_seit'] = $e['automatisch'] === '' ? 0 : ($alt['automatisch'] === '' || (int)$alt['auto_seit'] === 0 ? time() : (int)$alt['auto_seit']);
        $json = json_encode($e, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        Anlage::atomar(self::datei(), $json, 0600);
        self::markeSetzen();
        return $meldung;
    }

    /** Was hinausgeht: je Anliegenfeld Text (lokal umgewandelt) bzw. Aufnahme. Nie Personenfelder. */
    public static function teile(array $v, string $ton): array {
        $d = $v['daten'] ?? [];
        $out = [];
        if ($ton === 'anbieter') {
            foreach (self::aufnahmen($v) as $a) $out[] = ['art' => 'ton'] + $a;
            if ($out) return $out;
        }
        $quellen = [$d];
        foreach ((array)($d['anliegen_liste'] ?? []) as $a) if (is_array($a)) $quellen[] = $a;
        foreach ($quellen as $q) {
            foreach (self::FELDER as $f) {
                $t = is_scalar($q[$f] ?? null) ? trim((string)$q[$f]) : '';
                if ($t !== '') $out[] = ['art' => 'text', 'label' => Vorgaenge::FELDER[$f] ?? $f, 'text' => mb_substr($t, 0, 4000)];
            }
        }
        return $out;
    }

    private static function vorgang(\KienzleModul $k, string $id): array {
        if (!self::an()) throw new \InvalidArgumentException('Die KI ist nicht eingeschaltet (Einstellungen → KI-Zusammenfassung).');
        foreach (['offen', 'erledigt', 'papierkorb'] as $b) {
            foreach (Vorgaenge::liste($k, $b) as $x) if ($x['id'] === $id && !isset($x['fehler'])) return $x;
        }
        throw new \InvalidArgumentException('Anliegen nicht gefunden.');
    }

    /** Aufnahmen des Anliegens, die in Text umgewandelt werden dürfen (nur Anliegenfelder, nie Name, Geburtsdatum oder Nummer). */
    public static function aufnahmen(array $v): array {
        $out = [];
        foreach (Vorgaenge::aufnahmen($v) as $a) {
            if (!in_array($a['feld'], self::FELDER, true)) continue;
            $f = Vorgaenge::tonDatei((string)$v['id'], $a['datei']);
            if ($f !== null && filesize($f) <= self::MAX_TON) $out[] = ['label' => $a['label'], 'datei' => $f];
        }
        return $out;
    }

    /** Knopf „Mit KI in Text umwandeln“ (Wunsch des Nutzers 10.12.2026): Aufnahmen des Anliegens über den KI-Dienst umwandeln, Ergebnis als Kommentar „KI-Text“. */
    public static function inText(\KienzleModul $k, string $id): string {
        $e = self::laden();
        $v = self::vorgang($k, $id);
        if (trim((string)$e['modell_ton']) === '') throw new \InvalidArgumentException('Unter Einstellungen → KI-Zusammenfassung fehlt das Modell für die Umwandlung in Text.');
        $teile = self::aufnahmen($v);
        if (!$teile) throw new \InvalidArgumentException('Zu diesem Anliegen gibt es keine Aufnahme, die umgewandelt werden kann.');
        $schluessel = $e['schluessel'] !== '' ? $k->entschluesseln($e['schluessel'], 'ki') : '';
        $zeilen = [];
        $dateien = [];   // Text je Aufnahme, damit das Anliegen ihn bei der Aufnahme zeigt
        foreach ($teile as $t) {
            $txt = self::umwandeln($e, $schluessel, $t['datei']);
            $dateien[basename($t['datei'])] = mb_substr($txt, 0, 1900);
            $zeilen[] = (count($teile) > 1 ? $t['label'] . ': ' : '') . $txt;
        }
        $text = implode("\n", $zeilen);
        Vorgaenge::kommentieren($k, $id, mb_substr($text !== '' ? $text : '(kein Text erkannt)', 0, 1900), 'kitext', 'KI', $dateien);
        return $text;
    }

    /** Anliegen zusammenfassen und als Kommentar ablegen. Liefert die Zusammenfassung. */
    public static function zusammenfassen(\KienzleModul $k, string $id): string {
        $e = self::laden();
        $v = self::vorgang($k, $id);
        $typ = Vorgaenge::typText($v);
        $teile = self::teile($v, $e['ton']);
        if (!$teile) throw new \InvalidArgumentException('Zu diesem Anliegen gibt es noch keinen Text und keine Aufnahme (Whisper arbeitet vielleicht noch).');
        $schluessel = $e['schluessel'] !== '' ? $k->entschluesseln($e['schluessel'], 'ki') : '';
        $zeilen = ['Art laut Telefonmenü: ' . $typ];
        foreach ($teile as $t) $zeilen[] = $t['label'] . ': ' . ($t['art'] === 'ton' ? self::umwandeln($e, $schluessel, $t['datei']) : $t['text']);
        $antwort = self::chat($e, $schluessel, implode("\n", $zeilen));
        Vorgaenge::kommentieren($k, $id, mb_substr($antwort, 0, 1900), 'ki', 'KI');
        return $antwort;
    }

    private static function kopf(string $schluessel): array {
        return $schluessel !== '' ? ['Authorization: Bearer ' . $schluessel] : [];
    }

    private static function umwandeln(array $e, string $schluessel, string $datei): string {
        [$code, $roh] = self::senden(self::basis($e) . '/audio/transcriptions', self::kopf($schluessel),
            ['file' => new \CURLFile($datei, 'audio/wav', 'anliegen.wav'), 'model' => $e['modell_ton'], 'language' => 'de', 'response_format' => 'json']);
        $d = json_decode($roh, true);
        if ($code !== 200 || !is_string($d['text'] ?? null)) throw new \RuntimeException('Umwandeln in Text fehlgeschlagen (HTTP ' . $code . ')' . self::fehlerText($d));
        return trim($d['text']);
    }

    private static function chat(array $e, string $schluessel, string $text): string {
        if ($e['anbieter'] === 'openai') return self::responses($e, $schluessel, $text);
        $body = json_encode(['model' => $e['modell_text'], 'messages' => [['role' => 'system', 'content' => self::prompt($e)], ['role' => 'user', 'content' => $text]]], JSON_UNESCAPED_UNICODE);
        [$code, $roh] = self::senden(self::basis($e) . '/chat/completions', [...self::kopf($schluessel), 'Content-Type: application/json'], (string)$body);
        $d = json_decode($roh, true);
        $t = $d['choices'][0]['message']['content'] ?? null;
        if ($code !== 200 || !is_string($t) || trim($t) === '') throw new \RuntimeException('Die KI hat nicht geantwortet (HTTP ' . $code . ')' . self::fehlerText($d));
        return trim($t);
    }

    /**
     * OpenAI über die Schnittstelle „Responses“ (/v1/responses; Chat completions lehnte OpenAI beim Nutzer mit „Missing scopes: model.request“ ab).
     * store=false: OpenAI soll die Antwort nicht für spätere Abrufe aufheben. IONOS und eigene Server kennen nur Chat completions.
     */
    private static function responses(array $e, string $schluessel, string $text): string {
        $body = json_encode(['model' => $e['modell_text'], 'instructions' => self::prompt($e), 'input' => $text, 'store' => false], JSON_UNESCAPED_UNICODE);
        [$code, $roh] = self::senden(self::basis($e) . '/responses', [...self::kopf($schluessel), 'Content-Type: application/json'], (string)$body);
        $d = json_decode($roh, true);
        $t = self::antwortText($d);
        if ($code !== 200 || trim($t) === '') throw new \RuntimeException('Die KI hat nicht geantwortet (HTTP ' . $code . ')' . self::fehlerText($d));
        return trim($t);
    }

    /** Text einer Antwort von /v1/responses: Teile „output_text“ der Nachrichten in „output“ (das Feld output_text gibt es nur in den Bibliotheken von OpenAI). */
    public static function antwortText(mixed $d): string {
        if (!is_array($d)) return '';
        if (is_string($d['output_text'] ?? null)) return $d['output_text'];
        $teile = [];
        foreach ((array)($d['output'] ?? []) as $o) {
            if (!is_array($o) || ($o['type'] ?? '') !== 'message') continue;
            foreach ((array)($o['content'] ?? []) as $c) if (is_array($c) && ($c['type'] ?? '') === 'output_text' && is_string($c['text'] ?? null)) $teile[] = $c['text'];
        }
        return implode("\n", $teile);
    }

    /** Marke für den Dienst anlegen bzw. entfernen (nach dem Speichern und bei jedem Lauf). */
    public static function markeSetzen(): void {
        $e = self::laden();
        $soll = self::an() && $e['automatisch'] !== '';
        if ($soll && !is_file(self::autoMarke())) Anlage::atomar(self::autoMarke(), "an\n", 0600);
        if (!$soll && is_file(self::autoMarke())) @unlink(self::autoMarke());
    }

    /**
     * Dienst kienzle-telefon-ki (jede Minute): neue Anliegen seit dem Einschalten automatisch umwandeln bzw. zusammenfassen.
     * Je Anliegen und Art höchstens AUTO_VERSUCHE Versuche im Abstand von AUTO_PAUSE; Fehler nur als Zahl ins Protokoll, nie Inhalte.
     * Liefert [erledigt, fehlgeschlagen].
     */
    public static function automatisch(\KienzleModul $k, ?int $jetzt = null): array {
        $jetzt ??= time();
        self::markeSetzen();
        $e = self::laden();
        if (!self::an() || $e['automatisch'] === '') return [0, 0];
        $arten = match ($e['automatisch']) { 'text' => ['kitext'], 'zusammenfassen' => ['ki'], default => ['kitext', 'ki'] };
        $stand = json_decode((string)@file_get_contents(self::autoStand()), true);
        $stand = is_array($stand) ? array_filter($stand, fn($x) => is_array($x) && (int)($x['t'] ?? 0) > $jetzt - 14 * 86400) : [];
        $ok = $fehler = 0;
        // Erst sammeln, was ansteht, dann höchstens AUTO_JE_LAUF davon bearbeiten: so weiß das Modul Dokumente, ob hier noch etwas wartet.
        $todo = [];
        foreach (Vorgaenge::liste($k, 'offen') as $v) {
            if (isset($v['fehler']) || ($v['typ'] ?? '') === 'kienzlefon_error') continue;
            $zeit = strtotime((string)$v['zeit']) ?: (int)$v['geaendert'];
            if ($zeit < (int)$e['auto_seit']) continue;
            $vorhanden = array_column(array_filter($v['kommentare'], 'is_array'), 'art');
            foreach ($arten as $art) {
                $schl = $art . ':' . $v['id'];
                if (in_array($art, $vorhanden, true)) continue;
                $s = $stand[$schl] ?? ['n' => 0, 't' => 0];
                if ($s['n'] >= self::AUTO_VERSUCHE || ($s['n'] > 0 && $jetzt - (int)$s['t'] < self::AUTO_PAUSE)) continue;
                if ($art === 'kitext' && (!self::aufnahmen($v) || trim((string)$e['modell_ton']) === '')) continue;   // ohne Aufnahme nichts umzuwandeln
                if ($art === 'ki' && !self::teile($v, $e['ton'])) continue;   // Whisper arbeitet noch
                $todo[] = [$art, $v['id'], $schl, $s];
            }
        }
        self::vorrangMelden($e, count($todo), $jetzt);
        foreach (array_slice($todo, 0, self::AUTO_JE_LAUF) as $i => [$art, $id, $schl, $s]) {
            try {
                $art === 'kitext' ? self::inText($k, $id) : self::zusammenfassen($k, $id);
                unset($stand[$schl]);
                $ok++;
            } catch (\Throwable) {
                $stand[$schl] = ['n' => (int)$s['n'] + 1, 't' => $jetzt];
                $fehler++;
            }
        }
        self::vorrangMelden($e, max(0, count($todo) - self::AUTO_JE_LAUF), $jetzt);
        Anlage::atomar(self::autoStand(), json_encode($stand) . "\n", 0600);
        return [$ok, $fehler];
    }

    /** Austauschordner mit dem Modul Dokumente; gibt es nur, wenn beide Module installiert sind. */
    public static string $dokumente = '/var/spool/kienzle/austausch/dokumente_telefon';

    /**
     * Dem Modul Dokumente sagen, wie viele Anliegen hier noch auf die KI warten ({"offen": n, "zeit": t}, nur Zahlen): Bei einem KI-Server
     * im Praxisnetz lässt es dem Telefon dann den Vortritt (docs/MODUL-SCHNITTSTELLE.md). Ohne das Modul oder mit externem Dienst geschieht nichts.
     */
    public static function vorrangMelden(array $e, int $offen, int $jetzt): void {
        if (($e['anbieter'] ?? '') !== 'lokal' || !@is_dir(self::$dokumente)) return;
        $f = self::$dokumente . '/ki-telefon.json';
        if (@file_put_contents($f . '.neu', json_encode(['offen' => $offen, 'zeit' => $jetzt]) . "\n") === false) return;
        @chmod($f . '.neu', 0660);
        @rename($f . '.neu', $f);
    }

    /** Fehlermeldung der Schnittstelle (ohne Inhalte des Anliegens; die stehen dort nie). */
    private static function fehlerText(mixed $d): string {
        $m = is_array($d) ? ($d['error']['message'] ?? $d['error'] ?? '') : '';
        return is_string($m) && $m !== '' ? ': ' . mb_substr(preg_replace('/\s+/', ' ', $m) ?? '', 0, 200) : '.';
    }

    /** @return array{0:int,1:string} */
    private static function senden(string $url, array $kopf, string|array $koerper): array {
        if (self::$http !== null) return (self::$http)($url, $kopf, $koerper);
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper, CURLOPT_HTTPHEADER => $kopf, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::ZEIT, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_USERAGENT => 'Praxisherz-Telefon/1', CURLOPT_SSL_VERIFYPEER => true]);
        $roh = curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $fehler = curl_error($c);
        curl_close($c);
        if ($roh === false) throw new \RuntimeException('KI-Dienst nicht erreichbar: ' . mb_substr($fehler, 0, 150));
        return [$code, mb_substr((string)$roh, 0, 1_000_000)];
    }
}
