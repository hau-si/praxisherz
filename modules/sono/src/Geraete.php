<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Sonogeräte der Praxis. Jedes Gerät meldet sich mit seinem eigenen Namen („AE-Titel“) und spricht den Server unter einem eigenen
 * Servernamen an; so bekommt jedes Gerät seine eigene Warteliste. Ein Gerät kann Arbeitsplätzen der Basis zugeordnet sein und ist dort
 * beim Auftrag vorgewählt; sonst gilt das Gerät, das an diesem Arbeitsplatz zuletzt gewählt wurde.
 */
final class Geraete {
    public const MAX = 10;
    public const ZEICHENSAETZE = ['latin1' => 'Westeuropäisch (ISO 8859-1, für die meisten Geräte)', 'utf8' => 'Unicode (UTF-8)'];

    /** @return list<array<string,mixed>> */
    public static function liste(bool $nurAktive = false): array {
        $aus = [];
        foreach (Speicher::pdo()->query('SELECT * FROM geraete' . ($nurAktive ? ' WHERE aktiv = 1' : '') . ' ORDER BY name COLLATE NOCASE, id')->fetchAll() as $g) $aus[] = self::form($g);
        return $aus;
    }

    public static function eins(int $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM geraete WHERE id = ?');
        $s->execute([$id]);
        $g = $s->fetch();
        return $g ? self::form($g) : null;
    }

    private static function form(array $g): array {
        $p = json_decode((string)$g['plaetze'], true);
        $g['plaetze'] = array_values(array_filter(is_array($p) ? $p : [], static fn($x) => is_array($x) && is_string($x['id'] ?? null) && is_string($x['name'] ?? null)));
        $profil = json_decode((string)$g['profil'], true);
        $g['profil'] = Messwerte::profilPruefen(is_array($profil) ? $profil : [])['profil'];
        foreach (['id', 'aktiv', 'gesehen', 'ip_fremd_zeit'] as $f) $g[$f] = (int)$g[$f];
        return $g;
    }

    /** Legt ein Gerät an (id 0) oder ändert es. Wirft InvalidArgumentException mit verständlicher Meldung. */
    public static function speichern(int $id, array $e): int {
        $pdo = Speicher::pdo();
        $name = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)($e['name'] ?? ''))), 0, 40);
        $ae = strtoupper(trim((string)($e['ae'] ?? '')));
        $server = strtoupper(trim((string)($e['server_ae'] ?? '')));
        if ($name === '') throw new \InvalidArgumentException('Bitte einen Namen für das Gerät eintragen (z. B. „Sono Zimmer 2“).');
        if (!preg_match('/^[A-Z0-9_-]{1,16}$/D', $ae)) throw new \InvalidArgumentException('Der Name des Geräts (AE-Titel) darf nur Buchstaben, Ziffern, „_“ und „-“ enthalten, höchstens 16 Zeichen.');
        // Beim Ändern bleibt der Servername (er ist am Gerät eingetragen); neue Geräte bekommen einen, den man nicht erraten kann
        if ($server === '' && $id !== 0) $server = (string)(self::eins($id)['server_ae'] ?? '');
        if ($server === '') { $server = 'PH'; for ($i = 0; $i < 8; $i++) $server .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)]; }
        $ip = trim((string)($e['ip'] ?? ''));
        if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) throw new \InvalidArgumentException('Die IP-Adresse des Geräts besteht aus vier Zahlen, z. B. 192.0.2.50. Sie steht am Gerät bei den Netzwerk-Einstellungen.');
        if ($ip !== '') $ip = (string)long2ip((int)ip2long($ip));
        if (!preg_match('/^[A-Z0-9_-]{1,16}$/D', $server)) throw new \InvalidArgumentException('Der Servername (AE-Titel des Servers) darf nur Buchstaben, Ziffern, „_“ und „-“ enthalten, höchstens 16 Zeichen.');
        if ($server === $ae) throw new \InvalidArgumentException('Gerätename und Servername müssen verschieden sein.');
        $zs = isset(self::ZEICHENSAETZE[(string)($e['zeichensatz'] ?? '')]) ? (string)$e['zeichensatz'] : 'latin1';
        $aktiv = !empty($e['aktiv']) || $id === 0 ? 1 : 0;
        foreach (['ae' => [$ae, 'Diesen Gerätenamen (AE-Titel) gibt es schon.'], 'server_ae' => [$server, 'Diesen Servernamen nutzt schon ein anderes Gerät; jedes Gerät braucht einen eigenen.']] as $feld => [$wert, $meldung]) {
            $s = $pdo->prepare("SELECT 1 FROM geraete WHERE $feld = ? AND id != ?");
            $s->execute([$wert, $id]);
            if ($s->fetchColumn()) throw new \InvalidArgumentException($meldung);
        }
        if ($id === 0) {
            if ((int)$pdo->query('SELECT COUNT(*) FROM geraete')->fetchColumn() >= self::MAX) throw new \InvalidArgumentException('Mehr als ' . self::MAX . ' Geräte sind nicht vorgesehen.');
            $pdo->prepare('INSERT INTO geraete (name, ae, server_ae, zeichensatz, ip, aktiv) VALUES (?, ?, ?, ?, ?, 1)')->execute([$name, $ae, $server, $zs, $ip]);
            $pdo->prepare('DELETE FROM unbekannt WHERE UPPER(ae) = ?')->execute([$ae]);
            return (int)$pdo->lastInsertId();
        }
        $pdo->prepare('UPDATE geraete SET name = ?, ae = ?, server_ae = ?, zeichensatz = ?, aktiv = ?, ip = ?, ip_fremd = CASE WHEN ip = ? THEN ip_fremd ELSE \'\' END WHERE id = ?')->execute([$name, $ae, $server, $zs, $aktiv, $ip, $ip, $id]);
        return $id;
    }

    /** Gerät entfernen; Untersuchungen bleiben (ohne Gerät). */
    public static function loeschen(int $id): void {
        $pdo = Speicher::pdo();
        $pdo->prepare('UPDATE studien SET geraet = 0 WHERE geraet = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM geraete WHERE id = ?')->execute([$id]);
    }

    /** Arbeitsplatz (aus $k->arbeitsplatz()) einem Gerät zuordnen; ein Arbeitsplatz gehört zu höchstens einem Gerät. */
    public static function platzZuordnen(int $id, array $platz): void {
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', (string)($platz['id'] ?? ''))) throw new \InvalidArgumentException('Dieser PC ist nicht als Arbeitsplatz erkannt (Mein Konto → Mein Arbeitsplatz). Bitte Praxisherz einmal über den Agent öffnen: Aufruf aus T2med oder „Praxisherz öffnen“ am Symbol in der Taskleiste.');
        if (!self::eins($id)) throw new \InvalidArgumentException('Gerät nicht gefunden.');
        self::platzLoesen((string)$platz['id']);
        self::wahlPlatzLoesen((string)$platz['id']);
        $g = self::eins($id);
        $liste = $g['plaetze'];
        $liste[] = ['id' => (string)$platz['id'], 'name' => mb_substr((string)($platz['name'] ?? ''), 0, 60)];
        Speicher::pdo()->prepare('UPDATE geraete SET plaetze = ? WHERE id = ?')->execute([(string)json_encode(array_slice($liste, 0, 30), JSON_UNESCAPED_UNICODE), $id]);
    }

    public static function platzLoesen(string $platzId): void {
        foreach (self::liste() as $g) {
            $neu = array_values(array_filter($g['plaetze'], static fn($p) => $p['id'] !== $platzId));
            if (count($neu) !== count($g['plaetze'])) Speicher::pdo()->prepare('UPDATE geraete SET plaetze = ? WHERE id = ?')->execute([(string)json_encode($neu, JSON_UNESCAPED_UNICODE), $g['id']]);
        }
    }

    /** Arbeitsplätze ohne Gerätevorwahl (z. B. Anmeldung): dort muss bei jeder neuen Untersuchung das Gerät gewählt werden. @return list<array{id:string,name:string}> */
    public static function wahlPlaetze(): array {
        $l = json_decode(Speicher::wert('plaetze_wahl', '[]'), true);
        return array_values(array_filter(is_array($l) ? $l : [], static fn($x) => is_array($x) && is_string($x['id'] ?? null) && is_string($x['name'] ?? null)));
    }

    public static function istWahlPlatz(?array $platz): bool {
        return $platz !== null && in_array($platz['id'], array_column(self::wahlPlaetze(), 'id'), true);
    }

    /** Diesen Arbeitsplatz ohne Vorwahl führen; eine Zuordnung zu einem Gerät endet damit. */
    public static function wahlPlatzSetzen(array $platz): void {
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', (string)($platz['id'] ?? ''))) throw new \InvalidArgumentException('Dieser PC ist nicht als Arbeitsplatz erkannt (Mein Konto → Mein Arbeitsplatz). Bitte Praxisherz einmal über den Agent öffnen: Aufruf aus T2med oder „Praxisherz öffnen“ am Symbol in der Taskleiste.');
        self::platzLoesen((string)$platz['id']);
        $l = array_values(array_filter(self::wahlPlaetze(), static fn($x) => $x['id'] !== $platz['id']));
        $l[] = ['id' => (string)$platz['id'], 'name' => mb_substr((string)($platz['name'] ?? ''), 0, 60)];
        Speicher::setzen('plaetze_wahl', (string)json_encode(array_slice($l, -60), JSON_UNESCAPED_UNICODE));
    }

    public static function wahlPlatzLoesen(string $platzId): void {
        $alt = self::wahlPlaetze();
        $neu = array_values(array_filter($alt, static fn($x) => $x['id'] !== $platzId));
        if (count($neu) !== count($alt)) Speicher::setzen('plaetze_wahl', (string)json_encode($neu, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Gerät, das an diesem Arbeitsplatz vorgewählt wird: zugeordnet, sonst zuletzt dort gewählt, sonst das einzige; 0 = keine Vorwahl.
     * -1 = Arbeitsplatz ohne Vorwahl bei mehreren Geräten: das Gerät muss gewählt werden.
     */
    public static function fuerPlatz(?array $platz): int {
        $aktive = self::liste(true);
        $ids = array_column($aktive, 'id');
        if (self::istWahlPlatz($platz)) return count($ids) === 1 ? $ids[0] : -1;
        if ($platz !== null) {
            foreach ($aktive as $g) foreach ($g['plaetze'] as $p) if ($p['id'] === $platz['id']) return $g['id'];
            $gemerkt = json_decode(Speicher::wert('platz_zuletzt', '{}'), true);
            $id = (int)(is_array($gemerkt) ? ($gemerkt[$platz['id']] ?? 0) : 0);
            if (in_array($id, $ids, true)) return $id;
        }
        return count($ids) === 1 ? $ids[0] : 0;
    }

    /** Merkt die letzte Wahl am Arbeitsplatz (nur wenn dem Arbeitsplatz kein Gerät fest zugeordnet ist, zählt sie). */
    public static function wahlMerken(?array $platz, int $geraet): void {
        if ($platz === null || $geraet <= 0) return;
        $g = json_decode(Speicher::wert('platz_zuletzt', '{}'), true);
        $g = is_array($g) ? $g : [];
        $g[(string)$platz['id']] = $geraet;
        Speicher::setzen('platz_zuletzt', (string)json_encode(array_slice($g, -200, null, true)));
    }

    /** Geräte, die Bilder geschickt haben, aber nicht eingerichtet sind. */
    public static function unbekannte(): array { return Speicher::pdo()->query('SELECT ae, zeit, zahl FROM unbekannt ORDER BY zeit DESC LIMIT 10')->fetchAll(); }

    /**
     * Zustand des Hintergrunddienstes: ['laeuft' => bool, 'warteliste' => bool, 'bilder' => bool, 'ports' => [...]]. Der Dienst schreibt ihn in den
     * Arbeitsspeicher und nur, wenn das nicht geht, in den Datenordner (lib/sonodienst.py, stand_schreiben): Es gilt der jüngere.
     */
    public static function dienst(?int $jetzt = null): array {
        $d = null;
        foreach (array_unique([\PraxisherzModul::fluechtig(Speicher::$data), Speicher::$data]) as $ordner) {
            $x = is_file("$ordner/dienst.json") ? json_decode((string)@file_get_contents("$ordner/dienst.json"), true) : null;
            if (is_array($x) && (int)($x['zeit'] ?? 0) > (int)($d['zeit'] ?? 0)) $d = $x;
        }
        $frisch = is_array($d) && (int)($d['zeit'] ?? 0) > ($jetzt ?? time()) - 60;
        return ['laeuft' => $frisch, 'warteliste' => $frisch && !empty($d['warteliste']), 'bilder' => $frisch && !empty($d['bilder']), 'stau' => $frisch && !empty($d['stau']),
            'ports' => ['warteliste' => (int)($d['ports']['warteliste'] ?? 11112), 'bilder' => (int)($d['ports']['bilder'] ?? 11113)]];
    }
}
