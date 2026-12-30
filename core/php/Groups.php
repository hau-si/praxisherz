<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Gruppen für Benutzer (Vorlagen für Modulrechte): „Admin“, „Arzt“ und „MFA“ sind voreingestellt und änderbar.
 * Eine Gruppe nennt, in welchen Modulen ihre Mitglieder Admin sind und welche Rechte sie haben. Sie ist eine dauerhafte Rolle:
 * Wer Mitglied ist, bekommt die Rechte der Gruppe, und Änderungen an der Gruppe gelten sofort für alle Mitglieder
 * (Einzeländerungen am Benutzer bleiben erhalten, siehe Users).
 * Gespeichert wird nur, was ein Admin geändert hat; ohne Änderung gilt die Vorgabe, die neue Module von selbst einschließt.
 */
final class Groups {
    public const KEY = 'benutzer.gruppen';
    /** Abgelehnte Rechte-Vorschläge als „Gruppe|Modul“. */
    public const KEY_ABGELEHNT = 'benutzer.gruppen.abgelehnt';
    /** Rechte, die die Gruppe MFA von Haus aus bekommt (Kasse im Alltag); alle anderen Gruppen siehe defaults(). */
    private const MFA_RIGHTS = ['kassieren', 'paid', 'inbox'];
    /** Rechte der Basis selbst (als „core:<id>“ gespeichert; „core“ ist als Modul-ID reserviert). MFA bekommt sie von Haus aus, außer NICHT_MFA. */
    public const BASIS_RECHTE = ['zeiten' => 'Öffnungszeiten, Schließungen, Feiertage und Vertretungen pflegen (Praxis → Öffnungszeiten)',
        'patienten' => 'Verzeichnis: Patienten und feste Nummern suchen und pflegen, Liste aus T2med einlesen (Praxis → Verzeichnis)',
        'recall' => 'Recall: Patienten an Termine erinnern, Listen dafür einlesen und Erinnerungen verschicken (Praxis → Recall)',
        'hausbesuche' => 'Hausbesuche: vormerken, planen, abhaken und drucken (Praxis → Hausbesuche)',
        'unterwegs' => 'Hausbesuche aufs eigene Handy mitnehmen, auch ohne Netz (Praxis → Hausbesuche → Handy; nur zusammen mit „Hausbesuche“)',
        'akte' => 'Akte: Medikationsplan und Impfungen ansehen, aus T2med gelesen oder dafür gedruckt, und Ausdrucke zuordnen (Hausbesuch, Patientenübersicht)',
        'texte' => 'Texte für SMS, E-Mail und Fax und die E-Mail-Signatur ändern (Praxis → Texte und Signatur)',
        'verarbeitungen' => 'Verzeichnis der Verarbeitungstätigkeiten nach Art. 30 DSGVO ansehen, prüfen und ergänzen (Einrichtung → Übersichten → Verarbeitungen)'];

    /** Rechte der Basis, die die MFA nicht von selbst bekommt: Patientendaten auf dem eigenen Handy, Inhalte der Akte und das Verzeichnis der Verarbeitungstätigkeiten vergibt der Admin bewusst. */
    public const NICHT_MFA = ['unterwegs', 'akte', 'verarbeitungen'];

    public function __construct(private Database $db, private Modules $modules) {}

    /** @return array<string, array{admin:list<string>, rechte:list<string>}> Rechte als „modul:recht“ */
    public function defaults(): array {
        $all = [];
        $mfa = [];
        foreach (array_keys(self::BASIS_RECHTE) as $r) { $all[] = 'core:' . $r; if (!in_array($r, self::NICHT_MFA, true)) $mfa[] = 'core:' . $r; }
        foreach (array_keys($this->modules->all()) as $m) {
            foreach ($this->modules->rights($m) as $r) {
                $all[] = $m . ':' . $r['id'];
                // Rechte-Vorlage: Das Modul schlägt mit „mfa = true“ vor, was die MFA im Alltag braucht (module.toml).
                if (!empty($r['mfa']) || in_array($r['id'], self::MFA_RIGHTS, true)) $mfa[] = $m . ':' . $r['id'];
            }
        }
        return ['Admin' => ['admin' => array_keys($this->modules->all()), 'rechte' => $all], 'Arzt' => ['admin' => [], 'rechte' => $all], 'MFA' => ['admin' => [], 'rechte' => $mfa]];
    }

    /** @var array{0:string,1:array}|null Zuletzt ausgewertete Einstellung (Rohwert, Ergebnis von all()) */
    private ?array $gemerkt = null;

    /** Vorgaben, überlagert mit dem, was ein Admin gespeichert hat. Gelesen wird immer frisch; neu ausgewertet nur, wenn sich der gespeicherte Wert geändert hat. */
    public function all(): array {
        $roh = (string)$this->db->setting(self::KEY);
        if ($this->gemerkt === null || $this->gemerkt[0] !== $roh) $this->gemerkt = [$roh, $this->auswerten($roh)];
        return $this->gemerkt[1];
    }

    private function auswerten(string $roh): array {
        $stored = json_decode($roh, true);
        $out = $this->defaults();
        if (is_array($stored)) {
            foreach ($stored as $name => $g) {
                if (!is_string($name) || !$this->validName($name) || !is_array($g)) continue;
                $out[$name] = ['admin' => $this->only((array)($g['admin'] ?? []), array_keys($this->modules->all())), 'rechte' => $this->only([...(array)($g['rechte'] ?? []), ...$this->behalten($g)], $this->known())];
            }
        }
        return $out;
    }

    /** Neue Rechte, die bisher Teil eines anderen waren: Die Gruppe behält sie, bis ein Admin entschieden hat. @return list<string> „modul:recht“ */
    private function behalten(array $g): array {
        $out = [];
        foreach (array_keys($this->modules->all()) as $m) foreach ($this->modules->rightsWie($m) as $r => $wie)
            if (in_array("$m:$wie", (array)($g['rechte'] ?? []), true) && !in_array("$m:$r", (array)($g['entschieden'] ?? []), true)) $out[] = "$m:$r";
        return $out;
    }

    public function get(string $name): ?array { return $this->all()[$name] ?? null; }

    private function stored(): array {
        $d = json_decode((string)$this->db->setting(self::KEY), true);
        return is_array($d) ? $d : [];
    }

    public function set(string $name, array $admin, array $rechte): void {
        $name = trim($name);
        if (!$this->validName($name)) throw new Problem('Gruppenname: 1–30 Buchstaben, Ziffern, Leerzeichen oder Bindestrich.', 422);
        $stored = $this->stored();
        $wie = [];                                               // wer die Gruppe speichert, hat alle Rechte vor sich gehabt
        foreach (array_keys($this->modules->all()) as $m) foreach (array_keys($this->modules->rightsWie($m)) as $r) $wie[] = "$m:$r";
        $stored[$name] = ['admin' => $admin, 'rechte' => $rechte, 'entschieden' => [...(array)($stored[$name]['entschieden'] ?? []), ...$wie]];
        $this->save($stored);   // nur Geändertes speichern: unveränderte Vorgaben schließen neue Module weiter ein
    }

    /** Eigene Änderungen verwerfen: Vorgabe-Gruppen gelten wieder in der Vorgabe, eigene Gruppen verschwinden. */
    public function reset(string $name): void {
        $stored = $this->stored();
        unset($stored[$name]);
        if (!isset($this->defaults()[$name])) $this->db->query('DELETE FROM user_groups WHERE grp=?', [$name]);   // eigene Gruppe gelöscht: keine Mitglieder mehr
        if (!isset($this->defaults()[$name])) Zustaendigkeiten::gruppeWeg($this->db, $name);
        $this->db->store(self::KEY, json_encode($stored, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @param array<string, array{admin:list<string>, rechte:list<string>}> $groups */
    public function save(array $groups): void {
        $clean = [];
        foreach ($groups as $name => $g) {
            $name = trim((string)$name);
            if (!$this->validName($name)) throw new Problem('Gruppenname: 1–30 Buchstaben, Ziffern, Leerzeichen oder Bindestrich.', 422);
            $clean[$name] = ['admin' => $this->only((array)($g['admin'] ?? []), array_keys($this->modules->all())), 'rechte' => $this->only((array)($g['rechte'] ?? []), $this->known())];
            $entschieden = array_values(array_unique(array_filter((array)($g['entschieden'] ?? []), static fn($r) => is_string($r) && preg_match('/^[a-z0-9-]+:[a-z0-9_-]+$/D', $r))));
            if ($entschieden) $clean[$name]['entschieden'] = $entschieden;
        }
        if (count($clean) > 30) throw new Problem('Höchstens 30 Gruppen.', 422);
        $this->db->store(self::KEY, json_encode($clean, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Rechte-Vorschläge nach dem Installieren eines Moduls: Hat ein Admin eine Vorgabe-Gruppe (Admin, Arzt, MFA) einmal geändert, schließt sie
     * neue Module nicht mehr von selbst ein. Für jedes Modul, in dem eine solche Gruppe noch gar nichts darf, die Vorgabe aber etwas vorsieht,
     * entsteht ein Vorschlag – bis er übernommen oder abgelehnt ist.
     * Mit „behalten“: neue Rechte, die die Gruppe schon hat, weil sie bisher Teil eines anderen waren; gefragt wird, ob das so bleiben soll.
     * @return list<array{gruppe:string,modul:string,name:string,admin:bool,rechte:list<string>,texte:list<string>,behalten:bool}>
     */
    public function vorschlaege(): array {
        $stored = $this->stored();
        $nein = json_decode((string)$this->db->setting(self::KEY_ABGELEHNT), true);
        $nein = is_array($nein) ? $nein : [];
        $out = [];
        $texte = function (string $m, array $rechte): array {
            $labels = array_column($this->modules->rights($m), 'label', 'id');
            return array_values(array_map(fn($r) => (string)($labels[substr($r, strlen($m) + 1)] ?? $r), $rechte));
        };
        foreach ($stored as $gruppe => $g) {
            if (!is_array($g) || !isset($this->all()[$gruppe])) continue;
            foreach (array_keys($this->modules->all()) as $m) {
                $rechte = array_values(array_filter($this->behalten($g), fn($r) => str_starts_with($r, $m . ':')));
                if ($rechte && !in_array($m, $this->all()[$gruppe]['admin'], true)) $out[] = ['gruppe' => (string)$gruppe, 'modul' => $m, 'name' => $this->modules->name($m), 'admin' => false, 'rechte' => $rechte, 'texte' => $texte($m, $rechte), 'behalten' => true];
            }
        }
        foreach ($this->defaults() as $gruppe => $vorgabe) {
            if (!isset($stored[$gruppe])) continue;                      // unverändert: neue Module sind ohnehin enthalten
            $ist = $this->all()[$gruppe];
            foreach (array_keys($this->modules->all()) as $m) {
                if (in_array($gruppe . '|' . $m, $nein, true) || in_array($m, $ist['admin'], true)) continue;
                if (array_filter($ist['rechte'], fn($r) => str_starts_with($r, $m . ':'))) continue;
                $rechte = array_values(array_filter($vorgabe['rechte'], fn($r) => str_starts_with($r, $m . ':')));
                $admin = in_array($m, $vorgabe['admin'], true);
                if (!$rechte && !$admin) continue;
                $out[] = ['gruppe' => $gruppe, 'modul' => $m, 'name' => $this->modules->name($m), 'admin' => $admin, 'rechte' => $rechte,
                    'texte' => $texte($m, $rechte), 'behalten' => false];
            }
        }
        return $out;
    }

    /** Vorschlag annehmen (Rechte der Vorgabe für dieses Modul ergänzen) oder ablehnen (nicht mehr fragen). */
    public function vorschlagErledigen(string $gruppe, string $modul, bool $annehmen): void {
        $v = array_values(array_filter($this->vorschlaege(), fn($x) => $x['gruppe'] === $gruppe && $x['modul'] === $modul))[0] ?? null;
        if (!$v) throw new Problem('Diesen Vorschlag gibt es nicht mehr.', 404);
        if ($annehmen || $v['behalten']) {
            $stored = $this->stored();
            $g = $stored[$gruppe];
            $rechte = array_diff([...(array)($g['rechte'] ?? []), ...($annehmen ? $v['rechte'] : [])], $annehmen ? [] : $v['rechte']);
            $stored[$gruppe] = ['admin' => [...(array)($g['admin'] ?? []), ...($v['admin'] ? [$modul] : [])], 'rechte' => $rechte, 'entschieden' => [...(array)($g['entschieden'] ?? []), ...$v['rechte']]];
            $this->save($stored);
            return;
        }
        $nein = json_decode((string)$this->db->setting(self::KEY_ABGELEHNT), true);
        $nein = array_values(array_unique(array_merge(is_array($nein) ? array_filter($nein, 'is_string') : [], [$gruppe . '|' . $modul])));
        $this->db->store(self::KEY_ABGELEHNT, json_encode(array_slice($nein, -200), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** Alle Rechte aller Module als „modul:recht“. */
    public function known(): array {
        $out = array_map(fn($r) => 'core:' . $r, array_keys(self::BASIS_RECHTE));
        foreach (array_keys($this->modules->all()) as $m) foreach ($this->modules->rights($m) as $r) $out[] = $m . ':' . $r['id'];
        return $out;
    }

    public function validName(string $name): bool { return (bool)preg_match('/^[\p{L}\p{N}][\p{L}\p{N} \-]{0,29}$/u', $name); }

    private function only(array $values, array $allowed): array { return array_values(array_intersect($allowed, array_map('strval', $values))); }
}
