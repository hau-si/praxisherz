<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Termine online (Akuttermin, weitere Terminarten, Terminlinks): Bote zwischen dem Modul Kalender und dem Plugin (docs/MODUL-SCHNITTSTELLE.md, „Akuttermin online“). Dieses Modul
 * entscheidet nichts und hebt nichts auf: Es bringt soll.json zur Homepage und legt Buchungen und Absagen, nur im Speicher geöffnet und gleich wieder für den Kalender versiegelt, in den Austauschordner.
 * Reihenfolge je Lauf: Eingänge ablegen, dann ist.json, dann erst quittiert der Kalender. So geht bei keinem Abbruch etwas verloren; Doppeltes erkennt der Kalender.
 */
final class Termine {
    public static string $austausch = '/var/spool/praxisherz/austausch/homepage_kalender';
    public const ROUTE = '/?rest_route=/praxisherz/v1/termine';
    private const INFO = 'praxisherz-termin-v1';
    private const INFO2 = 'praxisherz-termin-v2';
    /** So lange gilt ein Angebot auf der Homepage ohne neuen Lauf. */
    private const GILT = 900;
    /** Ohne Lebenszeichen des Kalenders (Sekunden) steht dort nichts mehr. */
    private const STILL = 600;
    private const ALLE = 20;
    /** So viele Bytes darf eine Übertragung haben; das Plugin nimmt 256 KB an. */
    private const GROSS = 250000;
    /** Pausen nach Fehlern (Sekunden); eine neue Fassung geht trotzdem sofort hinaus. */
    private const PAUSEN = [5, 10, 20, 60];

    private static function lesen(string $name): ?array {
        $f = self::$austausch . '/' . $name;
        clearstatcache(true, $f);
        $d = @is_file($f) && !is_link($f) ? json_decode((string)@file_get_contents($f, false, null, 0, 1 << 20), true) : null;
        return is_array($d) ? $d : null;
    }

    /** Was der Kalender anbietet, oder null (Modul fehlt, Online aus). */
    public static function soll(): ?array { $d = self::lesen('soll.json'); return ($d['format'] ?? null) === 1 && is_int($d['folge'] ?? null) && is_int($d['zeit'] ?? null) ? $d : null; }
    public static function ist(): array { return self::lesen('ist.json') ?? []; }

    /** Marke für systemd (praxisherz-homepage-termine.path): da, solange der Kalender etwas anbietet. */
    public static function marke(): void {
        $f = Speicher::$data . '/termine.an';
        if (self::soll() && Homepage::eingerichtet()) { if (!is_file($f)) @touch($f); } else @unlink($f);
    }

    /** Dienst praxisherz-homepage-termine: sieht jede halbe Sekunde nach, überträgt eine neue Fassung sofort und sonst alle 20 Sekunden. */
    public static function dienst(\PraxisherzModul $k, int $sekunden = 3600): void {
        $ende = time() + $sekunden; $folge = 0; $naechster = 0; $fehler = 0; $gemeldet = '';
        while (time() < $ende) {
            $s = self::soll();
            if (!$s || !Homepage::eingerichtet()) { self::marke(); return; }
            if ($s['folge'] !== $folge || time() >= $naechster) {
                $folge = $s['folge'];
                try { $a = self::lauf($k); }
                catch (\Throwable $e) { error_log('homepage termine: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); $a = ['ok' => false, 'meldung' => 'Störung', 'neu' => 0, 'mehr' => false];
                    self::stoerung(); }
                $fehler = $a['ok'] ? 0 : $fehler + 1;
                $naechster = $a['mehr'] ? 0 : time() + ($a['ok'] ? self::ALLE : self::PAUSEN[min($fehler, count(self::PAUSEN)) - 1]);
                if ($a['neu']) echo 'Akuttermine: ' . $a['neu'] . " abgeholt\n";
                if ($a['meldung'] !== $gemeldet) { $gemeldet = $a['meldung']; if ($gemeldet !== '') echo 'Akuttermine: ' . $gemeldet . "\n"; }
            }
            usleep(500000);
        }
    }

    /** Der Kalender soll nicht der Homepage die Schuld geben, wenn es an diesem Server liegt. */
    public static function stoerung(): void { try { self::ablegen('ist.json', ['ok' => false, 'meldung' => 'Der Grund liegt auf dem Praxisserver: Eine Buchung ließ sich dort nicht speichern. Bitte einem Admin sagen.'] + self::ist()); } catch (\Throwable) { } }

    /** Ein Lauf: Angebot übertragen, Eingänge ablegen, Ergebnis für den Kalender schreiben. @return array{ok:bool, meldung:string, neu:int, mehr:bool} */
    public static function lauf(\PraxisherzModul $k): array {
        $s = self::soll();
        if (!$s) return ['ok' => false, 'meldung' => '', 'neu' => 0, 'mehr' => false];
        $still = time() - $s['zeit'] > self::STILL;
        $paar = Anfragen::schluessel($k, 'termin');
        try { $geheim = $k->entschluesseln($paar['geheim'], 'termin'); }
        catch (\Throwable) {      // ohne Schlüssel keine Buchung lesbar: auch nichts anbieten, das Angebot dort läuft aus
            $m = 'Der Schlüssel für die Online-Buchung ist nicht lesbar.';
            self::ablegen('ist.json', ['ok' => false, 'meldung' => $m] + self::ist());
            return ['ok' => false, 'meldung' => $m, 'neu' => 0, 'mehr' => false];
        }
        $versatz = Homepage::versatz();
        $gemerkt = json_decode(Speicher::wert('termin_stand'), true) ?: [];
        // Immer größer als zuletzt, aber nie mehr als einen Tag voraus: Ging die Uhr einmal weit vor, nähme das Plugin sonst nichts mehr an
        $uhr = (int)(microtime(true) * 1000) + $versatz * 1000;
        $zuletzt = (int)($gemerkt['lauf'] ?? 0);
        $gemerkt['lauf'] = $lauf = max($uhr, min((int)($gemerkt['lauf'] ?? 0) + 1, $uhr + 86000 * 1000));
        $folge = max($s['folge'], (int)($gemerkt['folge'] ?? 0));                       // nie zurück: Der Kalender zieht über folge_dort nach
        // Nach der Uhr ist jeder Lauf von selbst größer; vor dem Senden merken muss man ihn nur, wenn die Uhr zurückliegt
        $alt = $gemerkt;
        if ($lauf !== $uhr) Speicher::setzen('termin_stand', (string)json_encode($gemerkt));
        $buchen = !$still && ($s['buchen'] ?? null) === true;
        // Geht die Uhr des Webspaces nach, endete die Frist dort zu spät: früher enden lassen
        $rechtzeitig = static function (array $l) use ($versatz): array {
            $o = [];
            foreach ($l as $a) if ((int)$a['bis'] > time()) $o[] = ['bis' => (int)$a['bis'] + min(0, $versatz)] + $a;
            return $o;
        };
        $angebot = $buchen ? $rechtzeitig((array)($s['angebot'] ?? [])) : [];
        // Weitere Terminarten und Terminlinks nur, wenn der Kalender welche schickt; ohne sie bleibt die Übertragung wie bei älteren Fassungen
        $weitere = [];
        if (is_array($s['links'] ?? null)) $weitere['links'] = $rechtzeitig($s['links']);
        if (is_array($s['arten'] ?? null)) $weitere = ['arten' => self::kuerzen(array_map(static fn(array $a): array => ['angebot' => $buchen ? $rechtzeitig((array)($a['angebot'] ?? [])) : []] + $a, $s['arten']),
            self::GROSS - strlen((string)json_encode([$angebot, $weitere, $s['texte'] ?? [], $s['quittung'] ?? [], $s['frei'] ?? [], $paar['oeffentlich']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))] + $weitere;
        [$code, $j, $meldung] = Homepage::roh($k, self::ROUTE, ['format' => 1, 'lauf' => $lauf, 'folge' => $folge, 'gilt' => self::GILT, 'buchen' => $buchen, 'zeigen' => ($s['zeigen'] ?? null) === true, 'schluessel' => $paar['oeffentlich'],
            'angebot' => $angebot, 'texte' => $s['texte'] ?? [], 'quittung' => $s['quittung'] ?? [], 'frei' => $s['frei'] ?? []] + $weitere, 4, 10);
        $grund = is_string($j['grund'] ?? null) ? $j['grund'] : '';
        $ok = $code === 200 && ($j['ok'] ?? null) === true && ($j['lauf'] ?? null) === $lauf && is_array($j['buchungen'] ?? null) && is_array($j['pakete'] ?? null);
        $ist = self::ist();
        $neu = 0;
        if ($ok) {
            foreach ($j['pakete'] as $p) $neu += (int)self::eingang($p, $geheim, $s);
            if ((int)($j['vorher'] ?? 0) < (int)($gemerkt['folge'] ?? 0)) $ist['zurueckgesetzt'] = $lauf;      // dort fehlte, was schon bestätigt war: alter Stand des Webspaces
            $gemerkt = ['lauf' => $lauf, 'folge' => $folge];
            // Eine Fassung ist nur bestätigt, wenn genau ihr Angebot dort steht
            $ist = ['zeit' => time(), 'folge' => $still ? (int)($ist['folge'] ?? 0) : $s['folge'], 'folge_dort' => $folge, 'gilt_bis' => time() + self::GILT, 'buchungen' => $j['buchungen'], 'tabellen' => true, 'plugin' => (string)($j['plugin'] ?? '')] + $ist;
            $meldung = '';
        } else {
            if ($grund === 'alt') { $gemerkt['lauf'] = max((int)($gemerkt['lauf'] ?? 0), (int)($j['lauf'] ?? 0)); $ist['folge_dort'] = max((int)($ist['folge_dort'] ?? 0), (int)($j['folge'] ?? 0)); $gemerkt['folge'] = $ist['folge_dort']; }
            if ($grund === 'tabellen') { $ist['tabellen'] = false; if ((int)($gemerkt['folge'] ?? 0) > 0) { $ist['zurueckgesetzt'] = $lauf; $gemerkt['folge'] = 0; } }
            if ($grund === 'signatur' && abs(time() - (int)Speicher::wert('schluessel_versuch', '0')) >= self::GILT) { Speicher::setzen('schluessel_versuch', (string)time()); Homepage::uebertragen($k); }
            if ($code === 404) $ist['plugin'] = (string)(Homepage::pluginStand()['version'] ?? '0.0.0');
            $meldung = match (true) {
                $code === 404 => 'Das Plugin auf der Homepage ist noch nicht aktualisiert.',
                $grund === 'signatur' => 'Das Plugin kennt den Signaturschlüssel noch nicht oder kann ihn nicht prüfen.',
                $grund === 'tabellen' => 'Der Webspace kann keine Termine annehmen: Die Datenbank braucht InnoDB-Tabellen.',
                $grund === 'alt' => 'Der Stand auf der Homepage ist neuer. Praxisherz gleicht ab.',
                $code === 503 => 'Die Datenbank der Homepage antwortet nicht.',
                $grund === 'format' => 'Die Homepage hat das Angebot nicht angenommen.',
                $code === 200 => 'Die Homepage hat unerwartet geantwortet.',
                default => $meldung,
            };
        }
        // Zusammen mit dem Kalender gelesen: ohne Patienten, nur Kennungen
        $ist = ['ok' => $ok, 'meldung' => mb_substr($meldung, 0, 300), 'lauf' => $lauf, 'signatur' => is_string($j['signatur'] ?? null) ? $j['signatur'] : ($ist['signatur'] ?? ''), 'adresse' => Homepage::adresse()] + $ist + ['zeit' => 0, 'folge' => 0, 'folge_dort' => 0, 'gilt_bis' => 0, 'buchungen' => [], 'tabellen' => false, 'plugin' => '', 'zurueckgesetzt' => 0];
        self::ablegen('ist.json', $ist);
        if ($gemerkt !== $alt || $lauf !== $uhr || $lauf - $zuletzt >= 300000) Speicher::setzen('termin_stand', (string)json_encode($gemerkt));
        return ['ok' => $ok, 'meldung' => $meldung, 'neu' => $neu, 'mehr' => $ok && ($j['mehr'] ?? false) === true && $neu > 0];
    }

    /** Zu viel für eine Übertragung: die spätesten Zeiten weiterer Terminarten weglassen, nie die des Akuttermins. Sonst nähme die Homepage gar nichts mehr an. */
    private static function kuerzen(array $arten, int $platz): array {
        $gross = static fn(mixed $x): int => strlen((string)json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) + 1;
        $zuviel = $gross($arten) - $platz;
        while ($zuviel > 0) {
            $letzte = null;
            foreach ($arten as $i => $a) if ($a['angebot'] && ($letzte === null || max(array_column($a['angebot'], 'beginn')) > max(array_column($arten[$letzte]['angebot'], 'beginn')))) $letzte = $i;
            if ($letzte === null) break;
            $beginn = array_column($arten[$letzte]['angebot'], 'beginn');
            $weg = array_search(max($beginn), $beginn, true);
            $zuviel -= $gross($arten[$letzte]['angebot'][$weg]);
            array_splice($arten[$letzte]['angebot'], $weg, 1);
        }
        return $arten;
    }

    /** Ein Paket öffnen und für den Kalender versiegeln; unlesbare gehen ohne Inhalt weiter, damit die Zeit nicht verloren geht. @return bool neu abgelegt */
    private static function eingang(mixed $p, string $geheim, array $s): bool {
        if (!is_array($p) || !is_string($p['buchung'] ?? null) || !preg_match('/^[0-9a-f]{32}$/D', $p['buchung']) || in_array($p['buchung'], (array)($s['quittung'] ?? []), true)) return false;
        $name = 'eingang/' . $p['buchung'] . '.json';
        clearstatcache(true, self::$austausch . '/' . $name);
        if (is_file(self::$austausch . '/' . $name)) return false;
        $dienst = base64_decode((string)($s['dienst'] ?? ''), true);
        if ($dienst === false || strlen($dienst) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) return false;      // Kalender noch nicht bereit: beim nächsten Lauf
        $daten = '';
        try { $daten = base64_encode(sodium_crypto_box_seal((string)json_encode(Anfragen::entschluesseln($p, $geheim, self::INFO, self::INFO2), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $dienst)); }
        catch (\InvalidArgumentException | \JsonException) { /* beschädigt: ohne Inhalt weitergeben */ }
        catch (\Throwable $e) { error_log('homepage termine: Öffnen ' . get_class($e)); return false; }      // vorübergehend (zum Beispiel ML-KEM): Das Paket bleibt dort und kommt wieder
        self::ablegen($name, ['format' => 1, 'buchung' => $p['buchung'], 'platz' => is_string($p['platz'] ?? null) ? $p['platz'] : '', 'eingang' => (int)($p['eingang'] ?? 0), 'lesbar' => $daten !== '', 'daten' => $daten]);
        return true;
    }

    private static function ablegen(string $name, array $d): void {
        $ziel = self::$austausch . '/' . $name;
        $alt = umask(0007);
        try {
            if (!is_dir(dirname($ziel))) @mkdir(dirname($ziel), 0770);      // nie 02770: RestrictSUIDSGID im Dienst verbietet das Setgid-Bit; die Rechte beider Module erbt der Ordner
            $text = (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (@file_put_contents($ziel . '.neu', $text) !== strlen($text) || !@chmod($ziel . '.neu', 0660) || !@rename($ziel . '.neu', $ziel)) throw new \RuntimeException('Austauschordner nicht beschreibbar.');
        } finally { umask($alt); }
    }

    // ---- Anzeige ----------------------------------------------------------------------------------------------------

    /** Ab dieser Fassung kennt das Plugin den Akuttermin und die Direktlinks. */
    public const PLUGIN_AB = '0.16.0';
    /** Ab dieser Fassung kennt es weitere Terminarten, Terminlinks und ?anfrage=termin. */
    public const PLUGIN_ARTEN = '0.19.0';

    /** Ab dieser Fassung gibt es die Kachel „Ich bin neu in der Praxis“, ?anfrage=neu und die Fragen nach Versicherung und Besuch im Quartal. */
    public const PLUGIN_NEU = '0.22.0';

    /** Kachel „Ich bin akut krank“ auf der Homepage? Auch angehalten; der erste Lauf muss angekommen sein. */
    public static function sichtbar(): bool { return (self::soll()['zeigen'] ?? null) === true && (int)(self::ist()['zeit'] ?? 0) > 0; }

    /** Terminart für neue Patienten, wie sie auf der Homepage heißt; '' = keine oder das Plugin kennt sie noch nicht */
    public static function neu(): string {
        if (!self::arten() || version_compare((string)(self::ist()['plugin'] ?? ''), self::PLUGIN_NEU, '<')) return '';
        foreach ((array)(self::soll()['arten'] ?? []) as $a) if (is_array($a) && ($a['alle'] ?? null) === true && ($a['neu'] ?? null) === true) return (string)$a['name'];
        return '';
    }

    /** Terminarten „für alle“, wie sie auf der Homepage heißen; [] = keine Kachel „Termin buchen“. @return list<string> */
    public static function arten(): array {
        $s = self::soll();
        if (!$s || (int)(self::ist()['zeit'] ?? 0) <= 0 || version_compare((string)(self::ist()['plugin'] ?? ''), self::PLUGIN_ARTEN, '<')) return [];
        return array_values(array_filter(array_map(static fn(mixed $a): string => is_array($a) && ($a['alle'] ?? null) === true && is_string($a['name'] ?? null) ? $a['name'] : '', (array)($s['arten'] ?? []))));
    }

    /** Zeile unter Einstellungen → Online-Anfrage. @return array{art:string, text:string} art = aus | ok | warn */
    public static function zustand(): array {
        $s = self::soll();
        if (!$s) return ['art' => 'aus', 'text' => 'Nicht eingeschaltet.'];
        $i = self::ist();
        $arten = is_array($s['arten'] ?? null) ? $s['arten'] : [];
        // Nichts ist buchbar, der Kalender braucht den Weg nur für Absagen über den Link in seinen Termin-SMS
        if (($s['zeigen'] ?? null) !== true && !$arten) return ['art' => 'aus', 'text' => 'Nicht eingeschaltet.' . (($i['ok'] ?? null) === true && time() - max((int)$i['zeit'], 0) <= 180 ? ' Absagen über den Link in den Termin-SMS kommen an.' : '')];
        $kontakt = (int)($i['zeit'] ?? 0) > 0 ? ' Letzter Kontakt ' . date(date('Y-m-d', (int)$i['zeit']) === date('Y-m-d') ? 'H:i' : 'd.m. H:i', (int)$i['zeit']) . ' Uhr.' : '';
        if (time() - $s['zeit'] > self::STILL) return ['art' => 'warn', 'text' => 'Der Kalender meldet sich nicht. Auf der Homepage ist nichts buchbar.'];
        if (!$i) return ['art' => 'warn', 'text' => 'Wird eingerichtet. Das dauert etwa eine Minute.'];
        if (($i['ok'] ?? null) !== true || time() - (int)$i['zeit'] > 180) return ['art' => 'warn', 'text' => ((string)($i['meldung'] ?? '') ?: 'Die Homepage antwortet nicht.') . $kontakt];
        $n = count((array)($s['angebot'] ?? [])) + array_sum(array_map(static fn(mixed $a): int => count((array)($a['angebot'] ?? [])), $arten));
        return ['art' => 'ok', 'text' => (($s['buchen'] ?? null) === true ? ($n === 1 ? 'Eine Zeit angeboten.' : $n . ' Zeiten angeboten.') : 'Im Kalender angehalten.') . $kontakt];
    }
}
