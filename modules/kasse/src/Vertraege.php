<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Unterschriebene Verträge aus Signatur und Fragebogen (docs/MODUL-SCHNITTSTELLE.md, „Leistungen und Verträge“): Die Kasse legt ihre Leistungsliste
 * in beide Austauschordner (leistungen.json, nur Bezeichnung, Ziffer und Kennung) und liest dort, welcher Patient für welche Leistung
 * unterschrieben hat (vertrag/<16 Hex>.json). Der Patient steht hier nur als Prüfwert (Nummer; Name mit Geburtsdatum), nie im Klartext.
 *
 * Ein Vertrag zählt nur dann als Unterschrift für die Zahlung, wenn darin ein Betrag steht und die gewählten Leistungen daraus nicht teurer sind –
 * und je Leistung nur einmal: Ist sie mit diesem Vertrag kassiert, braucht die nächste Behandlung eine neue Unterschrift.
 */
final class Vertraege {
    /** Vorgabe der Einstellung „Unterschriebener Vertrag gilt (Tage)“ und ihre Grenzen. */
    public const TAGE = 90;
    public const TAGE_MAX = 730;
    private const MAX_ZEIGEN = 5;
    /** So viele schon ganz kassierte Verträge bleiben zu sehen (damit niemand doppelt kassiert). */
    private const MAX_FERTIG = 2;
    private const MAX_LEISTUNGEN = 40;
    private const MAX_BYTES = 32768;

    public function __construct(private Config $config, private Database $db, private Versand $versand) {}

    /** @return array<string, string> Quelle => Austauschordner */
    private static function ordner(): array { return ['fragebogen' => Versand::$austausch, 'signatur' => Versand::$austauschSignatur]; }

    public function tage(): int { return max(1, min(self::TAGE_MAX, (int)$this->config->get('ablauf', 'vertrag_tage', self::TAGE))); }

    // ---- Leistungsliste für Signatur und Fragebogen ----------------------------------------------------------------------------------

    /**
     * Aktive Leistungen mit Kennung, Bezeichnung und Ziffer – ohne Preise, ohne Patienten. Geschrieben wird nur bei Änderungen; fehlt das andere
     * Modul, passiert nichts. Wirft nie. @param list<array>|null $leistungen schon gelesener Katalog (Catalog::overview)
     */
    public static function listeSchreiben(Database $db, ?array $leistungen = null): void {
        try {
            $leistungen ??= $db->query('SELECT id, label, goae_code FROM services WHERE active=1 ORDER BY label COLLATE NOCASE, id')->fetchAll();
            $liste = array_map(static fn(array $s): array => ['id' => (string)$s['id'], 'name' => (string)$s['label'], 'code' => (string)$s['goae_code']], $leistungen);
            usort($liste, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']) ?: strcmp($a['id'], $b['id']));
            $text = json_encode(['format' => 1, 'leistungen' => $liste], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach (self::ordner() as $ordner) {
                $ziel = $ordner . '/leistungen.json';
                if (!@is_dir($ordner) || is_link($ziel) || (@is_file($ziel) && @file_get_contents($ziel) === $text)) continue;
                $tmp = $ordner . '/.' . bin2hex(random_bytes(8)) . '.tmp';
                if (@file_put_contents($tmp, $text) === false) { @unlink($tmp); continue; }
                @chmod($tmp, 0660);
                if (!@rename($tmp, $ziel)) @unlink($tmp);
            }
        } catch (\Throwable) {
            // Der Austausch darf die Kasse nie aufhalten.
        }
    }

    // ---- Verträge einlesen -----------------------------------------------------------------------------------------------------------

    /** Gemeldete Verträge übernehmen (Dateiname = Kennung des Vertrags; eine neue Meldung ersetzt die frühere, „weg“ nimmt sie zurück). Wirft nie. */
    public function uebernehmen(): int {
        $n = 0;
        try {
            $this->db->query('DELETE FROM vertraege WHERE am < CAST(? AS INTEGER)', [time() - self::TAGE_MAX * 86400]);
            foreach (self::ordner() as $quelle => $ordner) {
                foreach (array_slice(@is_dir($ordner . '/vertrag') ? (glob($ordner . '/vertrag/*.json') ?: []) : [], 0, 200) as $datei) {
                    if (preg_match('/^([a-f0-9]{16})\.json$/D', basename($datei), $m) !== 1 || is_link($datei)) continue;
                    $roh = (int)@filesize($datei) <= self::MAX_BYTES ? @file_get_contents($datei) : false;
                    $v = is_string($roh) ? self::pruefen(json_decode($roh, true)) : null;
                    // Misslingt das Speichern (Datenbank gesperrt), bleibt die Datei für den nächsten Versuch liegen.
                    if ($v !== null) { $this->speichern($quelle . ':' . $m[1], $quelle, $v); $n++; }
                    @unlink($datei);
                }
            }
        } catch (\Throwable) {}
        return $n;
    }

    /** Meldung prüfen; null = unbrauchbar. */
    private static function pruefen(mixed $d): ?array {
        if (!is_array($d) || ($d['format'] ?? null) !== 1) return null;
        if (($d['weg'] ?? null) === true) return ['weg' => true];
        $text = static fn(mixed $w, int $max): string => is_string($w) && mb_check_encoding($w, 'UTF-8') ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $w)), 0, $max) : '';
        $name = $text($d['name'] ?? null, 160);
        $geb = is_string($d['geburtsdatum'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d['geburtsdatum']) ? $d['geburtsdatum'] : '';
        $nummer = is_string($d['nummer'] ?? null) ? ltrim(trim($d['nummer']), '0') : '';
        if (preg_match('/^[1-9][0-9]{0,11}$/D', $nummer) !== 1) $nummer = '';
        $am = is_int($d['am'] ?? null) ? $d['am'] : 0;
        $betrag = $d['betrag'] ?? null;
        $leistungen = [];
        foreach (array_slice(is_array($d['leistungen'] ?? null) ? $d['leistungen'] : [], 0, self::MAX_LEISTUNGEN) as $l) {
            if (!is_array($l) || ($bez = $text($l['name'] ?? null, 160)) === '') continue;
            $id = is_string($l['id'] ?? null) && preg_match('/^[a-f0-9]{32}$/D', $l['id']) ? $l['id'] : '';
            $leistungen[] = ['id' => $id, 'name' => $bez, 'code' => $text($l['code'] ?? null, 20)];
        }
        if (!$leistungen || $am <= 0 || $am > time() + 3600 || ($nummer === '' && ($name === '' || $geb === ''))) return null;
        return ['weg' => false, 'name' => $name, 'geburtsdatum' => $geb, 'nummer' => $nummer, 'am' => $am, 'titel' => $text($d['titel'] ?? null, 80),
            'betrag' => is_int($betrag) && $betrag > 0 && $betrag <= 100000000 ? $betrag : null, 'leistungen' => $leistungen];
    }

    private function speichern(string $kennung, string $quelle, array $v): void {
        // Vom anderen Modul zurückgenommen: ganz weg (dort „Wieder aufnehmen“ meldet ihn neu). An der Kasse als ungültig markiert (weg=1) bleibt er es,
        // auch wenn dieselbe Unterschrift noch einmal gemeldet wird; eine neue Unterschrift zählt wieder.
        if ($v['weg']) { $this->db->query('DELETE FROM vertraege WHERE kennung=?', [$kennung]); return; }
        [$nummer, $person] = $this->pruefwerte($v['nummer'], $v['name'], $v['geburtsdatum']);
        $this->db->query('INSERT INTO vertraege(kennung,quelle,nummer,person,titel,leistungen,betrag,am) VALUES(?,?,?,?,?,?,?,?)
            ON CONFLICT(kennung) DO UPDATE SET nummer=excluded.nummer,person=excluded.person,titel=excluded.titel,leistungen=excluded.leistungen,betrag=excluded.betrag,
            weg=CASE WHEN vertraege.am=excluded.am THEN vertraege.weg ELSE 0 END, am=excluded.am',
            [$kennung, $quelle, $nummer, $person, $v['titel'], json_encode($v['leistungen'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $v['betrag'], $v['am']]);
    }

    /** @return array{0:string, 1:string} Prüfwerte für Patientennummer und für Name mit Geburtsdatum ('' = nicht bekannt) */
    private function pruefwerte(string $nummer, string $name, string $geburt): array {
        $nummer = ltrim(trim($nummer), '0');
        $geheim = hex2bin((string)$this->config->get('app', 'encryption_key'));
        return [$nummer === '' ? '' : hash_hmac('sha256', 'vertrag-nummer|' . $nummer, $geheim),
            trim($name) === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geburt) !== 1 ? '' : $this->versand->schluessel($name, $geburt)];
    }

    // ---- Verträge eines Patienten ----------------------------------------------------------------------------------------------------

    /**
     * Gültige Verträge dieses Patienten, neueste zuerst, ganz kassierte am Ende. Gleicher Patient heißt: dieselbe Patientennummer; kennt eine Seite sie
     * nicht, derselbe Name mit Geburtsdatum. Zwei verschiedene Nummern sind nie derselbe Patient.
     * ids = Leistungen im Katalog, offen = davon noch nicht mit diesem Vertrag kassiert, rest = Betrag abzüglich des schon Kassierten.
     * @return list<array{kennung:string, am:string, titel:string, betrag:?int, rest:?int, ids:list<string>, offen:list<string>, namen:list<string>, bezahlt:string}>
     */
    public function fuer(string $nummer, string $name, string $geburt): array {
        [$n, $p] = $this->pruefwerte($nummer, $name, $geburt);
        if ($n === '' && $p === '') return [];
        $zeilen = $this->db->query("SELECT * FROM vertraege WHERE weg=0 AND am > CAST(? AS INTEGER) AND ((nummer<>'' AND nummer=?) OR (person<>'' AND person=?)) ORDER BY am DESC, kennung",
            [time() - $this->tage() * 86400, $n, $p])->fetchAll();
        $zeilen = array_values(array_filter($zeilen, static fn(array $z): bool => $n === '' || $z['nummer'] === '' || $z['nummer'] === $n));
        if (!$zeilen) return [];
        $katalog = $this->db->query('SELECT id, label, goae_code FROM services WHERE active=1')->fetchAll();
        $aus = $fertig = [];
        foreach ($zeilen as $z) {
            $leistungen = (array)json_decode((string)$z['leistungen'], true);
            $ids = [];
            foreach ($leistungen as $l) foreach (self::imKatalog($l, $katalog) as $id) $ids[$id] = true;
            $ids = array_map('strval', array_keys($ids));
            [$kassiert, $bezahlt] = $this->kassiert((string)$z['zahlung']);
            $betrag = $z['betrag'] === null ? null : (int)$z['betrag'];
            $v = ['kennung' => (string)$z['kennung'], 'am' => $this->tag((int)$z['am']), 'titel' => (string)$z['titel'], 'betrag' => $betrag,
                'rest' => $betrag === null ? null : $betrag - array_sum($kassiert), 'ids' => $ids, 'offen' => array_values(array_diff($ids, array_map('strval', array_keys($kassiert)))),
                'namen' => array_column($leistungen, 'name'), 'bezahlt' => $bezahlt];
            if ($kassiert && !$v['offen']) $fertig[] = $v; else $aus[] = $v;
        }
        return array_slice([...$aus, ...array_slice($fertig, 0, self::MAX_FERTIG)], 0, self::MAX_ZEIGEN);
    }

    public function fuerBesuch(array $visit): array {
        return $this->fuer((string)($visit['patient_nummer'] ?? ''), (string)$visit['patient_name'], (string)$visit['patient_birthdate']);
    }

    private function tag(int $zeit): string { return (new \DateTimeImmutable('@' . $zeit))->setTimezone(new \DateTimeZone($this->config->get('app', 'timezone')))->format('d.m.Y'); }

    /**
     * Leistung des Vertrags im Katalog. Die Kennung allein genügt nicht: Wurde aus der Leistung inzwischen eine andere gemacht (Name und Ziffer
     * geändert), hat der Patient dafür nicht unterschrieben. Sonst zählen Name und Ziffer. @return list<string>
     */
    private static function imKatalog(array $l, array $katalog): array {
        // Signatur und Fragebogen kürzen Leerzeichen, entfernen < > und geben höchstens 120 Zeichen weiter.
        $kurz = static fn(string $w): string => mb_strtolower(mb_substr(trim((string)preg_replace('/[<>\s]+/u', ' ', $w)), 0, 120));
        $aus = [];
        foreach ($katalog as $s) {
            $name = $kurz((string)$s['label']) === $kurz($l['name']);
            $ziffer = $kurz((string)$s['goae_code']) === $kurz($l['code']);
            if ($l['id'] !== '' && $s['id'] === $l['id'] && ($name || ($ziffer && $l['code'] !== ''))) return [$l['id']];
            if ($name && $ziffer) $aus[] = (string)$s['id'];
        }
        return $aus;
    }

    /** Vermerk „zahlung“ ({Leistung: [Zahlung, Cent]}) lesen; abgebrochene und stornierte Zahlungen zählen nicht. @return array{0:array<string,int>, 1:string} kassierte Leistungen, Text */
    private function kassiert(string $vermerk): array {
        $aus = [];
        $text = '';
        foreach ((array)json_decode($vermerk, true) as $id => $x) {
            if (!is_array($x) || ($p = $this->db->one('SELECT payment_status, COALESCE(paid_at, created_at) AS zeit FROM payments WHERE id=? AND storno_at IS NULL AND voided_at IS NULL AND payment_status IN ('
                . App::AKTIV_SQL . ",'transfer_open')", [(string)($x[0] ?? '')])) === null) continue;
            $aus[(string)$id] = (int)($x[1] ?? 0);
            if ($p['payment_status'] === 'successful') $text = 'bezahlt am ' . $this->tag((int)$p['zeit']);
            elseif ($p['payment_status'] === 'transfer_open' && $text === '') $text = 'Überweisung offen seit ' . $this->tag((int)$p['zeit']);
        }
        return [$aus, $text];
    }

    /**
     * Welcher Vertrag reicht für welche der gewählten Leistungen als Unterschrift? Der Reihe nach: Betrag im Vertrag, noch nicht kassiert, und das
     * Gewählte daraus kostet zusammen höchstens den Rest (Preise des Katalogs; vertragDeckt in app.js rechnet genauso).
     * @param list<string> $gewaehlt @return array<string, list<string>> Kennung => Leistungen
     */
    private function deckung(array $vertraege, array $gewaehlt, array $preise): array {
        $aus = [];
        foreach ($vertraege as $v) {
            $treffer = array_values(array_intersect($gewaehlt, $v['offen']));
            if ($v['rest'] === null || !$treffer || array_sum(array_map(static fn(string $id): int => $preise[$id], $treffer)) > $v['rest']) continue;
            $aus[$v['kennung']] = $treffer;
            $gewaehlt = array_values(array_diff($gewaehlt, $treffer));
        }
        return $aus;
    }

    /** @return array<string, int> */
    private function preise(): array { return array_map('intval', array_column($this->db->query('SELECT id, price_cents FROM services')->fetchAll(), 'price_cents', 'id')); }

    /** Gewählte Leistungen, für die ein Vertrag als Unterschrift reicht. @param list<string> $gewaehlt @return list<string> */
    public function gedeckt(array $visit, array $gewaehlt): array {
        $v = $this->fuerBesuch($visit);
        return $v ? array_merge(...array_values($this->deckung($v, $gewaehlt, $this->preise())), ...[[]]) : [];
    }

    /** Zahlung an den Verträgen vermerken, deren Leistungen gerade kassiert werden: je Leistung an genau einem, zuerst dort, wo der Betrag passt. */
    public function vermerken(array $visit, array $gewaehlt, string $zahlung): void {
        $vertraege = $this->fuerBesuch($visit);
        if (!$vertraege) return;
        $preise = $this->preise();
        $wo = $this->deckung($vertraege, $gewaehlt, $preise);
        $rest = $wo ? array_values(array_diff($gewaehlt, ...array_values($wo))) : $gewaehlt;
        foreach ($vertraege as $v) {
            if (!($treffer = array_values(array_intersect($rest, $v['offen'])))) continue;
            $wo[$v['kennung']] = [...($wo[$v['kennung']] ?? []), ...$treffer];
            $rest = array_values(array_diff($rest, $treffer));
        }
        foreach ($wo as $kennung => $ids) {
            $bisher = (array)json_decode((string)($this->db->one('SELECT zahlung FROM vertraege WHERE kennung=?', [$kennung])['zahlung'] ?? ''), true);
            foreach ($ids as $id) $bisher[$id] = [$zahlung, $preise[$id]];
            $this->db->query('UPDATE vertraege SET zahlung=? WHERE kennung=?', [json_encode($bisher, JSON_THROW_ON_ERROR), $kennung]);
        }
    }

    /** Zahlungsart gewechselt: Die neue Zahlung tritt an die Stelle der alten. */
    public function umhaengen(string $alt, string $neu): void {
        $this->db->query('UPDATE vertraege SET zahlung=REPLACE(zahlung, ?, ?) WHERE instr(zahlung, ?) > 0', [$alt, $neu, $alt]);
    }

    /** Gilt nicht mehr (widerrufen, falsch zugeordnet): nur ein Vertrag, den die Kasse für diesen Patienten zeigt. Das unterschriebene Dokument bleibt, wo es ist. @return list<string>|null seine Leistungen; null = nicht (mehr) da */
    public function ungueltig(string $nummer, string $name, string $geburt, string $kennung): ?array {
        $v = array_column($this->fuer($nummer, $name, $geburt), null, 'kennung')[$kennung] ?? null;
        if ($v === null) return null;
        $this->db->query('UPDATE vertraege SET weg=1 WHERE kennung=?', [$kennung]);
        return $v['ids'];
    }
}
