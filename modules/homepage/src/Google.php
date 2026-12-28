<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Mitteilungen zusätzlich als Beiträge im Google-Unternehmensprofil (Entwurf C: automatisch nach Regel, eingestellt unter Einrichtung).
 * Das Modul spricht nie selbst mit Google: Es legt die vollständige Liste der gewünschten Beiträge im Ordner der Verbindung
 * „google_beitraege“ ab (auftrag.json); die Basis überträgt sie mit ihrem Google-Zugang und meldet den Stand zurück (ohne Texte).
 * Jeder Beitrag bekommt den Knopf „Mehr erfahren“ mit dem Link auf die Homepage (wenn eingerichtet).
 */
final class Google {
    /** Welche Mitteilungen zu Google gehen (zeiten = automatische aus Praxis → Öffnungszeiten). */
    public const ARTEN = ['impfstoff' => 'Impfstoff-Mitteilungen', 'frei' => 'Freie Texte', 'zeiten' => 'Urlaub, Schließungen, Feiertage und Sonderöffnungen aus den Öffnungszeiten'];
    public const MAX_TEXT = 1500;       // Grenze von Google
    public const MAX = 20;              // gleich google_beitraege.MAX_BEITRAEGE der Basis
    /** Nach so vielen Sekunden ohne Abholung durch die Basis gilt die Übertragung als hängend (die Basis sieht jede Minute nach). */
    public const WARTEN_LANG = 300;
    public const STATUS = ['sichtbar' => ['ok', 'sichtbar'], 'pruefung' => ['warn', 'in Prüfung'], 'abgelehnt' => ['err', 'abgelehnt'], 'fehler' => ['err', 'Fehler']];

    /** Tests: Verbindung vorgeben (sonst aus der Verbindungsdatei der Basis). */
    public static ?array $verbindung = null;

    /** Verbindung „google_beitraege“ der Basis: {ordner, stand, verbunden, titel} oder null (Basis zu alt). */
    public static function verbindung(?\PraxisherzModul $k): ?array {
        $v = self::$verbindung ?? $k?->verbindung('google_beitraege');
        return is_array($v) && is_string($v['ordner'] ?? null) && is_string($v['stand'] ?? null) ? $v : null;
    }

    /** @return array{aktiv:bool, arten:list<string>} */
    public static function einstellung(): array {
        $d = json_decode(Speicher::wert('google'), true);
        $d = is_array($d) ? $d : [];
        $arten = array_values(array_intersect(array_keys(self::ARTEN), (array)($d['arten'] ?? array_keys(self::ARTEN))));
        return ['aktiv' => ($d['aktiv'] ?? false) === true, 'arten' => $arten];
    }

    public static function speichern(array $e): void {
        $arten = array_values(array_intersect(array_keys(self::ARTEN), array_map('strval', (array)($e['arten'] ?? []))));
        $aktiv = ($e['aktiv'] ?? '') === '1';
        if ($aktiv && !$arten) throw new \InvalidArgumentException('Bitte mindestens eine Art wählen.');
        Speicher::setzen('google', (string)json_encode(['aktiv' => $aktiv, 'arten' => $arten]));
    }

    /** Text des Beitrags: Überschrift, Leerzeile, Text (sonst Kurzfassung), Vertretungen und Bereitschaftsdienst als Punkte; höchstens 1500 Zeichen. */
    public static function text(array $d): string {
        $t = trim((string)($d['titel'] ?? ''));
        $rumpf = trim((string)($d['text'] ?? '')) !== '' ? trim((string)$d['text']) : trim((string)($d['kurz'] ?? ''));
        if ($rumpf === $t) $rumpf = '';
        $punkte = array_map(static fn($p) => '• ' . trim((string)$p), array_filter([...(array)($d['punkte'] ?? []), ...(array)($d['bereitschaft'] ?? [])], 'is_string'));
        $out = implode("\n\n", array_filter([$t, $rumpf, implode("\n", $punkte)], static fn($x) => $x !== ''));
        $out = preg_replace('/[\x00-\x09\x0b-\x1f\x7f]/u', ' ', str_replace("\r", '', $out)) ?? '';
        return mb_strlen($out) > self::MAX_TEXT ? rtrim(mb_substr($out, 0, self::MAX_TEXT - 1)) . '…' : $out;
    }

    /**
     * Beiträge, die heute bei Google stehen sollen: eingeschaltete, heute sichtbare Mitteilungen der gewählten Arten.
     * @return list<array{schluessel:string, text:string, url:string, titel:string}>
     */
    public static function beitraege(?\PraxisherzModul $k): array {
        $e = self::einstellung();
        if (!$e['aktiv']) return [];
        $heute = Mitteilungen::heute();
        $url = Homepage::eingerichtet() ? Homepage::adresse() : '';
        if ($url !== '' && !str_starts_with($url, 'https://')) $url = '';   // Google nimmt nur öffentliche https-Links
        $liste = [];
        if (array_intersect(['impfstoff', 'frei'], $e['arten'])) {
            foreach (Mitteilungen::alle() as $m) {
                if (in_array($m['art'], $e['arten'], true) && Mitteilungen::zustand($m) === 'aktiv') $liste[] = Mitteilungen::darstellung($m);
            }
        }
        if (in_array('zeiten', $e['arten'], true)) {
            foreach (Zeiten::hinweise($k) as $z) if ($z['von'] <= $heute && $z['bis'] >= $heute) $liste[] = $z;
        }
        $out = [];
        foreach ($liste as $d) {
            $text = self::text($d);
            if ($text === '' || !preg_match('/^m\d{1,12}$/D', (string)$d['id'])) continue;
            $out[] = ['schluessel' => (string)$d['id'], 'text' => $text, 'url' => $url, 'titel' => (string)($d['titel'] !== '' ? $d['titel'] : $d['kurz'])];
            if (count($out) >= self::MAX) break;
        }
        return $out;
    }

    /**
     * Auftrag an die Basis ablegen, wenn sich die gewünschten Beiträge (oder der Standort bei Google) geändert haben. Läuft jede Minute
     * (Dienst praxisherz-homepage-anfragen) und nach jeder Änderung. Liefert eine kurze Meldung ohne Inhalte.
     */
    public static function abgleich(?\PraxisherzModul $k): string {
        $v = self::verbindung($k);
        if (!$v) return 'ohne Verbindung';
        $beitraege = array_map(static fn($b) => array_diff_key($b, ['titel' => 1]), self::beitraege($k));
        $pruef = hash('sha256', (string)json_encode([$beitraege, (bool)($v['verbunden'] ?? false), (string)($v['titel'] ?? '')], JSON_UNESCAPED_UNICODE));
        $bisher = Speicher::wert('google.pruef');
        if ($pruef === $bisher || ($bisher === '' && !$beitraege)) return 'unverändert';
        $ordner = $v['ordner'];
        if (!is_dir($ordner)) return 'Ordner fehlt';
        $json = (string)json_encode(['format' => 1, 'beitraege' => $beitraege], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $tmp = $ordner . '/.auftrag.neu';
        if (@file_put_contents($tmp, $json) !== strlen($json)) return 'Ablegen gescheitert';
        @chmod($tmp, 0640);
        if (!@rename($tmp, $ordner . '/auftrag.json')) return 'Ablegen gescheitert';
        Speicher::setzen('google.pruef', $pruef);
        return count($beitraege) . ' Beiträge abgelegt';
    }

    /** Stand der Basis: {zeit, ok, meldung, titel, beitraege: {schluessel: {status, seit, meldung}}} oder null. */
    public static function stand(?\PraxisherzModul $k): ?array {
        $v = self::verbindung($k);
        if (!$v) return null;
        clearstatcache();
        $s = json_decode((string)@file_get_contents($v['stand']), true);
        return is_array($s) && isset($s['zeit'], $s['ok']) ? $s + ['beitraege' => []] : null;
    }

    /** Wartet ein Auftrag noch auf die Basis? */
    public static function wartet(?\PraxisherzModul $k): bool {
        $v = self::verbindung($k);
        clearstatcache();
        return $v !== null && is_file($v['ordner'] . '/auftrag.json');
    }

    /** Seit wie vielen Sekunden wartet der Auftrag auf die Basis? 0 = es wartet keiner. */
    public static function wartetSeit(?\PraxisherzModul $k): int {
        if (!self::wartet($k)) return 0;
        $zeit = (int)@filemtime(self::verbindung($k)['ordner'] . '/auftrag.json');
        return $zeit > 0 ? max(1, time() - $zeit) : 1;
    }

    /** Hinweis für Seitenleiste und Startseite der Basis, wenn die Übertragung an Google scheitert. */
    public static function hinweise(?\PraxisherzModul $k, string $base): array {
        if (!self::einstellung()['aktiv']) return [];
        $seit = self::wartetSeit($k);
        if ($seit > self::WARTEN_LANG) return [['titel' => 'Google-Beiträge: nicht übertragen', 'text' => 'Der Auftrag wartet seit ' . (int)round($seit / 60)
            . ' Minuten auf die Basis. Bitte die Basis aktualisieren (Einrichtung → Updates).', 'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/einrichtung#google']];
        $s = self::stand($k);
        if (!$s || $s['ok']) return [];
        return [['titel' => 'Google-Beiträge: Übertragung fehlgeschlagen', 'text' => mb_substr((string)$s['meldung'], 0, 200), 'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => 1,
            'link' => $base . '/einrichtung#google']];
    }
}
