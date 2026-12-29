<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * „Wer sieht was“: welches Zusatzpaket (Laborpakete) zu welchem Anlass der Blutabnahme gehört. Gespeichert in settings „labor.anlaesse“, solange nichts geändert ist, gilt VORGABEN.
 * Alter, Geschlecht, Preis und an/aus stehen allein am Paket. Ein Anlass ohne Paket macht kein Angebot; ohne Paket und ohne freien Wert erscheint er beim Patienten nicht.
 * Dazu die Liste für das Modul Fragebogen (fragebogen_kasse/labor.json, docs/MODUL-SCHNITTSTELLE.md): Preise fertig gerechnet, nie Patienten.
 */
final class Laboranlaesse {
    /** Kennung → [Name, Pakete]. Kennungen bleiben unveränderlich: Der Kalender merkt sie sich am Termin. */
    public const VORGABEN = [
        'gu' => ['Gesundheitsuntersuchung', ['gu-plus', 'leber-niere', 'blutbild', 'langzeitzucker', 'vitamin-d', 'schilddruese', 'lipoprotein-a', 'psa']],
        'kontrolle' => ['Kontrolle Diabetes oder Herz', ['mineralstoffe', 'vitamin-d']],
        'arzt' => ['Vom Arzt angeordnet', []],
        'vitamine' => ['Vitamine und Mineralstoffe', ['mineralstoffe', 'eisen', 'blutbild', 'vitamin-d', 'vitamin-b12', 'omega-3-index']],
        'sport' => ['Sport', ['sport', 'eisen', 'vitamin-d']],
        'kinderwunsch' => ['Kinderwunsch', ['blutbild', 'eisen', 'schilddruese', 'roeteln', 'windpocken', 'folsaeure']],
        'beruf' => ['Beruf oder Reise', ['hepatitis-b', 'masern', 'windpocken']],
    ];
    public const HOECHSTENS = 12;
    public const NAME_MAX = 60;
    /** Freitext „Werte für die Kasse“ je Anlass, steht nur auf der Laborliste im Kalender */
    public const KASSE_MAX = 200;

    private Laborpakete $pakete;

    public function __construct(private Database $db) { $this->pakete = new Laborpakete($db); }

    /** @return list<array{id:string,name:string,an:bool,frei:bool,kasse:string,pakete:list<string>}> kasse: was die Praxis bei diesem Anlass ohnehin abnimmt, ab Werk leer; pakete: nur vorhandene, in der Reihenfolge der Seite „Pakete“ */
    public function liste(): array {
        $da = $this->pakete->reihe();
        $roh = json_decode((string)($this->db->one("SELECT value FROM settings WHERE key='labor.anlaesse'")['value'] ?? ''), true);
        if (!is_array($roh) || !array_is_list($roh)) $roh = array_map(self::vorgabe(...), array_keys(self::VORGABEN));
        return array_map(static fn(array $a): array => ['pakete' => array_values(array_intersect($da, $a['pakete']))] + $a + ['kasse' => ''], $roh);
    }
    private static function vorgabe(string $id): array {
        return ['id' => $id, 'name' => self::VORGABEN[$id][0], 'an' => true, 'frei' => true, 'kasse' => '', 'pakete' => self::VORGABEN[$id][1]];
    }
    private function merken(array $liste): void {
        $this->db->query("INSERT INTO settings(key,value,updated_at) VALUES('labor.anlaesse',?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at",
            [json_encode(array_values($liste), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), time()]);
    }

    private static function stand(array $a): string { return substr(hash('sha256', json_encode([$a['name'], $a['frei'], $a['pakete'], $a['kasse']], JSON_THROW_ON_ERROR)), 0, 16); }
    private static function gesamt(array $liste): string { return substr(hash('sha256', json_encode(array_map(static fn(array $a): array => [$a['id'], $a['an'], self::stand($a)], $liste), JSON_THROW_ON_ERROR)), 0, 16); }

    /** Für die Seite: Anlässe mit Prüfwert; mitgeliefert = lässt sich zurücksetzen statt löschen. */
    public function uebersicht(): array {
        $l = $this->liste();
        return ['anlaesse' => array_map(static fn(array $a): array => $a + ['stand' => self::stand($a), 'mitgeliefert' => isset(self::VORGABEN[$a['id']])], $l), 'anlaesse_stand' => self::gesamt($l)];
    }

    /** Ändernde Aufrufe der Seite (Laborpakete::handeln, dort in der Transaktion). null = gehört nicht hierher. */
    public function handeln(string $was, array $in): ?string {
        if (!str_starts_with($was, 'anlass_') && $was !== 'anlaesse_vorschlag') return null;
        $liste = array_column($this->liste(), null, 'id');
        $eins = static function (mixed $id, mixed $stand = false) use ($liste): array {
            $a = is_string($id) ? $liste[$id] ?? null : null;
            if ($a === null) throw new Problem('Diesen Anlass gibt es nicht mehr. Bitte die Seite neu laden.', 404);
            if ($stand !== false && $stand !== self::stand($a)) throw new Problem('Inzwischen hat jemand an einem anderen Platz etwas geändert. Ihre Änderung ist nicht gespeichert. Bitte die Seite neu laden.', 409);
            return $a;
        };
        $id = $in['id'] ?? null;
        switch ($was) {
            case 'anlass_pakete':                                             // hinzufügen, entfernen, verschieben und „Rückgängig“: ein oder zwei Anlässe auf einmal, ganz oder gar nicht
                $teile = $in['anlaesse'] ?? null;
                if (!is_array($teile) || !array_is_list($teile) || !$teile || count($teile) > 2) throw new Problem('Die Zuordnung ist ungültig.');
                foreach ($teile as $t) {
                    $a = $eins(is_array($t) ? $t['id'] ?? null : null, is_array($t) ? $t['stand'] ?? null : null);
                    $liste[$a['id']]['pakete'] = array_values(array_intersect($this->pakete->reihe(), Laborpakete::kennungen($t['pakete'] ?? null)));
                }
                $text = 'Gespeichert.'; break;
            case 'anlass_speichern':
                $a = $eins($id, $in['stand'] ?? null);
                $liste[$a['id']] = ['name' => $this->name($in, $liste, $a['id']), 'frei' => ($in['frei'] ?? null) === true, 'kasse' => Laborpakete::text($in, 'kasse', 'Werte für die Kasse', self::KASSE_MAX, false)] + $a;
                $text = 'Anlass gespeichert.'; break;
            case 'anlass_schalten':
                $a = $eins($id);
                $liste[$a['id']]['an'] = ($in['an'] ?? null) === true;
                $text = '„' . $a['name'] . '“ ist ' . ($liste[$a['id']]['an'] ? 'eingeschaltet.' : 'ausgeschaltet.'); break;
            case 'anlass_neu':
                if (count($liste) >= self::HOECHSTENS) throw new Problem('Mehr als ' . self::HOECHSTENS . ' Anlässe gehen nicht. Bitte zuerst einen löschen.', 409);
                $liste[] = ['id' => 'e' . bin2hex(random_bytes(6)), 'name' => $this->name($in, $liste, ''), 'an' => true, 'frei' => true, 'kasse' => '', 'pakete' => []];
                $text = 'Anlass angelegt. Bitte Pakete hinzufügen.'; break;
            case 'anlass_loeschen':
                $a = $eins($id, $in['stand'] ?? null);
                if (isset(self::VORGABEN[$a['id']])) throw new Problem('Diesen Anlass können Sie ausschalten, aber nicht löschen.');
                unset($liste[$a['id']]);
                $text = 'Anlass gelöscht.'; break;
            case 'anlass_ordnen':
                $ids = array_values(array_intersect(Laborpakete::kennungen($in['ids'] ?? null), array_keys($liste)));
                $liste = array_merge(array_map(static fn(string $i): array => $liste[$i], $ids), array_values(array_diff_key($liste, array_flip($ids))));
                $text = 'Reihenfolge gespeichert.'; break;
            case 'anlass_zuruecksetzen':
                $a = $eins($id, $in['stand'] ?? null);
                if (!isset(self::VORGABEN[$a['id']])) throw new Problem('Zu diesem Anlass gibt es keinen Vorschlag.');
                $neu = self::vorgabe($a['id']);
                $this->name($neu, $liste, $a['id']);                          // heißt inzwischen ein eigener Anlass so?
                $liste[$a['id']] = ['an' => $a['an'], 'kasse' => $a['kasse']] + $neu;      // was die Praxis selbst eingetragen hat, bleibt
                $text = 'Auf den Vorschlag zurückgesetzt.'; break;
            case 'anlaesse_vorschlag':
                if (($in['stand'] ?? null) !== self::gesamt(array_values($liste))) throw new Problem('Inzwischen hat jemand an einem anderen Platz etwas geändert. Es ist nichts zurückgesetzt. Bitte die Seite neu laden.', 409);
                $this->db->query("DELETE FROM settings WHERE key='labor.anlaesse'");
                return 'Alles steht wieder auf dem Vorschlag.';
            default: throw new Problem('Unbekannte Aktion.', 404);
        }
        $this->merken($liste);
        return $text;
    }

    private function name(array $in, array $liste, string $selbst): string {
        $name = Laborpakete::text($in, 'name', 'Name', self::NAME_MAX, true);
        foreach ($liste as $a) if ($a['id'] !== $selbst && mb_strtolower($a['name']) === mb_strtolower($name)) throw new Problem('„' . $a['name'] . '“ gibt es schon.');
        return $name;
    }

    /** Anlass für die Vorschau; null = keiner gewählt. */
    public function eins(string $id): ?array { return array_column($this->liste(), null, 'id')[$id] ?? null; }

    // ---- Liste für das Modul Fragebogen ----

    /** Was der Patient sehen darf: eingeschaltete Anlässe und eingeschaltete Pakete mit Preis. */
    public function austausch(): array {
        $pakete = $this->pakete->fuerPatienten();
        $da = array_column($pakete, 'id');
        $anlaesse = [];
        foreach ($this->liste() as $a) {
            $p = array_values(array_intersect($a['pakete'], $da));
            if ($a['an'] && ($p || $a['frei'])) $anlaesse[] = ['id' => $a['id'], 'name' => $a['name'], 'pakete' => $p, 'frei' => $a['frei']];
        }
        $d = ['anlaesse' => $anlaesse, 'pakete' => $pakete, 'dazu' => $this->pakete->dazu(), 'dazu_was' => (object)array_filter($this->pakete->dazuWas()), 'texte' => $this->pakete->texte()];
        return ['format' => 1, 'stand' => substr(hash('sha256', json_encode($d, JSON_THROW_ON_ERROR)), 0, 16)] + $d;
    }

    /** Dieselbe Liste für den Kalender, dazu was nur das Team sieht: Werte des Basislabors zum Suchen und die eigenen Notizen „Werte für die Kasse“. */
    public function kalender(): array {
        $da = array_column($this->pakete->fuerPatienten(), 'id');
        $d = array_diff_key($this->austausch(), ['format' => 1, 'stand' => 1, 'texte' => 1]);
        $d['anlaesse'] = [];
        foreach ($this->liste() as $a) if ($a['an']) $d['anlaesse'][] = ['id' => $a['id'], 'name' => $a['name'], 'pakete' => array_values(array_intersect($a['pakete'], $da)), 'kasse' => $a['kasse']];
        $d += ['werte' => Laborpakete::einzelwerte(), 'versicherungen' => Laborpakete::VERSICHERUNGEN];
        return ['format' => 1, 'stand' => substr(hash('sha256', json_encode($d, JSON_THROW_ON_ERROR)), 0, 16)] + $d;
    }

    /** Nach jeder Änderung und jede Minute; geschrieben wird nur, was neu ist. Fehlt das andere Modul, passiert nichts. Wirft nie. */
    public static function listeSchreiben(Database $db): void {
        $selbst = new self($db);
        foreach ([[Versand::$austausch, $selbst->austausch(...)], [Laborauftraege::$austausch, $selbst->kalender(...)]] as [$ordner, $liste]) try {
            if (@is_dir($ordner) && !is_link($ordner)) self::schreiben($ordner . '/labor.json', json_encode($liste(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (\Throwable) {
            // Der Austausch darf die Kasse nie aufhalten.
        }
    }

    /** Datei für ein anderes Modul (0660), erst unter anderem Namen; nur, wenn sich etwas geändert hat. */
    public static function schreiben(string $ziel, string $text): bool {
        if (is_link($ziel)) return false;
        if (@is_file($ziel) && @file_get_contents($ziel) === $text) return true;
        $tmp = dirname($ziel) . '/.' . bin2hex(random_bytes(8)) . '.tmp';
        if (@file_put_contents($tmp, $text) === strlen($text) && @chmod($tmp, 0660) && @rename($tmp, $ziel)) return true;
        @unlink($tmp);
        return false;
    }
}
