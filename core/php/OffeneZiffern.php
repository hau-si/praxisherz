<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Fenster „Offene Ziffern“ am PC (Modul Auswertung, Agent offen.go): Wer ist an diesem PC gerade in Praxisherz angemeldet, und soll das Fenster auch ohne Klick kommen?
 *
 * Der Agent nennt nur seinen PC (eigenes Zertifikat), nie eine Person. Wer dort angemeldet ist, weiß der Server von den Seiten des Browsers: gleiche Adresse wie der Agent und als dieser PC erkannt
 * (Arbeitsplaetze::erkannt; das Cookie allein genügt nicht). Gemerkt wird je PC nur der Prüfwert der Sitzung mit Uhrzeit, im Arbeitsspeicher; ob die Sitzung noch gilt, sagt bei jeder Frage die Datenbank.
 * Alles nur, solange „Hinweise je Patient“ eingeschaltet ist (SicherungsWeg „hinweise“). Eine Patientennummer steht hier höchstens FRIST Sekunden, nie in Protokoll oder Adresse.
 */
final class OffeneZiffern {
    /** Einstiege, die am PC ein Fenster zeigen statt des Browsers (Agent: client.json „fenster“). */
    public const AKTIONEN = ['auswertung-offen'];
    public const RECHT = 'patienten';
    /** So lange zählt die letzte Anfrage eines Browsers: Offene Seiten melden sich jede Minute. */
    public const DA = 300;
    private const TAKT = 30;
    private const HOECHSTENS = 4;
    /** So lange gilt ein Angebot „ohne Klick“. */
    public const FRIST = 45;
    private const WAHL = 'hinweise.fenster';
    private const PLATZ = '/^[0-9a-f]{16}$/D';

    public function __construct(private Database $db) {}

    // ---- Ohne Klick (ab Werk aus) -------------------------------------------------------------------------------------
    /** @return array{t2med:bool, kalender:bool} */
    public function wahl(): array {
        $w = json_decode((string)$this->db->setting(self::WAHL), true);
        return ['t2med' => ($w['t2med'] ?? false) === true, 'kalender' => ($w['kalender'] ?? false) === true];
    }
    public function waehlen(bool $t2med, bool $kalender): void {
        $this->db->store(self::WAHL, (string)json_encode(['t2med' => $t2med, 'kalender' => $kalender]));
        if (!$t2med && !$kalender) $this->db->fluechtig->verwerfen('offen-');
    }
    /** Hinweise ausgeschaltet: nichts davon bleibt stehen. */
    public function weg(): void { $this->db->fluechtig->verwerfen('offen-'); $this->db->fluechtig->verwerfen('person-'); }

    // ---- Wer ist an diesem PC angemeldet? -----------------------------------------------------------------------------
    /** Eine geprüfte Sitzung an diesem PC. Der Aufrufer hat geprüft, dass der Browser wirklich dort sitzt. */
    public function da(string $platz, string $sitzung, ?int $jetzt = null): void {
        if (!preg_match(self::PLATZ, $platz) || !preg_match('/^[0-9a-f]{64}$/D', $sitzung)) return;
        $jetzt ??= time(); $alle = $this->sitzungen($platz, $jetzt);
        if ($jetzt - ($alle[$sitzung] ?? 0) < self::TAKT) return;
        $alle[$sitzung] = $jetzt; arsort($alle);
        $this->db->fluechtig->schreiben('person-' . $platz, (string)json_encode(array_slice($alle, 0, self::HOECHSTENS, true)));
    }
    /** @return array<string,int> Prüfwert der Sitzung → zuletzt gesehen */
    private function sitzungen(string $platz, int $jetzt): array {
        $d = json_decode((string)$this->db->fluechtig->lesen('person-' . $platz), true);
        return array_filter(is_array($d) ? $d : [], static fn(mixed $t, mixed $h): bool => is_int($t) && $t <= $jetzt + 5 && $t > $jetzt - self::DA && is_string($h) && strlen($h) === 64, ARRAY_FILTER_USE_BOTH);
    }
    /**
     * Konten, die an diesem PC jetzt angemeldet sind. Liegt eine Mitarbeiterkarte auf dem Leser, zählt nur diese Person. @param ?array $karte Karten::lage() dieses PCs
     * @return list<int> aufsteigend
     */
    public function personen(string $platz, ?array $karte, ?int $jetzt = null): array {
        if (!preg_match(self::PLATZ, $platz)) return [];
        $jetzt ??= time(); $aus = [];
        foreach (array_keys($this->sitzungen($platz, $jetzt)) as $h) {
            $s = $this->db->one("SELECT s.user_id, k.karte, k.platz FROM sessions s JOIN users u ON u.id=s.user_id LEFT JOIN karten_sitzungen k ON k.token_hash=s.token_hash WHERE s.token_hash=? AND s.stage='full' AND s.expires_at>? AND u.active=1", [$h, $jetzt]);
            if (!$s) continue;
            // Sitzung an einer Karte: nur, solange genau diese Karte hier aufliegt
            if ($s['karte'] !== null && ($karte === null || $s['platz'] !== $platz || $s['karte'] !== $karte['karte'])) continue;
            if ($karte !== null && (int)$karte['user_id'] !== (int)$s['user_id']) continue;
            $aus[(int)$s['user_id']] = true;
        }
        ksort($aus);
        return array_keys($aus);
    }
    /** Kennung dieser Anmeldung für „noch dieselbe Person?“; sagt nicht, wer es ist. @param list<int> $personen */
    public static function kennung(string $platz, array $personen): string { return $personen ? substr(hash('sha256', 'offene-ziffern|' . $platz . '|' . implode(',', $personen)), 0, 16) : ''; }

    // ---- Angebot ohne Klick -------------------------------------------------------------------------------------------
    /** Dieser Patient ist an diesem PC gerade dran. Derselbe Patient kurz danach ist kein neues Angebot. */
    public function anbieten(string $platz, string $nummer, ?int $jetzt = null): void {
        $nummer = ltrim($nummer, '0'); $jetzt ??= time();
        if (!preg_match(self::PLATZ, $platz) || !preg_match('/^[1-9]\d{0,11}$/D', $nummer)) return;
        if (($this->angebot($platz, $jetzt)['nummer'] ?? '') === $nummer) return;
        $this->db->fluechtig->schreiben('offen-' . $platz, (string)json_encode(['kennung' => bin2hex(random_bytes(8)), 'nummer' => $nummer, 'zeit' => $jetzt]));
    }
    /** @return ?array{kennung:string, nummer:string} */
    public function angebot(string $platz, ?int $jetzt = null): ?array {
        $jetzt ??= time();
        $d = preg_match(self::PLATZ, $platz) ? json_decode((string)$this->db->fluechtig->lesen('offen-' . $platz), true) : null;
        if (!is_array($d)) return null;
        if (!is_int($d['zeit'] ?? null) || $d['zeit'] > $jetzt + 5 || $d['zeit'] <= $jetzt - self::FRIST) { $this->db->fluechtig->verwerfen('offen-' . $platz); return null; }
        return ['kennung' => (string)$d['kennung'], 'nummer' => (string)$d['nummer']];
    }
}
