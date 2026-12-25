<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Fragebogen zum Termin: Hat ein Anlass einen Fragebogen, geht er nach dem Vergeben per SMS hinaus, die Antworten stehen danach am Termin. Bögen, Versand und Antwortseite gehören dem Modul
 * Fragebogen (dort Kurzbogen.php); ausgetauscht wird über den Ordner fragebogen_kalender (docs/MODUL-SCHNITTSTELLE.md), Angaben zum Patienten und Antworten darin immer verschlüsselt.
 * Alles, was hier ankommt, darf zweimal ankommen.
 */
final class Terminbogen {
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_kalender';
    /** Die Liste gilt eine Stunde; der Abgleich im Modul Fragebogen erneuert sie alle zehn Minuten. */
    public const FRISCH = 3600;
    private const MAX = 400000;
    private const FERTIG = ['da', 'zurueck', 'fehler'];
    /** Texte in der Tagesliste, ohne Titel des Bogens */
    public const STAENDE = ['unterwegs' => 'Fragebogen verschickt', 'pruefen' => 'Fragebogen ausgefüllt, bitte im Modul Fragebogen freigeben', 'da' => 'Fragebogen ausgefüllt', 'abgelaufen' => 'Fragebogen nicht ausgefüllt', 'zurueck' => 'Fragebogen zurückgezogen', 'fehler' => 'Fragebogen nicht verschickt'];

    private static function ordner(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    /** @return array{boegen:array<int,array{id:int, titel:string, symbol:string, ab:int}>, schluessel:string}|array{} [] = Modul Fragebogen fehlt oder sein Abgleich steht */
    private static function angebot(): array {
        if (!self::ordner()) return [];
        $d = json_decode((string)@file_get_contents(self::$austausch . '/kurzboegen.json'), true);
        $schluessel = is_array($d) ? base64_decode((string)($d['schluessel'] ?? ''), true) : false;
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_int($d['zeit'] ?? null) || abs(time() - $d['zeit']) > self::FRISCH || !is_string($schluessel) || strlen($schluessel) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) return [];
        $o = [];
        foreach (array_slice((array)($d['boegen'] ?? []), 0, 200) as $b) if (is_array($b) && is_int($b['id'] ?? null) && is_string($b['titel'] ?? null) && $b['titel'] !== '')
            $o[$b['id']] = ['id' => $b['id'], 'titel' => mb_substr($b['titel'], 0, 120), 'symbol' => is_string($b['symbol'] ?? null) && preg_match('/^[a-z0-9-]{1,40}$/D', $b['symbol']) ? $b['symbol'] : 'dokument', 'ab' => max(0, (int)($b['ab'] ?? 0))];
        return ['boegen' => $o, 'schluessel' => $schluessel];
    }

    /** Eingeschaltete Fragebögen. @return array<int,array{id:int, titel:string, symbol:string, ab:int}> */
    public static function liste(): array { return self::angebot()['boegen'] ?? []; }

    /** Fragebogen, der zu diesen Anlässen gehört (der erste, den es gerade gibt). @param list<int> $anliegen */
    public static function zu(array $anliegen): ?array {
        if (!$anliegen) return null;
        $liste = self::liste();
        foreach (Speicher::zeilen('SELECT bogen FROM anliegen WHERE bogen IS NOT NULL AND id IN (SELECT value FROM json_each(?)) ORDER BY pos, id', [json_encode(array_values($anliegen))]) as $z) if (isset($liste[(int)$z['bogen']])) return $liste[(int)$z['bogen']];
        return null;
    }

    /** Bei der Buchung auf der Homepage von selbst mitschicken? Vorgabe aus. */
    public static function online(): bool { return Speicher::wert('bogen_online') === '1'; }

    // ---- Schicken ---------------------------------------------------------------------------------------------------

    /** Schlüsselpaar für die Antworten; der geheime Teil liegt verschlüsselt in der Datenbank. */
    private static function paar(\PraxisherzModul $k): string {
        $g = Speicher::wert('bogen_geheim');
        if ($g !== '') return (string)base64_decode($k->entschluesseln($g, 'terminbogen'), true);
        return Speicher::schreiben(static function () use ($k): string {
            if (($g = Speicher::wert('bogen_geheim')) !== '') return (string)base64_decode($k->entschluesseln($g, 'terminbogen'), true);      // eben von einem anderen Klick angelegt
            $p = sodium_crypto_box_keypair();
            Speicher::setzen('bogen_geheim', $k->verschluesseln(base64_encode($p), 'terminbogen'));
            return $p;
        });
    }

    /** Erst anderer Name, dann umbenennen: Das andere Modul sieht nie eine halbe Datei. */
    private static function schreiben(string $datei, string $inhalt): bool {
        $o = dirname($datei);
        if (!is_dir($o) && !@mkdir($o, 0770) && !is_dir($o)) return false;
        if ($o !== self::$austausch) @chmod($o, 0770);
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); return false; }
        @chmod($tmp, 0660);
        return @rename($tmp, $datei);
    }

    /**
     * Fragebogen zu diesem Termin schicken. Nur an eine Nummer, die beim Patienten hinterlegt ist: Der Titel des Bogens verriete sonst einem Fremden den Grund.
     * $warten = Sekunden, bis er hinausgeht (solange „Rückgängig“ dasteht). @return string Titel; wirft InvalidArgumentException mit dem Grund
     */
    public static function schicken(\PraxisherzModul $k, int $id, int $warten, string $wer): string {
        $t = Termine::eins($k, $id);
        if (!$t || !in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)) throw new \InvalidArgumentException('Der Termin gilt nicht mehr.');
        $b = self::zu(array_map('intval', array_column($t['anliegen'], 'id')));
        if (!$b) throw new \InvalidArgumentException('Zu diesem Anlass gibt es gerade keinen eingeschalteten Fragebogen.');
        if (Speicher::zahl("SELECT COUNT(*) FROM terminboegen WHERE termin = ? AND stand IN ('unterwegs', 'pruefen', 'da')", [$id])) throw new \InvalidArgumentException('Zu diesem Termin ist schon ein Fragebogen unterwegs.');
        $p = $t['patient'];
        if ($p['geburtsdatum'] === '' || trim($p['nachname']) === '') throw new \InvalidArgumentException('Für den Fragebogen fehlen Name oder Geburtsdatum.');
        $alter = (int)(new \DateTimeImmutable($p['geburtsdatum']))->diff(new \DateTimeImmutable(Zeit::heute()))->y;
        if ($b['ab'] > $alter) throw new \InvalidArgumentException('Der Fragebogen ist erst ab ' . $b['ab'] . ' Jahren.');
        $sms = Kontakt::sms($t);
        if ($sms['grund'] !== '') throw new \InvalidArgumentException($sms['grund']);
        if ($sms['keine']) throw new \InvalidArgumentException('Der Patient möchte keine SMS.');
        if (!$sms['eigen']) throw new \InvalidArgumentException('Die Handynummer ist nicht beim Patienten hinterlegt.');
        $auftrag = bin2hex(random_bytes(16));
        $kennung = (string)Speicher::zeile('SELECT kennung FROM termine WHERE id = ?', [$id])['kennung'];
        $klar = (string)json_encode(['auftrag' => $auftrag, 'anliegen' => $kennung, 'bogen' => $b['id'], 'name' => trim($p['vorname'] . ' ' . $p['nachname']), 'geburtsdatum' => $p['geburtsdatum'], 'nummer' => ltrim($p['nummer'], '0'),
            'geschlecht' => (string)(Kontakt::eintrag($p)['geschlecht'] ?? ''), 'telefon' => $sms['handy'], 'wer' => $wer], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $pub = base64_encode(sodium_crypto_box_publickey(self::paar($k)));
        if (@file_get_contents(self::$austausch . '/antwort-schluessel') !== $pub && !self::schreiben(self::$austausch . '/antwort-schluessel', $pub)) throw new \InvalidArgumentException('Der Fragebogen ließ sich nicht ablegen.');
        // Zuerst merken, dann ablegen: So findet jede Antwort ihren Termin. Klicken zwei zugleich, geht nur einer hinaus.
        if (!Speicher::tun("INSERT INTO terminboegen(auftrag, termin, bogen, stand, zeit, daten, wer) SELECT ?, t.id, ?, 'unterwegs', CAST(? AS INTEGER), ?, ? FROM termine t WHERE t.id = ? AND NOT EXISTS (SELECT 1 FROM terminboegen b WHERE b.termin = t.id AND b.stand IN ('unterwegs', 'pruefen', 'da'))", [$auftrag, $b['id'], time(), $k->verschluesseln((string)json_encode(['titel' => $b['titel']], JSON_UNESCAPED_UNICODE), 'termin'), mb_substr($wer, 0, 120), $id])) throw new \InvalidArgumentException('Zu diesem Termin ist schon ein Fragebogen unterwegs.');
        if (!self::schreiben(self::$austausch . '/auftraege/' . $auftrag . '.json', (string)json_encode(['format' => 1, 'anliegen' => $kennung, 'ab' => time() + max(0, min(110, $warten)), 'box' => base64_encode(sodium_crypto_box_seal($klar, self::angebot()['schluessel'] ?? ''))]))) {
            Speicher::tun('DELETE FROM terminboegen WHERE auftrag = ?', [$auftrag]);
            throw new \InvalidArgumentException('Der Fragebogen ließ sich nicht ablegen. Es ging nichts hinaus.');
        }
        return $b['titel'];
    }

    /** Nach einer Online-Buchung: Fragebogen von selbst schicken (Termine::online merkt den Termin vor). Was nicht geht, entfällt still; das Team sieht am Termin, dass keiner unterwegs ist. */
    public static function nachholen(\PraxisherzModul $k): void {
        if (($w = Speicher::wert('bogen_faellig')) === '') return;
        Speicher::schreiben(static fn() => Speicher::setzen('bogen_faellig', implode(',', array_diff(explode(',', Speicher::wert('bogen_faellig')), explode(',', $w)))));
        foreach (array_slice(explode(',', $w), 0, 50) as $id) try { self::schicken($k, (int)$id, 0, 'Online-Buchung'); } catch (\InvalidArgumentException) { /* kein Fragebogen zu diesem Anlass, Alter oder Nummer passt nicht */ }
    }

    /** Termin abgesagt oder zurückgenommen: Was noch nicht hinausging, geht auch nicht mehr hinaus. */
    public static function anhalten(int $termin): void {
        foreach (Speicher::zeilen("SELECT auftrag FROM terminboegen WHERE termin = ? AND stand = 'unterwegs'", [$termin]) as $z)
            if (@unlink(self::$austausch . '/auftraege/' . $z['auftrag'] . '.json')) Speicher::tun('DELETE FROM terminboegen WHERE auftrag = ?', [$z['auftrag']]);
    }

    // ---- Antworten --------------------------------------------------------------------------------------------------

    /** Antworten abholen (beim Öffnen der Tagesliste und stündlich). Liefert die Zahl der Änderungen; ohne neue Datei schreibt es nichts. */
    public static function einsammeln(\PraxisherzModul $k): int {
        if (!self::ordner()) return 0;
        $dateien = @glob(self::$austausch . '/antworten/*.json.enc') ?: [];
        usort($dateien, static fn(string $a, string $b): int => ((int)@filemtime($a) <=> (int)@filemtime($b)) ?: strcmp($a, $b));
        $n = 0;
        foreach (array_slice($dateien, 0, 50) as $f) {
            if (!preg_match('/^([0-9a-f]{32})-[0-9a-f]{6}\.json\.enc$/D', basename($f), $m) || is_link($f) || (int)@filesize($f) > self::MAX) { @unlink($f); continue; }
            $roh = base64_decode((string)@file_get_contents($f), true);
            $klar = is_string($roh) && strlen($roh) > SODIUM_CRYPTO_BOX_SEALBYTES ? sodium_crypto_box_seal_open($roh, self::paar($k)) : false;
            $x = $klar === false ? null : self::pruefen((array)json_decode($klar, true));
            if ($x !== null && $x['auftrag'] === $m[1]) $n += (int)self::annehmen($k, $x);
            @unlink($f);
        }
        return $n;
    }

    /** Zweimal Angekommenes und Überholtes ändert nichts. */
    private static function annehmen(\PraxisherzModul $k, array $x): bool {
        return Speicher::schreiben(static function () use ($k, $x): bool {
            $z = Speicher::zeile('SELECT b.*, t.kennung, t.ersetzt FROM terminboegen b JOIN termine t ON t.id = b.termin WHERE b.auftrag = ?', [$x['auftrag']]);
            if (!$z || $z['stand'] === $x['stand'] || in_array($z['stand'], self::FERTIG, true)) return false;
            $daten = array_filter(['titel' => $x['titel'] !== '' ? $x['titel'] : self::auf($k, $z)['titel'], 'warn' => $x['warn'], 'zeilen' => $x['zeilen'], 'grund' => $x['grund'], 'einladung' => $x['einladung']]);
            Speicher::tun('UPDATE terminboegen SET stand = ?, zeit = ?, daten = ?, warn = ?, gesehen = 0 WHERE auftrag = ?', [$x['stand'], $x['zeit'], $k->verschluesseln((string)json_encode($daten, JSON_UNESCAPED_UNICODE), 'termin'), (int)($x['warn'] || $x['achtung']), $x['auftrag']]);
            return true;
        });
    }

    /** Nur bekannte Felder in bekannter Form übernehmen. */
    private static function pruefen(array $d): ?array {
        $t = static fn(mixed $x, int $max): string => is_string($x) ? mb_substr(trim((string)preg_replace('/[\x00-\x08\x0b-\x1f\x7f]+/u', ' ', $x)), 0, $max) : '';
        if (($d['format'] ?? 0) !== 1 || !preg_match('/^[0-9a-f]{32}$/D', $t($d['auftrag'] ?? '', 40)) || !in_array($d['stand'] ?? '', ['da', 'pruefen', 'fehler', 'abgelaufen', 'zurueck'], true)) return null;
        $zeilen = [];
        foreach (array_slice((array)($d['zeilen'] ?? []), 0, 200) as $z) if (is_array($z) && $t($z['frage'] ?? '', 160) !== '') $zeilen[] = ['frage' => $t($z['frage'], 160), 'text' => $t($z['text'] ?? '', 3000)] + (($z['hinweis'] ?? false) === true ? ['hinweis' => true] : []);
        return ['auftrag' => (string)$d['auftrag'], 'stand' => (string)$d['stand'], 'zeit' => is_int($d['zeit'] ?? null) ? $d['zeit'] : time(), 'titel' => $t($d['titel'] ?? '', 120), 'einladung' => preg_match('/^[0-9A-Za-z_-]{8,60}$/D', $t($d['einladung'] ?? '', 80)) ? $d['einladung'] : '',
            'warn' => array_values(array_filter(array_map(static fn(mixed $w): string => $t($w, 300), array_slice((array)($d['warn'] ?? []), 0, 40)))), 'achtung' => ($d['achtung'] ?? false) === true, 'zeilen' => $zeilen, 'grund' => $t($d['grund'] ?? '', 300)];
    }

    private static function auf(\PraxisherzModul $k, array $z): array {
        try { $d = json_decode($k->entschluesseln((string)$z['daten'], 'termin'), true); } catch (\Throwable) { $d = null; }
        return (is_array($d) ? $d : []) + ['titel' => 'Fragebogen', 'warn' => [], 'zeilen' => [], 'grund' => '', 'einladung' => ''];
    }

    /** Fragebögen dieses Termins, neuester zuerst. @return list<array<string,mixed>> */
    public static function am(\PraxisherzModul $k, int $termin): array {
        return array_map(static fn(array $z): array => ['auftrag' => (string)$z['auftrag'], 'stand' => (string)$z['stand'], 'zeit' => (int)$z['zeit'], 'achtung' => (bool)$z['warn'], 'gesehen' => (bool)$z['gesehen']] + self::auf($k, $z),
            Speicher::zeilen('SELECT * FROM terminboegen WHERE termin = ? ORDER BY zeit DESC, auftrag', [$termin]));
    }

    public static function gesehen(string $auftrag): void { Speicher::tun('UPDATE terminboegen SET gesehen = 1 WHERE auftrag = ? AND gesehen = 0', [$auftrag]); }

    /** Der Bogen gehört zum Termin, der gerade gilt. */
    public static function umziehen(int $von, int $nach): void { Speicher::tun('UPDATE terminboegen SET termin = ? WHERE termin = ?', [$nach, $von]); }

    public static function pruefwert(): string { $z = (array)Speicher::zeile("SELECT COUNT(*) AS n, COALESCE(MAX(zeit), 0) AS m, COALESCE(SUM(gesehen), 0) AS g, SUM(stand = 'unterwegs') AS u, SUM(stand = 'pruefen') AS p FROM terminboegen"); return implode('.', $z); }
}
