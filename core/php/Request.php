<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/** Eingehende Anfrage, unabhängig von PHP-Globals (testbar ohne Webserver). */
final class Request {
    /** @param array<string,string> $headers Namen in Kleinbuchstaben */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $cookies = [],
        public readonly array $headers = [],
        public readonly string $remote = '',
        public readonly string $body = '',             // nur für JSON-Schnittstellen (/agent/… – /agent/verzeichnis bis 1 MB –, /arbeitsplatz/akte, /patienten/akte, /patienten/karte, /patienten/suche, /patienten/kim-…, /notruf, /starter-notruf, höchstens 64 KB), /unterwegs/api/… (900 KB) und das Einlesen der Patientenliste
        // Zertifikat, das ein Agent am Zertifikats-Port vorgelegt hat (nginx $ssl_client_escaped_cert, URL-kodiertes PEM).
        // null = Anfrage kam nicht über diesen Port; '' = dort ohne Zertifikat. Ein Browser kann den Wert nicht setzen (kein HTTP_-Kopf).
        public readonly ?string $agentZert = null,
    ) {}

    public static function fromGlobals(): self {
        $headers = [];
        foreach ($_SERVER as $k => $v) if (str_starts_with($k, 'HTTP_') && is_string($v)) $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
        $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $body = $method === 'POST' && ((str_starts_with($path, '/agent/') && $path !== '/agent/verzeichnis') || in_array($path, ['/arbeitsplatz/akte', '/patienten/akte', '/patienten/karte', '/patienten/suche', '/patienten/kim-suche', '/patienten/kim-uebernehmen', '/notruf', '/starter-notruf', '/starter-arbeitsplatz'], true)) ? (string)file_get_contents('php://input', false, null, 0, 65536) : '';
        // Patientenverzeichnis aus der Datensicherung: verschlüsselte Teile, größer als die übrigen Meldungen des Agents
        if ($method === 'POST' && $path === '/agent/verzeichnis') $body = (string)file_get_contents('php://input', false, null, 0, VerzeichnisAbgleich::KOERPER + 1);
        // „Unterwegs“ (Hausbesuche am Handy): Umschläge aller Besuche auf einmal
        if ($method === 'POST' && str_starts_with($path, '/unterwegs/api/')) $body = (string)file_get_contents('php://input', false, null, 0, Unterwegs::KOERPER_MAX + 1);
        // Liste aus T2med fürs Verzeichnis und den Recall: roh in Teilen (Verzeichnis::TEIL_MAX), nur diese Pfade
        if ($method === 'POST' && in_array($path, ['/verwaltung/patienten/einlesen', '/verwaltung/patienten/privat', '/verwaltung/patienten/hzv', '/verwaltung/recall/einlesen'], true)) $body = (string)file_get_contents('php://input', false, null, 0, Verzeichnis::TEIL_MAX + 1);
        return new self($method, $path === '' ? '/' : $path,
            self::strings($_GET), self::strings($_POST), self::strings($_COOKIE), $headers, (string)($_SERVER['REMOTE_ADDR'] ?? ''), $body,
            isset($_SERVER['PRAXISHERZ_AGENT_ZERT']) && is_string($_SERVER['PRAXISHERZ_AGENT_ZERT']) ? $_SERVER['PRAXISHERZ_AGENT_ZERT'] : null);
    }

    /**
     * Nur Texte, Listen und Zuordnungen von Texten übernehmen (keine verschachtelten Felder). Listen (feld[]) werden durchnummeriert; bei
     * Zuordnungen (feld[<kennung>]) bleibt die Kennung, sonst gehört kein Wert mehr zu seinem PC, Modul oder Eintrag. Auch von den Tests benutzt.
     */
    public static function strings(array $in): array {
        $out = [];
        foreach ($in as $k => $v) {
            if (is_string($v)) $out[(string)$k] = $v;
            elseif (is_array($v)) {
                $texte = array_filter($v, 'is_string');
                $out[(string)$k] = array_is_list($v) ? array_values($texte) : $texte;
            }
        }
        return $out;
    }

    public function header(string $name): string { return (string)($this->headers[strtolower($name)] ?? ''); }

    public function field(string $name, int $max = 200): string {
        $v = $this->post[$name] ?? '';
        return is_string($v) ? mb_substr($v, 0, $max) : '';
    }

    /** @return list<string> */
    public function list(string $name): array {
        $v = $this->post[$name] ?? [];
        return is_array($v) ? array_values(array_slice($v, 0, 100)) : [];
    }

    public function get(string $name, int $max = 200): string {
        $v = $this->query[$name] ?? '';
        return is_string($v) ? mb_substr($v, 0, $max) : '';
    }

    public function cookie(string $name): ?string { $v = $this->cookies[$name] ?? null; return is_string($v) ? $v : null; }
}
