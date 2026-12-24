<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Verträge zur Auftragsverarbeitung (AVV, Art. 28 DSGVO) je Verbindung (Wunsch des Nutzers 16.12.2026, Entwurf B):
 * Die Kacheln unter Einrichtung → Verbindungen zeigen je eingerichteter Verbindung, ob ein AVV nötig ist und vorliegt.
 * Je Verbindung höchstens ein Eintrag in `settings` `avv` (stand erledigt|ignoriert, Datei, Name, Datum, wer, wann);
 * das PDF liegt in `<daten>/avv/<schlüssel>.pdf` (mit der Datensicherung gesichert). Keine Patientendaten.
 */
final class Avv {
    /** Verbindungen, die einen Eintrag haben können (Schlüssel wie in Web::VERBINDUNGEN). */
    public const SCHLUESSEL = ['mail', 'sms', 'letterxpress', 'uebersetzung', 'ki', 'ablage', 'google', 'lokal'];
    public const MAX = 10 * 1024 * 1024;   // ganzes PDF
    public const TEIL = 512 * 1024;        // je Anfrage (post_max_size der Basis ist 1 MB, Base64 macht ein Drittel mehr)
    private const NAME_MAX = 120;

    public function __construct(private Database $db, private string $ordner) {}

    /**
     * Bedarf je eingerichteter Verbindung aus dem Stand von Connections::status():
     * Schlüssel => ['noetig' => bool, 'grund' => Text, 'anbieter' => Name für den Hinweis]. Nicht eingerichtete fehlen.
     */
    public static function bedarf(array $st): array {
        $out = [];
        // E-Mail: alle Adressen zum Senden und Empfangen; KIM läuft in der TI über das Clientmodul der Praxis (kein AVV hier)
        $mails = array_merge(!empty($st['mail']) ? [$st['mail']] : [], array_values(array_filter((array)($st['mail_weitere'] ?? []), 'is_array')),
            array_values(array_filter((array)($st['postfaecher'] ?? []), fn($f) => is_array($f) && ($f['art'] ?? '') === 'email')));
        if ($mails) {
            $aussen = [];
            foreach ($mails as $m) {
                $host = (string)($m['host'] ?? '');
                if (($m['art'] ?? '') === 'gmail' || preg_match('/(^|\.)gmail\.com$/D', $host)) $aussen[] = 'Google (Gmail)';
                elseif ($host === '' || !self::intern($host)) $aussen[] = 'dem Betreiber von ' . $host;
            }
            $out['mail'] = $aussen ? ['noetig' => true, 'grund' => '', 'anbieter' => implode(', ', array_unique($aussen))]
                : ['noetig' => false, 'grund' => 'Mailserver im eigenen Netz – kein AVV nötig', 'anbieter' => ''];
        }
        if (!empty($st['sms'])) $out['sms'] = ['noetig' => true, 'grund' => '', 'anbieter' => 'seven.io'];
        elseif (!empty($st['sms_geraet'])) $out['sms'] = ['noetig' => false, 'grund' => 'Eigene SIM-Karte (Telekommunikationsdienst) – kein AVV nötig', 'anbieter' => ''];
        if (!empty($st['letterxpress'])) $out['letterxpress'] = ['noetig' => true, 'grund' => '', 'anbieter' => 'Letterxpress'];
        if (!empty($st['uebersetzung'])) $out['uebersetzung'] = ['noetig' => true, 'grund' => '', 'anbieter' => 'DeepL'];
        $ki = array_values(array_filter((array)($st['ki']['anbieter'] ?? []), 'is_array'));
        if ($ki) {
            $extern = array_values(array_filter($ki, fn($a) => ($a['art'] ?? '') !== 'lokal' || !self::intern((string)(parse_url((string)($a['url'] ?? ''), PHP_URL_HOST) ?? ''))));
            $namen = array_unique(array_map(fn($a) => ['ionos' => 'IONOS', 'stackit' => 'STACKIT', 'noirdoc' => 'noirdoc', 'openai' => 'OpenAI'][$a['art'] ?? ''] ?? (string)($a['name'] ?? 'dem Anbieter'), $extern));
            $out['ki'] = $extern ? ['noetig' => true, 'grund' => '', 'anbieter' => implode(', ', $namen)]
                : ['noetig' => false, 'grund' => 'KI im eigenen Netz – kein AVV nötig', 'anbieter' => ''];
        }
        $ziele = array_values(array_filter((array)($st['ablage'] ?? []), 'is_array'));
        if ($ziele) {
            $aussen = array_values(array_filter($ziele, fn($z) => !self::intern((string)($z['host'] ?? ''))));
            $out['ablage'] = $aussen ? ['noetig' => true, 'grund' => '', 'anbieter' => 'dem Betreiber von ' . implode(', ', array_map(fn($z) => (string)$z['host'], $aussen))]
                : ['noetig' => false, 'grund' => 'Gerät in der Praxis – kein AVV nötig', 'anbieter' => ''];
        }
        if (!empty($st['google'])) $out['google'] = ['noetig' => false, 'grund' => 'Keine Patientendaten – kein AVV nötig', 'anbieter' => ''];
        if (in_array($st['uebersetzung_lokal']['zustand'] ?? 'aus', ['bereit', 'wird_eingerichtet'], true)) $out['lokal'] = ['noetig' => false, 'grund' => 'Läuft auf diesem Server – kein AVV nötig', 'anbieter' => ''];
        return $out;
    }

    /** Adresse im eigenen Netz (private IPs, Namen ohne Punkt oder mit .local/.lan/.internal/.home.arpa)? */
    public static function intern(string $host): bool {
        $host = strtolower(trim($host, '[] '));
        if ($host === '') return false;
        if (filter_var($host, FILTER_VALIDATE_IP)) return !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        if (!str_contains($host, '.')) return true;
        foreach (['.local', '.lan', '.internal', '.home.arpa', '.intern'] as $e) if (str_ends_with($host, $e)) return true;
        return false;
    }

    /** @return array<string, array{stand: string, datei: bool, name: string, datum: string, von: string, zeit: int}> */
    public function alle(): array {
        $d = json_decode((string)$this->db->setting('avv'), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $k => $e) {
            if (!in_array($k, self::SCHLUESSEL, true) || !is_array($e) || !in_array($e['stand'] ?? '', ['erledigt', 'ignoriert'], true)) continue;
            $out[$k] = ['stand' => (string)$e['stand'], 'datei' => !empty($e['datei']) && is_file($this->pfad($k)), 'name' => (string)($e['name'] ?? ''),
                'datum' => (string)($e['datum'] ?? ''), 'von' => (string)($e['von'] ?? ''), 'zeit' => (int)($e['zeit'] ?? 0)];
        }
        return $out;
    }

    /** Verbindungen, die einen AVV brauchen und noch keinen Eintrag haben. @return list<string> */
    public function offen(array $st): array {
        $alle = $this->alle();
        return array_keys(array_filter(self::bedarf($st), fn($b, $k) => $b['noetig'] && !isset($alle[$k]), ARRAY_FILTER_USE_BOTH));
    }

    /** Als erledigt (ohne Datei, z. B. Vertrag auf Papier) oder ignoriert vermerken. */
    public function setzen(string $k, string $stand, string $von): void {
        self::pruefeSchluessel($k);
        if (!in_array($stand, ['erledigt', 'ignoriert'], true)) throw new Problem('Unbekannter Stand.', 422);
        $this->zuruecksetzen($k);
        $this->schreiben($k, ['stand' => $stand, 'datei' => false, 'name' => '', 'datum' => '', 'von' => $von, 'zeit' => time()]);
    }

    public function zuruecksetzen(string $k): void {
        self::pruefeSchluessel($k);
        @unlink($this->pfad($k));
        @unlink($this->pfad($k) . '.teil');
        $d = json_decode((string)$this->db->setting('avv'), true);
        $d = is_array($d) ? $d : [];
        unset($d[$k]);
        $this->db->store('avv', (string)json_encode($d, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Ein Teil des PDFs (roh). `von` muss genau an den bisherigen Teil anschließen; der letzte Teil prüft Größe und PDF-Kopf
     * und legt den Eintrag „erledigt mit Datei“ an. Liefert true, wenn die Datei vollständig ist.
     */
    public function teil(string $k, int $von, int $gesamt, string $daten, string $name, string $datum, string $wer): bool {
        self::pruefeSchluessel($k);
        if ($gesamt < 5 || $gesamt > self::MAX) throw new Problem('Das PDF darf höchstens ' . (self::MAX >> 20) . ' MB groß sein.', 422);
        if ($daten === '' || strlen($daten) > self::TEIL || $von < 0 || $von + strlen($daten) > $gesamt) throw new Problem('Ungültiger Teil der Datei.', 422);
        if ($datum !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $datum) || !checkdate((int)substr($datum, 5, 2), (int)substr($datum, 8, 2), (int)substr($datum, 0, 4)))) throw new Problem('Ungültiges Datum.', 422);
        if (!is_dir($this->ordner) && !@mkdir($this->ordner, 0700, true) && !is_dir($this->ordner)) throw new Problem('Ablageordner für Verträge fehlt.', 500);
        $teil = $this->pfad($k) . '.teil';
        if ($von === 0) @unlink($teil);
        clearstatcache(true, $teil);
        $bisher = is_file($teil) ? (int)filesize($teil) : 0;
        if ($bisher !== $von) throw new Problem('Die Übertragung wurde unterbrochen. Bitte die Datei erneut wählen.', 409);
        if ($von === 0 && !str_starts_with($daten, '%PDF-')) throw new Problem('Bitte ein PDF wählen.', 422);
        if (@file_put_contents($teil, $daten, FILE_APPEND) === false) throw new Problem('Die Datei konnte nicht gespeichert werden.', 500);
        @chmod($teil, 0600);
        if ($von + strlen($daten) < $gesamt) return false;
        if (!@rename($teil, $this->pfad($k))) throw new Problem('Die Datei konnte nicht gespeichert werden.', 500);
        $name = trim((string)preg_replace('/[^\p{L}\p{N} ._()-]+/u', '_', basename(str_replace('\\', '/', $name))));
        $name = mb_substr($name !== '' ? $name : 'AVV.pdf', 0, self::NAME_MAX);
        $this->schreiben($k, ['stand' => 'erledigt', 'datei' => true, 'name' => $name, 'datum' => $datum, 'von' => $wer, 'zeit' => time()]);
        return true;
    }

    /** Pfad des hinterlegten PDFs oder null. */
    public function datei(string $k): ?array {
        if (!in_array($k, self::SCHLUESSEL, true)) return null;
        $e = $this->alle()[$k] ?? null;
        return $e && $e['datei'] ? ['pfad' => $this->pfad($k), 'name' => $e['name']] : null;
    }

    private function pfad(string $k): string { return $this->ordner . '/' . $k . '.pdf'; }

    private function schreiben(string $k, array $e): void {
        $d = json_decode((string)$this->db->setting('avv'), true);
        $d = is_array($d) ? $d : [];
        $d[$k] = $e;
        $this->db->store('avv', (string)json_encode($d, JSON_UNESCAPED_UNICODE));
    }

    private static function pruefeSchluessel(string $k): void {
        if (!in_array($k, self::SCHLUESSEL, true)) throw new Problem('Unbekannte Verbindung.', 422);
    }
}
