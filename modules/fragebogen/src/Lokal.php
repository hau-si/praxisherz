<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Lokale Übersetzung (LibreTranslate auf dem Praxisserver, Verbindung „uebersetzung_lokal“ der Basis). Die Texte verlassen den Server
 * nicht; deshalb dürfen hier auch Antworten der Patienten übersetzt werden. Nur Adressen auf diesem Rechner (127.0.0.1).
 */
class Lokal {
    /** @param array<string,mixed> $v Verbindung „uebersetzung_lokal“ (url, api_key, sprachen) */
    public function __construct(private array $v) {}

    public function bereit(): bool { return preg_match('#^http://127\.0\.0\.1:\d{2,5}$#D', (string)($this->v['url'] ?? '')) === 1; }

    /** @return list<string> Sprachen, die geladen sind (Kürzel) */
    public function sprachen(): array { return array_values(array_filter(array_map('strval', (array)($this->v['sprachen'] ?? [])))); }

    /**
     * Texte übersetzen (Reihenfolge bleibt). $von = Sprachkürzel oder „auto“. @param list<string> $texte @return list<string>
     */
    public function texte(array $texte, string $von, string $nach = 'de'): array {
        if (!$this->bereit()) throw new \RuntimeException('Die lokale Übersetzung ist nicht eingerichtet (Einrichtung → Verbindungen → Übersetzung auf diesem Server).');
        if (!preg_match('/^(auto|[a-z]{2,3})$/D', $von) || !preg_match('/^[a-z]{2,3}$/D', $nach)) throw new \InvalidArgumentException('Unbekannte Sprache.');
        if ($von !== 'auto' && ($l = $this->sprachen()) && !in_array($von, $l, true)) throw new \InvalidArgumentException('Diese Sprache ist in der lokalen Übersetzung nicht geladen (Einrichtung → Verbindungen → Übersetzung).');
        if (!$texte) return [];
        $a = $this->anfrage(['q' => array_values($texte), 'source' => $von, 'target' => $nach, 'format' => 'text']);
        $liste = $a['body']['translatedText'] ?? null;
        if ($a['status'] !== 200 || !is_array($liste) || count($liste) !== count($texte)) {
            $grund = is_array($a['body']) && is_string($a['body']['error'] ?? null) ? ': ' . mb_substr($a['body']['error'], 0, 120) : '';
            throw new \RuntimeException('Die lokale Übersetzung hat nicht wie erwartet geantwortet (HTTP ' . $a['status'] . $grund . ').');
        }
        return array_map(static fn($t) => is_string($t) ? $t : '', array_values($liste));
    }

    /** @return array{status:int,body:mixed} */
    protected function anfrage(array $daten): array {
        $roh = '';
        $c = curl_init(rtrim((string)$this->v['url'], '/') . '/translate');
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($daten, JSON_UNESCAPED_UNICODE), CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 120,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Praxisherz-Schluessel: ' . (string)($this->v['api_key'] ?? '')],
            CURLOPT_WRITEFUNCTION => static function ($ch, string $t) use (&$roh): int { if (strlen($roh) + strlen($t) > 2 * 1024 * 1024) return 0; $roh .= $t; return strlen($t); }]);
        curl_exec($c);
        $fehler = curl_errno($c);
        $status = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $c = null;
        if ($fehler) throw new \RuntimeException('Die lokale Übersetzung ist nicht erreichbar (läuft der Dienst? Einrichtung → Verbindungen → Übersetzung).');
        return ['status' => $status, 'body' => json_decode($roh, true)];
    }
}
