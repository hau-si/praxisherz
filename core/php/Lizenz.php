<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Lizenz im Webinterface (docs/LIZENZ.md). Geprüft wird vom root-Dienst praxisherz-lizenz (core/lib/praxisherz/lizenz.py), der den Lizenzserver
 * fragt; hier wird nur dessen Stand gelesen, die Frist berechnet und eine Anfragedatei abgelegt. Der Schlüssel selbst ist für das
 * Webinterface nach dem Eintragen nicht mehr lesbar.
 *
 * Zustände: aus (keine Lizenzprüfung auf diesem Server) | ok | frist (Lizenz zählt nicht mehr als gültig, 21 Tage Zeit) | gesperrt
 * (Frist vorbei: Module außer Telefon und Dokumente sind gesperrt, die Verwaltung bleibt erreichbar).
 */
final class Lizenz {
    public static string $state = '/var/lib/praxisherz/lizenz';
    public static string $unit = '/etc/systemd/system/praxisherz-lizenz.path';
    public const FRIST = 21 * 86400;
    /** Module, die auch ohne gültige Lizenz erreichbar bleiben (Entscheidung des Nutzers: die Praxis muss telefonieren und faxen können). */
    public const FREI = ['telefon', 'dokumente'];
    public const MUSTER = '/^PH(-[A-HJ-NP-Z2-9]{5}){5}$/D';
    // Preis des Abonnements – dieselben Werte wie lizenzserver/src/Preis.php (ein Test hält beide gleich). Verbindlich rechnet der Lizenzserver.
    public const GRUND_CENT = 3900;
    public const VIERTEL_CENT = 475;
    public const JAHR_NACHLASS_PROZENT = 15;
    /** Stellenanteil => [Viertelstellen, Bezeichnung]. */
    public const ANTEILE = ['voll' => [4, 'Vollzeit'], 'dreiviertel' => [3, 'Dreiviertel'], 'halb' => [2, 'Halbtags'], 'weiterbildung' => [0, 'In Weiterbildung']];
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
        $status = in_array($s['status'] ?? '', ['gueltig', 'abgelaufen', 'gesperrt', 'anderer-server', 'unbekannt', 'keiner', 'ungeprueft', 'pausiert'], true) ? $s['status'] : 'ungeprueft';
        // Pausiertes Abo: sofort gesperrt, ohne Frist (Entscheidung des Nutzers); Telefon, Fax und Verwaltung laufen weiter.
        $zustand = $status === 'pausiert' ? 'gesperrt' : ($now <= $ablauf ? 'ok' : ($now <= $ende ? 'frist' : 'gesperrt'));
        $bis = (int)($s['gueltig_bis'] ?? 0);
        $fehler = mb_substr((string)($s['fehler'] ?? ''), 0, 300);
        $grund = match (true) {
            $status === 'keiner' => 'Es ist kein Lizenzschlüssel eingetragen.',
            $status === 'pausiert' => 'Das Abo ist pausiert.',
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
            'bald' => $zustand === 'ok' && $bis > 0 && $bis - $now < 14 * 86400 && (self::abo($s)['stand'] ?? '') !== 'aktiv', 'service' => is_file(self::$unit),
            'abo' => self::abo($s), 'ergebnis' => $this->ergebnis()];
    }

    /** Abo-Auskunft aus dem Stand des Dienstes (stand, stellen, zahlweise, bezahlt_bis, preis_cent, code, gutschrift_monate), auf feste Formen gebracht. */
    private static function abo(array $s): array {
        $a = is_array($s['abo'] ?? null) ? $s['abo'] : [];
        $stellen = [];
        foreach (self::ANTEILE as $art => $_) $stellen[$art] = max(0, min(99, (int)($a['stellen'][$art] ?? 0)));
        return ['stand' => in_array($a['stand'] ?? '', ['offen', 'aktiv', 'pausiert', 'gekuendigt'], true) ? $a['stand'] : '', 'bezahlung' => ($a['bezahlung'] ?? false) === true, 'stellen' => $stellen,
            'zahlweise' => ($a['zahlweise'] ?? '') === 'jahr' ? 'jahr' : 'monat', 'bezahlt_bis' => (int)($a['bezahlt_bis'] ?? 0), 'preis_cent' => (int)($a['preis_cent'] ?? 0),
            'code' => preg_match('/^[A-Z0-9]{4,16}$/D', (string)($a['code'] ?? '')) ? (string)$a['code'] : '', 'gutschrift_monate' => (int)($a['gutschrift_monate'] ?? 0),
            'tarif' => self::tarif(is_array($a['tarif'] ?? null) ? $a['tarif'] : [])];
    }

    /** Preisangaben des Tarifs vom Lizenzserver (grund_cent, viertel_cent, nachlass); fehlen sie, gelten die festen Werte oben. */
    public static function tarif(array $t): array {
        $ok = static fn($v, int $hoch): bool => is_int($v) && $v >= 0 && $v <= $hoch;
        return $ok($t['grund_cent'] ?? null, 1000000) && $ok($t['viertel_cent'] ?? null, 1000000) && $ok($t['nachlass'] ?? null, 50)
            ? ['grund_cent' => $t['grund_cent'], 'viertel_cent' => $t['viertel_cent'], 'nachlass' => $t['nachlass']]
            : ['grund_cent' => self::GRUND_CENT, 'viertel_cent' => self::VIERTEL_CENT, 'nachlass' => self::JAHR_NACHLASS_PROZENT];
    }

    /** Ergebnis des letzten Abo-Auftrags (höchstens 15 Minuten alt): art, ok, url (Bezahlseite/Kundenportal, nur https), fehler. */
    private function ergebnis(): ?array {
        $e = json_decode((string)@file_get_contents(self::$state . '/abo.json'), true);
        if (!is_array($e) || time() - (int)($e['zeit'] ?? 0) > 900) return null;
        $url = (string)($e['url'] ?? '');
        return ['art' => (string)($e['art'] ?? ''), 'ok' => ($e['ok'] ?? false) === true, 'url' => preg_match('#^https://[^\s"<>]{1,1900}$#D', $url) ? $url : '', 'fehler' => mb_substr((string)($e['fehler'] ?? ''), 0, 300)];
    }

    /** Stellenangaben aus dem Formular prüfen: je Anteil 0 bis 99, mindestens eine Ärztin oder ein Arzt außerhalb der Weiterbildung. */
    public static function stellen(array $eingabe): array {
        $out = [];
        foreach (self::ANTEILE as $art => $_) {
            $v = (string)($eingabe[$art] ?? '0');
            if (!preg_match('/^\d{1,2}$/D', $v === '' ? '0' : $v)) throw new Problem('Bitte je Stellenanteil eine Zahl von 0 bis 99 angeben.', 422);
            $out[$art] = (int)$v;
        }
        if ($out['voll'] + $out['dreiviertel'] + $out['halb'] < 1) throw new Problem('Bitte mindestens eine Ärztin oder einen Arzt angeben (Weiterbildung allein genügt nicht).', 422);
        return $out;
    }

    /**
     * Preis in Cent (netto) nach dem Tarif (Lizenz::tarif; ohne Angabe 39,00 € im Monat mit der ersten Stelle, jede weitere Viertelstelle 4,75 €;
     * Jahresabo zwölf Monate abzüglich 15 %). Gleich wie lizenzserver/src/Preis.php (Test).
     */
    public static function preisCent(array $stellen, string $zahlweise = 'monat', ?array $tarif = null): int {
        $t = self::tarif($tarif ?? []);
        $viertel = 0;
        foreach (self::ANTEILE as $art => [$je]) $viertel += (int)($stellen[$art] ?? 0) * $je;
        $weitere = max(0, $viertel - 4);
        $jahr = static fn(int $cent): int => intdiv($cent * 12 * (100 - $t['nachlass']), 100);
        return $zahlweise === 'jahr' ? $jahr($t['grund_cent']) + $weitere * $jahr($t['viertel_cent']) : $t['grund_cent'] + $weitere * $t['viertel_cent'];
    }

    public static function euro(int $cent): string { return number_format($cent / 100, 2, ',', '.') . ' €'; }

    /** Stellen als Text: „3,25 Stellen (2 Vollzeit, 1 Dreiviertel, 1 Halbtags, 1 in Weiterbildung kostenlos)“. */
    public static function stellenText(array $stellen): string {
        $teile = [];
        $viertel = 0;
        foreach (self::ANTEILE as $art => [$je, $name]) {
            $n = (int)($stellen[$art] ?? 0);
            $viertel += $n * $je;
            if ($n > 0) $teile[] = $n . ' ' . ($art === 'weiterbildung' ? 'in Weiterbildung kostenlos' : $name);
        }
        return rtrim(rtrim(number_format($viertel / 4, 2, ',', ''), '0'), ',') . ($viertel === 4 ? ' Stelle' : ' Stellen') . ($teile ? ' (' . implode(', ', $teile) . ')' : '');
    }

    /** Abo-Auftrag an den Dienst geben: start (Stellen, Zahlweise, Empfehlungscode), aendern (Stellen), pause (true/false), portal. */
    public function aboAuftrag(string $art, array $daten): void {
        if (!in_array($art, ['start', 'aendern', 'pause', 'portal'], true)) throw new Problem('Unbekannte Aktion.', 422);
        if ($this->stand()['schluessel'] === '') throw new Problem('Bitte zuerst einen Lizenzschlüssel eintragen (ein Testschlüssel genügt).', 409);
        @unlink(self::$state . '/abo.json');
        $this->write(['action' => 'abo', 'art' => $art, 'daten' => $daten]);
    }

    public function aktiv(): bool { return $this->stand()['zustand'] !== 'aus'; }

    /** Ist dieses Modul wegen der Lizenz gesperrt? */
    public function gesperrt(string $modul): bool { return $this->stand()['zustand'] === 'gesperrt' && !in_array($modul, self::FREI, true); }

    /** Kurzer Hinweis für Admins auf jeder Seite der Basis (leer, wenn alles in Ordnung ist). */
    public function hinweis(): string {
        $s = $this->stand();
        return match ($s['zustand']) {
            'frist' => 'Lizenz: ' . $s['grund'] . ' In ' . $s['rest_tage'] . ($s['rest_tage'] === 1 ? ' Tag' : ' Tagen') . ' (ab ' . date('d.m.Y', $s['sperre_ab']) . ') werden die Module außer Telefon und Dokumente gesperrt.',
            'gesperrt' => 'Lizenz: ' . $s['grund'] . ' Die Module außer Telefon und Dokumente sind gesperrt' . ($s['status'] === 'pausiert' ? ', bis das Abo fortgesetzt wird.' : '.'),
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

    /** Zuordnungsdatei für „Zahlen aus T2med“: laden | stand (nur nachsehen, ob es eine neue gibt). Siehe T2medZuordnung. */
    public function zuordnung(string $art, bool $aelter): void {
        $s = $this->stand();
        if (($s['schluessel'] ?? '') === '') throw new Problem('Dafür braucht es eine Lizenz. Bitte zuerst den Lizenzschlüssel eintragen: Einrichtung → Updates → Lizenz.', 409);
        $this->write(['action' => 'zuordnung', 'art' => $art === 'laden' ? 'laden' : 'stand', 'aelter' => $aelter]);
    }

    private function request(): string { return $this->db->directory . '/anfragen/lizenz.json'; }

    private function write(array $request): void {
        if (!$this->aktiv()) throw new Problem('Auf diesem Server ist keine Lizenzprüfung eingerichtet.', 409);
        if (!is_file(self::$unit)) throw new Problem('Der Lizenz-Dienst ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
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
