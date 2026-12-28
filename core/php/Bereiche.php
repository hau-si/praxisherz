<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Bereiche der Praxis (Empfang, Labor …) und je PC Bereich und Telefon (Wahl des Nutzers 21.12.2026: Vorschlag B „ein Plan, eine Ausnahme“,
 * Seite Entwurf A unter Einrichtung → Arbeitsplätze). Die Liste gehört der Basis; Module bekommen sie mit dem Kopf X-Praxisherz-Arbeitsplatz
 * (`bereiche`, dazu Bereich und Telefon des PCs, an dem der Browser sitzt).
 *
 * Austausch über /var/spool/praxisherz/arbeitsplatz/<modul>/ (Verbindung „arbeitsplatz“, Ordner gehört dem Modul, ph-core schreibt mit):
 * - tasks/bereiche.json (vom Modul Aufgaben): bisherige Arbeitsplätze, Bereich je PC und Zahl der Aufgaben je Bereich – einmal übernommen
 *   (Kennungen bleiben, damit Pläne und Aufgaben passen), die Zahlen sperren das Löschen eines Bereichs mit Aufgaben.
 * - telefon/telefone.json (vom Modul Telefon): Telefone für die Auswahl und einmal die bisherige Zuordnung PC → Telefon.
 * - fragebogen/pruefgeraete.json, signatur/pruefgeraete.json (von den Modulen): Geräte für „Daten prüfen“ (Tablets, Unterschriftenpads) für die Auswahl.
 * - telefon/pc-telefon.json (von hier): Telefon je PC; gilt im Modul Telefon, sobald es da ist. PCs, die selbst das Telefon sind (self::PC_TELEFON),
 *   stehen dort unter „pc_telefone“ mit ihrem Namen; das Modul legt je PC eine eigene Nebenstelle an und nennt sie in telefone.json (Feld „pc“).
 * Neue Bereiche bekommen Kennungen ab START_ID, damit sie nie mit noch nicht übernommenen aus Aufgaben zusammenfallen.
 */
final class Bereiche {
    public const MAX = 30;
    public const START_ID = 1000;
    public const NAME_MAX = 40;
    /** Farben: die Farbstufen 1–20 der Basis (pf-1 … pf-20), 0 = ohne. Gleich Aufgaben::FARBEN. */
    public const FARBEN = [0 => 'ohne Farbe', 1 => 'Grün', 2 => 'Blau', 3 => 'Violett', 4 => 'Pink', 5 => 'Rot', 6 => 'Orange', 7 => 'Ocker', 8 => 'Oliv', 9 => 'Türkis', 10 => 'Grau',
        11 => 'Dunkelblau', 12 => 'Indigo', 13 => 'Lila', 14 => 'Weinrot', 15 => 'Braun', 16 => 'Dunkelgrün', 17 => 'Petrol', 18 => 'Himmelblau', 19 => 'Anthrazit', 20 => 'Magenta'];
    private const PC = '/^[A-Za-z0-9_.-]{1,64}$/D';
    private const NEBENSTELLE = '/^[0-9]{2,8}$/D';
    /** Wert in der Auswahl „Telefon“: Dieser Rechner ist das Telefon (Telefonfenster im Browser mit eigener Nebenstelle). */
    public const PC_TELEFON = 'pc';
    private const MAX_BYTES = 262144;
    /** Nur für Tests: anderer Ordner statt /var/spool/praxisherz/arbeitsplatz. */
    public static ?string $wurzel = null;

    public function __construct(private Database $db) {}

    public static function ordner(string $modul): string {
        return (self::$wurzel ?? ((string)getenv('PRAXISHERZ_ARBEITSPLATZ_SPOOL') ?: '/var/spool/praxisherz/arbeitsplatz')) . '/' . $modul;
    }

    private static function lesen(string $datei): ?array {
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > self::MAX_BYTES) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 ? $d : null;
    }

    private static function name(mixed $n): string {
        return is_string($n) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $n)), 0, self::NAME_MAX) : '';
    }

    /** Hat die Praxis schon eine Liste (angelegt oder aus Aufgaben übernommen)? Erst dann gilt sie in den Modulen. */
    public function gesetzt(): bool { return $this->db->setting('bereiche.liste') !== null; }

    /** @return list<array{id:int,name:string,farbe:int}> */
    public function alle(): array {
        $d = json_decode((string)($this->db->setting('bereiche.liste') ?? '[]'), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $b) {
            if (!is_array($b) || !is_int($b['id'] ?? null) || $b['id'] < 1 || ($n = self::name($b['name'] ?? '')) === '') continue;
            $f = (int)($b['farbe'] ?? 0);
            $out[] = ['id' => $b['id'], 'name' => $n, 'farbe' => isset(self::FARBEN[$f]) ? $f : 0];
        }
        return $out;
    }

    private function sichern(array $liste): void { $this->db->store('bereiche.liste', (string)json_encode(array_values($liste), JSON_UNESCAPED_UNICODE)); }

    public function speichern(int $id, string $name, int $farbe): int {
        $name = self::name($name);
        if ($name === '') throw new \InvalidArgumentException('Bitte einen Namen eingeben, z. B. Empfang.');
        if (!isset(self::FARBEN[$farbe])) throw new \InvalidArgumentException('Diese Farbe gibt es nicht.');
        $liste = $this->alle();
        foreach ($liste as $b) if ($b['id'] !== $id && mb_strtolower($b['name']) === mb_strtolower($name)) throw new \InvalidArgumentException('Diesen Bereich gibt es schon.');
        if ($id > 0) {
            foreach ($liste as $i => $b) if ($b['id'] === $id) { $liste[$i] = ['id' => $id, 'name' => $name, 'farbe' => $farbe]; $this->sichern($liste); return $id; }
            throw new \InvalidArgumentException('Bereich nicht gefunden.');
        }
        if (count($liste) >= self::MAX) throw new \InvalidArgumentException('Höchstens ' . self::MAX . ' Bereiche.');
        $id = max(self::START_ID - 1, ...array_column($liste, 'id'), ...[0]) + 1;
        $liste[] = ['id' => $id, 'name' => $name, 'farbe' => $farbe];
        $this->sichern($liste);
        return $id;
    }

    /** Zahl der Aufgaben je Bereich laut Modul Aufgaben (aus tasks/bereiche.json). @return array<int,int> */
    public function aufgaben(): array {
        $out = [];
        foreach ((array)(self::lesen(self::ordner('tasks') . '/bereiche.json')['aufgaben'] ?? []) as $id => $n) if (is_int($n) && $n > 0 && ctype_digit((string)$id)) $out[(int)$id] = $n;
        return $out;
    }

    public function loeschen(int $id): string {
        $liste = $this->alle();
        $b = array_values(array_filter($liste, fn($x) => $x['id'] === $id))[0] ?? throw new \InvalidArgumentException('Bereich nicht gefunden.');
        if (($n = $this->aufgaben()[$id] ?? 0) > 0) throw new \InvalidArgumentException('Zum Bereich „' . $b['name'] . '“ gibt es noch ' . $n . ' Aufgabe' . ($n === 1 ? '' : 'n')
            . ' im Modul Aufgaben. Bitte dort zuerst löschen oder einem anderen Bereich zuordnen.');
        $this->sichern(array_filter($liste, fn($x) => $x['id'] !== $id));
        $pc = $this->zuordnung();
        foreach ($pc as $k => $z) if ($z['bereich'] === $id) $pc[$k]['bereich'] = 0;
        $this->zuordnungSichern($pc);
        return $b['name'];
    }

    /** Bereich und Telefon je PC. @return array<string, array{bereich:int, telefon:string}> */
    public function zuordnung(): array {
        $d = json_decode((string)($this->db->setting('bereiche.pc') ?? '[]'), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $pc => $z) {
            if (!preg_match(self::PC, (string)$pc) || !is_array($z)) continue;   // Kennung nur aus Ziffern = PHP macht daraus eine Zahl
            $t = (string)($z['telefon'] ?? '');
            $out[$pc] = ['bereich' => max(0, (int)($z['bereich'] ?? 0)), 'telefon' => $t === self::PC_TELEFON || preg_match(self::NEBENSTELLE, $t) ? $t : ''];
        }
        return $out;
    }

    private function zuordnungSichern(array $pc): void {
        $pc = array_filter($pc, fn($z) => $z['bereich'] > 0 || $z['telefon'] !== '');
        $this->db->store('bereiche.pc', (string)json_encode((object)$pc));
        if ($this->db->setting('bereiche.telefon_importiert') === '1') $this->telefonMelden();
    }

    /**
     * Formular des Reiters „PCs“: je PC-Kennung Bereich und Telefon. @param list<string> $pcs bekannte PCs
     * @param array<string,string> $bereich @param array<string,string> $telefon
     */
    public function zuordnen(array $pcs, array $bereich, array $telefon): void {
        $ids = array_column($this->alle(), 'id');
        $tel = array_column($this->telefone(), 'nummer');
        $pc = $this->zuordnung();
        foreach ($pcs as $id) {
            if (!preg_match(self::PC, $id)) continue;
            $b = (int)($bereich[$id] ?? 0);
            $t = (string)($telefon[$id] ?? '');
            if ($b > 0 && !in_array($b, $ids, true)) throw new \InvalidArgumentException('Unbekannter Bereich.');
            if ($t === self::PC_TELEFON ? !$this->pcMoeglich() && ($pc[$id]['telefon'] ?? '') !== $t : $t !== '' && !in_array($t, $tel, true)) throw new \InvalidArgumentException('Unbekanntes Telefon.');
            $pc[$id] = ['bereich' => $b, 'telefon' => $t];
        }
        $this->zuordnungSichern($pc);
    }

    /** PCs, an denen das Fenster des Agenten keine Anrufer zeigt (Vorgabe: überall an). @return list<string> */
    public function ohneAnrufer(): array {
        $d = json_decode((string)($this->db->setting('bereiche.ohne_anrufer') ?? '[]'), true);
        return array_values(array_filter(is_array($d) ? $d : [], fn($x) => is_string($x) && preg_match(self::PC, $x) === 1));
    }

    /** Haken „Letzte Anrufer“ des Reiters „PCs“. @param list<string> $pcs bekannte PCs @param list<string> $an davon eingeschaltet */
    public function anruferSetzen(array $pcs, array $an): void {
        $aus = array_values(array_unique([...array_diff($this->ohneAnrufer(), $pcs), ...array_filter(array_diff($pcs, $an), fn($x) => preg_match(self::PC, $x) === 1)]));
        $this->db->store('bereiche.ohne_anrufer', (string)json_encode($aus));
        if ($this->db->setting('bereiche.telefon_importiert') === '1') $this->telefonMelden();
    }

    /** PCs, an denen das Fenster „Anruf“ schon kommt, sobald jemand in der Warteschlange wartet (Vorgabe: nirgends). @return list<string> */
    public function abWarteschlange(): array {
        $d = json_decode((string)($this->db->setting('bereiche.ab_warteschlange') ?? '[]'), true);
        return array_values(array_filter(is_array($d) ? $d : [], fn($x) => is_string($x) && preg_match(self::PC, $x) === 1));
    }

    /** Haken „Ab Warteschlange“ des Reiters „PCs“. @param list<string> $pcs bekannte PCs @param list<string> $an davon eingeschaltet */
    public function abWarteschlangeSetzen(array $pcs, array $an): void {
        $neu = array_values(array_unique([...array_diff($this->abWarteschlange(), $pcs), ...array_filter(array_intersect($pcs, $an), fn($x) => preg_match(self::PC, $x) === 1)]));
        $this->db->store('bereiche.ab_warteschlange', (string)json_encode($neu));
        if ($this->db->setting('bereiche.telefon_importiert') === '1') $this->telefonMelden();
    }

    /** Module mit Geräten für „Daten prüfen“ und die Art ihrer Kennung (Tablet im Fragebogen, Unterschriftenpad in der Signatur). */
    private const PRUEF_MODULE = ['fragebogen' => 'tablet', 'signatur' => 'pad'];
    private const PRUEFGERAET = '/^(tablet|pad):[A-Za-z0-9_-]{1,40}$/D';

    /** Geräte für „Daten prüfen“ laut den Modulen (<modul>/pruefgeraete.json). @return list<array{id:string,name:string}> */
    public function pruefgeraete(): array {
        $out = [];
        foreach (self::PRUEF_MODULE as $modul => $art) foreach (array_slice((array)(self::lesen(self::ordner($modul) . '/pruefgeraete.json')['geraete'] ?? []), 0, 50) as $g) {
            if (!is_array($g) || !is_string($g['id'] ?? null) || !str_starts_with($g['id'], $art . ':') || !preg_match(self::PRUEFGERAET, $g['id']) || ($n = self::name($g['name'] ?? '')) === '') continue;
            $out[] = ['id' => $g['id'], 'name' => $n];
        }
        return $out;
    }

    /** Gerät für „Daten prüfen“ je PC. @return array<string,string> */
    public function pruefgeraetJePc(): array {
        $d = json_decode((string)($this->db->setting('bereiche.pruefgeraet') ?? '[]'), true);
        return array_filter(is_array($d) ? $d : [], fn($g, $pc) => preg_match(self::PC, (string)$pc) === 1 && is_string($g) && preg_match(self::PRUEFGERAET, $g) === 1, ARRAY_FILTER_USE_BOTH);
    }

    /** Auswahl „Daten prüfen an“ des Reiters „PCs“ ('' = keines). @param list<string> $pcs bekannte PCs @param array<string,string> $wahl */
    public function pruefgeraetSetzen(array $pcs, array $wahl): void {
        $da = array_column($this->pruefgeraete(), 'id');
        $je = $this->pruefgeraetJePc();
        foreach ($pcs as $pc) {
            $g = (string)($wahl[$pc] ?? '');
            if ($g === '') { unset($je[$pc]); continue; }
            if (!in_array($g, $da, true) && ($je[$pc] ?? '') !== $g) throw new \InvalidArgumentException('Unbekanntes Gerät für „Daten prüfen“.');
            $je[$pc] = $g;
        }
        $this->db->store('bereiche.pruefgeraet', (string)json_encode((object)$je));
    }

    /** Ein PC wurde entfernt: seine Zuordnung geht mit. */
    public function pcEntfernt(string $id): void {
        if (isset($this->pruefgeraetJePc()[$id])) $this->pruefgeraetSetzen([$id], [$id => '']);
        if (in_array($id, $this->ohneAnrufer(), true)) $this->anruferSetzen([$id], [$id]);
        if (in_array($id, $this->abWarteschlange(), true)) $this->abWarteschlangeSetzen([$id], []);
        $pc = $this->zuordnung();
        if (!isset($pc[$id])) return;
        unset($pc[$id]);
        $this->zuordnungSichern($pc);
    }

    /** Kann das Modul Telefon einen PC selbst zum Telefon machen? */
    public function pcMoeglich(): bool { return (self::lesen(self::ordner('telefon') . '/telefone.json')['pc_moeglich'] ?? false) === true; }

    /** Warum das Modul Telefon die Nebenstelle eines PCs gerade nicht anlegen kann ('' = nichts zu melden). */
    public function pcFehler(): string {
        $t = self::lesen(self::ordner('telefon') . '/telefone.json')['pc_fehler'] ?? '';
        return is_string($t) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $t)), 0, 300) : '';
    }

    /** Eigene Nebenstelle je PC, der selbst das Telefon ist (legt das Modul Telefon an). @return array<string, array{nummer:string,name:string}> */
    public function pcNebenstellen(): array {
        $out = [];
        foreach ((array)(self::lesen(self::ordner('telefon') . '/telefone.json')['telefone'] ?? []) as $t) {
            if (is_array($t) && preg_match(self::PC, (string)($t['pc'] ?? '')) && $t['pc'] !== '-' && preg_match(self::NEBENSTELLE, (string)($t['nummer'] ?? ''))) $out[$t['pc']] = ['nummer' => (string)$t['nummer'], 'name' => self::name($t['name'] ?? '')];
        }
        return $out;
    }

    /** PCs, die gerade eine eigene Nebenstelle haben – nur sie dürfen an den WebSocket der Anlage (Web::agentPruefen). @return list<string> */
    public function rechnerTelefone(): array { return array_map('strval', array_keys($this->pcNebenstellen())); }

    /** Tischtelefone laut Modul Telefon (telefon/telefone.json), ohne die Nebenstellen der PCs. @return list<array{nummer:string,name:string}> */
    public function telefone(): array {
        $out = [];
        foreach ((array)(self::lesen(self::ordner('telefon') . '/telefone.json')['telefone'] ?? []) as $t) {
            if (!is_array($t) || ($t['pc'] ?? '') !== '' || !preg_match(self::NEBENSTELLE, (string)($t['nummer'] ?? ''))) continue;
            $out[] = ['nummer' => (string)$t['nummer'], 'name' => self::name($t['name'] ?? '')];
        }
        return array_slice($out, 0, 200);
    }

    /** Gibt es das Modul Telefon (seine Telefonliste)? Sonst bietet der Reiter „PCs“ keine Telefon-Spalte an. */
    public function mitTelefon(): bool { return @is_file(self::ordner('telefon') . '/telefone.json'); }

    /** Telefon je PC an das Modul Telefon geben (telefon/pc-telefon.json, alle Zuordnungen; leer = keines). */
    public function telefonMelden(): void {
        $ordner = self::ordner('telefon');
        if (!@is_dir($ordner) || is_link($ordner)) return;
        $t = $selbst = [];
        foreach ($this->zuordnung() as $pc => $z) {
            if ($z['telefon'] === self::PC_TELEFON) $selbst[$pc] = $this->pcName((string)$pc);
            elseif ($z['telefon'] !== '') $t[$pc] = $z['telefon'];
        }
        $ohne = $this->ohneAnrufer();
        $warte = $this->abWarteschlange();
        $neu = (string)json_encode(['format' => 1, 'telefone' => (object)$t] + ($selbst ? ['pc_telefone' => (object)$selbst] : []) + ($ohne ? ['ohne_anrufer' => $ohne] : []) + ($warte ? ['warteschlange' => $warte] : []), JSON_UNESCAPED_UNICODE);
        $datei = $ordner . '/pc-telefon.json';
        self::hinlegen($datei, $neu);
    }

    /**
     * Datei in den Ordner eines Moduls legen, nur bei Änderung. Der Ordner gehört dem Modul: Die Zwischendatei hat deshalb einen Namen, den es nicht
     * kennt, und wird neu angelegt („x“) – ein dort vorbereiteter Verweis kann nie eine Datei der Basis überschreiben. Lesbar für das Modul, nichts Geheimes.
     * Liefert, ob der Inhalt jetzt dort steht.
     */
    public static function hinlegen(string $datei, string $inhalt): bool {
        if (!is_link($datei) && (string)@file_get_contents($datei) === $inhalt) return true;
        $tmp = $datei . '.' . bin2hex(random_bytes(8));
        $f = @fopen($tmp, 'x');
        if ($f === false) return false;
        $ok = fwrite($f, $inhalt) === strlen($inhalt);
        $ok = fclose($f) && $ok && @chmod($tmp, 0644) && @rename($tmp, $datei);
        if (!$ok) @unlink($tmp);
        return $ok;
    }

    /** Name des PCs aus der Liste der Arbeitsplätze, für die Nebenstelle. */
    private function pcName(string $id): string {
        return self::name((new Arbeitsplaetze($this->db))->holen($id)['name'] ?? '');
    }

    /**
     * Einmal übernehmen, was die Module bisher selbst geführt haben (bei jeder Anfrage an ein Modul und auf der Seite; danach nur noch eine
     * Abfrage der Einstellung). Aufgaben: Arbeitsplätze mit Kennung und Farbe (gleicher Name schon da = ausgelassen) und Bereich je PC.
     * Telefon: Telefon je PC. Bestehende Zuordnungen der Basis gehen vor.
     */
    public function einsammeln(): void {
        if ($this->db->setting('bereiche.importiert') !== '1' && ($d = self::lesen(self::ordner('tasks') . '/bereiche.json')) !== null) {
            $liste = $this->alle();
            $ids = array_column($liste, 'id');
            $namen = array_map('mb_strtolower', array_column($liste, 'name'));
            foreach ((array)($d['plaetze'] ?? []) as $p) {
                if (count($liste) >= self::MAX || !is_array($p) || !is_int($p['id'] ?? null) || $p['id'] < 1 || ($n = self::name($p['name'] ?? '')) === '') continue;
                if (in_array($p['id'], $ids, true) || in_array(mb_strtolower($n), $namen, true)) continue;
                $f = (int)($p['farbe'] ?? 0);
                $liste[] = ['id' => $p['id'], 'name' => $n, 'farbe' => isset(self::FARBEN[$f]) ? $f : 0];
                $ids[] = $p['id']; $namen[] = mb_strtolower($n);
            }
            $this->sichern($liste);
            $pc = $this->zuordnung();
            foreach ((array)($d['pcs'] ?? []) as $id => $b) {
                if (is_string($id) && preg_match(self::PC, $id) && is_int($b) && in_array($b, $ids, true) && ($pc[$id]['bereich'] ?? 0) === 0) $pc[$id] = ['bereich' => $b, 'telefon' => $pc[$id]['telefon'] ?? ''];
            }
            $this->db->store('bereiche.pc', (string)json_encode((object)$pc));
            $this->db->store('bereiche.importiert', '1');
        }
        if ($this->db->setting('bereiche.telefon_importiert') !== '1' && ($d = self::lesen(self::ordner('telefon') . '/telefone.json')) !== null) {
            $pc = $this->zuordnung();
            $tel = array_column($this->telefone(), 'nummer');
            foreach ((array)($d['plaetze'] ?? []) as $id => $t) {
                if (is_string($id) && preg_match(self::PC, $id) && is_string($t) && in_array($t, $tel, true) && ($pc[$id]['telefon'] ?? '') === '') $pc[$id] = ['bereich' => $pc[$id]['bereich'] ?? 0, 'telefon' => $t];
            }
            $this->db->store('bereiche.telefon_importiert', '1');
            $this->zuordnungSichern($pc);
        }
    }

    /**
     * Inhalt für den Kopf X-Praxisherz-Arbeitsplatz: Liste (nur wenn die Praxis eine hat), ob Aufgaben schon übernommen ist,
     * Bereich und Telefon des PCs. @return array<string,mixed>
     */
    public function kopf(?string $pc): array {
        // Das Gerät für „Daten prüfen“ gilt auch ohne Liste der Bereiche.
        $g = $pc !== null && ($id = $this->pruefgeraetJePc()[$pc] ?? '') !== '' ? ['pruefgeraet' => $id] : [];
        if (!$this->gesetzt()) return $g;
        $z = $pc !== null ? ($this->zuordnung()[$pc] ?? null) : null;
        if ($z && $z['telefon'] === self::PC_TELEFON) $z['telefon'] = $this->pcNebenstellen()[$pc]['nummer'] ?? '';
        return ['bereiche' => $this->alle(), 'bereiche_uebernommen' => $this->db->setting('bereiche.importiert') === '1']
            + ($z && $z['bereich'] > 0 ? ['bereich' => $z['bereich']] : []) + ($z && $z['telefon'] !== '' ? ['telefon' => $z['telefon']] : []) + $g;
    }
}
