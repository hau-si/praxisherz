<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Unterschriebene Verträge aus Signatur und Fragebogen (docs/MODUL-SCHNITTSTELLE.md, „Leistungen und Verträge“): Die Kasse legt ihre Leistungsliste
 * in beide Austauschordner (leistungen.json, nur Bezeichnung, Ziffer und Kennung) und liest dort, welcher Patient für welche Leistung
 * unterschrieben hat (vertrag/<16 Hex>.json). Der Patient steht hier nur als Prüfwert (Nummer; Name mit Geburtsdatum), nie im Klartext.
 *
 * Ein Vertrag zählt nur dann als Unterschrift für die Zahlung, wenn darin ein Betrag steht und die gewählten Leistungen daraus nicht teurer sind –
 * und je Leistung nur einmal: Ist sie mit diesem Vertrag kassiert, braucht die nächste Behandlung eine neue Unterschrift. Steht im Vertrag ein Zeitraum
 * („alle Behandlungen bis …“), zählt er bis dahin für jede Zahlung, jede einzeln bis zur Höhe des Betrags.
 */
final class Vertraege {
    /** Vorgabe der Einstellung „Unterschriebener Vertrag gilt (Tage)“ und ihre Grenzen. */
    public const TAGE = 90;
    public const TAGE_MAX = 730;
    /** Erlaubte Zeiträume in Monaten (wie in Signatur und Fragebogen); alles andere zählt als „eine Behandlung“. */
    public const MONATE = [1, 3, 6, 12, 24];
    private const MAX_ZEIGEN = 5;
    /** So viele schon ganz kassierte Verträge bleiben zu sehen (damit niemand doppelt kassiert). */
    private const MAX_FERTIG = 2;
    private const MAX_LEISTUNGEN = 40;
    /** Zahlungen, die an einem Vertrag mit Zeitraum bzw. an einer Leistung vermerkt bleiben. */
    private const MAX_VERMERKE = 50;
    private const MAX_BYTES = 32768;

    /** Sono bekommt nur die Leistungsliste (Knopf „An die Kasse“ je Untersuchungsart). */
    public static string $austauschSono = '/var/spool/praxisherz/austausch/kasse_sono';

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
            foreach ([...self::ordner(), 'sono' => self::$austauschSono] as $ordner) {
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
            // Ein Vertrag mit Zeitraum bleibt mindestens, bis der Zeitraum zu Ende ist (24 Monate sind mehr als 730 Tage).
            if (($grenze = Aufbewahrung::grenze('vertraege')) !== null) $this->db->query('DELETE FROM vertraege WHERE am < CAST(? AS INTEGER) AND bis < ?', [$grenze, $this->heute()]);
            foreach (self::ordner() as $quelle => $ordner) {
                foreach (array_slice(@is_dir($ordner . '/vertrag') ? (glob($ordner . '/vertrag/*.json') ?: []) : [], 0, 200) as $datei) {
                    if (preg_match('/^([a-f0-9]{16})\.json$/D', basename($datei), $m) !== 1 || is_link($datei)) continue;
                    $roh = (int)@filesize($datei) <= self::MAX_BYTES ? @file_get_contents($datei) : false;
                    $v = is_string($roh) ? $this->pruefen(json_decode($roh, true)) : null;
                    // Misslingt das Speichern (Datenbank gesperrt), bleibt die Datei für den nächsten Versuch liegen.
                    if ($v !== null) { $this->speichern($quelle . ':' . $m[1], $quelle, $v); $n++; }
                    @unlink($datei);
                }
            }
        } catch (\Throwable) {}
        return $n;
    }

    /** Meldung prüfen; null = unbrauchbar. */
    private function pruefen(mixed $d): ?array {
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
            'betrag' => is_int($betrag) && $betrag > 0 && $betrag <= 100000000 ? $betrag : null, 'leistungen' => $leistungen, 'bis' => $this->ende($am, $d['monate'] ?? null, $d['bis'] ?? null)];
    }

    /**
     * Letzter Tag (JJJJ-MM-TT) eines Vertrags über alle Behandlungen eines Zeitraums, der mit der Unterschrift beginnt; '' = eine Behandlung.
     * $bis = der Tag, der im Dokument steht (Signatur setzt ihn beim Anlegen ein): Wird erst später unterschrieben, gilt nicht mehr, als dort steht.
     */
    private function ende(int $am, mixed $monate, mixed $bis): string {
        if (!in_array($monate, self::MONATE, true)) return '';
        $ab = $this->zeit($am);
        $ziel = $ab->modify('first day of this month')->modify('+' . $monate . ' months');
        // 31.01. + 1 Monat = letzter Tag im Februar
        $ende = $ziel->format('Y-m-') . str_pad((string)min((int)$ab->format('d'), (int)$ziel->format('t')), 2, '0', STR_PAD_LEFT);
        if ($bis === null) return $ende;
        return is_string($bis) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $bis, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? min($bis, $ende) : '';
    }
    private function zeit(int $zeit): \DateTimeImmutable { return (new \DateTimeImmutable('@' . $zeit))->setTimezone(new \DateTimeZone($this->config->get('app', 'timezone'))); }
    private function heute(): string { return $this->zeit(time())->format('Y-m-d'); }

    private function speichern(string $kennung, string $quelle, array $v): void {
        // Vom anderen Modul zurückgenommen: ganz weg (dort „Wieder aufnehmen“ meldet ihn neu). An der Kasse als ungültig markiert (weg=1) bleibt er es,
        // auch wenn dieselbe Unterschrift noch einmal gemeldet wird; eine neue Unterschrift zählt wieder.
        if ($v['weg']) { $this->db->query('DELETE FROM vertraege WHERE kennung=?', [$kennung]); return; }
        [$nummer, $person] = $this->pruefwerte($v['nummer'], $v['name'], $v['geburtsdatum']);
        $this->db->query('INSERT INTO vertraege(kennung,quelle,nummer,person,titel,leistungen,betrag,am,bis) VALUES(?,?,?,?,?,?,?,?,?)
            ON CONFLICT(kennung) DO UPDATE SET nummer=excluded.nummer,person=excluded.person,titel=excluded.titel,leistungen=excluded.leistungen,betrag=excluded.betrag,bis=excluded.bis,
            weg=CASE WHEN vertraege.am=excluded.am THEN vertraege.weg ELSE 0 END, am=excluded.am',
            [$kennung, $quelle, $nummer, $person, $v['titel'], json_encode($v['leistungen'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $v['betrag'], $v['am'], $v['bis']]);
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
     * nicht, derselbe Name mit Geburtsdatum. Zwei verschiedene Nummern sind nie derselbe Patient, eine neu vergebene Nummer auch nicht.
     * ids = Leistungen im Katalog, offen = davon noch nicht mit diesem Vertrag kassiert, rest = Betrag abzüglich des schon Kassierten.
     * bis = letzter Tag eines Vertrags über alle Behandlungen eines Zeitraums ('' = eine Behandlung): Bis dahin bleibt alles offen und der Betrag gilt je Zahlung.
     * $besuch = laufender Besuch: Seine offene Überweisung verbraucht darin nichts, denn eine neue Zahlung tritt an ihre Stelle (App::numberIssued).
     * @return list<array{kennung:string, am:string, bis:string, titel:string, betrag:?int, rest:?int, ids:list<string>, offen:list<string>, namen:list<string>, bezahlt:string}>
     */
    public function fuer(string $nummer, string $name, string $geburt, string $besuch = ''): array {
        [$n, $p] = $this->pruefwerte($nummer, $name, $geburt);
        if ($n === '' && $p === '') return [];
        $zeilen = $this->db->query("SELECT * FROM vertraege WHERE weg=0 AND ((bis='' AND am > CAST(? AS INTEGER)) OR bis >= ?) AND ((nummer<>'' AND nummer=?) OR (person<>'' AND person=?)) ORDER BY am DESC, kennung",
            [time() - $this->tage() * 86400, $this->heute(), $n, $p])->fetchAll();
        $zeilen = array_values(array_filter($zeilen, static fn(array $z): bool => $n === '' || $z['nummer'] === '' || $z['nummer'] === $n));
        // Ging die Patientennummer beim Einlesen aus T2med an jemand anderen, zählt nur, was er selbst unterschrieben hat (method_exists: ältere Basis)
        $seit = $n !== '' && $zeilen && method_exists('PraxisherzPatienten', 'nummerSeit') ? \PraxisherzPatienten::nummerSeit($nummer) : 0;
        if ($seit > 0) $zeilen = array_values(array_filter($zeilen, static fn(array $z): bool => $z['nummer'] === '' || (int)$z['am'] >= $seit || ($p !== '' && $z['person'] === $p)));
        // Zusätzliche Laborwerte stehen für ein eigenes Angebot (Laborauftraege), nie für Leistungen des Katalogs
        $zeilen = array_values(array_filter($zeilen, static fn(array $z): bool => !in_array(Laborauftraege::CODE, array_column((array)json_decode((string)$z['leistungen'], true), 'code'), true)));
        if (!$zeilen) return [];
        $katalog = $this->db->query('SELECT id, label, goae_code FROM services WHERE active=1')->fetchAll();
        $aus = $fertig = [];
        foreach ($zeilen as $z) {
            $leistungen = (array)json_decode((string)$z['leistungen'], true);
            $ids = [];
            foreach ($leistungen as $l) foreach (self::imKatalog($l, $katalog) as $id) $ids[$id] = true;
            $ids = array_map('strval', array_keys($ids));
            $serie = $z['bis'] !== '';
            [$kassiert, $bezahlt] = $this->kassiert((string)$z['zahlung'], $serie, $besuch);
            $betrag = $z['betrag'] === null ? null : (int)$z['betrag'];
            $v = ['kennung' => (string)$z['kennung'], 'am' => $this->tag((int)$z['am']), 'bis' => $serie ? implode('.', array_reverse(explode('-', (string)$z['bis']))) : '', 'titel' => (string)$z['titel'], 'betrag' => $betrag,
                'rest' => $betrag === null ? null : $betrag - array_sum($kassiert), 'ids' => $ids, 'offen' => array_values(array_diff($ids, array_map('strval', array_keys($kassiert)))),
                'namen' => array_column($leistungen, 'name'), 'bezahlt' => $bezahlt];
            if ($kassiert && !$v['offen']) $fertig[] = $v; else $aus[] = $v;
        }
        // Höchstens fünf; ein Vertrag mit Zeitraum fällt dabei nicht hinter neueren Einzelverträgen heraus (er muss bis zum Ende zählen).
        $alle = [...$aus, ...array_slice($fertig, 0, self::MAX_FERTIG)];
        $zeigen = array_slice(array_filter($alle, static fn(array $v): bool => $v['bis'] !== '') + $alle, 0, self::MAX_ZEIGEN, true);
        ksort($zeigen);
        return array_values($zeigen);
    }

    /** Wann dieser Patient das Angebot „Zusätzliche Laborwerte“ mit dieser Kennung unterschrieben hat; null = nicht (oder für ungültig erklärt). Nennt der Vertrag einen anderen Betrag als das Angebot, zählt er nicht. */
    public function laborUnterschrieben(string $angebot, int $summe, string $nummer, string $name, string $geburt): ?int {
        [$n, $p] = $this->pruefwerte($nummer, $name, $geburt);
        foreach ($this->db->query("SELECT nummer, person, leistungen, betrag, am FROM vertraege WHERE weg=0 AND instr(leistungen, ?) > 0 AND ((nummer<>'' AND nummer=?) OR (person<>'' AND person=?)) ORDER BY am DESC", [$angebot, $n, $p])->fetchAll() as $z) {
            if (($n !== '' && $z['nummer'] !== '' && $z['nummer'] !== $n) || ($z['betrag'] !== null && (int)$z['betrag'] !== $summe)) continue;
            foreach ((array)json_decode((string)$z['leistungen'], true) as $l) if (($l['id'] ?? '') === $angebot && ($l['code'] ?? '') === Laborauftraege::CODE) return (int)$z['am'];
        }
        return null;
    }

    public function fuerBesuch(array $visit): array {
        return $this->fuer((string)($visit['patient_nummer'] ?? ''), (string)$visit['patient_name'], (string)$visit['patient_birthdate'], (string)$visit['id']);
    }

    private function tag(int $zeit): string { return $this->zeit($zeit)->format('d.m.Y'); }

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

    /**
     * Vermerk „zahlung“ ({Leistung: [[Zahlung, Cent], …]}, neueste zuerst) lesen; abgebrochene, abgelehnte und stornierte Zahlungen zählen nicht. Dann gilt
     * die davor: Lehnt das Terminal die Karte ab, ist die Überweisung, die sie ablösen sollte, weiter offen. Bei einem Zeitraum ($serie) ist nichts
     * verbraucht, der Text nennt nur die letzte Zahlung. @return array{0:array<string,int>, 1:string} kassierte Leistungen, Text
     */
    private function kassiert(string $vermerk, bool $serie, string $besuch): array {
        $aus = [];
        $text = '';
        $zuletzt = 0;
        foreach ((array)json_decode($vermerk, true) as $id => $zahlungen) {
            $p = null; $cent = 0;
            foreach ((array)$zahlungen as $x) {
                $p = $this->db->one('SELECT visit_id, payment_status, COALESCE(paid_at, issued_at, created_at) AS zeit FROM payments WHERE id=? AND storno_at IS NULL AND voided_at IS NULL AND payment_status IN ('
                    . App::AKTIV_SQL . ",'transfer_open')", [(string)($x[0] ?? '')]);
                if ($p !== null) { $cent = (int)($x[1] ?? 0); break; }
            }
            if ($p === null) continue;
            if ($serie) {
                if ((int)$p['zeit'] < $zuletzt || !in_array($p['payment_status'], ['successful', 'transfer_open'], true)) continue;
                $zuletzt = (int)$p['zeit'];
                $text = ($p['payment_status'] === 'successful' ? 'zuletzt bezahlt am ' : 'zuletzt Überweisung, offen seit ') . $this->tag($zuletzt);
                continue;
            }
            if ($p['payment_status'] !== 'transfer_open' || $besuch === '' || $p['visit_id'] !== $besuch) $aus[(string)$id] = $cent;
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
        $serien = array_column($vertraege, 'bis', 'kennung');
        foreach ($wo as $kennung => $ids) {
            $bisher = (array)json_decode((string)($this->db->one('SELECT zahlung FROM vertraege WHERE kennung=?', [$kennung])['zahlung'] ?? ''), true);
            // Zeitraum: Jede Zahlung bleibt vermerkt (nach einem Storno zählt wieder die davor). Sonst je Leistung eine; frühere stehen dahinter, weil eine
            // offene Überweisung wieder zählt, wenn die Karte an ihrer Stelle abgelehnt wird (kassiert).
            if ($serien[$kennung] !== '') $bisher = array_slice($bisher + [$zahlung => [[$zahlung, array_sum(array_map(static fn(string $id): int => $preise[$id], $ids))]]], -self::MAX_VERMERKE, null, true);
            else foreach ($ids as $id) $bisher[$id] = array_slice([[$zahlung, $preise[$id]], ...($bisher[$id] ?? [])], 0, self::MAX_VERMERKE);
            $this->db->query('UPDATE vertraege SET zahlung=? WHERE kennung=?', [json_encode($bisher, JSON_THROW_ON_ERROR), $kennung]);
        }
    }

    /** Zahlungsart gewechselt: Die neue Zahlung tritt vor die alte. Zählt sie nicht (Karte abgelehnt), gilt wieder die alte, solange deren Überweisung offen ist. */
    public function umhaengen(string $alt, string $neu): void {
        foreach ($this->db->query('SELECT kennung, zahlung FROM vertraege WHERE instr(zahlung, ?) > 0', [$alt])->fetchAll() as $v) {
            $vermerk = [];
            foreach ((array)json_decode((string)$v['zahlung'], true) as $id => $zahlungen) {
                $cent = array_column($zahlungen, 1, 0)[$alt] ?? null;
                $vermerk[$id] = $cent === null ? $zahlungen : array_slice([[$neu, $cent], ...$zahlungen], 0, self::MAX_VERMERKE);
            }
            $this->db->query('UPDATE vertraege SET zahlung=? WHERE kennung=?', [json_encode($vermerk, JSON_THROW_ON_ERROR), $v['kennung']]);
        }
    }

    /** Gilt nicht mehr (widerrufen, falsch zugeordnet): nur ein Vertrag, den die Kasse für diesen Patienten zeigt. Das unterschriebene Dokument bleibt, wo es ist. @return list<string>|null seine Leistungen; null = nicht (mehr) da */
    public function ungueltig(string $nummer, string $name, string $geburt, string $kennung): ?array {
        $v = array_column($this->fuer($nummer, $name, $geburt), null, 'kennung')[$kennung] ?? null;
        if ($v === null) return null;
        $this->db->query('UPDATE vertraege SET weg=1 WHERE kennung=?', [$kennung]);
        return $v['ids'];
    }
}
