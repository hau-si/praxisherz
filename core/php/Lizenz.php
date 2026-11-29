<?php
declare(strict_types=1);
namespace Kienzle\Core;

/**
 * Lizenz im Webinterface (docs/LIZENZ.md). Geprüft wird vom root-Dienst kienzle-lizenz (core/lib/kienzle/lizenz.py), der den Lizenzserver
 * fragt; hier wird nur dessen Stand gelesen, die Frist berechnet und eine Anfragedatei abgelegt. Der Schlüssel selbst ist für das
 * Webinterface nach dem Eintragen nicht mehr lesbar.
 *
 * Zustände: aus (keine Lizenzprüfung auf diesem Server) | ok | frist (Lizenz zählt nicht mehr als gültig, 21 Tage Zeit) | gesperrt
 * (Frist vorbei: Module außer Telefon und Fax sind gesperrt, die Verwaltung bleibt erreichbar).
 */
final class Lizenz {
    public static string $state = '/var/lib/kienzle/lizenz';
    public static string $unit = '/etc/systemd/system/kienzle-lizenz.path';
    public const FRIST = 21 * 86400;
    /** Module, die auch ohne gültige Lizenz erreichbar bleiben (Entscheidung des Nutzers: die Praxis muss telefonieren und faxen können). */
    public const FREI = ['telefon', 'fax'];
    public const MUSTER = '/^PH(-[A-HJ-NP-Z2-9]{5}){5}$/D';
    private ?array $stand = null;

    public function __construct(private Database $db) {}

    public function stand(): array {
        if ($this->stand !== null) return $this->stand;
        $s = json_decode((string)@file_get_contents(self::$state . '/status.json'), true);
        $s = is_array($s) ? $s : [];
        $wartet = is_file($this->request());
        if (($s['eingerichtet'] ?? false) !== true) return $this->stand = ['zustand' => 'aus', 'wartet' => $wartet];
        $now = time();
        $ablauf = (int)($s['ablauf'] ?? 0);
        $ende = $ablauf + self::FRIST;
        $zustand = $now <= $ablauf ? 'ok' : ($now <= $ende ? 'frist' : 'gesperrt');
        $status = in_array($s['status'] ?? '', ['gueltig', 'abgelaufen', 'gesperrt', 'anderer-server', 'unbekannt', 'keiner', 'ungeprueft'], true) ? $s['status'] : 'ungeprueft';
        $bis = (int)($s['gueltig_bis'] ?? 0);
        $fehler = mb_substr((string)($s['fehler'] ?? ''), 0, 300);
        $grund = match (true) {
            $status === 'keiner' => 'Es ist kein Lizenzschlüssel eingetragen.',
            $status === 'abgelaufen' || ($status === 'gueltig' && $bis > 0 && $now > $bis) => 'Die Lizenz ist am ' . date('d.m.Y', $bis) . ' abgelaufen.',
            $status === 'gesperrt' => 'Der Lizenzschlüssel wurde vom Herausgeber gesperrt.',
            $status === 'anderer-server' => 'Der Lizenzschlüssel wird bereits auf einem anderen Server benutzt.',
            $status === 'unbekannt' => 'Der Lizenzschlüssel ist dem Lizenzserver nicht bekannt.',
            $status === 'ungeprueft' => 'Der Lizenzschlüssel konnte noch nicht geprüft werden.',
            $zustand !== 'ok' => 'Die monatliche Lizenzprüfung ist seit dem ' . date('d.m.Y', (int)($s['geprueft'] ?? 0)) . ' nicht mehr gelungen.',
            default => '',
        };
        return $this->stand = ['zustand' => $zustand, 'status' => $status, 'grund' => $grund, 'fehler' => $fehler, 'wartet' => $wartet,
            'praxis' => mb_substr((string)($s['praxis'] ?? ''), 0, 120), 'typ' => in_array($s['typ'] ?? '', ['demo', 'voll'], true) ? $s['typ'] : '',
            'schluessel' => mb_substr((string)($s['schluessel'] ?? ''), 0, 20), 'gueltig_bis' => $bis, 'geprueft' => (int)($s['geprueft'] ?? 0),
            'sperre_ab' => $ende, 'rest_tage' => $zustand === 'frist' ? max(1, (int)ceil(($ende - $now) / 86400)) : 0,
            'bald' => $zustand === 'ok' && $bis > 0 && $bis - $now < 14 * 86400, 'service' => is_file(self::$unit)];
    }

    public function aktiv(): bool { return $this->stand()['zustand'] !== 'aus'; }

    /** Ist dieses Modul wegen der Lizenz gesperrt? */
    public function gesperrt(string $modul): bool { return $this->stand()['zustand'] === 'gesperrt' && !in_array($modul, self::FREI, true); }

    /** Kurzer Hinweis für Admins auf jeder Seite der Basis (leer, wenn alles in Ordnung ist). */
    public function hinweis(): string {
        $s = $this->stand();
        return match ($s['zustand']) {
            'frist' => 'Lizenz: ' . $s['grund'] . ' In ' . $s['rest_tage'] . ($s['rest_tage'] === 1 ? ' Tag' : ' Tagen') . ' (ab ' . date('d.m.Y', $s['sperre_ab']) . ') werden die Module außer Telefon und Fax gesperrt.',
            'gesperrt' => 'Lizenz: ' . $s['grund'] . ' Die Module außer Telefon und Fax sind gesperrt.',
            'ok' => $s['bald'] ? 'Lizenz: Der Schlüssel läuft am ' . date('d.m.Y', $s['gueltig_bis']) . ' ab.' : '',
            default => '',
        };
    }

    public function setKey(string $key): void {
        $key = strtoupper(trim($key));
        if (!preg_match(self::MUSTER, $key)) throw new Problem('Der Lizenzschlüssel hat nicht die richtige Form (PH-XXXXX-XXXXX-XXXXX-XXXXX-XXXXX).', 422);
        $this->write(['action' => 'schluessel', 'schluessel' => $key]);
    }

    public function check(): void { $this->write(['action' => 'pruefen']); }

    private function request(): string { return $this->db->directory . '/anfragen/lizenz.json'; }

    private function write(array $request): void {
        if (!$this->aktiv()) throw new Problem('Auf diesem Server ist keine Lizenzprüfung eingerichtet.', 409);
        if (!is_file(self::$unit)) throw new Problem('Der Lizenz-Dienst ist nicht eingerichtet. Bitte den Installer ausführen.', 503);
        if (is_file($this->request())) throw new Problem('Die letzte Anfrage wird noch bearbeitet. Bitte kurz warten.', 409);
        $dir = dirname($this->request());
        if (!is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        $tmp = $dir . '/.lizenz.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, json_encode($request, JSON_THROW_ON_ERROR)) === false || !chmod($tmp, 0600) || !rename($tmp, $this->request())) {
            @unlink($tmp);
            throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        }
        $this->stand = null;
    }
}
