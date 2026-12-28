<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Welcher PC druckt wo? (Wunsch des Nutzers 25.12.2026: große Praxen mit zwei Anmeldeplätzen haben zwei Bondrucker und zwei Praxisdrucker.)
 *
 * - Für alle PCs gilt die Zuordnung unter Einrichtung → Drucker (settings `drucker.rollen`). Kleinen Praxen genügt das; dort ändert sich nichts.
 * - Je PC gibt es höchstens eine Abweichung je Rolle (settings `drucker.pc`), gewählt unter Einrichtung → Arbeitsplätze, Karte „PCs“.
 * - „Heute woanders drucken“ (settings `drucker.heute`): Ausnahme eines PCs bis Mitternacht, z. B. bei Papierstau; Mein Konto → Mein Arbeitsplatz.
 * - Papierbreite und Etikettengröße gehören zum Drucker (settings `drucker.format`); ohne eigene Angabe gelten die Werte für alle.
 *
 * Module bekommen je Anfrage den Drucker des PCs, an dem der Browser sitzt (Kopf X-Praxisherz-Drucker). Was ohne Anfrage druckt (Signatur nach
 * der Unterschrift, Kasse nach der Kartenzahlung, Terminzettel aus T2med), liest `drucker.json` im Ordner der Verbindung „arbeitsplatz“.
 *
 * Ein entfernter Drucker bleibt bei seinem PC eingetragen: Der Druck meldet dann einen Fehler. Er geht nie still an einen anderen Drucker.
 */
final class Druckplatz {
    /** Ab dieser Schnittstelle merken sich Module den PC statt des Druckers (Web::druckerKopf). */
    public const API = 20;
    public const ROLLEN = ['buero', 'bon', 'etikett'];
    /** Kurzer Name je Rolle für Tabellen und Sätze. */
    public const NAMEN = ['buero' => 'Praxisdrucker', 'bon' => 'Bondrucker', 'etikett' => 'Etikettendrucker'];
    /** Übliche Etikettengrößen (Breite × Höhe in mm); 50 × 25 passt zum Zebra ZD411 mit Standardetiketten. */
    public const ETIKETTEN = ['50x25' => '50 × 25 mm', '38x25' => '38 × 25 mm', '57x32' => '57 × 32 mm', '62x29' => '62 × 29 mm', '76x51' => '76 × 51 mm',
        '100x50' => '100 × 50 mm', '102x76' => '102 × 76 mm', '102x152' => '102 × 152 mm (Versand)'];
    /** Beschreibung, die Praxisherz einem selbst angelegten Drucker gibt (drucker.py, KINDS). */
    private const ART = ['buero' => 'Praxisherz Praxisdrucker', 'bon' => 'Praxisherz Bondrucker', 'etikett' => 'Praxisherz Etikettendrucker'];
    private const PC = '/^[A-Za-z0-9_.-]{1,64}$/D';
    private const DRUCKER = '/^[A-Za-z0-9][A-Za-z0-9_-]{0,39}$/D';
    /** Nur für Tests: „heute“ (JJJJ-MM-TT). */
    public static ?string $heute = null;
    /** Warteschlangen, je Objekt (also je Anfrage) einmal gelesen. @var ?list<array<string,mixed>> */
    private ?array $schlangen = null;

    public function __construct(private Database $db, private ?Printers $printers = null) {}

    public static function heute(): string {
        return self::$heute ?? (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    }

    /** @return array<array-key,mixed> */
    private function einstellung(string $name): array {
        $d = json_decode((string)$this->db->setting($name), true);
        return is_array($d) ? $d : [];
    }

    /** @return list<array<string,mixed>> */
    private function schlangen(): array { return $this->schlangen ??= array_values($this->printers?->status()['queues'] ?? []); }

    /** Echte Drucker (ohne die virtuellen der Module). */
    private function echte(): array { return array_values(array_filter($this->schlangen(), static fn($q) => $q['modul'] === '')); }

    /** @return list<string> */
    public function vorhandene(): array { return array_map('strval', array_column($this->echte(), 'name')); }

    /** Zuordnung für alle PCs (Einrichtung → Drucker → Zuordnung); nur Drucker, die es noch gibt. @return array{buero:string,bon:string,etikett:string} */
    public function fuerAlle(): array {
        $d = $this->einstellung('drucker.rollen');
        $namen = array_column($this->schlangen(), 'name');
        $out = [];
        foreach (self::ROLLEN as $r) $out[$r] = is_string($d[$r] ?? null) && in_array($d[$r], $namen, true) ? $d[$r] : '';
        return $out;
    }

    /**
     * Drucker, die für eine Rolle in Frage kommen: die von Praxisherz angelegten dieser Art und der für alle gewählte. Von Hand in CUPS angelegte
     * Drucker zählen beim Praxisdrucker mit, bei Bon und Etikett nur, wenn dort schon ein solcher für alle gewählt ist.
     * @return list<string>
     */
    public function kandidaten(string $rolle): array {
        $alle = $this->fuerAlle()[$rolle] ?? '';
        $fremd = $rolle === 'buero';
        foreach ($this->echte() as $q) if ($q['name'] === $alle && !$q['managed']) $fremd = true;
        $out = [];
        foreach ($this->echte() as $q) {
            if ($q['name'] === $alle || ($q['managed'] ? $q['description'] === self::ART[$rolle] : $fremd)) $out[] = (string)$q['name'];
        }
        return $out;
    }

    /** Rollen, bei denen es etwas zu wählen gibt (mehr als ein Drucker). Sonst bleibt alles unsichtbar. @return list<string> */
    public function mehrere(): array {
        return array_values(array_filter(self::ROLLEN, fn($r) => count($this->kandidaten($r)) > 1));
    }

    /** Gibt es je PC etwas zu wählen oder zu ändern? Dann erscheinen die Felder, und die Suche der Seitenleiste führt dorthin. */
    public function gibtWahl(): bool { return $this->mehrere() || $this->jePc(); }

    /** Abweichungen je PC (ohne „wie für alle“). @return array<string,array<string,string>> */
    public function jePc(): array {
        $out = [];
        foreach ($this->einstellung('drucker.pc') as $pc => $w) {
            if (!preg_match(self::PC, (string)$pc) || !is_array($w)) continue;
            foreach (self::ROLLEN as $r) if (is_string($w[$r] ?? null) && preg_match(self::DRUCKER, $w[$r])) $out[(string)$pc][$r] = $w[$r];
        }
        return $out;
    }

    /** „Heute woanders drucken“: nur was heute gewählt wurde. @return array<string,array<string,string>> */
    public function nurHeute(): array {
        $out = [];
        foreach ($this->einstellung('drucker.heute') as $pc => $w) {
            if (!preg_match(self::PC, (string)$pc) || !is_array($w) || ($w['tag'] ?? '') !== self::heute()) continue;
            foreach (self::ROLLEN as $r) if (is_string($w[$r] ?? null) && preg_match(self::DRUCKER, $w[$r])) $out[(string)$pc][$r] = $w[$r];
        }
        return $out;
    }

    /** Drucker je Rolle für einen PC; ohne PC (Handy, Tablet, unbekannter Browser) die für alle. @return array{buero:string,bon:string,etikett:string} */
    public function fuerPc(?string $pc): array {
        $out = $this->fuerAlle();
        if ($pc === null || $pc === '') return $out;
        return array_merge($out, $this->jePc()[$pc] ?? [], $this->nurHeute()[$pc] ?? []);
    }

    /** Papierbreite, Etikettengröße und Auflösung eines Druckers; ohne eigene Angabe (oder ohne Namen) die Werte für alle. @return array{bonbreite:int,etikettformat:array{groesse:string,dpi:int}} */
    public function format(string $drucker = ''): array {
        $f = $drucker !== '' ? ($this->einstellung('drucker.format')[$drucker] ?? []) : [];
        $f = is_array($f) ? $f : [];
        $breite = (int)($f['bonbreite'] ?? $this->db->setting('drucker.bonbreite'));
        $groesse = (string)($f['groesse'] ?? $this->db->setting('drucker.etikett'));
        $dpi = (int)($f['dpi'] ?? $this->db->setting('drucker.etikett_dpi'));
        return ['bonbreite' => $breite === 80 ? 80 : 58, 'etikettformat' => ['groesse' => isset(self::ETIKETTEN[$groesse]) ? $groesse : '50x25', 'dpi' => $dpi === 300 ? 300 : 203]];
    }

    /** Rollen mit den Formaten ihrer Drucker, so wie Module sie bekommen. */
    private function mitFormat(array $rollen): array {
        return $rollen + ['bonbreite' => $this->format($rollen['bon'])['bonbreite'], 'etikettformat' => $this->format($rollen['etikett'])['etikettformat']];
    }

    /** Inhalt der Kopfzeile X-Praxisherz-Drucker. `alle` und `mehrere` stehen nur darin, wenn es etwas zu unterscheiden gibt. */
    public function kopf(?string $pc): array {
        $hier = $this->mitFormat($this->fuerPc($pc));
        $alle = $this->mitFormat($this->fuerAlle());
        return $hier + ($hier === $alle ? [] : ['alle' => $alle]) + (($m = $this->mehrere()) ? ['mehrere' => $m] : []);
    }

    /**
     * Abweichungen aus dem Formular übernehmen ('' = wie für alle). Ein Drucker, den es nicht mehr gibt, darf nur stehen bleiben, nicht neu gewählt werden.
     * @param list<string> $pcs @param array<string,array<array-key,mixed>> $wahl Rolle → PC → Drucker
     */
    public function setzen(array $pcs, array $wahl): void {
        $je = $this->jePc();
        foreach (self::ROLLEN as $r) {
            if (!isset($wahl[$r])) continue;   // Spalte war nicht da: nichts ändern
            foreach ($pcs as $pc) $this->eine($je, $pc, $r, is_string($wahl[$r][$pc] ?? null) ? $wahl[$r][$pc] : '');
        }
        $this->db->store('drucker.pc', (string)json_encode((object)array_filter($je)));
    }

    private function eine(array &$je, string $pc, string $rolle, string $drucker): void {
        if ($drucker === '') { unset($je[$pc][$rolle]); return; }
        if (!in_array($drucker, $this->kandidaten($rolle), true) && ($je[$pc][$rolle] ?? '') !== $drucker) throw new \InvalidArgumentException('Unbekannter ' . self::NAMEN[$rolle] . '. Bitte die Seite neu laden und noch einmal wählen.');
        $je[$pc][$rolle] = $drucker;
    }

    /** „Heute woanders drucken“ für einen PC. @param array<string,string> $wahl Rolle → Drucker, '' = wie eingerichtet */
    public function heuteSetzen(string $pc, array $wahl): void {
        $heute = $this->nurHeute();
        $sonst = array_merge($this->fuerAlle(), $this->jePc()[$pc] ?? []);
        foreach (self::ROLLEN as $r) {
            if (!isset($wahl[$r])) continue;
            $this->eine($heute, $pc, $r, $wahl[$r] === $sonst[$r] ? '' : $wahl[$r]);
        }
        $out = [];
        foreach (array_filter($heute) as $id => $w) $out[(string)$id] = ['tag' => self::heute()] + $w;
        $this->db->store('drucker.heute', (string)json_encode((object)$out));
    }

    /** Ein PC wurde entfernt: seine Abweichungen gehen mit. */
    public function pcEntfernt(string $pc): void {
        foreach (['drucker.pc', 'drucker.heute'] as $name) {
            $d = $this->einstellung($name);
            if (!isset($d[$pc])) continue;
            unset($d[$pc]);
            $this->db->store($name, (string)json_encode((object)$d));
        }
    }

    /** Eigene Formate je Drucker speichern. @param array<string,array{bonbreite?:int,groesse?:string,dpi?:int}> $neu */
    public function formatSetzen(array $neu): void {
        $f = array_filter($this->einstellung('drucker.format'), 'is_array');
        foreach ($neu as $drucker => $w) $f[$drucker] = array_merge($f[$drucker] ?? [], $w);
        if ($neu) $this->db->store('drucker.format', (string)json_encode((object)$f));
    }

    /**
     * Wer druckt auf diesem Drucker? Je Rolle ein Satzteil: „Bondrucker für alle PCs“ bzw. „Bondrucker an Anmeldung 2“; „heute auch …“ bzw.
     * „(heute woanders)“ bei einer Ausnahme.
     * @param array<string,string> $namen PC → Name @return list<string>
     */
    public function nutzung(string $drucker, array $namen): array {
        $out = [];
        $alle = $this->fuerAlle();
        $je = $this->jePc();
        $heute = $this->nurHeute();
        foreach (self::ROLLEN as $r) {
            $pcs = [];
            $andere = false;
            foreach ($namen as $id => $name) {
                $w = $je[(string)$id][$r] ?? '';
                if ($w === $drucker) $pcs[] = $name . (!in_array($heute[(string)$id][$r] ?? '', ['', $drucker], true) ? ' (heute woanders)' : '');
                elseif ($w !== '') $andere = true;
            }
            if ($alle[$r] === $drucker) $out[] = self::NAMEN[$r] . ($andere ? ' für alle übrigen PCs' : ' für alle PCs');
            elseif ($pcs) $out[] = self::NAMEN[$r] . ' an ' . implode(', ', $pcs);
            $gaeste = [];
            foreach ($heute as $id => $w) if (($w[$r] ?? '') === $drucker && isset($namen[$id])) $gaeste[] = $namen[$id];
            if ($gaeste) $out[] = 'heute auch ' . self::NAMEN[$r] . ' für ' . implode(', ', $gaeste);
        }
        return $out;
    }

    /**
     * Stand für Module, die ohne Anfrage drucken: `drucker.json` in ihrem Ordner der Verbindung „arbeitsplatz“ (Format in docs/MODUL-SCHNITTSTELLE.md).
     * In kleinen Praxen (nichts zu unterscheiden) entsteht keine Datei; eine vorhandene wird nachgezogen. Geschrieben wird nur bei Änderung.
     * @param list<array<string,mixed>>|\Closure(): list<array<string,mixed>> $plaetze Arbeitsplaetze::liste(); als Funktion wird sie nur gelesen, wenn ein PC abweicht
     */
    public function melden(string $modul, array|\Closure $plaetze): void {
        $ordner = Bereiche::ordner($modul);
        if (!@is_dir($ordner) || is_link($ordner)) return;
        $datei = $ordner . '/drucker.json';
        $je = $this->jePc();
        $heute = $this->nurHeute();
        $mehrere = $this->mehrere();
        if (!$je && !$heute && !$mehrere && !@is_file($datei)) return;
        if ($plaetze instanceof \Closure) $plaetze = $je || $heute ? $plaetze() : [];
        $pcs = [];
        foreach ($plaetze as $p) {
            $id = (string)$p['id'];
            if (!isset($je[$id]) && !isset($heute[$id])) continue;
            $pcs[$id] = ['name' => (string)$p['name']] + (($ip = self::adresse($p, $plaetze)) !== '' ? ['ip' => $ip] : []) + ($je[$id] ?? [])
                + (isset($heute[$id]) ? ['heute' => ['tag' => self::heute()] + $heute[$id]] : []);
        }
        $formate = [];
        foreach ($this->vorhandene() as $d) $formate[$d] = $this->format($d);
        $neu = (string)json_encode(['format' => 1, 'alle' => $this->mitFormat($this->fuerAlle()), 'mehrere' => $mehrere, 'drucker' => (object)$formate, 'pcs' => (object)$pcs], JSON_UNESCAPED_UNICODE);
        Bereiche::hinlegen($datei, $neu);
    }

    /** Nach einer Änderung allen Modulen gleich Bescheid geben: Was im Hintergrund druckt (Terminzettel, Signatur, Kasse), wartet nicht auf den nächsten Seitenaufruf. */
    public function meldenAllen(Modules $module, array $plaetze): void {
        foreach (array_keys($module->all()) as $id) $this->melden((string)$id, $plaetze);
    }

    /**
     * Adresse eines PCs, wenn sie eindeutig ist: Haben zwei PCs dieselbe, gilt sie für den, der sich zuletzt gemeldet hat – melden sich beide
     * gerade (gemeinsame Adresse hinter einem Router), für keinen.
     */
    private static function adresse(array $p, array $plaetze): string {
        $ip = (string)($p['ip'] ?? '');
        if (@inet_pton($ip) === false) return '';
        foreach ($plaetze as $x) {
            if ($x['id'] !== $p['id'] && Arbeitsplaetze::gleicheAdresse($ip, (string)$x['ip']) && (int)$x['zuletzt'] > (int)$p['zuletzt'] - Arbeitsplaetze::ONLINE) return '';
        }
        return str_starts_with(strtolower($ip), '::ffff:') ? substr($ip, 7) : $ip;
    }
}
