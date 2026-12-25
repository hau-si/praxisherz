<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * „Dieser Rechner ist das Telefon“ (Einrichtung → Arbeitsplätze, Spalte „Telefon“): PC oder Mac mit Headset statt Tischtelefon.
 * Die Basis nennt die Rechner in pc-telefon.json (`pc_telefone`); dieses Modul legt je Rechner eine eigene Nebenstelle an (anlage.json, Feld `pc`),
 * die sich nur über den WebSocket von nginx anmelden kann (lib/anlage.py pc_endpunkt). Telefoniert wird im Telefonfenster (/telefon/fenster,
 * assets/fenster.js); die Zugangsdaten bekommt nur der Browser an genau diesem Arbeitsplatz, mit Anmeldung und Recht „Wählen“.
 */
final class PcTelefon {
    /** Kennung für eine Nebenstelle, deren Rechner kein Telefon mehr ist und die (noch) nicht gelöscht werden kann. */
    public const RESERVE = '-';
    private const PAUSE = 60;       // Sekunden bis zum nächsten Versuch nach einem Fehler

    /** Nebenstelle je Rechner (Arbeitsplatz der Basis). @return array<string, array> */
    public static function nebenstellen(array $cfg): array {
        $out = [];
        foreach ($cfg['nebenstellen'] ?? [] as $n) if (($n['pc'] ?? '') !== '' && $n['pc'] !== self::RESERVE) $out[(string)$n['pc']] = $n;
        return $out;
    }

    public static function istPc(array $cfg, string $nummer): bool {
        foreach ($cfg['nebenstellen'] ?? [] as $n) if ((string)$n['nummer'] === $nummer) return ($n['pc'] ?? '') !== '';
        return false;
    }

    /** Rechner, die das Telefon sind: laut Basis oder am Rechner selbst eingeschaltet (AgentTelefon). Kennung → Name; null, solange die Basis nichts gemeldet hat. */
    public static function wunsch(): ?array {
        $d = Anrufe::basisPc();
        if ($d === null) return null;
        $out = [];
        foreach ((array)($d['pc_telefone'] ?? []) as $pc => $name) if (preg_match('/^(?!-$)[A-Za-z0-9_.-]{1,64}$/D', (string)$pc)) $out[(string)$pc] = is_string($name) ? $name : '';
        return $out + AgentTelefon::wunsch();
    }

    /** Tischtelefon am Platz dieses Rechners laut Basis ('' = keines) – unabhängig davon, womit dort gerade telefoniert wird. */
    public static function tisch(array $cfg, string $pc): string {
        $n = Tischtelefon::nebenstelle($cfg, (string)(Anrufe::basisTische()[$pc] ?? ''));
        return $n === null ? '' : (string)$n['nummer'];
    }

    /** Ist dieser Rechner neben einem Tischtelefon gerade selbst das Telefon (Agent an, Kopfhörer gewählt)? Nummer seiner Nebenstelle oder ''. */
    public static function aktivNebenTisch(array $cfg, string $pc): string {
        $n = self::nebenstellen($cfg)[$pc] ?? null;
        return $n !== null && ($n['tisch'] ?? '') !== '' && self::offen((string)$n['nummer']) ? (string)$n['nummer'] : '';
    }

    private static function fehlerDatei(): string { return Anlage::$data . '/pc-telefon-fehler.json'; }

    /** Warum die Nebenstelle eines Rechners nicht angelegt werden konnte ('' = alles gut); steht auch unter Einrichtung → Arbeitsplätze. */
    public static function fehler(): string {
        $d = is_file(self::fehlerDatei()) ? json_decode((string)@file_get_contents(self::fehlerDatei()), true) : null;
        return is_array($d) && is_string($d['text'] ?? null) ? $d['text'] : '';
    }

    /**
     * Nebenstellen an die Zuordnung der Basis angleichen (bei jeder Anfrage an das Modul; ohne Unterschied kostet das nichts). Ein Fehler steht
     * danach in fehler() und wird nach einer Minute noch einmal versucht. $warten: Gleicht gerade eine andere Anfrage an, deren Ergebnis abwarten
     * (Telefonfenster beim Öffnen, sonst zeigte es noch die alte Zuordnung).
     */
    public static function abgleichen(\PraxisherzModul $k, bool $warten = false): bool {
        if (!Anlage::eingerichtet() || ($wunsch = self::wunsch()) === null) return false;
        $gleich = static fn(array $cfg): bool => !array_diff_key($wunsch, self::nebenstellen($cfg)) && !array_diff_key(self::nebenstellen($cfg), $wunsch) && !self::umgezogen($cfg);
        $fehler = self::fehler() !== '';
        if (!$fehler && $gleich(Anlage::laden())) return false;
        if ($fehler && time() - (int)@filemtime(self::fehlerDatei()) < self::PAUSE) return false;
        $f = @fopen(Anlage::$data . '/pctelefon.sperre', 'c');
        if ($f === false || !flock($f, $warten ? LOCK_EX : LOCK_EX | LOCK_NB)) return false;       // eine andere Anfrage ist gerade dabei
        try {
            $cfg = Anlage::laden();
            if (!$fehler && $gleich($cfg)) return false;                       // während des Wartens erledigt
            if ($gleich($cfg)) Anlage::anwenden($k, $cfg);
            else Anlage::speichern(self::angeglichen($cfg, $wunsch, $k), $k);
            @unlink(self::fehlerDatei());
            return true;
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            Anlage::atomar(self::fehlerDatei(), (string)json_encode(['text' => mb_substr($e->getMessage(), 0, 300)], JSON_UNESCAPED_UNICODE), 0600);
            return false;
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
    }

    /** Rechner, die an ein anderes (oder kein) Tischtelefon gewandert sind: Kennung → Nebenstelle. Sie bekommen eine neue Nebenstelle mit neuem Passwort. */
    private static function umgezogen(array $cfg): array {
        return array_filter(self::nebenstellen($cfg), static fn(array $n, string $pc): bool => ($n['tisch'] ?? '') !== self::tisch($cfg, $pc), ARRAY_FILTER_USE_BOTH);
    }

    /** Fehlende Nebenstellen anlegen, überzählige löschen (nur für Tests öffentlich). @param array<string,string> $wunsch */
    public static function angeglichen(array $cfg, array $wunsch, \PraxisherzModul $k): array {
        $da = self::nebenstellen($cfg);
        foreach (array_diff_key($da, $wunsch) + self::umgezogen($cfg) as $n) $cfg = self::frei($cfg, (string)$n['nummer'], $k);
        foreach (array_diff_key($wunsch, self::nebenstellen($cfg)) as $pc => $name) $cfg = self::anlegen($cfg, (string)$pc, $name, $k);
        // Reserven, die inzwischen am Ende der Reihe stehen, fallen weg
        foreach (array_reverse($cfg['nebenstellen']) as $n) if (($n['pc'] ?? '') === self::RESERVE) $cfg = self::frei($cfg, (string)$n['nummer'], $k);
        return $cfg;
    }

    /** Einstellungen, nachdem ein Admin einen selbst eingeschalteten Rechner entfernt hat: ohne dessen Nebenstelle. */
    public static function ohneSelbst(\PraxisherzModul $k, string $pc): array {
        AgentTelefon::entfernen($pc);
        return self::angeglichen(Anlage::laden(), self::wunsch() ?? [], $k);
    }

    /** Name für die Anzeige am Telefon: nur Zeichen, die die Anlage annimmt (lib/anlage.py _name). */
    private static function name(string $name, string $nummer): string {
        $n = trim(mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[;<>"\\\\\[\]=,()|^$`\x00-\x1f\x7f]/u', ' ', $name))), 0, 30));
        return $n !== '' ? $n : 'PC ' . $nummer;
    }

    private static function anlegen(array $cfg, string $pc, string $name, \PraxisherzModul $k): array {
        $tisch = self::tisch($cfg, $pc);
        $neu = static fn(string $nr, bool $ws): array => ($tisch !== '' ? ['tisch' => $tisch] : []) + ['nummer' => $nr, 'name' => self::name($name, $nr), 'passwort' => $k->verschluesseln(Anlage::neuesPasswort(), 'nebenstelle'), 'warteschlange' => $ws, 'pc' => $pc];
        // Neben einem Tischtelefon: in der Warteschlange nur, wenn auch dieses dazugehört
        $schlange = true;
        foreach ($cfg['nebenstellen'] as $n) if ($tisch !== '' && (string)$n['nummer'] === $tisch) $schlange = !empty($n['warteschlange']);
        foreach ($cfg['nebenstellen'] as $i => $n) if (($n['pc'] ?? '') === self::RESERVE && (bool)$n['warteschlange'] === $schlange) { $cfg['nebenstellen'][$i] = $neu((string)$n['nummer'], (bool)$n['warteschlange']); return $cfg; }
        if (count($cfg['nebenstellen']) >= 100) throw new \InvalidArgumentException('Höchstens 100 Telefone.');
        $belegt = array_map('intval', array_column($cfg['nebenstellen'], 'nummer'));
        $reihe = array_map('intval', array_column(array_filter($cfg['nebenstellen'], static fn($n) => !empty($n['warteschlange'])), 'nummer'));
        // Direkt hinter das letzte Telefon der Warteschlange: mit Sprachmenü muss deren Reihe lückenlos sein. Ist die Nummer vergeben, klingelt der Rechner dort nicht mit.
        $nr = $reihe ? max($reihe) + 1 : 201;
        // Nie 700–704 (Parken) und nichts mit 11 am Anfang (Notruf und Sonderdienste, lib/anlage.py lehnt es ab)
        $geht = static fn(int $n): bool => !in_array($n, $belegt, true) && !($n >= 700 && $n <= 704) && !str_starts_with((string)$n, '11');
        $ws = $schlange && $geht($nr);
        if (!$schlange) $nr = max([200, ...$belegt]) + 1;       // die Nummer hinter der Reihe bleibt für die Warteschlange frei
        while (!$geht($nr)) $nr++;
        $cfg['nebenstellen'][] = $neu((string)$nr, $ws);
        return $cfg;
    }

    /** Nebenstelle eines Rechners löschen; bricht das die Reihe der Warteschlange oder hängt eine Durchwahl daran, bleibt sie als Reserve ohne Zugang. */
    private static function frei(array $cfg, string $nummer, \PraxisherzModul $k): array {
        $reihe = array_map('intval', array_column(array_filter($cfg['nebenstellen'], static fn($n) => !empty($n['warteschlange'])), 'nummer'));
        $mitten = !empty($cfg['kienzlefon']['aktiv']) && in_array((int)$nummer, $reihe, true) && (int)$nummer !== max($reihe);
        if (!$mitten) {
            try { return Anlage::nebenstelleLoeschen($cfg, $nummer); } catch (\InvalidArgumentException) { /* Durchwahl: Reserve */ }
        }
        foreach ($cfg['nebenstellen'] as $i => $n) if ((string)$n['nummer'] === $nummer && ($n['pc'] ?? '') !== self::RESERVE) {
            $cfg['nebenstellen'][$i] = ['name' => 'Frei (früher PC)', 'pc' => self::RESERVE, 'passwort' => $k->verschluesseln(Anlage::neuesPasswort(), 'nebenstelle')] + $n;
        }
        return $cfg;
    }

    // ---- Telefonfenster: offen oder zu ------------------------------------------------------------------------------------
    /** Lebenszeichen je Nebenstelle „Kennung Zeit“, im Arbeitsspeicher: Welches Fenster gilt, steht dauerhaft in fensterDatei(). */
    private static function zeichen(string $nr): string { return Anlage::fluechtig() . '/pc-fenster-' . (int)$nr . '.da'; }
    private static function fensterDatei(): string { return Anlage::$data . '/pc-fenster.json'; }

    /** So lange gilt ein Fenster nach seinem letzten Lebenszeichen (alle 15 Sekunden, fenster.js) als offen; danach übernimmt ein neues ohne Rückfrage. */
    private const FRISCH = 50;

    public const NICHT_ERKANNT = 'Praxisherz erkennt diesen Rechner gerade nicht sicher. Läuft das Praxisherz-Symbol neben der Uhr? Dort „Telefon öffnen“ wählen.';

    /** Telefonieren und Schalten nur am Rechner selbst: „Mein Arbeitsplatz“ lässt sich auf jeden PC stellen, deshalb muss die Basis ihn erkannt haben. */
    public static function amPlatz(\PraxisherzModul $k): void {
        if (($k->arbeitsplatz()['erkannt'] ?? false) !== true) throw new \InvalidArgumentException(self::NICHT_ERKANNT);
    }

    private static function fenster(): array {
        $d = is_file(self::fensterDatei()) ? json_decode((string)@file_get_contents(self::fensterDatei()), true) : null;
        foreach ($d = is_array($d) ? $d : [] as $nr => $x) {
            [$id, $zeit] = explode(' ', (string)@file_get_contents(self::zeichen((string)$nr))) + ['', '0'];
            if ($id !== '' && $id === ($x['id'] ?? '')) $d[$nr]['zeit'] = max((int)$x['zeit'], (int)$zeit);
        }
        return $d;
    }

    /** Nebenstelle eines Rechners, dessen Telefonfenster gerade zu ist? */
    public static function zu(array $cfg, string $nummer): bool { return self::istPc($cfg, $nummer) && !isset(self::fenster()[$nummer]); }

    /** Ist das Telefonfenster dieser Nebenstelle offen? Etwas großzügiger als FRISCH: Browser drosseln Fenster im Hintergrund. */
    public static function offen(string $nummer): bool { return time() - (int)(self::fenster()[$nummer]['zeit'] ?? 0) < 120; }

    /** Telefoniert an dieser Nebenstelle gerade der Agent selbst (kein Telefonfenster)? */
    public static function amAgent(string $nummer): bool { return self::offen($nummer) && (self::fenster()[$nummer]['art'] ?? '') === 'agent'; }

    /** Rechner als Telefon für die Knöpfe im Fenster „Anruf“ des Agenten: Sein Telefonfenster nimmt den Auftrag „talk“ immer an (assets/fenster.js). */
    public static function fuerAnruf(array $cfg, string $pc): ?array {
        $n = self::nebenstellen($cfg)[$pc] ?? null;
        if (($n['tisch'] ?? '') !== '' && !self::offen((string)$n['nummer'])) return null;      // gerade gilt das Tischtelefon
        return $n === null ? null : ['annehmen' => 'endpunkt'] + $n;
    }

    /** Nebenstelle des Rechners, an dem dieser Browser sitzt (null = dieser Rechner ist kein Telefon). Neben einem Tischtelefon telefoniert nur der Agent selbst ($agent): Das Telefonfenster bedient dort das Tischtelefon. */
    public static function hier(\PraxisherzModul $k, array $cfg, bool $agent = false): ?array {
        $a = $k->arbeitsplatz();
        $n = $a === null ? null : (self::nebenstellen($cfg)[$a['id']] ?? null);
        return ($n['tisch'] ?? '') !== '' && !$agent ? null : $n;
    }

    /**
     * Zugang für das Telefonfenster: nur für die Nebenstelle dieses Rechners. $fenster = Zufallskennung des Fensters; es gilt ab jetzt als offen, und
     * das Telefon klingelt wieder in der Warteschlange mit, wenn es das Schließen des Fensters abgemeldet hat. Ist schon ein anderes Fenster offen (auch in
     * einem anderen Browser), kommt nur „belegt“ zurück, bis jemand „Hier übernehmen“ antippt; $vorher = Kennung derselben Seite vor dem Neuladen.
     */
    public static function zugang(\PraxisherzModul $k, array $cfg, string $fenster, string $vorher = '', bool $uebernehmen = false, string $art = 'fenster'): array {
        $n = self::hier($k, $cfg, $art === 'agent') ?? throw new \InvalidArgumentException('Dieser Rechner ist nicht als Telefon eingerichtet.');
        if (!preg_match('/^[0-9a-f]{32}$/D', $fenster)) throw new \InvalidArgumentException('Ungültige Anfrage.');
        self::amPlatz($k);
        $nr = (string)$n['nummer'];
        $da = self::fenster()[$nr] ?? null;
        if (!$uebernehmen && $da !== null && !in_array($da['id'] ?? '', [$fenster, $vorher], true) && time() - (int)($da['zeit'] ?? 0) < self::FRISCH) return ['belegt' => true];
        self::merken($nr, $fenster, $art);
        try { Anrufe::fensterSchlange($nr, true, (string)($n['tisch'] ?? '')); } catch (\RuntimeException) { /* Anlage startet gerade: das Fenster meldet sich trotzdem an */ }
        return ['nummer' => $nr, 'name' => (string)$n['name'], 'passwort' => Anlage::nebenstellePasswort($cfg, $nr, $k), 'probe' => '*43'];
    }

    /** Lebenszeichen: Gilt dieses Fenster noch? false = ein anderes hat das Telefon übernommen. */
    public static function da(\PraxisherzModul $k, array $cfg, string $fenster, bool $agent = false): bool {
        $n = self::hier($k, $cfg, $agent);
        $d = $n === null ? null : (self::fenster()[(string)$n['nummer']] ?? null);
        if ($d === null || ($d['id'] ?? '') !== $fenster) return false;
        if (time() - (int)$d['zeit'] >= 10) Anlage::atomar(self::zeichen((string)$n['nummer']), $fenster . ' ' . time(), 0600);
        return true;
    }

    /**
     * Fenster geschlossen: von der Warteschlange abmelden. Geht auch ohne Anmeldung (nach „Abmelden“ zu Feierabend): Es zählt allein die Zufallskennung des
     * Fensters. Ein inzwischen neu geöffnetes Fenster (Neuladen) hat eine andere und bleibt.
     */
    public static function geschlossen(string $fenster): bool {
        if (!preg_match('/^[0-9a-f]{32}$/D', $fenster)) return false;
        foreach (self::fenster() as $nr => $d) if (is_string($d['id'] ?? null) && hash_equals($d['id'], $fenster)) {
            self::merken((string)$nr, '');
            try { Anrufe::fensterSchlange((string)$nr, false); } catch (\RuntimeException) { /* ohne Anlage klingelt nichts */ }
            return true;
        }
        return false;
    }

    private static function merken(string $nummer, string $fenster, string $art = ''): void {
        Anlage::gesperrt('pcfenster', static function () use ($nummer, $fenster, $art): void {
            $a = self::fenster();
            if ($fenster === '') unset($a[$nummer]); else $a[$nummer] = ['id' => $fenster, 'zeit' => time(), 'art' => $art !== '' ? $art : (string)($a[$nummer]['art'] ?? 'fenster')];
            Anlage::atomar(self::fensterDatei(), (string)json_encode((object)$a), 0600);
        });
    }

    /** Für den Agent am PC: Gibt es hier das Telefonfenster, und soll es sich von selbst öffnen (nur wenn der Rechner selbst das Telefon ist)? Nur der Pfad, keine Zugangsdaten. */
    public static function fuerAgent(array $cfg, string $pc): array {
        if (isset(self::nebenstellen($cfg)[$pc]) && self::tisch($cfg, $pc) === '') return ['ok' => true, 'fenster' => tf_basis() . '/fenster'];
        // Tischtelefon am Platz: „Telefon öffnen“ im Menü; ältere Agents bekommen nichts (sie öffneten es von selbst)
        return ['ok' => true, 'fenster' => ''] + (self::tisch($cfg, $pc) !== '' ? ['tisch' => tf_basis() . '/fenster'] : []);
    }
}
