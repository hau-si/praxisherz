<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Ärztliche Vertretung an einer Stelle (Einrichtung → Benutzer und Gruppen → Vertretung, Wunsch des Nutzers 23.12.2026): Wer sieht, was einer
 * abwesenden Ärztin oder einem abwesenden Arzt vorgelegt ist – Briefe in Dokumente und Rückfragen im Telefon. Gespeichert je Konto (Kennung, nicht
 * Name). Die Module bekommen sie mit der Personenliste (Feld „v“ = Anmeldename der Vertretung); wer heute fehlt, sagt weiter das Modul Personal.
 * Hier geht es nur um Personen der eigenen Praxis; Vertretungspraxen stehen unter Praxis → Öffnungszeiten.
 */
final class ArztVertretung {
    private const SCHLUESSEL = 'vertretung.arzt';
    /** Modul-ID => [Recht, worum es geht, „darf keine …“] */
    public const BEREICHE = ['dokumente' => ['vidieren', 'Briefe', 'keine Briefe vidieren'], 'telefon' => ['ruecksprache', 'Rückfragen', 'keine Rückfragen beantworten']];

    public function __construct(private Database $db, private Users $users, private Modules $modules) {}

    /** Installierte Module, für die die Vertretung gilt. @return array<string,array{0:string,1:string,2:string}> */
    public function bereiche(): array { return array_intersect_key(self::BEREICHE, $this->modules->all()); }

    /** Aktive Personen, die Briefe vidieren oder Rückfragen beantworten dürfen. @return array<int,array{login:string,name:string,darf:list<string>}> Kontonummer => … (darf = Modul-IDs) */
    public function personen(): array {
        $out = [];
        foreach ($this->db->query('SELECT id,login,display FROM users WHERE active=1 ORDER BY login')->fetchAll() as $u) {
            $a = $this->users->access((int)$u['id']);
            $darf = [];
            foreach ($this->bereiche() as $m => [$recht]) if (isset($a[$m]) && ($a[$m]['admin'] || in_array($recht, $a[$m]['rights'], true))) $darf[] = $m;
            if ($darf) $out[(int)$u['id']] = ['login' => (string)$u['login'], 'name' => $u['display'] !== '' ? (string)$u['display'] : (string)$u['login'], 'darf' => $darf];
        }
        uasort($out, static fn(array $x, array $y): int => strcasecmp($x['name'], $y['name']));
        return $out;
    }

    /** @return array<int,int> Kontonummer => Kontonummer der Vertretung; nur aktive Konten */
    public function plan(): array {
        $d = json_decode((string)$this->db->setting(self::SCHLUESSEL), true);
        $aktiv = array_map('intval', array_column($this->db->query('SELECT id FROM users WHERE active=1')->fetchAll(), 'id'));
        $out = [];
        foreach (is_array($d) ? $d : [] as $wer => $v) if (is_int($v) && $v !== (int)$wer && in_array((int)$wer, $aktiv, true) && in_array($v, $aktiv, true)) $out[(int)$wer] = $v;
        return $out;
    }

    /** Für die Personenliste der Module. @return array<string,string> Anmeldename => Anmeldename der Vertretung */
    public function logins(): array {
        if (!($plan = $this->plan())) return [];
        $l = array_column($this->db->query('SELECT id,login FROM users')->fetchAll(), 'login', 'id');
        $out = [];
        foreach ($plan as $wer => $v) $out[(string)$l[$wer]] = (string)$l[$v];
        return $out;
    }

    /** Formular: v[<Kontonummer>] = Kontonummer der Vertretung oder leer. @param array<int|string,mixed> $v */
    public function speichern(array $v): void {
        $p = $this->personen();
        $plan = [];
        foreach ($v as $wer => $vertritt) {
            if (!is_string($vertritt) || $vertritt === '') continue;
            if (!ctype_digit($vertritt) || !isset($p[(int)$wer], $p[(int)$vertritt])) throw new Problem('Vertreten können sich nur Personen, die Briefe vidieren oder Rückfragen beantworten dürfen.', 422);
            if ((int)$wer === (int)$vertritt) throw new Problem('Niemand vertritt sich selbst.', 422);
            $plan[(int)$wer] = (int)$vertritt;
        }
        $this->db->store(self::SCHLUESSEL, json_encode($plan ?: new \stdClass(), JSON_THROW_ON_ERROR));
    }

    /** Konto gelöscht: aus der Liste nehmen (Kontonummern vergibt SQLite sonst erneut). */
    public static function kontoWeg(Database $db, int $id): void {
        $d = json_decode((string)$db->setting(self::SCHLUESSEL), true);
        if (!is_array($d)) return;
        $neu = array_filter($d, static fn(mixed $v, int|string $wer): bool => (int)$wer !== $id && $v !== $id, ARRAY_FILTER_USE_BOTH);
        if (count($neu) !== count($d)) $db->store(self::SCHLUESSEL, json_encode($neu ?: new \stdClass(), JSON_THROW_ON_ERROR));
    }

    /** Was die Vertretung nicht darf, obwohl die vertretene Person es darf (Modul-IDs). @return list<string> */
    public static function fehlt(array $wer, array $vertretung): array { return array_values(array_diff($wer['darf'], $vertretung['darf'])); }

    /** Seite „Ärztliche Vertretung“ (nur Admins). @param array<int|string,mixed>|null $eingabe nicht gespeicherte Auswahl nach einem Fehler */
    public function seite(string $csrf, bool $personal, ?string $fehler = null, ?array $eingabe = null): string {
        $h = View::h(...);
        $o = View::error($fehler);
        $b = $this->bereiche();
        $was = implode(' und ', array_map(static fn(array $x): string => $x[1] . ($x[1] === 'Briefe' ? ' (Dokumente)' : ' (Telefon)'), $b));
        $o .= '<section class="card" id="vertretung"><div class="kartenkopf"><h2>Wer vertritt wen?</h2>' . View::hilfe('Ist jemand den ganzen Tag abwesend, liegen die vorgelegten Briefe und Rückfragen bei der Vertretung. '
            . 'Ohne Eintrag – oder wenn auch die Vertretung fehlt – sehen sie alle Ärztinnen und Ärzte. Wer fehlt, meldet das Modul Personal (genehmigte ganze Tage); der Grund steht nirgends.') . '</div>';
        if (!$b) return $o . '<p class="muted leerstand">Dafür braucht es das Modul Dokumente oder Telefon.</p></section>';
        $p = $this->personen();
        if (count($p) < 2) return $o . '<p class="muted leerstand">Dafür braucht es mindestens zwei Personen, die Briefe vidieren oder Rückfragen beantworten dürfen. ' . View::ziel('benutzer') . '</p></section>';
        $o .= '<p>Gilt für ' . $h($was) . ', solange jemand fehlt.</p>';
        if (!$personal) $o .= '<p class="notice warn">Wer fehlt, meldet das Modul Personal. Ohne dieses Modul wirkt die Vertretung nicht.</p>';
        $plan = $this->plan();
        $o .= '<form method="post" action="/verwaltung/vertretung">' . View::csrf($csrf) . '<div class="vertretung-liste">';
        foreach ($p as $id => $x) {
            $gewaehlt = $eingabe !== null ? (int)(is_string($eingabe[$id] ?? null) ? $eingabe[$id] : 0) : ($plan[$id] ?? 0);
            $wahl = '<option value="">alle Ärztinnen und Ärzte</option>';
            foreach ($p as $vid => $y) {
                if ($vid === $id) continue;
                $ohne = array_map(static fn(string $m): string => $b[$m][1], self::fehlt($x, $y));
                $wahl .= '<option value="' . $vid . '"' . ($vid === $gewaehlt ? ' selected' : '') . '>' . $h($y['name'] . ($ohne ? ' – ohne Recht für ' . implode(' und ', $ohne) : '')) . '</option>';
            }
            // Gespeicherte Vertretung, die inzwischen gar kein Recht mehr hat: nicht still verschwinden lassen
            $weg = $gewaehlt > 0 && !isset($p[$gewaehlt]);
            $hinweis = '';
            $fehlt = $weg ? $x['darf'] : (isset($p[$gewaehlt]) ? self::fehlt($x, $p[$gewaehlt]) : []);
            if ($fehlt) {
                $u = $this->users->find($gewaehlt);
                $name = $u ? ($u['display'] !== '' ? $u['display'] : $u['login']) : 'Die Vertretung';
                $hinweis = '<p class="vertretung-fehlt"><span class="tag err">Recht fehlt</span> ' . $h($name . ' darf ' . implode(' und ', array_map(static fn(string $m): string => $b[$m][2], $fehlt))
                    . '. Diese sehen dann alle Ärztinnen und Ärzte.') . ' <a class="ziel" href="/verwaltung/benutzer/' . $gewaehlt . '">Rechte öffnen</a></p>';
            }
            $o .= '<div class="vertretung-zeile"><label><span><strong>' . $h($x['name']) . '</strong> wird vertreten von</span><select name="v[' . $id . ']">' . $wahl . '</select></label>' . $hinweis . '</div>';
        }
        return $o . '</div><button>Speichern</button></form></section>';
    }
}
