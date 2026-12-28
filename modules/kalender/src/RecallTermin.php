<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Termin zu einer Erinnerung aus dem Recall der Basis (docs/MODUL-SCHNITTSTELLE.md, „Termin aus dem Recall“), alles im Ordner der Verbindung „arbeitsplatz“:
 *  – Die Basis bittet vor dem Verschicken um einen persönlichen Terminlink (recall-link-<32 Hex>.json). Er steht dann in ihrer Nachricht, von hier geht keine SMS hinaus.
 *    Ist der Patient aus dem Modul Auswertung eingeladen (Einladung), gelten dessen Terminart und Zeitraum, und der Link zum Fragebogen geht mit (Feld bogen). Ob er in der Nachricht stand, sagt die Basis (recall-bogen-<32 Hex>.json).
 *  – Zurück geht recall-<16 Hex>.json: die Adresse des Links, sobald er gilt (leer = es geht nicht), und ob zu der Erinnerung ein Termin vergeben oder wieder abgesagt ist.
 *    Welche Erinnerung gemeint ist, sagt der Link, die Nummer der Erinnerung (Knopf auf „Termin vergeben“) oder die Kennung der Untersuchung aus Sono.
 *  – Bekommt jemand über die Warteliste einen Termin (warteliste), weiß hier niemand, ob er im Recall steht: Nur dann gehen auch Terminart und Tag hinaus, und die Basis entscheidet.
 * Uhrzeit und Anlass gehen nie an die Basis, die Terminart sonst auch nicht. Was noch zu melden ist, steht als Einstellung „recall“ (links, termine, ohne Patient).
 */
final class RecallTermin {
    private const MAX = 600;
    /** So lange (Sekunden) wartet die Basis auf den Link (Recall::LINK_WARTEN); danach ist die Nachricht schon unterwegs. */
    private const WARTEN = 900;
    /** Verweis auf die Erinnerung, wie er in Adresse und Formular steht: posten:<Nummer> oder sono:<Kennung der Untersuchung> */
    public const VERWEIS = '/^(?:posten:[1-9]\d{0,9}|sono:[0-9a-f]{16})$/D';
    /** So viele Tage nach dem Termin zählt noch, wenn jemand „nicht erschienen“ nachträgt. */
    private const NACHTRAG = 7;
    /** Wofür die Terminart gemerkt wird, zum Beispiel sono-schilddruese */
    public const FUER = '/^sono-[a-z]{1,20}$/D';

    private static function ordner(\PraxisherzModul $k): string { $o = (string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''); return $o !== '' && @is_dir($o) && !is_link($o) ? $o : ''; }

    /** @return array{links:array<string,array{id:int, da:bool, zeit:int}>, termine:list<array{ids:list<int>, tag:string, k:string, ref:array<string,mixed>, stand:string}>} */
    private static function stand(): array {
        $d = json_decode(Speicher::wert('recall', '{}'), true);
        return ['links' => is_array($d['links'] ?? null) ? $d['links'] : [], 'termine' => is_array($d['termine'] ?? null) ? array_values($d['termine']) : []];
    }

    /** Stand ändern; geschrieben wird nur, wenn sich wirklich etwas geändert hat. */
    private static function aendern(callable $tun): mixed {
        return Speicher::schreiben(static function () use ($tun): mixed {
            $s = $alt = self::stand();
            $e = $tun($s);
            $s['termine'] = array_slice($s['termine'], -self::MAX);
            if ($s !== $alt) Speicher::setzen('recall', (string)json_encode($s));
            return $e;
        });
    }

    // ---- Terminlink für die Nachricht der Basis ---------------------------------------------------------------------

    /** Anforderungen der Basis übernehmen (Online::schritt, vor dem Rechnen). @return int Zahl der neuen Links */
    public static function annehmen(\PraxisherzModul $k): int {
        Einladung::einsammeln($k);
        $ordner = self::ordner($k);
        $n = 0;
        foreach ($ordner === '' ? [] : array_slice(@glob($ordner . '/recall-bogen-*.json') ?: [], 0, 200) as $f) {
            $d = is_link($f) || (int)@filesize($f) > 2000 ? null : json_decode((string)@file_get_contents($f), true);
            @unlink($f);
            if (($d['format'] ?? null) === 1 && is_string($d['kennung'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $d['kennung'])) Einladung::verschickt($k, $d['kennung'], ($d['mit'] ?? false) === true);
        }
        foreach ($ordner === '' ? [] : array_slice(@glob($ordner . '/recall-link-*.json') ?: [], 0, 20) as $f) {
            $d = is_link($f) || (int)@filesize($f) > 2000 ? null : json_decode((string)@file_get_contents($f), true);
            @unlink($f);
            $kennung = is_string($d['kennung'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $d['kennung']) ? $d['kennung'] : '';
            if ($kennung === '' || basename($f) !== 'recall-link-' . $kennung . '.json' || ($d['format'] ?? null) !== 1 || !is_int($d['zeit'] ?? null) || $d['zeit'] < Zeit::jetzt() - self::WARTEN || isset(self::stand()['links'][$kennung])) continue;
            $t = static fn(string $f): string => is_string($d[$f] ?? null) ? $d[$f] : '';
            $e = Einladung::fuer($k, $t('nummer'), $t('geburt'));
            $id = self::link($k, $kennung, $d, $e && $e['bis'] >= Zeit::heute() ? $e : null);          // danach gibt es keinen Terminlink dafür mehr, den Fragebogen schon
            if ($e) Einladung::bogenHolen($k, $e, $kennung);
            self::aendern(static function (array &$s) use ($kennung, $id): void { $s['links'][$kennung] = ['id' => $id, 'da' => false, 'zeit' => Zeit::jetzt()]; });
            if ($id) $n++;
        }
        return $n;
    }

    /** Link anlegen, ohne SMS und nur mit genug freien Zeiten. @return int Nummer, 0 = geht nicht (die Nachricht geht dann ohne eigenen Link hinaus) */
    private static function link(\PraxisherzModul $k, string $kennung, array $d, ?array $einladung): int {
        $t = static fn(string $f): string => is_string($d[$f] ?? null) ? $d[$f] : '';
        $a = Terminarten::eine(($einladung['art'] ?? '') ?: $t('art')); $ab = (string)($einladung['von'] ?? ''); $ende = (string)($einladung['bis'] ?? '');
        $e = preg_match('/^\d{1,12}$/D', $t('nummer')) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $t('geburt')) ? \PraxisherzPatienten::finden($t('nummer'), '', '', $t('geburt')) : null;
        if (!$a || !$e || (string)$e['geburt'] !== $t('geburt') || ltrim((string)$e['nummer'], '0') !== ltrim($t('nummer'), '0')) return 0;
        $patient = ['nummer' => (string)$e['nummer'], 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'geburtsdatum' => (string)$e['geburt']];
        try {
            // Hat er schon einen Termin dieser Art, bringt ein Link nur Verwirrung
            foreach (Termine::fuerPatient($k, $patient, true) as $x) if ($x['terminart'] === $a['kennung'] && $x['tag'] >= $ab) return 0;
            if (Terminlink::platz($k, $a, $ab, 1, $ende) < 1) return 0;
            $handy = Kontakt::vorschlag($patient)['handy'];
            return Terminlink::anlegen($k, ['terminart' => $a['kennung'], 'patient' => $patient, 'handy' => $handy, 'handy_von' => $handy !== '' ? 'verzeichnis' : '', 'quelle' => 'recall', 'ohne_sms' => true, 'geprueft' => true, 'kennung' => $kennung, 'ab' => $ab, 'ende' => $ende], 'Recall');
        } catch (\InvalidArgumentException) { return 0; }
    }

    // ---- Termin zu einer Erinnerung ---------------------------------------------------------------------------------

    /** Zu diesem Termin gehört diese Erinnerung. $ref: link | posten | sono, dazu nummer und geburt. */
    private static function verbinden(array &$s, int $termin, array $ref): void {
        $s['termine'][] = ['ids' => [$termin], 'tag' => (string)(Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$termin])['tag'] ?? ''), 'k' => bin2hex(random_bytes(8)), 'ref' => $ref, 'stand' => ''];
    }

    /** Nach „Termin vergeben“ mit einem Verweis (Knopf „Kontrolltermin“ in Sono, offene Vorgabe auf der Seite). @return bool zugeordnet */
    public static function vergeben(\PraxisherzModul $k, string $verweis, int $termin): bool {
        $t = preg_match(self::VERWEIS, $verweis) ? Termine::eins($k, $termin) : null;
        if (!$t || $t['patient']['nummer'] === '' || $t['patient']['geburtsdatum'] === '') return false;
        [$was, $wert] = explode(':', $verweis);
        self::aendern(static fn(array &$s) => self::verbinden($s, $termin, [$was => $was === 'posten' ? (int)$wert : $wert, 'nummer' => ltrim($t['patient']['nummer'], '0'), 'geburt' => $t['patient']['geburtsdatum']]));
        return true;
    }

    /** Dieser Termin kam über die Warteliste zustande. Nummer, Geburtsdatum und Terminart liest erst termine(). */
    public static function warteliste(int $termin): void {
        self::aendern(static function (array &$s) use ($termin): void {
            foreach ($s['termine'] as $x) if (isset($x['ref']['warteliste']) && in_array($termin, $x['ids'], true)) return;
            self::verbinden($s, $termin, ['warteliste' => true]);
        });
    }

    /** Welche Terminart kam zuletzt für diese Untersuchung heraus? '' = noch keine */
    public static function artFuer(string $fuer): string { $d = json_decode(Speicher::wert('recall_arten', '{}'), true); $a = is_array($d) ? ($d[$fuer] ?? '') : ''; return is_string($a) ? $a : ''; }
    public static function artMerken(string $fuer, string $art): void {
        if (!preg_match(self::FUER, $fuer) || self::artFuer($fuer) === $art) return;
        $d = json_decode(Speicher::wert('recall_arten', '{}'), true);
        Speicher::setzen('recall_arten', (string)json_encode([$fuer => $art] + (is_array($d) ? $d : [])));
    }

    // ---- An die Basis -----------------------------------------------------------------------------------------------

    /** Was sich geändert hat, melden: Links, die jetzt gelten, vergebene und abgesagte Termine. Ohne Offenes geschieht nichts. Wirft nie. */
    public static function melden(\PraxisherzModul $k): void {
        try {
            $s = self::stand();
            $ordner = $s['links'] || $s['termine'] ? self::ordner($k) : '';
            if ($ordner !== '') self::aendern(static function (array &$s) use ($k, $ordner): void { self::links($k, $s, $ordner); self::termine($k, $s, $ordner); });
        } catch (\Throwable $e) { error_log('kalender recall: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
    }

    private static function links(\PraxisherzModul $k, array &$s, string $ordner): void {
        foreach ($s['links'] as $kennung => $x) {
            $l = $x['id'] ? Speicher::zeile('SELECT stand, termin, person, terminart FROM terminlinks WHERE id = ?', [$x['id']]) : null;
            if (!$x['da']) {
                $a = $l ? (Terminlink::inAbsage($k, (int)$x['id'])['adresse'] ?? '') : '';
                if ($a === '' && ($l['stand'] ?? '') === 'wartet') continue;                         // die Homepage kennt ihn noch nicht
                if (($b = Einladung::bogenLink($k, (string)$kennung, (int)$x['zeit'])) === null) continue;   // der Fragebogen kommt gleich
                if (!self::ablegen($ordner, substr(hash('sha256', 'link|' . $kennung), 0, 16), ['was' => 'link', 'link' => (string)$kennung, 'adresse' => $a] + ($b !== '' ? ['bogen' => $b] : []))) continue;
                if ($a === '' && ($l['stand'] ?? '') !== 'offen') { unset($s['links'][$kennung]); continue; }
                $s['links'][$kennung]['da'] = true;
            }
            if (in_array($l['stand'] ?? '', ['wartet', 'offen'], true)) continue;
            // Selbst gewählt, oder das Team hat inzwischen einen Termin dieser Art vergeben
            $t = match ($l['stand'] ?? '') { 'gebucht' => (int)$l['termin'], 'erledigt' => (int)(Speicher::zeile("SELECT id FROM termine WHERE person = ? AND terminart = ? AND stand IN ('halten', 'vorgemerkt', 'gebucht', 'da') ORDER BY id DESC LIMIT 1", [$l['person'], $l['terminart']])['id'] ?? 0), default => 0 };
            if ($t) self::verbinden($s, $t, ['link' => (string)$kennung]);
            unset($s['links'][$kennung]);
        }
    }

    private static function termine(\PraxisherzModul $k, array &$s, string $ordner): void {
        foreach ($s['termine'] as $i => $x) {
            if ($x['tag'] < Zeit::plus(Zeit::heute(), -self::NACHTRAG)) { unset($s['termine'][$i]); continue; }          // vorbei: Es bleibt, wie es gemeldet ist
            [$x, $lebt, $id] = self::jetzt($x);
            $stand = $marke = $lebt ? 'vergeben' : 'abgesagt'; $ref = $x['ref'];
            if (isset($ref['warteliste'])) {
                if (!$lebt && $x['stand'] === '') $x['stand'] = 'abgesagt';                           // war weg, bevor die Basis davon wusste
                elseif ($lebt) {
                    $t = Termine::eins($k, $id);
                    if (!$t || $t['patient']['nummer'] === '' || $t['patient']['geburtsdatum'] === '') { unset($s['termine'][$i]); continue; }          // ohne Nummer nie zuzuordnen
                    $ref += ['nummer' => ltrim($t['patient']['nummer'], '0'), 'geburt' => $t['patient']['geburtsdatum'], 'art' => $t['terminart'], 'tag' => $x['tag']];
                    $marke = 'vergeben ' . $t['terminart'] . ' ' . $x['tag'];                         // verlegt: Die Basis zeigt den Tag, und eine andere Terminart passt vielleicht nicht mehr
                }
            } elseif ($lebt) {                                                                        // der Tag zählt für die nächste Erinnerung (Kalenderjahr); liegt „vergeben“ noch dort, gilt es mit dem neuen Tag
                $ref['tag'] = $x['tag']; $marke = 'vergeben ' . $x['tag'];
                if (str_starts_with($x['stand'], 'vergeben') && !is_file("$ordner/recall-{$x['k']}.json")) $stand = 'verlegt';
            }
            if ($x['stand'] !== $marke && self::ablegen($ordner, $x['k'], ['was' => 'termin', 'stand' => $stand] + $ref)) $x['stand'] = $marke;
            $s['termine'][$i] = $x;
        }
        $s['termine'] = array_values($s['termine']);
    }

    /** Verlegt heißt: Ein anderer Termin tritt an seine Stelle; „Rückgängig“ holt den früheren zurück. Abgesagt oder nicht erschienen: Er lebt nicht mehr. @return array{0:array<string,mixed>, 1:bool, 2:int} dazu die Nummer des Termins, der jetzt gilt */
    private static function jetzt(array $x): array {
        for ($i = 0; $i < 20; $i++) {
            $neu = Speicher::zeile('SELECT id FROM termine WHERE ersetzt = ? ORDER BY id DESC LIMIT 1', [end($x['ids'])]);
            if (!$neu || in_array((int)$neu['id'], $x['ids'], true)) break;
            $x['ids'][] = (int)$neu['id'];
        }
        foreach (array_reverse($x['ids']) as $id) {
            $t = Speicher::zeile('SELECT tag, stand FROM termine WHERE id = ?', [$id]);
            if (!$t) continue;
            $x['tag'] = (string)$t['tag'];
            return [$x, in_array($t['stand'], ['halten', 'vorgemerkt', 'gebucht', 'da', 'fertig'], true), $id];
        }
        return [$x, false, 0];
    }

    private static function ablegen(string $ordner, string $kennung, array $d): bool {
        $tmp = "$ordner/.recall-$kennung.neu";
        if (@file_put_contents($tmp, (string)json_encode(['format' => 1, 'kennung' => $kennung, 'zeit' => time()] + $d, JSON_UNESCAPED_SLASHES)) === false || !@chmod($tmp, 0660) || !@rename($tmp, "$ordner/recall-$kennung.json")) { @unlink($tmp); return false; }
        return true;
    }
}
