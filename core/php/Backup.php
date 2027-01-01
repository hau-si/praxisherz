<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Datensicherung im Webinterface. Gesichert, geprüft und wiederhergestellt wird vom root-Dienst praxisherz-sicherung
 * (core/lib/praxisherz/sicherung.py). Das Webinterface liest den Status und – nur bis zur Bestätigung „gedruckt“ – das
 * Schlüsselblatt; das Sicherungspasswort selbst kann es nicht lesen.
 */
final class Backup {
    public static string $state = '/var/lib/praxisherz/sicherung';
    public static string $unit = '/etc/systemd/system/praxisherz-sicherung.path';

    /** Onlinespeicher (S3) mit Rechenzentrum in Deutschland: Kennung → [Name, Endpunkt → Ort]. Gleiche Liste in sicherung.py (Test). */
    public const ANBIETER = [
        'hetzner' => ['Hetzner Object Storage', ['fsn1.your-objectstorage.com' => 'Falkenstein', 'nbg1.your-objectstorage.com' => 'Nürnberg']],
        'ionos' => ['IONOS Object Storage', ['s3.eu-central-3.ionoscloud.com' => 'Berlin', 's3.eu-central-4.ionoscloud.com' => 'Frankfurt', 's3.eu-central-1.ionoscloud.com' => 'Frankfurt, ältere Buckets']],
        'synology' => ['Synology C2 Object Storage', ['eu-001.s3.synologyc2.net' => 'Europa 1', 'eu-002.s3.synologyc2.net' => 'Europa 2']],
        'andere' => ['Anderer Anbieter (S3)', []],
    ];

    public function __construct(private Database $db, private Modules $modules) {}

    public function status(): array {
        $s = json_decode((string)@file_get_contents(self::$state . '/status.json'), true);
        $s = is_array($s) ? $s : [];
        $parts = ['core' => 'Basis'];
        foreach ($this->modules->all() as $id => $m) if (!empty($m['backup'])) $parts[$id] = $this->modules->name($id);
        return ['eingerichtet' => (int)($s['eingerichtet'] ?? 0) > 0, 'warnungen' => array_values(array_filter((array)($s['warnungen'] ?? ['Die Datensicherung ist noch nicht eingerichtet.']), 'is_string')),
            'letzte_sicherung' => is_array($s['letzte_sicherung'] ?? null) ? $s['letzte_sicherung'] : null, 'letzte_pruefung' => is_array($s['letzte_pruefung'] ?? null) ? $s['letzte_pruefung'] : null,
            'letzte_probe' => is_array($s['letzte_probe'] ?? null) ? $s['letzte_probe'] : null, 'letztes_aufraeumen' => is_array($s['letztes_aufraeumen'] ?? null) ? $s['letztes_aufraeumen'] : null,
            'letzte' => is_array($s['letzte'] ?? null) ? View::frisch($s['letzte']) : null, 'laeuft' => (string)($s['laeuft'] ?? ''),
            'schnappschuesse' => array_values(array_filter((array)($s['schnappschuesse'] ?? []), fn($x) => is_array($x) && preg_match('/^[0-9a-f]{8,16}$/', (string)($x['id'] ?? '')))),
            'blatt' => is_file(self::$state . '/blatt.html'), 'zeitplan' => self::schedule($s['zeitplan'] ?? null), 'aufbewahren' => self::aufbewahren($s['aufbewahren'] ?? null), 'umfang' => $this->umfang($s['umfang'] ?? null), 'netzordner' => self::netzordner($s['netzordner'] ?? null),
            'ziel_lokal' => is_bool($s['ziel_lokal'] ?? null) ? $s['ziel_lokal'] : null, 'platz' => self::platz($s['platz'] ?? null), 'reste' => self::reste($s['reste'] ?? null),
            'mail_an' => array_values(array_filter((array)($s['mail_an'] ?? []), fn($a) => is_string($a) && filter_var($a, FILTER_VALIDATE_EMAIL))),
            'online' => self::onlineInfo($s['online'] ?? null), 'online_sicherung' => is_array($s['online_sicherung'] ?? null) ? $s['online_sicherung'] : null,
            'online_pruefung' => is_array($s['online_pruefung'] ?? null) ? $s['online_pruefung'] : null,
            'letzte_mail' => is_array($s['letzte_mail'] ?? null) ? $s['letzte_mail'] : null, 'export' => $this->exportInfo($s['export'] ?? null), 'teile' => $parts, 'pending' => is_file($this->request()), 'service' => is_file(self::$unit)];
    }

    /** Gespeicherte Aufbewahrung (gleich KEEP_DEFAULT in sicherung.py, wenn noch nichts gespeichert ist). */
    public const AUFBEWAHREN = ['daily' => 7, 'weekly' => 4, 'monthly' => 12, 'yearly' => 3];
    /** Platzbedarf je Teil (Bytes vor Kompression) und belegter Platz im Ziel; null, solange noch keine Sicherung lief. */
    private static function platz(mixed $p): ?array {
        if (!is_array($p) || !is_array($p['teile'] ?? null)) return null;
        $teile = [];
        foreach ($p['teile'] as $id => $b) if (is_string($id) && preg_match('/^[a-z][a-z0-9-]{1,40}$/D', $id) && is_int($b) && $b >= 0) $teile[$id] = $b;
        arsort($teile);
        $ziel = static function (mixed $z): ?array {
            if (!is_array($z) || !is_int($z['belegt'] ?? null)) return null;
            return ['belegt' => max(0, $z['belegt']), 'voll' => is_int($z['voll'] ?? null) ? max(0, $z['voll']) : 0, 'anzahl' => is_int($z['anzahl'] ?? null) ? max(0, $z['anzahl']) : 0];
        };
        return ['teile' => $teile, 'zeit' => (int)($p['zeit'] ?? 0), 'ziel' => $ziel($p['ziel'] ?? null), 'online' => $ziel($p['online'] ?? null)];
    }

    /** Bisherige Daten eines unterbrochenen Wiederherstellens, die noch im Zwischenordner liegen: [['pfad', 'bytes', 'zeit']]. */
    private static function reste(mixed $liste): array {
        $out = [];
        foreach (is_array($liste) ? $liste : [] as $r) {
            if (is_array($r) && is_string($r['pfad'] ?? null) && $r['pfad'] !== '') $out[] = ['pfad' => $r['pfad'], 'bytes' => (float)($r['bytes'] ?? 0), 'zeit' => (int)($r['zeit'] ?? 0)];
        }
        return $out;
    }

    /** Netzwerkordner aus Einrichtung → Verbindungen, die mit in die Sicherung können: [id => ['name', 'art', 'an', 'erstes', 'online']]. */
    private static function netzordner(mixed $liste): array {
        $out = [];
        foreach (is_array($liste) ? $liste : [] as $n) {
            if (!is_array($n) || !preg_match('/^[a-z0-9][a-z0-9-]{1,30}$/D', (string)($n['id'] ?? ''))) continue;
            $out[(string)$n['id']] = ['name' => (string)($n['name'] ?? $n['id']), 'art' => ($n['art'] ?? '') === 'sftp' ? 'sftp' : 'smb', 'an' => ($n['an'] ?? false) === true,
                'erstes' => ($n['erstes'] ?? false) === true, 'online' => ($n['online'] ?? false) === true];
        }
        return $out;
    }

    /** Wählbare Teile der Sicherung je Modul (module.toml [[backup.optional]]) mit dem Stand: [modul => ['name', 'teile' => [id => ['label', 'an']]]]. */
    private function umfang(mixed $wahl): array {
        $out = [];
        foreach ($this->modules->all() as $id => $m) {
            if (empty($m['backup'])) continue;
            $teile = [];
            foreach ((array)($m['backup']['optional'] ?? []) as $o) {
                $w = is_array($wahl) && is_array($wahl[$id] ?? null) ? ($wahl[$id][$o['id']] ?? null) : null;
                $teile[(string)$o['id']] = ['label' => (string)$o['label'], 'an' => is_bool($w) ? $w : (bool)($o['default'] ?? false)];
            }
            $out[$id] = ['name' => $this->modules->name($id), 'teile' => $teile];
        }
        return $out;
    }

    private static function aufbewahren(mixed $a): array {
        $out = self::AUFBEWAHREN;
        if (is_array($a)) foreach ($out as $k => $_) if (is_int($a[$k] ?? null) && $a[$k] >= 0 && $a[$k] <= 1000) $out[$k] = $a[$k];
        return $out;
    }

    /** Angaben zum Onlinespeicher für die Anzeige; Zugangsdaten stehen nie im Status. */
    private static function onlineInfo(mixed $o): ?array {
        $t = fn(string $k) => mb_substr((string)($o[$k] ?? ''), 0, 260);
        if (is_array($o) && ($o['anbieter'] ?? '') === 'sftp') {
            return ['anbieter' => 'sftp', 'name' => $t('name') ?: 'SFTP-Speicher', 'ort' => '', 'endpunkt' => $t('endpunkt'), 'bucket' => '', 'ordner' => $t('ordner'), 'seit' => (int)($o['seit'] ?? 0)];
        }
        if (!is_array($o) || !isset(self::ANBIETER[(string)($o['anbieter'] ?? '')])) return null;
        return ['anbieter' => $t('anbieter'), 'name' => self::ANBIETER[$t('anbieter')][0], 'ort' => self::ANBIETER[$t('anbieter')][1][$t('endpunkt')] ?? '', 'endpunkt' => $t('endpunkt'),
            'bucket' => $t('bucket'), 'ordner' => $t('ordner'), 'seit' => (int)($o['seit'] ?? 0)];
    }

    /** Onlinespeicher als zweite Sicherung anbinden. Die Zugangsdaten gehen nur in die Anfragedatei (0600) an den root-Dienst, der sie prüft. */
    public function online(array $in, string $practice): void {
        [$anbieter, $ort] = array_pad(explode('|', (string)($in['wahl'] ?? ''), 2), 2, '');
        if ($anbieter === 'sftp') {
            // Speicher mit SFTP-Zugang aus „Verbindungen“ (z. B. Hetzner Storage Box); der root-Dienst prüft, dass es ihn gibt.
            if (!preg_match('/^[a-z][a-z0-9-]{1,30}$/D', $ort)) throw new Problem('Bitte einen Speicher wählen.', 422);
            $ordner = trim((string)($in['ordner'] ?? ''));
            if (strlen($ordner) > 200 || preg_match('/[\x00-\x1f]/', $ordner)) throw new Problem('Ordner ungültig.', 422);
            if (!$this->status()['eingerichtet']) throw new Problem('Bitte zuerst die Datensicherung einrichten (Einrichtung → Sicherung → Ziel der Sicherung).', 422);
            $this->write(['action' => 'online-einrichten', 'online' => ['art' => 'ziel', 'id' => $ort, 'ordner' => $ordner === '' || $ordner === 'praxisherz' ? 'praxisherz-sicherung' : $ordner], 'praxis' => $practice]);
            return;
        }
        if (!isset(self::ANBIETER[$anbieter])) throw new Problem('Bitte einen Anbieter wählen.', 422);
        $orte = self::ANBIETER[$anbieter][1];
        $endpunkt = $orte ? $ort : strtolower(rtrim(preg_replace('~^https://~i', '', trim((string)($in['endpunkt'] ?? ''))) ?? '', '/'));
        if ($orte ? !isset($orte[$endpunkt]) : $endpunkt === '') throw new Problem($orte ? 'Bitte einen Standort wählen.' : 'Bitte die Adresse des Anbieters eintragen (z. B. s3.example.org).', 422);
        $o = ['anbieter' => $anbieter, 'endpunkt' => $endpunkt, 'region' => $orte ? '' : trim((string)($in['region'] ?? '')), 'bucket' => trim((string)($in['bucket'] ?? '')),
            'ordner' => trim((string)($in['ordner'] ?? '')) ?: 'praxisherz', 'kennung' => trim((string)($in['kennung'] ?? '')), 'geheim' => trim((string)($in['geheim'] ?? ''))];
        if ($o['bucket'] === '' || $o['kennung'] === '' || $o['geheim'] === '') throw new Problem('Bitte Bucket, Zugangsschlüssel und geheimen Schlüssel eintragen.', 422);
        foreach ($o as $v) if (strlen($v) > 260 || preg_match('/[\x00-\x1f]/', $v)) throw new Problem('Angaben zum Onlinespeicher ungültig.', 422);
        if (!$this->status()['eingerichtet']) throw new Problem('Bitte zuerst die Datensicherung einrichten (Einrichtung → Sicherung → Ziel der Sicherung).', 422);
        $this->write(['action' => 'online-einrichten', 'online' => $o, 'praxis' => $practice]);
    }

    private static function schedule(mixed $z): array {
        $z = is_array($z) ? $z : [];
        return ['haeufigkeit' => in_array($z['haeufigkeit'] ?? '', ['taeglich', 'woechentlich', 'monatlich'], true) ? $z['haeufigkeit'] : 'taeglich',
            'uhrzeit' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', (string)($z['uhrzeit'] ?? '')) ? (string)$z['uhrzeit'] : '02:30',
            'wochentag' => max(0, min(6, (int)($z['wochentag'] ?? 6))), 'tag' => max(1, min(28, (int)($z['tag'] ?? 1)))];
    }

    public function setSchedule(string $freq, string $time, string $weekday, string $day): void {
        if (!in_array($freq, ['taeglich', 'woechentlich', 'monatlich'], true)) throw new Problem('Bitte täglich, wöchentlich oder monatlich wählen.', 422);
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time)) throw new Problem('Uhrzeit bitte als HH:MM.', 422);
        if (!ctype_digit($weekday) || (int)$weekday > 6 || !ctype_digit($day) || (int)$day < 1 || (int)$day > 28) throw new Problem('Wochentag oder Tag ungültig.', 422);
        $this->write(['action' => 'zeitplan', 'zeitplan' => ['haeufigkeit' => $freq, 'uhrzeit' => $time, 'wochentag' => (int)$weekday, 'tag' => (int)$day]]);
    }

    public function setRecipients(string $list): void {
        $addrs = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $list) ?: [])));
        if (count($addrs) > 5) throw new Problem('Höchstens 5 Empfänger.', 422);
        foreach ($addrs as $a) if (!filter_var($a, FILTER_VALIDATE_EMAIL)) throw new Problem('Keine gültige E-Mail-Adresse: ' . mb_substr($a, 0, 60), 422);
        $this->write(['action' => 'mail-an', 'an' => $addrs]);
    }

    private function exportInfo(mixed $e): ?array {
        if (!is_array($e) || !preg_match('/^(?:praxisherz|praxisherz)-einstellungen-\d{8}-\d{6}\.kse$/D', (string)($e['datei'] ?? '')) || !is_file(self::$state . '/export/' . $e['datei'])) return null;
        return ['datei' => (string)$e['datei'], 'zeit' => (int)($e['zeit'] ?? 0), 'groesse' => (int)($e['groesse'] ?? 0), 'dateien' => (int)($e['dateien'] ?? 0),
            'mit_sicherungspasswort' => ($e['mit_sicherungspasswort'] ?? false) === true];
    }

    /** Export der Einstellungen anstoßen. Das Passwort geht nur in die Anfragedatei (0600) an den root-Dienst. */
    public function export(string $password, string $repeat, bool $withBackupPassword, bool $withUsers = true): void {
        if (mb_strlen($password) < 12) throw new Problem('Das Passwort für den Export braucht mindestens 12 Zeichen.', 422);
        if (mb_strlen($password) > 200 || preg_match('/[\x00-\x1f]/', $password)) throw new Problem('Passwort ungültig.', 422);
        if (!hash_equals($password, $repeat)) throw new Problem('Die beiden Passwörter stimmen nicht überein.', 422);
        $this->write(['action' => 'export', 'passwort' => $password, 'mit_sicherungspasswort' => $withBackupPassword, 'mit_benutzern' => $withUsers]);
    }

    /** Pfad der fertigen Export-Datei (zum Herunterladen). */
    public function exportFile(): array {
        $e = $this->status()['export'];
        if (!$e) throw new Problem('Es liegt kein Export bereit.', 404);
        return [self::$state . '/export/' . $e['datei'], $e['datei']];
    }

    public function count(): int { return count($this->status()['warnungen']); }

    /** Schlüsselblatt (enthält das Passwort) – nur solange es nicht als gedruckt bestätigt ist. */
    public function sheet(): string {
        $html = @file_get_contents(self::$state . '/blatt.html');
        if (!is_string($html) || !str_starts_with($html, '<!doctype html>')) throw new Problem('Das Schlüsselblatt ist nicht mehr vorhanden (schon als gedruckt bestätigt).', 404);
        return $html;
    }

    public function setup(array $in, string $practice): void {
        $art = (string)($in['art'] ?? '');
        $ziel = match ($art) {
            'ziel' => ['art' => 'ziel', 'id' => (string)($in['id'] ?? ''), 'ordner' => trim((string)($in['ordner'] ?? '')) ?: 'praxisherz-sicherung'],
            'rest' => ['art' => 'rest', 'url' => trim((string)($in['url'] ?? '')), 'benutzer' => trim((string)($in['benutzer'] ?? '')), 'passwort' => (string)($in['passwort'] ?? '')],
            'lokal' => ['art' => 'lokal', 'pfad' => trim((string)($in['pfad'] ?? ''))],
            default => throw new Problem('Bitte ein Ziel wählen.', 422),
        };
        $this->write(['action' => 'einrichten', 'ziel' => $ziel, 'praxis' => $practice]);
    }

    public function action(string $action, array $extra = []): void {
        if (!in_array($action, ['jetzt', 'pruefen', 'probe', 'aufraeumen', 'blatt-gedruckt', 'nas-schnappschuesse', 'aufbewahren', 'umfang', 'netz-zurueck', 'wiederherstellen', 'schnappschuesse', 'reste-loeschen', 'export-loeschen', 'zeitplan', 'mail-an', 'blatt-neu', 'online-entfernen', 'online-pruefen'], true)) {
            throw new Problem('Unbekannte Aktion.', 422);
        }
        if ($action === 'netz-zurueck' && empty($this->status()['netzordner'][(string)($extra['id'] ?? '')]['an'])) throw new Problem('Unbekannter Netzwerkordner.', 422);
        if ($action === 'wiederherstellen') {
            if (!isset($this->status()['teile'][(string)($extra['teil'] ?? '')])) throw new Problem('Unbekannter Teil.', 422);
            if (!preg_match('/^[0-9a-f]{8,16}$/D', (string)($extra['snapshot'] ?? ''))) throw new Problem('Unbekannte Sicherung.', 422);
        }
        $this->write(['action' => $action] + $extra);
    }

    private function request(): string { return $this->db->directory . '/anfragen/sicherung.json'; }

    private function write(array $request): void {
        if (!is_file(self::$unit)) throw new Problem('Der Sicherungsdienst ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        if (is_file($this->request()) || $this->status()['laeuft'] !== '') throw new Problem('Es läuft gerade ein Vorgang der Sicherung. Bitte warten.', 409);
        $dir = dirname($this->request());
        if (!is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        $tmp = $dir . '/.sicherung.' . bin2hex(random_bytes(4));
        $fh = fopen($tmp, 'x');
        if (!$fh) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        chmod($tmp, 0600);
        fwrite($fh, json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        fclose($fh);
        if (!rename($tmp, $this->request())) { @unlink($tmp); throw new Problem('Anfrage konnte nicht gespeichert werden.', 500); }
    }
}
