<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Telefon ausgefallen (Wunsch des Nutzers 24.12.2026): Anlage läuft nicht, Leitung beim Anbieter abgemeldet oder ein Programmteil steht. Dann steht auf der Startseite
 * unter „Jetzt wichtig“ für alle mit Zugang zum Telefon ein roter Punkt mit einem Satz, was zu tun ist; der Admin bekommt den direkten Link.
 *
 * Kein Fehlalarm: Gemeldet wird erst nach AB Sekunden Dauer (Neustart und Update sind vorher vorbei), nie ohne eingerichtete Leitung und nie nach einem einzelnen
 * Fehlgriff. Gemerkt wird der Beginn je Störung in stoerung.json; liegt die letzte Prüfung lange zurück (Server war aus), zählt die Dauer neu.
 */
final class Stoerung {
    public const AB = 120;
    /** Ohne Prüfung in dieser Zeit ist unbekannt, was dazwischen war: die Dauer beginnt neu. */
    private const LUECKE = 300;

    private static function datei(): string { return Anlage::$data . '/stoerung.json'; }

    /** Was gerade fehlt: Art → Kennung der Leitung bzw. ''. Leer ohne eingerichtete Leitung. @return array<string, true> */
    private static function jetzt(array $cfg, array $status): array {
        $leitungen = array_filter((array)($cfg['leitungen'] ?? []), static fn($l) => is_array($l));
        if (!$leitungen) return [];
        if (($status['laeuft'] ?? false) !== true) return ['anlage' => true];
        $o = [];
        // Leitungen über „andere“ Anbieter melden sich nicht unbedingt an (wie in Ansicht::stoerungen)
        foreach ($leitungen as $l) if (($l['anbieter'] ?? '') !== 'andere' && ($status['leitungen'][$l['id']] ?? '') !== 'Registered') $o['leitung:' . $l['id']] = true;
        return $o;
    }

    /** Prüfen und den Beginn merken (Minutendienst und /hinweise). @return array<string, int> Störung → Beginn, nur die mit mindestens AB Sekunden Dauer */
    public static function pruefen(array $cfg, array $status, ?int $jetzt = null): array {
        $jetzt ??= time();
        $ist = self::jetzt($cfg, $status);
        $d = json_decode((string)@file_get_contents(self::datei()), true);
        $seit = is_array($d['seit'] ?? null) && $jetzt - (int)($d['zeit'] ?? 0) <= self::LUECKE ? array_filter($d['seit'], 'is_int') : [];
        $neu = [];
        foreach ($ist as $art => $_) $neu[$art] = min($jetzt, $seit[$art] ?? $jetzt);
        if ($neu || is_file(self::datei())) {
            try {
                if ($neu) { if ($neu !== $seit || $jetzt - (int)($d['zeit'] ?? 0) >= 30) Anlage::atomar(self::datei(), (string)json_encode(['zeit' => $jetzt, 'seit' => $neu]), 0600); }
                else @unlink(self::datei());
            } catch (\Throwable) { /* nächste Prüfung */ }
        }
        return array_filter($neu, static fn($t) => $jetzt - $t >= self::AB);
    }

    /** Von diesen Störungen nur die, bei denen kein Anruf mehr ankommt (nicht: reine Faxleitung). */
    private static function ohneAnrufe(array $cfg, array $alle): array {
        $ein = array_filter([(string)($cfg['telefon']['leitung_ein'] ?? ''), (string)($cfg['telefon']['leitung_aus'] ?? '')]);
        return array_filter($alle, static fn(string $art): bool => $art === 'anlage' || $ein === [] || in_array(substr($art, 8), $ein, true), ARRAY_FILTER_USE_KEY);
    }

    /** Ist das Telefon für Anrufer gerade ausgefallen? Dann bucht auch niemand über das Telefonmenü (Akut::melden). */
    public static function ausgefallen(array $cfg, array $status, ?int $jetzt = null): bool { return self::ohneAnrufe($cfg, self::pruefen($cfg, $status, $jetzt)) !== []; }

    /** Zeilen für die Startseite. $admin: mit Link zum Beheben, sonst „Bitte den Admin rufen.“ */
    public static function hinweise(array $cfg, array $status, bool $admin, string $base, ?int $jetzt = null, ?\PraxisherzModul $k = null): array {
        $o = [];
        $alle = self::pruefen($cfg, $status, $jetzt);
        $titel = array_column((array)($cfg['leitungen'] ?? []), 'name', 'id');
        $ein = array_filter([(string)($cfg['telefon']['leitung_ein'] ?? ''), (string)($cfg['telefon']['leitung_aus'] ?? '')]);
        $nurFax = static fn(string $id): bool => $ein !== [] && !in_array($id, $ein, true);
        // Anrufe kommen nicht an: vor allen übrigen roten Zeilen der Startseite („vorrang“), sonst stünde es je nach Reihenfolge der Module ganz unten.
        $zeile = static fn(string $was, int $seit, string $text, string $ziel, bool $vorrang = true): array => ($vorrang ? ['vorrang' => true] : []) + ['titel' => $was, 'text' => ($admin ? $text : 'Bitte den Admin rufen.') . ' Gestört ' . Vorgaenge::seitText($seit) . '.', 'marke' => 'gestört', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . ($admin ? $ziel : '/')];
        if (isset($alle['anlage'])) $o[] = $zeile('Telefon ausgefallen: Die Praxis ist nicht erreichbar', $alle['anlage'], 'Die Telefonanlage läuft nicht. Bitte ansehen und neu starten.', '/anlage');
        foreach ($alle as $art => $seit) {
            if (!str_starts_with($art, 'leitung:') || count($o) >= 3) continue;
            $id = substr($art, 8);
            $name = trim((string)($titel[$id] ?? ''));
            $o[] = $zeile($nurFax($id) ? 'Leitung' . ($name !== '' ? ' „' . $name . '“' : '') . ' ist nicht angemeldet' : 'Telefonleitung' . ($name !== '' && count($titel) > 1 ? ' „' . $name . '“' : '') . ' ausgefallen: Anrufe kommen nicht an', $seit,
                Anlage::anmeldeText((string)($status['gruende'][$id] ?? '')), '/einstellungen?b=leitungen&leitung=' . rawurlencode($id), !$nurFax($id));
        }
        // Programmteil steht: Aufnahmen werden nicht mehr in Text umgewandelt (Anrufe kommen weiter an)
        if (($steht = Vorgaenge::umwandlungSteht()) > 0) $o[] = ['titel' => 'Umwandlung der Aufnahmen steht ' . Vorgaenge::seitText($steht), 'text' => 'Anrufe kommen weiter an. Bitte Aufnahmen anhören.' . ($admin ? '' : ' Bitte den Admin rufen.'), 'marke' => 'gestört', 'stufe' => 'err', 'zahl' => 0, 'link' => $base . ($admin ? '/einstellungen?b=aufnahme' : '/')];
        // Die gewünschte Nachricht zum Ausfall ging nicht hinaus: sonst verlässt sich der Admin auf sie
        if ($admin && $k !== null && self::einstellung()['an'] && ($f = array_filter(self::letzte($k), static fn(array $n): bool => $n['stand'] === 'fehler')))
            $o[] = ['titel' => 'Ausfall melden: ' . (count($f) > 1 ? 'E-Mail und SMS gehen' : (isset($f['mail']) ? 'E-Mail geht' : 'SMS geht')) . ' nicht hinaus', 'text' => 'Bitte unter „Ausfall melden“ nachsehen und danach eine Probe schicken.', 'marke' => 'prüfen', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/einstellungen?b=ausfall'];
        return $o;
    }

    /** Ab dieser Dauer hilft der Minutendienst einer verschlüsselten Leitung nach, danach höchstens im Abstand NACHHELFEN_PAUSE. */
    private const NACHHELFEN_AB = 180;
    private const NACHHELFEN_PAUSE = 1800;

    /**
     * Dienst jede Minute: Alle Leitungen melden sich von selbst wieder an (lib/anlage.py ANMELDEN). Nur eine verschlüsselte kann an ihrer alten Verbindung hängen,
     * etwa nach neuer Internetadresse; dann startet die Anlage neu, wenn gerade niemand spricht. true = Neustart angestoßen.
     */
    public static function nachhelfen(array $cfg, array $status, ?int $jetzt = null): bool {
        $jetzt ??= time();
        $merker = Anlage::fluechtig() . '/leitung-neustart';
        if ($jetzt - (int)@file_get_contents($merker) < self::NACHHELFEN_PAUSE) return false;
        foreach (self::pruefen($cfg, $status, $jetzt) as $art => $seit) {
            $id = substr($art, 8);
            if (!str_starts_with($art, 'leitung:') || $jetzt - $seit < self::NACHHELFEN_AB || ($status['gruende'][$id] ?? '') !== 'still' || (int)($status['gespraeche'] ?? 0) > 0) continue;
            if ((array_column($cfg['leitungen'], 'anbieter', 'id')[$id] ?? '') !== '1und1-tls') continue;
            if (!(Anlage::python('leitung-verbinden', ['id' => $id, 'automatisch' => true])['neustart'] ?? false)) continue;
            Anlage::atomar($merker, (string)$jetzt, 0600);
            return true;
        }
        return false;
    }

    // ---- Auf Wunsch zusätzlich E-Mail oder SMS (Einstellungen → Telefon → „Ausfall melden“; Vorgabe aus) ------------------------
    /** So lange wird dieselbe Störung nicht noch einmal gemeldet (eine Leitung, die immer wieder kurz weg ist, schickt sonst dauernd). */
    private const RUHE = 4 * 3600;
    /** Vor der Sprechzeit zählt schon: So bleibt Zeit, sich zu kümmern, bevor jemand anruft. */
    private const VORHER = 3600;

    private static function meldeDatei(): string { return Anlage::$data . '/stoerung-melden.json'; }
    private static function gemeldetDatei(): string { return Anlage::$data . '/stoerung-gemeldet.json'; }
    /** Letzte Nachricht für die Anzeige (PraxisherzModul::nachrichtGemerkt), je Weg eine. */
    private static function letzteDatei(string $art): string { return Anlage::$data . '/stoerung-nachricht-' . $art . '.json'; }

    /** @return array{an:bool, mail:string, handy:string, immer:bool} */
    public static function einstellung(): array {
        $d = json_decode((string)@file_get_contents(self::meldeDatei()), true);
        return ['an' => ($d['an'] ?? false) === true, 'mail' => (string)($d['mail'] ?? ''), 'handy' => (string)($d['handy'] ?? ''), 'immer' => ($d['immer'] ?? false) === true];
    }

    public static function einstellungSpeichern(array $p): void {
        $t = static fn(string $f): string => is_string($p[$f] ?? null) ? trim($p[$f]) : '';
        $e = ['an' => !empty($p['an']), 'mail' => $t('mail'), 'handy' => $t('handy'), 'immer' => $t('immer') === '1'];
        if ($e['mail'] !== '' && filter_var($e['mail'], FILTER_VALIDATE_EMAIL) === false) throw new \InvalidArgumentException('Bitte die E-Mail-Adresse prüfen.');
        if ($e['handy'] !== '' && ($e['handy'] = \PraxisherzModul::handy($e['handy'])) === '') throw new \InvalidArgumentException('Bitte die Handynummer prüfen (z. B. 0170 1234567).');
        if ($e['an'] && $e['mail'] === '' && $e['handy'] === '') throw new \InvalidArgumentException('Bitte eine E-Mail-Adresse oder eine Handynummer eintragen.');
        Anlage::atomar(self::meldeDatei(), (string)json_encode($e), 0600);
        foreach (['mail', 'sms'] as $art) @unlink(self::letzteDatei($art));       // alter Stand gehört zu den alten Angaben
    }

    /** Eine Nachricht auf allen eingetragenen Wegen; true = mindestens eine liegt im Ausgang. */
    private static function schicken(\PraxisherzModul $k, string $betreff, string $text): bool {
        $e = self::einstellung();
        $ging = false;
        foreach (['mail' => $e['mail'], 'sms' => $e['handy']] as $art => $an) {
            if ($an === '') continue;
            try {
                $job = $art === 'mail' ? $k->mailSenden($an, $betreff, $text) : $k->smsSenden($an, mb_substr($betreff . '. ' . strtok($text, "\n"), 0, 300));
                $k->nachrichtMerken(self::letzteDatei($art), $job);
                $ging = true;
            } catch (\Throwable $x) { $k->nachrichtMerken(self::letzteDatei($art), '', $x->getMessage()); }
        }
        return $ging;
    }

    public static function probe(\PraxisherzModul $k): void {
        if (!self::schicken($k, 'Praxisherz: Probe', "So meldet sich Praxisherz, wenn das Telefon ausfällt.\nDas Telefon geht gerade; bitte nichts tun.")) throw new \RuntimeException('Die Probe ging nicht hinaus. Der Grund steht unten auf der Seite.');
    }

    /** Dienst jede Minute: Anrufe kommen nicht an ⇒ einmal melden, außerhalb der Sprechzeiten nur, wenn so eingestellt. true = etwas verschickt. */
    public static function melden(\PraxisherzModul $k, array $cfg, array $status, ?int $jetzt = null): bool {
        $jetzt ??= time();
        $alle = self::pruefen($cfg, $status, $jetzt);
        $e = self::einstellung();
        if (!$alle || !$e['an']) return false;
        $alle = self::ohneAnrufe($cfg, $alle);
        $d = json_decode((string)@file_get_contents(self::gemeldetDatei()), true);
        $schon = array_filter(is_array($d) ? $d : [], static fn($z): bool => is_int($z) && $jetzt - $z < self::RUHE);
        $neu = array_diff_key($alle, $schon);
        $p = Wiedervorlage::paket($k);
        if (!$neu || !($e['immer'] || Wiedervorlage::praxiszeit($p, $jetzt) || Wiedervorlage::praxiszeit($p, $jetzt + self::VORHER))) return false;
        $anlage = isset($neu['anlage']);
        $betreff = $anlage ? 'Telefon ausgefallen: Die Praxis ist nicht erreichbar' : 'Telefonleitung ausgefallen: Anrufe kommen nicht an';
        $text = ($anlage ? 'Die Telefonanlage läuft nicht seit ' : 'Die Leitung ist beim Anbieter nicht angemeldet seit ') . date('H:i', min($neu)) . " Uhr.\n"
            . 'Praxisherz öffnen: Auf der Startseite steht unter „Jetzt wichtig“ der Knopf zum Beheben.';
        if (!self::schicken($k, $betreff, $text)) return false;       // nächste Minute noch einmal
        Anlage::atomar(self::gemeldetDatei(), (string)json_encode(array_fill_keys(array_keys($neu), $jetzt) + $schon), 0600);
        return true;
    }

    /** Letzte Nachricht je Weg für die Einstellungsseite. @return array<string, array{stand:string, meldung:string, zeit:int}> */
    public static function letzte(\PraxisherzModul $k): array {
        return array_filter(['mail' => $k->nachrichtGemerkt(self::letzteDatei('mail')), 'sms' => $k->nachrichtGemerkt(self::letzteDatei('sms'))]);
    }
}
