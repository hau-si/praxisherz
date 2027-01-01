<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/** Zwei haben denselben Teil der Dokumentation geändert: andere = Feld => was inzwischen dasteht. Alles andere ist gespeichert; fremd wie bei speichern(). */
final class DokuKonflikt extends \InvalidArgumentException {
    /** @param array<string,string> $andere */
    public function __construct(public readonly array $andere, public readonly array $stand, public readonly array $fremd, string $wer, int $zeit) {
        parent::__construct('Inzwischen hat ' . ($wer !== '' ? $wer : 'jemand') . ' hier um ' . date('H:i', $zeit) . ' etwas geändert. Bitte ansehen.');
    }
}

/**
 * Dokumentation eines Hausbesuchs (Anamnese, Werte, Befund, Therapie, Notiz) in hausbesuche.sqlite, Tabelle dokus, Inhalt verschlüsselt.
 *
 * Je Besuch gibt es höchstens eine offene. In die Akte schreibt sie das Modul Telefon (Besuchsakte dort, Wege der Modulhilfe); die Basis selbst hat kein Netz. Damit nichts
 * doppelt und nichts verloren geht, ist sie ab „schreibt“ gesperrt, bis das Modul gesagt hat, was daraus wurde:
 *   offen → schreibt → fertig | unterwegs (GDT-Datei liegt beim PC) → fertig | unklar (eine Person sieht in T2med nach) → fertig oder offen
 * Was danach noch dazukommt, ist ein Nachtrag: eine neue Dokumentation mit eigener Kennung. Fertige löscht aufraeumen() nach der Frist, offene nie.
 */
final class Besuchsdoku {
    public const FELDER = ['anamnese' => 'Anamnese', 'befund' => 'Befund', 'therapie' => 'Therapie', 'notiz' => 'Notiz'];
    public const TEXT_MAX = 4000;
    /** Felder mit Textbausteinen (Praxis → Hausbesuche → Einstellungen). */
    public const BAUSTEINE = ['anamnese', 'befund', 'therapie'];
    public const BAUSTEIN_MAX = 300;
    public const BAUSTEINE_MAX = 40;
    private const ZWECK = 'hausbesuch-doku:';
    /** So lange kann das Schreiben höchstens dauern; danach fragt die Seite nach. */
    public const FRIST = 300;

    public function __construct(private \PDO $pdo, private Hausbesuche $h, private Secrets $geheim) {}

    /** Tabelle anlegen (Fassung 6 der hausbesuche.sqlite); läuft unter der Schreibsperre von Hausbesuche. */
    public static function anlegen(\PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS dokus (id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, besuch INTEGER NOT NULL, rid INTEGER NOT NULL, n INTEGER NOT NULL DEFAULT 1, inhalt TEXT NOT NULL, leer INTEGER NOT NULL DEFAULT 0,
            wer TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL, quellen TEXT NOT NULL DEFAULT '{}', stand TEXT NOT NULL DEFAULT 'offen', seit INTEGER NOT NULL DEFAULT 0, meldung TEXT NOT NULL DEFAULT '', weg TEXT NOT NULL DEFAULT '', fertig_wer TEXT NOT NULL DEFAULT '')");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS dokus_offen ON dokus (besuch) WHERE stand <> 'fertig' AND besuch > 0");
        $pdo->exec('CREATE INDEX IF NOT EXISTS dokus_besuch ON dokus (besuch)');
    }

    private function alle(string $sql, array $werte = []): array { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchAll(); }
    private function tun(string $sql, array $werte = []): int { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->rowCount(); }

    private function sperre(callable $f): mixed {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try { $o = $f(); $this->pdo->exec('COMMIT'); return $o; } catch (\Throwable $e) { $this->pdo->exec('ROLLBACK'); throw $e; }
    }

    private function zu(array $d, string $kennung): string { return $this->geheim->encrypt((string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), self::ZWECK . $kennung); }
    private function auf(array $z): array {
        try { $d = json_decode($this->geheim->decrypt((string)$z['inhalt'], self::ZWECK . $z['kennung']), true); } catch (\Throwable) { $d = null; }
        return is_array($d) ? $d + self::leer() : ['unlesbar' => true] + self::leer();
    }

    /** Leere Dokumentation. werte = Feld => Text wie eingegeben (Handyberichte::WERTE). */
    public static function leer(): array { return array_fill_keys(array_keys(self::FELDER), '') + ['werte' => [], 'einheit' => 'mg/dl', 'wertezeit' => 0, 'name' => '', 'geb' => '']; }

    /** Alle Eingabefelder flach: Texte und Werte (rr, puls …). @return array<string,string> */
    public static function flach(array $d): array {
        $o = [];
        foreach (self::FELDER as $k => $_) $o[$k] = (string)($d[$k] ?? '');
        foreach (Handyberichte::WERTE as $k => $_) $o[$k] = (string)($d['werte'][$k] ?? '');
        return $o;
    }

    private static function nichts(array $d): bool { return implode('', self::flach($d)) === ''; }

    /** Eingabe säubern: Text mit Zeilen; Werte kurz, mit Komma. Zu Langes ist ein Fehler, nie wird still gekürzt. */
    private static function eingabe(string $k, mixed $v): string {
        $t = trim((string)preg_replace(['/\R/u', '/[^\P{C}\n]+/u', '/\n{3,}/'], ["\n", ' ', "\n\n"], is_scalar($v) ? (string)$v : ''));
        if (isset(self::FELDER[$k])) {
            if (mb_strlen($t) > self::TEXT_MAX) throw new \InvalidArgumentException(self::FELDER[$k] . ': höchstens ' . self::TEXT_MAX . ' Zeichen.');
            return $t;
        }
        return mb_substr(str_replace(['.', ' ', "\n"], [',', '', ''], $t), 0, 12);
    }

    /** Werte in falscher Form, damit kein Vertipper in die Akte geht; keine Bewertung. @return list<string> */
    public static function pruefen(array $d): array {
        $o = [];
        foreach (Handyberichte::WERTE as $k => [$name, $_]) {
            $v = (string)($d['werte'][$k] ?? '');
            if ($v !== '' && !preg_match($k === 'rr' ? '/^\d{2,3}\/\d{2,3}$/D' : '/^\d{1,4}(,\d{1,2})?$/D', $v)) $o[] = $name . ' „' . $v . '“ bitte prüfen' . ($k === 'rr' ? ' (so: 135/80).' : '.');
        }
        return $o;
    }

    // ---- Lesen ----------------------------------------------------------------------------------------------------------------

    private function lesen(array $z): array {
        return ['kennung' => (string)$z['kennung'], 'besuch' => (int)$z['besuch'], 'rid' => (int)$z['rid'], 'n' => (int)$z['n'], 'wer' => (string)$z['wer'], 'zeit' => (int)$z['zeit'], 'stand' => (string)$z['stand'], 'seit' => (int)$z['seit'],
            'meldung' => (string)$z['meldung'], 'weg' => (string)$z['weg'], 'fertig_wer' => (string)$z['fertig_wer'], 'quellen' => (array)json_decode((string)$z['quellen'], true), 'd' => $this->auf($z)];
    }

    /** Die offene Dokumentation eines Besuchs oder null. */
    public function offen(int $besuch): ?array { return ($z = $this->alle("SELECT * FROM dokus WHERE besuch = CAST(? AS INTEGER) AND stand <> 'fertig'", [$besuch])[0] ?? null) ? $this->lesen($z) : null; }

    /** Schon in der Akte, älteste zuerst. @return list<array> */
    public function fertige(int $besuch): array { return array_map($this->lesen(...), $this->alle("SELECT * FROM dokus WHERE besuch = CAST(? AS INTEGER) AND stand = 'fertig' ORDER BY id", [$besuch])); }

    public function eine(string $kennung): ?array { return ($z = $this->alle('SELECT * FROM dokus WHERE kennung = ?', [$kennung])[0] ?? null) ? $this->lesen($z) : null; }

    /** Noch nicht in der Akte, obwohl der Besuch vorbei ist (oder es ihn nicht mehr gibt). @return list<array> */
    public function liegen(): array { return array_map($this->lesen(...), $this->alle('SELECT * FROM dokus WHERE ' . self::LIEGT . ' ORDER BY zeit, id LIMIT 100')); }
    public const LIEGT = "stand <> 'fertig' AND leer = 0 AND NOT EXISTS (SELECT 1 FROM besuche b WHERE b.id = dokus.besuch AND b.stand = 'offen')";

    // ---- Schreiben in Praxisherz ----------------------------------------------------------------------------------------------

    private function zeile(string $kennung): array { return $this->alle('SELECT * FROM dokus WHERE kennung = ?', [$kennung])[0] ?? throw new \InvalidArgumentException('Diese Dokumentation gibt es nicht mehr.'); }

    private function besuch(int $id): array {
        $b = $this->h->besuch($id);
        if (!$b || $b['stand'] === 'weg') throw new \InvalidArgumentException('Diesen Besuch gibt es nicht mehr.');
        return $b;
    }

    /** Offene Dokumentation zum Ändern ([Zeile|null, Inhalt]); läuft unter sperre(). */
    private function ziel(array $b): array {
        $z = $this->alle("SELECT * FROM dokus WHERE besuch = CAST(? AS INTEGER) AND stand <> 'fertig'", [$b['id']])[0] ?? null;
        if ($z && $z['stand'] !== 'offen') throw new \InvalidArgumentException('Die Dokumentation wird gerade in die Akte geschrieben. Bitte danach als Nachtrag eintragen.');
        $d = $z ? $this->auf($z) : ['name' => (string)$b['name'], 'geb' => (string)$b['e']['geburt']] + self::leer();
        if (isset($d['unlesbar'])) throw new \InvalidArgumentException('Die Dokumentation ist nicht lesbar. Bitte dem Admin Bescheid geben.');
        return [$z, $d];
    }

    private function sichern(?array $z, array $b, array $d, string $wer, int $jetzt, ?array $quellen = null): string {
        $kennung = $z['kennung'] ?? bin2hex(random_bytes(8));
        $leer = (int)self::nichts($d);
        $wer = mb_substr($wer, 0, 80);
        if ($z) $this->tun("UPDATE dokus SET n = n + 1, inhalt = ?, leer = ?, wer = ?, zeit = CAST(? AS INTEGER), meldung = '', quellen = ? WHERE id = CAST(? AS INTEGER)", [$this->zu($d, $kennung), $leer, $wer, $jetzt, $quellen === null ? $z['quellen'] : (string)json_encode((object)$quellen), $z['id']]);
        else $this->tun('INSERT INTO dokus (kennung, besuch, rid, inhalt, leer, wer, zeit, quellen) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$kennung, (int)$b['id'], (int)$b['rid'], $this->zu($d, $kennung), $leer, $wer, $jetzt, (string)json_encode((object)($quellen ?? []))]);
        return $kennung;
    }

    /**
     * Eingaben speichern. $vorher = was die Seite je Feld zuletzt gezeigt hat: Nur Geändertes zählt; hat jemand anders dasselbe Feld inzwischen anders ausgefüllt, bleibt dessen
     * Text stehen und es kommt DokuKonflikt (die übrigen Felder sind dann gespeichert). $kennung = Dokumentation, die die Seite zeigt ('' = noch keine).
     * @return array die offene Dokumentation danach oder [] (nichts eingegeben); fremd = Feld => Text, den inzwischen jemand anders geschrieben hat und die Seite noch nicht zeigt
     */
    public function speichern(int $besuch, array $in, array $vorher, string $kennung, string $wer, string $einheit = 'mg/dl', ?int $jetzt = null): array {
        $jetzt ??= time();
        $b = $this->besuch($besuch);
        $fremd = [];
        $konflikt = $this->sperre(function () use ($b, $in, $vorher, $kennung, $wer, $einheit, $jetzt, &$fremd): ?DokuKonflikt {
            [$z, $d] = $this->ziel($b);
            if ($kennung !== '' && $kennung !== ($z['kennung'] ?? '')) throw new \InvalidArgumentException('Diese Dokumentation steht inzwischen in der Akte oder wurde verworfen. Bitte Ihren neuen Text kopieren, die Seite neu laden und ihn dort einfügen.');
            $da = self::flach($d); $andere = []; $neu = false;
            foreach ($da as $k => $war) {
                if (!array_key_exists($k, $in)) continue;
                $w = self::eingabe($k, $in[$k]);
                $gezeigt = self::eingabe($k, $vorher[$k] ?? '');
                if ($w === $war) continue;
                if ($w === $gezeigt) { $fremd[$k] = $war; continue; }
                if ($gezeigt !== $war) { $andere[$k] = $war; continue; }
                $neu = true;
                if (isset(self::FELDER[$k])) $d[$k] = $w;
                else {
                    if ($w === '') unset($d['werte'][$k]); else $d['werte'][$k] = $w;
                    if ($k === 'bz') $d['einheit'] = $einheit;
                    $d['wertezeit'] = $d['werte'] ? ($d['wertezeit'] ?: $jetzt) : 0;
                }
            }
            if ($neu) $this->sichern($z, $b, $d, $wer, $jetzt);
            return $andere ? new DokuKonflikt($andere, self::flach($d), $fremd, (string)($z['wer'] ?? ''), (int)($z['zeit'] ?? $jetzt)) : null;
        });
        $this->h->merken();
        if ($konflikt) throw $konflikt;
        return ($o = $this->offen($besuch)) ? $o + ['fremd' => $fremd] : [];
    }

    /**
     * Bericht vom Handy in die Dokumentation übernehmen: Leere Felder werden gefüllt, sonst kommt der Text darunter; nie wird etwas aus der Praxis ersetzt. Kam ein Nachtrag vom
     * Handy, tritt sein Text an die Stelle dessen, was von diesem Bericht schon hier steht. $r = Handyberichte::einer(). Zweimal klicken ändert nichts.
     */
    public function ausBericht(array $r, string $wer, ?int $jetzt = null): void {
        $jetzt ??= time();
        $m = $r['m'];
        if (!$m || $r['besuch'] === 0) throw new \InvalidArgumentException('Der Bericht gehört noch zu keinem Besuch.');
        $b = $this->besuch($r['besuch']);
        $this->sperre(function () use ($r, $m, $b, $wer, $jetzt): void {
            $id = (string)$r['id'];
            $bisher = array_map(static fn(array $z): array => (array)json_decode((string)$z['quellen'], true), $this->alle('SELECT quellen FROM dokus WHERE besuch = CAST(? AS INTEGER) ORDER BY id', [$b['id']]));
            if (array_filter($bisher, static fn(array $q): bool => ($q[$id] ?? 0) >= $r['n'])) return;
            $alt = array_filter($bisher, static fn(array $q): bool => isset($q[$id])) ? ($r['frueher'] ? $r['frueher'][array_key_last($r['frueher'])]['m'] ?? [] : []) : [];
            [$z, $d] = $this->ziel($b);
            foreach (self::FELDER as $k => $name) {
                $neu = (string)($m[$k] ?? ''); $war = (string)($alt[$k] ?? '');
                if ($neu === '' || $neu === $war) continue;
                // Nur ganze Zeilen vergleichen: „Ödeme“ steht nicht schon da, weil dort „Keine Ödeme“ steht
                if ($war !== '' && ($p = strpos("\n{$d[$k]}\n", "\n$war\n")) !== false) $t = substr($d[$k], 0, $p) . $neu . substr($d[$k], $p + strlen($war));
                else {
                    if ($war !== '' && str_starts_with($neu, $war)) $neu = trim(mb_substr($neu, mb_strlen($war)));          // das Frühere steht schon in der Akte
                    $t = $d[$k] === '' ? $neu : (str_contains("\n{$d[$k]}\n", "\n$neu\n") ? $d[$k] : $d[$k] . "\n" . $neu);
                }
                if (mb_strlen($t) > self::TEXT_MAX) throw new \InvalidArgumentException($name . ' wird damit zu lang (höchstens ' . self::TEXT_MAX . ' Zeichen). Bitte den Text vom Handy von Hand übernehmen.');
                $d[$k] = $t;
            }
            $anders = [];
            foreach ($m['werte'] ?? [] as $k => $v) {
                $da = (string)($d['werte'][$k] ?? '');
                if ($v === $da || $v === ($alt['werte'][$k] ?? '')) continue;
                if ($da !== '' && $da !== ($alt['werte'][$k] ?? '')) { $anders[$k] = $v; continue; }
                $d['werte'][$k] = $v;
                if ($k === 'bz') $d['einheit'] = $m['einheit'];
                $d['wertezeit'] = $m['wertezeit'] ?: ($d['wertezeit'] ?: $r['zeit']);
            }
            if ($anders) $d['befund'] = ($d['befund'] === '' ? '' : $d['befund'] . "\n") . 'Um ' . date('H:i', $m['wertezeit'] ?: $r['zeit']) . ' Uhr: ' . str_replace(' · ', ', ', Handyberichte::werteText(['werte' => $anders] + $m));
            if (mb_strlen($d['befund']) > self::TEXT_MAX) throw new \InvalidArgumentException('Befund wird damit zu lang (höchstens ' . self::TEXT_MAX . ' Zeichen). Bitte den Text vom Handy von Hand übernehmen.');
            $this->sichern($z, $b, $d, $wer, $jetzt, [$id => $r['n']] + (array)json_decode((string)($z['quellen'] ?? '{}'), true));
        });
        $this->h->merken();
    }

    /** Nicht gebraucht: löschen, solange nichts davon unterwegs in die Akte ist. */
    public function verwerfen(string $kennung, int $n): void {
        $this->zeile($kennung);
        if (!$this->tun("DELETE FROM dokus WHERE kennung = ? AND stand = 'offen' AND n = CAST(? AS INTEGER)", [$kennung, $n])) throw new \InvalidArgumentException(self::ANDERS);
        $this->h->merken();
    }

    private const ANDERS = 'Hier hat sich inzwischen etwas geändert. Bitte noch einmal ansehen.';

    // ---- In die Akte ----------------------------------------------------------------------------------------------------------

    /**
     * Sperren und zum Schreiben herausgeben. $n = Stand, den die Person durchgesehen hat. Liefert, was das Modul Telefon braucht: Kennung (daran erkennt es Doppeltes), Stand, Patient aus
     * dem Verzeichnis, Zeitpunkt des Besuchs und die Texte.
     */
    public function bereit(string $kennung, int $n, ?int $jetzt = null): array {
        $jetzt ??= time();
        $z = $this->zeile($kennung);
        $d = $this->auf($z);
        if (isset($d['unlesbar'])) throw new \InvalidArgumentException('Die Dokumentation ist nicht lesbar. Bitte dem Admin Bescheid geben.');
        if (self::nichts($d)) throw new \InvalidArgumentException('Es steht noch nichts da.');
        if ($p = self::pruefen($d)) throw new \InvalidArgumentException(implode(' ', $p));
        $b = $this->besuch((int)$z['besuch']);
        if ((int)$b['rid'] !== (int)$z['rid'] || ($d['geb'] !== '' && $b['e']['geburt'] !== '' && $d['geb'] !== $b['e']['geburt'])) throw new \InvalidArgumentException('Im Verzeichnis steht hinter diesem Besuch inzwischen eine andere Person. Bitte von Hand eintragen.');
        if (trim((string)$b['e']['nummer']) === '') throw new \InvalidArgumentException('Im Verzeichnis fehlt die Patientennummer. Ohne sie lässt sich nichts in die Akte schreiben.');
        if (!$this->tun("UPDATE dokus SET stand = 'schreibt', seit = CAST(? AS INTEGER), meldung = '' WHERE kennung = ? AND stand = 'offen' AND n = CAST(? AS INTEGER)", [$jetzt, $kennung, $n])) throw new \InvalidArgumentException(self::ANDERS);
        $zeit = $b['stand'] === 'erledigt' ? Hausbesuche::besuchtAm($b) : $jetzt;
        return ['kennung' => $kennung, 'n' => $n, 'rid' => (int)$z['rid'], 'geb' => (string)$b['e']['geburt'], 'zeit' => $zeit, 'kopf' => 'Hausbesuch ' . date('d.m.Y H:i', $zeit), 'texte' => self::texte($d)];
    }

    /** Was das Modul (über den Browser) meldet: fertig, unterwegs, unklar oder offen (sicher nicht geschrieben). Gilt nur, solange die Dokumentation gesperrt ist. */
    public function melden(string $kennung, string $stand, string $text, string $wer, ?int $jetzt = null): void {
        if (!in_array($stand, ['fertig', 'unterwegs', 'unklar', 'offen'], true)) throw new \InvalidArgumentException('Unbekannter Stand.');
        // War schon unterwegs, und das Modul weiß nichts mehr davon (ältere Sicherung eingespielt): nachsehen lassen, sonst stünde es doppelt in der Akte
        if ($stand === 'offen' && trim($text) === '' && $this->zeile($kennung)['stand'] === 'unterwegs') $stand = 'unklar';
        $this->setzen($kennung, $stand, $text, $wer, 't2med', $jetzt ?? time(), "stand IN ('schreibt', 'unterwegs', 'unklar')");
    }

    /** Von Hand in T2med eingetragen (oder dort nachgesehen: steht da). */
    public function vonHand(string $kennung, int $n, string $wer, ?int $jetzt = null): void {
        $z = $this->zeile($kennung);
        if ((int)$z['n'] !== $n) throw new \InvalidArgumentException(self::ANDERS);
        $this->setzen($kennung, 'fertig', '', $wer, 'hand', $jetzt ?? time(), "stand IN ('offen', 'unklar') AND leer = 0");
    }

    private function setzen(string $kennung, string $stand, string $text, string $wer, string $weg, int $jetzt, string $nur): void {
        $z = $this->zeile($kennung);
        $text = mb_substr(trim((string)preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', $text)), 0, 400);
        if ($z['stand'] === $stand && $z['meldung'] === $text) return;
        $fertig = $stand === 'fertig';
        if (!$this->tun("UPDATE dokus SET stand = ?, meldung = ?, seit = CAST(? AS INTEGER), weg = ?, fertig_wer = ? WHERE kennung = ? AND $nur", [$stand, $text, $z['stand'] === $stand ? (int)$z['seit'] : $jetzt, $fertig ? $weg : '', $fertig ? mb_substr($wer, 0, 80) : '', $kennung])
            && $z['stand'] !== $stand) throw new \InvalidArgumentException(self::ANDERS);
        $this->h->merken();
    }

    // ---- Ausgabe --------------------------------------------------------------------------------------------------------------

    /** Einträge für die Akte: Werte stehen vor dem Befund, ohne Bewertung. @return array<string,string> nur Ausgefülltes */
    public static function texte(array $d): array {
        $o = [];
        foreach (self::FELDER as $k => $_) $o[$k] = (string)$d[$k];
        if (($w = Handyberichte::werteText($d)) !== '') $o['befund'] = trim(str_replace(' · ', ', ', $w) . "\n" . $o['befund']);
        return array_filter($o, 'strlen');
    }

    /** Zum Kopieren und Drucken. */
    public static function alsText(array $d): string {
        $o = [];
        foreach (self::texte($d) as $k => $t) $o[] = self::FELDER[$k] . ': ' . $t;
        return implode("\n", $o);
    }

    /** Textbausteine eines Felds aus den Zeilen der Einstellungen: „Kurz | Text“ oder nur Text. @param list<string> $zeilen @return list<array{0:string, 1:string}> Aufschrift und Text */
    public static function bausteine(array $zeilen): array {
        $o = [];
        foreach ($zeilen as $z) {
            [$kurz, $text] = array_map('ltrim', explode('|', $z, 2)) + [1 => ''];
            $kurz = rtrim($kurz);
            if (trim($text) === '') $text = $kurz;          // ein Leerzeichen am Ende („Wunde: “) bleibt: Dort schreibt man weiter
            if ($text !== '') $o[] = [mb_strlen($kurz !== '' ? $kurz : $text) > 32 ? mb_substr($kurz !== '' ? $kurz : $text, 0, 31) . '…' : ($kurz !== '' ? $kurz : $text), $text];
        }
        return $o;
    }

    /** Fertige nach der Frist ($grenze null = keine löschen), nie Ausgefülltes am nächsten Tag. */
    public static function aufraeumen(\PDO $pdo, ?int $grenze, int $jetzt): void {
        $pdo->prepare("DELETE FROM dokus WHERE stand = 'offen' AND leer = 1 AND zeit < CAST(? AS INTEGER)")->execute([$jetzt - 86400]);
        if ($grenze !== null) $pdo->prepare("DELETE FROM dokus WHERE stand = 'fertig' AND seit < CAST(? AS INTEGER)")->execute([$grenze]);
    }
}
