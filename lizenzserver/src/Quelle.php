<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Releases aus dem privaten GitHub-Repository holen und an lizenzierte Praxisserver weiterreichen. Der GitHub-Zugang liegt nur hier.
 * Die Liste wird 5 Minuten, jede Datei für den Updater dauerhaft im Ordner `cache` aufbewahrt (ältere als 60 Tage werden entfernt).
 * Dateien der Download-Seite holt der Browser direkt bei GitHub (signierte Adresse, siehe downloadAdresse).
 * Für Tests: Quelle „ordner:<Pfad>“ mit releases.json (Felder wie GitHub: tag_name, prerelease, draft, body, published_at, assets[name,id,size]) und den Dateien.
 */
final class Quelle {
    private const TAG = '/^(core|[a-z][a-z0-9-]{1,28})-v(\d[0-9A-Za-z.-]*)$/D';
    private const NAME = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}$/D';
    /** Dateien für die Download-Seite: Name => Release (Workflows iso.yml und vm.yml, nur aus main). Kein Teil für den Updater. */
    public const DOWNLOADS = ['praxisherz-vm.ova' => 'vm-abbild', 'praxisherz-vm-hyperv.zip' => 'vm-abbild', 'praxisherz-start.iso' => 'start-iso'];
    public const MAX_DOWNLOAD = 2000 * 1024 * 1024;
    public const MAX = 300 * 1024 * 1024;

    public function __construct(private string $quelle, private string $token, private string $cache) {
        if (!is_dir($cache)) mkdir($cache, 0700, true);
    }

    /** Rohliste von GitHub (zwischengespeichert). */
    private function roh(): array {
        $datei = $this->cache . '/releases.json';
        if (is_file($datei) && filemtime($datei) > time() - 300) {
            $c = json_decode((string)file_get_contents($datei), true);
            if (is_array($c)) return $c;
        }
        if (str_starts_with($this->quelle, 'ordner:')) {
            $liste = json_decode((string)file_get_contents(substr($this->quelle, 7) . '/releases.json'), true);
        } else {
            $liste = json_decode($this->github('https://api.github.com/repos/' . $this->repo() . '/releases?per_page=100', 'application/vnd.github+json'), true);
        }
        if (!is_array($liste)) throw new Fehler('Release-Liste nicht lesbar.');
        $out = [];
        foreach ($liste as $r) {
            if (!is_array($r) || ($r['draft'] ?? false)) continue;
            $tag = (string)($r['tag_name'] ?? '');
            $download = in_array($tag, self::DOWNLOADS, true);
            if (!preg_match(self::TAG, $tag) && !$download) continue;
            $assets = [];
            foreach ((array)($r['assets'] ?? []) as $a) {
                if (is_array($a) && preg_match(self::NAME, (string)($a['name'] ?? '')) && (int)($a['size'] ?? 0) <= ($download ? self::MAX_DOWNLOAD : self::MAX)) $assets[$a['name']] = ['id' => (int)($a['id'] ?? 0), 'size' => (int)($a['size'] ?? 0)];
            }
            $out[] = ['tag' => $r['tag_name'], 'prerelease' => (bool)($r['prerelease'] ?? false), 'notes' => mb_substr((string)($r['body'] ?? ''), 0, 4000),
                'published' => substr((string)($r['published_at'] ?? ''), 0, 20), 'assets' => $assets];
        }
        file_put_contents($datei . '.neu', json_encode($out), LOCK_EX);
        rename($datei . '.neu', $datei);
        return $out;
    }

    private function repo(): string {
        if (!preg_match('#^github:([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)$#D', $this->quelle, $m)) throw new Fehler('Quelle falsch eingestellt.');
        return $m[1];
    }

    /** Liste im Format des Updaters der Basis (update.py): part, version, prerelease, notes, published, assets: Name → Adresse beim Lizenzserver. */
    public function releases(string $basis): array {
        $out = [];
        foreach ($this->roh() as $r) {
            if (!preg_match(self::TAG, $r['tag'], $m)) continue;   // start-iso gehört nicht zum Updater
            $assets = [];
            foreach ($r['assets'] as $name => $_) $assets[$name] = $basis . '/v1/datei/' . $r['tag'] . '/' . $name;
            $out[] = ['part' => $m[1], 'version' => $m[2], 'prerelease' => $r['prerelease'], 'notes' => $r['notes'], 'published' => $r['published'], 'assets' => $assets];
        }
        return $out;
    }

    /** Pfad der Datei im Cache (lädt sie beim ersten Mal). Nur Dateien, die in der Release-Liste stehen. */
    public function datei(string $tag, string $name): string {
        if (!preg_match(self::TAG, $tag) || !preg_match(self::NAME, $name)) throw new Fehler('Datei nicht gefunden.', 404);
        $asset = null;
        foreach ($this->roh() as $r) if ($r['tag'] === $tag) $asset = $r['assets'][$name] ?? null;
        if (!$asset) throw new Fehler('Datei nicht gefunden.', 404);
        return $this->holen($asset, $name, $this->cache . '/' . $tag . '__' . $name);
    }

    /** Lädt eine Datei des Releases in den Cache (einmal), prüft die Größe. */
    private function holen(array $asset, string $name, string $ziel): string {
        if (is_file($ziel) && filesize($ziel) === $asset['size']) { @touch($ziel); return $ziel; }
        $tmp = $ziel . '.' . bin2hex(random_bytes(4));
        try {
            if (str_starts_with($this->quelle, 'ordner:')) {
                if (!copy(substr($this->quelle, 7) . '/' . $name, $tmp)) throw new Fehler('Datei nicht lesbar.');
            } else {
                $this->github('https://api.github.com/repos/' . $this->repo() . '/releases/assets/' . $asset['id'], 'application/octet-stream', $tmp);
            }
            if (filesize($tmp) !== $asset['size']) throw new Fehler('Datei unvollständig geladen.');
            rename($tmp, $ziel);
        } finally {
            @unlink($tmp);
        }
        $this->aufraeumen();
        return $ziel;
    }

    /**
     * Angaben zu den Dateien der Download-Seite (nur vorhandene): Name => Größe, Datum, SHA-256 und Stand aus den Notizen der Workflows
     * („SHA-256 <name>: …“, bei der Start-ISO „SHA-256: …“).
     * @return array<string, array{groesse:int, datum:string, sha256:string, stand:string}>
     */
    public function downloads(): array {
        $out = [];
        $roh = $this->roh();
        foreach (self::DOWNLOADS as $name => $tag) {   // Reihenfolge wie auf der Seite
            foreach ($roh as $r) {
                if ($r['tag'] !== $tag || !isset($r['assets'][$name])) continue;
                preg_match('/SHA-256 ' . preg_quote($name, '/') . ':\s*([0-9a-f]{64})/', $r['notes'], $sha) || preg_match('/SHA-256:\s*([0-9a-f]{64})/', $r['notes'], $sha);
                preg_match('/Stand:\s*([0-9a-f]{7,40})/', $r['notes'], $stand);
                $out[$name] = ['groesse' => $r['assets'][$name]['size'], 'datum' => $r['published'], 'sha256' => $sha[1] ?? '', 'stand' => substr($stand[1] ?? '', 0, 7)];
            }
        }
        return $out;
    }

    /** Pfad einer Datei der Download-Seite im Cache. Der Name enthält die Kennung bei GitHub: eine neu gebaute Datei wird neu geladen, die alte gelöscht. */
    public function downloadDatei(string $name): string {
        $tag = self::DOWNLOADS[$name] ?? throw new Fehler('Datei nicht gefunden.', 404);
        $asset = null;
        foreach ($this->roh() as $r) if ($r['tag'] === $tag) $asset = $r['assets'][$name] ?? null;
        if (!$asset) throw new Fehler('Die Datei ist gerade nicht verfügbar.', 404);
        $ziel = $this->cache . '/' . $tag . '-' . (int)$asset['id'] . '__' . $name;
        foreach (glob($this->cache . '/' . $tag . '-*__' . $name) ?: [] as $alt) if ($alt !== $ziel) @unlink($alt);
        return $this->holen($asset, $name, $ziel);
    }

    /**
     * Adresse, unter der der Browser eine Datei der Download-Seite direkt bei GitHub holt: GitHub antwortet auf die Asset-Anfrage mit dem Token
     * dieses Servers mit einer kurzlebigen, signierten Adresse (wenige Minuten gültig). Geht bei öffentlichem wie privatem Repository; der Token
     * verlässt den Server nicht, und hier wird nichts zwischengespeichert. Null bei der Quelle „ordner:“ (Tests): dann liefert der Server selbst aus.
     */
    public function downloadAdresse(string $name): ?string {
        $tag = self::DOWNLOADS[$name] ?? throw new Fehler('Datei nicht gefunden.', 404);
        $asset = null;
        foreach ($this->roh() as $r) if ($r['tag'] === $tag) $asset = $r['assets'][$name] ?? null;
        if (!$asset) throw new Fehler('Die Datei ist gerade nicht verfügbar.', 404);
        if (str_starts_with($this->quelle, 'ordner:')) return null;
        // Kopien aus der Zeit, als der Server selbst auslieferte, belegen nur Platz.
        foreach (glob($this->cache . '/' . $tag . '-*__' . $name) ?: [] as $alt) @unlink($alt);
        $kopf = ['User-Agent: praxisherz-lizenzserver', 'Accept: application/octet-stream', 'X-GitHub-Api-Version: 2022-11-28'];
        if ($this->token !== '') $kopf[] = 'Authorization: Bearer ' . $this->token;
        $c = curl_init('https://api.github.com/repos/' . $this->repo() . '/releases/assets/' . (int)$asset['id']);
        // Nicht folgen: nur die Weiterleitung abholen, die Datei selbst lädt der Browser.
        curl_setopt_array($c, [CURLOPT_HTTPHEADER => $kopf, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 30]);
        $r = curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $ziel = (string)curl_getinfo($c, CURLINFO_REDIRECT_URL);
        $fehler = curl_error($c);
        if ($r === false || !in_array($code, [301, 302, 303, 307], true) || !str_starts_with($ziel, 'https://')) {
            throw new Fehler('GitHub antwortet nicht wie erwartet (' . ($code ?: $fehler) . ').' . ($code === 401 || $code === 404 ? ' Zugang (Token) prüfen.' : ''), 502);
        }
        return $ziel;
    }

    private function aufraeumen(): void {
        foreach (glob($this->cache . '/*__*') ?: [] as $f) if (is_file($f) && filemtime($f) < time() - 60 * 86400) @unlink($f);
    }

    /** Prüft den Zugang (für die Verwaltungsseite): Anzahl der Releases oder Fehlermeldung. */
    public function pruefen(): string {
        @unlink($this->cache . '/releases.json');
        try {
            $teile = array_filter($this->roh(), fn($r) => !in_array($r['tag'], self::DOWNLOADS, true));
            $dl = $this->downloads();
            return count($teile) . ' Releases gefunden' . ($dl ? ', zum Herunterladen: ' . implode(', ', array_keys($dl)) : '');
        } catch (\Throwable $e) {
            return 'Fehler: ' . $e->getMessage();
        }
    }

    private function github(string $url, string $accept, ?string $ziel = null): string {
        $kopf = ['User-Agent: praxisherz-lizenzserver', 'Accept: ' . $accept, 'X-GitHub-Api-Version: 2022-11-28'];
        if ($this->token !== '') $kopf[] = 'Authorization: Bearer ' . $this->token;
        $c = curl_init($url);
        $fh = $ziel !== null ? fopen($ziel, 'wb') : null;
        // Die Weiterleitung auf den Dateispeicher bekommt den Zugang nicht mit (curl lässt Authorization bei fremdem Host weg).
        curl_setopt_array($c, [CURLOPT_HTTPHEADER => $kopf, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $ziel !== null ? 600 : 30] + ($fh ? [CURLOPT_FILE => $fh] : [CURLOPT_RETURNTRANSFER => true]));
        $r = curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $fehler = curl_error($c);
        if ($fh) fclose($fh);
        if ($r === false || $code !== 200) {
            throw new Fehler('GitHub antwortet nicht wie erwartet (' . ($code ?: $fehler) . ').' . ($code === 401 || $code === 404 ? ' Zugang (Token) prüfen.' : ''), 502);
        }
        return $ziel !== null ? '' : (string)$r;
    }
}
