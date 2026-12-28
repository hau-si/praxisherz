<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Servernamen und Praxisname (Einrichtung → Server). Übernommen werden sie vom root-Dienst praxisherz-servername
 * (core/lib/praxisherz/servername.py): core.json, Server-Zertifikat, nginx. Hier nur Vorprüfung und Anfrage.
 */
final class Server {
    public static string $state = '/var/lib/praxisherz/servername';
    public static string $unit = '/etc/systemd/system/praxisherz-servername.path';

    public function __construct(private Database $db, private Config $config) {}

    public function status(): array {
        $s = json_decode((string)@file_get_contents(self::$state . '/status.json'), true);
        return ['names' => $this->config->hostnames, 'practice' => $this->config->practice, 'last' => is_array($s['letzte'] ?? null) ? View::frisch($s['letzte']) : null,
            'pending' => is_file($this->request()), 'service' => is_file(self::$unit)];
    }

    /** Ein „richtiger“ Name ist festgelegt (mit Punkt, keine IP): Voraussetzung für Passkeys auf allen Arbeitsplätzen. */
    public function named(): bool {
        foreach ($this->config->hostnames as $h) if (!filter_var($h, FILTER_VALIDATE_IP) && str_contains($h, '.')) return true;
        return false;
    }

    public function save(string $names, string $practice, bool $newCa = false): void {
        $list = array_values(array_unique(array_filter(array_map(fn($n) => strtolower(trim($n)), preg_split('/[\s,;]+/', $names) ?: []))));
        if (!$list || count($list) > 10) throw new Problem('Bitte 1 bis 10 Namen bzw. Adressen angeben.', 422);
        foreach ($list as $n) {
            if (!filter_var($n, FILTER_VALIDATE_IP) && !preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/D', $n)) {
                throw new Problem('„' . mb_substr($n, 0, 60) . '“ ist kein gültiger Name.', 422);
            }
        }
        $practice = trim($practice);
        if (mb_strlen($practice) > 60 || preg_match('/[\x00-\x1f<>]/', $practice)) throw new Problem('Praxisname: höchstens 60 Zeichen, ohne < und >.', 422);
        if (!is_file(self::$unit)) throw new Problem('Der Dienst für Servernamen ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        if (is_file($this->request())) throw new Problem('Eine Änderung wird gerade übernommen. Bitte warten.', 409);
        $dir = dirname($this->request());
        if (!is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        $tmp = $dir . '/.servername.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, json_encode(['namen' => $list, 'praxis' => $practice] + ($newCa ? ['neue_ca' => true] : []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) === false || !rename($tmp, $this->request())) {
            @unlink($tmp);
            throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        }
    }

    /** Uhr des Servers um $skew Sekunden stellen (Wert nur aus einem passenden Code abgeleitet, höchstens 24 Stunden). */
    public function setClock(int $skew): void {
        if (abs($skew) > 86400) throw new Problem('Abweichung zu groß.', 422);
        $this->uhrAnfrage(['aktion' => 'uhrzeit', 'delta' => $skew]);
    }

    /** Uhr mit dem Zeitserver (NTP) abgleichen – bewegt die Uhr nur zur richtigen Zeit hin; auch vor dem Code (Anmeldeseite). */
    public function uhrAbgleichen(): void { $this->uhrAnfrage(['aktion' => 'ntp']); }

    /** Uhr von Hand stellen (nur angemeldete Basis-Admins; Notweg ohne Internet). $ziel = Unix-Zeit. */
    public function uhrSetzen(int $ziel): void {
        if ($ziel < 1735689600 || $ziel > 4102444800) throw new Problem('Bitte ein Datum zwischen 2025 und 2099 angeben.', 422);
        $this->uhrAnfrage(['aktion' => 'uhrzeit_setzen', 'ziel' => $ziel]);
    }

    /** Stand der Uhr: zeit (jetzt), sync (true|false|null = unbekannt), letzte Meldung. */
    public function uhr(): array {
        $s = json_decode((string)@file_get_contents(self::$state . '/status.json'), true);
        $u = is_array($s['uhr'] ?? null) ? $s['uhr'] : [];
        return ['zeit' => time(), 'sync' => isset($u['sync']) ? (bool)$u['sync'] : null, 'geprueft' => (int)($u['geprueft'] ?? 0)];
    }

    private function uhrAnfrage(array $anfrage): void {
        if (!is_file(self::$unit)) throw new Problem('Der Dienst für die Uhrzeit ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        $dir = dirname($this->request());
        if (!is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        $tmp = $dir . '/.servername.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, json_encode($anfrage)) === false || !rename($tmp, $this->request())) {
            @unlink($tmp);
            throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        }
    }

    private function request(): string { return $this->db->directory . '/anfragen/servername.json'; }
}
