<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Zuständigkeiten der Praxis (Entscheidung des Nutzers 26.12.2026; Einrichtung → Benutzer und Gruppen → Zuständigkeiten): wer sich um Impfungen, DMP oder
 * die Abrechnung kümmert – Personen und/oder eine Gruppe, auf Wunsch eine Vertretung und die Listen, die dazu abzuarbeiten sind. Bis Basis beta.501
 * führte das Modul Aufgaben sie als „Funktionen“. Alle Module bekommen sie mit dem Kopf X-Praxisherz-Arbeitsplatz (kopf()).
 *
 * Austausch über /var/spool/praxisherz/arbeitsplatz/<modul>/ (wie Bereiche):
 * - tasks/funktionen.json (vom Modul Aufgaben): bisherige Funktionen – einmal übernommen, Kennungen bleiben, damit Aufgaben und Abläufe passen – und die Zahl
 *   der Aufgaben je Funktion (sperrt das Löschen).
 * - auswertung/zustaendig-listen.json (vom Modul Auswertung): je Liste mit fester Kennung eine Zahl. Nie Namen, nie etwas über einen Patienten.
 * Die Zahlen des Recalls merkt sich die Basis selbst (Recall::merken, Einstellung recall.gruppen).
 */
final class Zustaendigkeiten {
    public const MAX = 30;
    public const START_ID = 1000;
    public const NAME_MAX = 40;
    public const PFAD = '/verwaltung/zustaendigkeiten';
    private const SCHLUESSEL = 'zustaendig.liste';
    private const IMPORT = 'zustaendig.importiert';
    /** Ältere Zahlen zeigt die Karte nicht. */
    private const FRISCH = 3 * 86400;
    private const ZEILEN_MAX = 12;
    /** Kennung (fest, nie umbenennen) => [Modul oder '' = Basis, Name der Liste, von selbst angehakt bei „DMP…“] */
    public const LISTEN = [
        'dmp-ohne-termin' => ['auswertung', 'DMP: einladen', true],
        'dmp-versand' => ['auswertung', 'DMP: abschicken', true],
        'vorsorge' => ['auswertung', 'Vorsorge jetzt fällig', false],
        'chroniker-kontakt' => ['auswertung', 'Chroniker: Kontakt fehlt', false],
        'hzv-ohne-kontakt' => ['auswertung', 'HZV ohne Kontakt', false],
        'nachmelden' => ['auswertung', 'Nachmelden und Abgelehntes', false],
        'dmp-kandidaten' => ['auswertung', 'DMP: ansprechen', true],
        'recall-dmp' => ['', 'Recall: DMP', true],
        'recall-vorsorge' => ['', 'Recall: Vorsorge', false],
        'recall-impfung' => ['', 'Recall: Impfungen', false],
    ];
    /** Eigenes Recht im Modul (sonst „patienten“). Kennt das Modul es nicht, gilt „patienten“. */
    private const RECHT = ['dmp-ohne-termin' => 'dmp', 'dmp-versand' => 'dmp', 'dmp-kandidaten' => 'dmp'];
    /** Kann warten: steht klein und grau da, nie als Aufforderung. */
    private const LEISE = ['dmp-kandidaten'];
    /** Zahlen der Auswertung: Kennung der Zahl => [Liste, in Worten (1), in Worten (mehrere), Knopf, Adresse] */
    private const ZAHLEN = [
        'dmp-ohne-termin' => ['dmp-ohne-termin', 'im DMP noch dran', 'im DMP noch dran', 'Einladen oder anrufen', '/auswertung/dmp'],
        'dmp-versand' => ['dmp-versand', 'DMP-Dokumentation zum Abschicken oder Nachreichen', 'DMP-Dokumentationen zum Abschicken oder Nachreichen', 'Abschicken', '/auswertung/dmp?r=ab'],
        'vorsorge' => ['vorsorge', 'Gesundheitsuntersuchung fällig, noch nicht vorgemerkt', 'Gesundheitsuntersuchungen fällig, noch nicht vorgemerkt', 'Vormerken', '/auswertung/patienten/listen?l=vorsorge&g=gu'],
        'vorsorge-haut' => ['vorsorge', 'Hautkrebs-Screening fällig, noch nicht vorgemerkt', 'Hautkrebs-Screenings fällig, noch nicht vorgemerkt', 'Vormerken', '/auswertung/patienten/listen?l=vorsorge&g=haut'],
        'chroniker-kontakt' => ['chroniker-kontakt', 'Chroniker ohne nötigen Kontakt', 'Chroniker ohne nötigen Kontakt', 'Liste öffnen', '/auswertung/patienten/listen?l=chroniker&g=kontakt'],
        'hzv-ohne-kontakt' => ['hzv-ohne-kontakt', 'in der HZV ohne Kontakt', 'in der HZV ohne Kontakt', 'Liste öffnen', '/auswertung/patienten/listen?l=hzv'],
        'dmp-kandidaten' => ['dmp-kandidaten', 'Patient für ein DMP infrage, noch nicht angesprochen', 'Patienten für ein DMP infrage, noch nicht angesprochen', 'Ansprechen', '/auswertung/dmp?r=kandidaten'],
        'nachmelden' => ['nachmelden', 'zum Nachmelden oder Prüfen', 'zum Nachmelden oder Prüfen', 'Nachmelden', '/auswertung/patienten/nachmelden'],
    ];
    /** Zahl des Recalls => [in Worten (1), in Worten (mehrere), Knopf, Gruppe auf der Seite Recall] */
    private const RECALL = [
        'anrufen' => ['bitte anrufen', 'bitte anrufen', 'Anrufliste', 'anrufen'],
        'faellig' => ['Erinnerung fällig', 'Erinnerungen fällig', 'Verschicken', 'faellig'],
    ];

    public function __construct(private Database $db, private Users $users, private Modules $modules) {}

    private static function name(mixed $n): string {
        return is_string($n) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $n)), 0, self::NAME_MAX) : '';
    }

    private static function datei(string $datei): ?array {
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 262144) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 ? $d : null;
    }

    // ---- Liste ----------------------------------------------------------------------------------------------------------

    public function gesetzt(): bool { return $this->db->setting(self::SCHLUESSEL) !== null; }

    /** Hat die Basis die Funktionen des Moduls Aufgaben schon übernommen? Erst dann gilt ihre Liste dort. */
    public function uebernommen(): bool { return $this->db->setting(self::IMPORT) === '1'; }

    /**
     * @return list<array{id:int,name:string,gruppe:string,personen:list<int>,vertretung:int,listen:?list<string>}> personen/vertretung = Kontonummern;
     * listen null = noch nie gewählt (dann von selbst nach dem Namen, siehe vonSelbst())
     */
    public function alle(): array {
        $d = json_decode((string)($this->db->setting(self::SCHLUESSEL) ?? '[]'), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $z) {
            if (!is_array($z) || !is_int($z['id'] ?? null) || $z['id'] < 1 || ($n = self::name($z['name'] ?? '')) === '') continue;
            $out[] = ['id' => $z['id'], 'name' => $n, 'gruppe' => is_string($z['gruppe'] ?? null) ? $z['gruppe'] : '', 'personen' => array_values(array_filter((array)($z['personen'] ?? []), 'is_int')),
                'vertretung' => is_int($z['vertretung'] ?? null) ? $z['vertretung'] : 0, 'listen' => is_array($z['listen'] ?? null) ? array_values(array_filter($z['listen'], 'is_string')) : null];
        }
        return $out;
    }

    private static function schreiben(Database $db, array $liste): void { $db->store(self::SCHLUESSEL, json_encode(array_values($liste), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)); }

    public function eins(int $id): ?array { foreach ($this->alle() as $z) if ($z['id'] === $id) return $z; return null; }

    /** Listen, die eine Zuständigkeit von selbst bekommt, solange niemand etwas anderes wählt. @return list<string> */
    public static function vonSelbst(string $name): array { return preg_match('/^dmp/iu', trim($name)) === 1 ? array_keys(array_filter(self::LISTEN, static fn(array $l): bool => $l[2])) : []; }

    /** Angebotene Listen: nur von installierten Modulen; hat das Modul gemeldet, was es bei ihm gibt, nur das. @return array<string,string> Kennung => Name */
    public function listen(): array {
        $da = isset($this->modules->all()['auswertung']) ? (self::datei(Bereiche::ordner('auswertung') . '/zustaendig-listen.json')['listen'] ?? null) : null;
        $out = [];
        foreach (self::LISTEN as $k => [$modul, $name]) if ($modul === '' || (isset($this->modules->all()[$modul]) && (!is_array($da) || in_array($k, $da, true)))) $out[$k] = $name;
        return $out;
    }

    /** Gewählte (oder von selbst angehakte) Listen, die es zurzeit gibt. @return list<string> */
    public function gewaehlt(array $z): array { return array_values(array_intersect(array_keys($this->listen()), $z['listen'] ?? self::vonSelbst($z['name']))); }

    /** Aktive Konten. @return array<int,array{login:string,name:string,gruppen:list<string>}> */
    private ?array $konten = null;
    private function konten(): array {
        if ($this->konten !== null) return $this->konten;
        $g = [];
        foreach ($this->db->query('SELECT user_id,grp FROM user_groups')->fetchAll() as $x) $g[(int)$x['user_id']][] = (string)$x['grp'];
        $out = [];
        foreach ($this->db->query('SELECT id,login,display FROM users WHERE active=1')->fetchAll() as $u) {
            $out[(int)$u['id']] = ['login' => (string)$u['login'], 'name' => (string)$u['display'] !== '' ? (string)$u['display'] : (string)$u['login'], 'gruppen' => $g[(int)$u['id']] ?? []];
        }
        uasort($out, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        return $this->konten = $out;
    }

    /** Kontonummern aller Zuständigen (einzeln oder über die Gruppe), nur aktive Konten. @return list<int> */
    public function zustaendige(array $z): array {
        $out = [];
        foreach ($this->konten() as $id => $k) if (in_array($id, $z['personen'], true) || ($z['gruppe'] !== '' && in_array($z['gruppe'], $k['gruppen'], true))) $out[] = $id;
        return $out;
    }

    /**
     * Formular speichern (id 0 = neu). @param array{name:string,gruppe:string,vertretung:string,personen:list<string>,listen:list<string>} $in
     */
    public function speichern(int $id, array $in): int {
        $name = self::name($in['name']);
        if ($name === '') throw new Problem('Bitte einen Namen eintragen, z. B. Impfmanagement.', 422);
        $liste = $this->alle();
        foreach ($liste as $z) if ($z['id'] !== $id && mb_strtolower($z['name']) === mb_strtolower($name)) throw new Problem('Diese Zuständigkeit gibt es schon.', 422);
        $alt = $id > 0 ? ($this->eins($id) ?? throw new Problem('Diese Zuständigkeit gibt es nicht mehr.', 404)) : null;
        $konten = $this->konten();
        $personen = [];
        foreach ($in['personen'] as $p) {
            if (!ctype_digit($p) || !isset($konten[(int)$p])) throw new Problem('Diese Person gibt es nicht.', 422);
            $personen[] = (int)$p;
        }
        // Gesperrte Konten stehen nicht zur Wahl, bleiben aber eingetragen (Rückkehr aus der Elternzeit)
        foreach ($alt['personen'] ?? [] as $p) if (!isset($konten[$p])) $personen[] = $p;
        if ($in['gruppe'] !== '' && !isset((new Groups($this->db, $this->modules))->all()[$in['gruppe']])) throw new Problem('Diese Gruppe gibt es nicht.', 422);
        if ($in['vertretung'] !== '' && (!ctype_digit($in['vertretung']) || !isset($konten[(int)$in['vertretung']]))) throw new Problem('Diese Person gibt es nicht.', 422);
        $vertretung = (int)$in['vertretung'];
        if ($vertretung > 0 && in_array($vertretung, $personen, true)) throw new Problem('Die Vertretung ist schon selbst zuständig. Bitte eine andere Person wählen.', 422);
        $z = ['id' => $id, 'name' => $name, 'gruppe' => $in['gruppe'], 'personen' => array_values(array_unique($personen)), 'vertretung' => $vertretung, 'listen' => $this->wahl($alt, $name, $in['listen'])];
        if ($id > 0) $liste = array_map(static fn(array $x): array => $x['id'] === $id ? $z : $x, $liste);
        else {
            if (count($liste) >= self::MAX) throw new Problem('Höchstens ' . self::MAX . ' Zuständigkeiten.', 422);
            $z['id'] = $id = max(self::START_ID - 1, ...array_column($liste, 'id'), ...[0]) + 1;
            $liste[] = $z;
        }
        self::schreiben($this->db, $liste);
        return $id;
    }

    /** Haken aus dem Formular. null = weiter von selbst nach dem Namen, solange niemand etwas anderes gewählt hat. @param list<string> $haken @return ?list<string> */
    private function wahl(?array $alt, string $name, array $haken): ?array {
        $da = array_keys($this->listen());
        $haken = array_values(array_intersect($da, $haken));
        $selbst = static fn(string $n): array => array_values(array_intersect($da, self::vonSelbst($n)));
        if ($alt === null) return $haken === [] ? null : array_values(array_unique([...$selbst($name), ...$haken]));      // vor dem Speichern kann das Formular den Namen noch nicht kennen
        // Niemand hat etwas geändert: weiter von selbst – aber ein neuer Name nimmt angezeigte Haken nie wieder weg
        if ($alt['listen'] === null && $haken === $selbst($alt['name']) && !array_diff($haken, $selbst($name))) return null;
        return [...$haken, ...array_values(array_diff($alt['listen'] ?? [], $da))];                                     // Haken eines gerade fehlenden Moduls bleiben
    }

    /** Aufgaben und Abläufe je Zuständigkeit laut Modul Aufgaben. @return array<int,int> */
    public function aufgaben(): array {
        if (!isset($this->modules->all()['tasks'])) return [];
        $out = [];
        foreach ((array)(self::datei(Bereiche::ordner('tasks') . '/funktionen.json')['aufgaben'] ?? []) as $id => $n) if (is_int($n) && $n > 0 && ctype_digit((string)$id)) $out[(int)$id] = $n;
        return $out;
    }

    public function loeschen(int $id): string {
        $z = $this->eins($id) ?? throw new Problem('Diese Zuständigkeit gibt es nicht mehr.', 404);
        if (($n = $this->aufgaben()[$id] ?? 0) > 0) throw new Problem('Zu „' . $z['name'] . '“ ' . ($n === 1 ? 'gehört noch eine Aufgabe' : 'gehören noch ' . $n . ' Aufgaben') . ' im Modul Aufgaben. Bitte dort zuerst löschen oder jemand anderem geben.', 409);
        self::schreiben($this->db, array_filter($this->alle(), static fn(array $x): bool => $x['id'] !== $id));
        return $z['name'];
    }

    /** Konto gelöscht: überall herausnehmen (Kontonummern vergibt SQLite sonst erneut). */
    public static function kontoWeg(Database $db, int $id): void {
        $d = json_decode((string)$db->setting(self::SCHLUESSEL), true);
        if (!is_array($d)) return;
        $neu = $d;
        foreach ($neu as &$z) {
            $z['personen'] = array_values(array_filter((array)($z['personen'] ?? []), static fn(mixed $p): bool => $p !== $id));
            if (($z['vertretung'] ?? 0) === $id) $z['vertretung'] = 0;
        }
        unset($z);
        if ($neu !== $d) self::schreiben($db, $neu);
    }

    /** Gruppe gelöscht: Eine spätere Gruppe mit demselben Namen soll nichts erben. */
    public static function gruppeWeg(Database $db, string $name): void {
        $d = json_decode((string)$db->setting(self::SCHLUESSEL), true);
        if (!is_array($d)) return;
        $neu = array_map(static fn(array $z): array => ($z['gruppe'] ?? '') === $name ? ['gruppe' => ''] + $z : $z, $d);
        if ($neu !== $d) self::schreiben($db, $neu);
    }

    /**
     * Einmal übernehmen, was das Modul Aufgaben bisher als „Funktionen“ führte (bei jeder Anfrage an ein Modul und auf der Seite; danach nur noch eine Abfrage
     * der Einstellung). Die Kennungen bleiben. Gibt es hier schon eine gleichnamige, bekommt sie die Kennung aus Aufgaben und zusätzlich deren Personen.
     */
    public function einsammeln(): void {
        if ($this->uebernommen() || ($d = self::datei(Bereiche::ordner('tasks') . '/funktionen.json')) === null || !is_array($d['funktionen'] ?? null)) return;
        $this->db->transaction(function () use ($d): void {
            if ($this->uebernommen()) return;
            $liste = $this->alle();
            $konten = $neu = [];
            foreach ($this->db->query('SELECT id,login FROM users')->fetchAll() as $u) $konten[(string)$u['login']] = (int)$u['id'];
            $gruppen = (new Groups($this->db, $this->modules))->all();
            foreach (array_slice($d['funktionen'], 0, self::MAX) as $f) {
                if (!is_array($f) || !is_int($f['id'] ?? null) || $f['id'] < 1 || ($n = self::name($f['name'] ?? '')) === '' || in_array($f['id'], array_column($liste, 'id'), true)) continue;
                $p = [];
                foreach ((array)($f['personen'] ?? []) as $l) if (is_string($l) && isset($konten[$l])) $p[] = $konten[$l];
                $g = is_string($f['gruppe'] ?? null) && isset($gruppen[$f['gruppe']]) ? $f['gruppe'] : '';
                // Nur mit hier schon Angelegten zusammenlegen, nie zwei aus Aufgaben: Sonst hingen die Aufgaben der einen in der Luft
                foreach ($liste as $i => $z) if (!in_array($z['id'], $neu, true) && mb_strtolower($z['name']) === mb_strtolower($n)) {
                    // Zwei verschiedene Gruppen: Eine Zuständigkeit hat nur eine, die Mitglieder der anderen kommen einzeln dazu
                    if ($g !== '' && $z['gruppe'] !== '' && $g !== $z['gruppe']) foreach ($this->db->query('SELECT user_id FROM user_groups WHERE grp=?', [$g])->fetchAll() as $u) $p[] = (int)$u['user_id'];
                    $neu[] = $f['id'];
                    $liste[$i] = ['id' => $f['id'], 'gruppe' => $z['gruppe'] !== '' ? $z['gruppe'] : $g, 'personen' => array_values(array_unique([...$z['personen'], ...$p]))] + $z;
                    continue 2;
                }
                $neu[] = $f['id'];
                $liste[] = ['id' => $f['id'], 'name' => $n, 'gruppe' => $g, 'personen' => $p, 'vertretung' => 0, 'listen' => null];
            }
            self::schreiben($this->db, $liste);
            $this->db->store(self::IMPORT, '1');
        });
    }

    // ---- Rechte ---------------------------------------------------------------------------------------------------------

    /** Welches Recht braucht diese Liste? '' = Recall der Basis */
    private function recht(string $liste): string {
        $modul = self::LISTEN[$liste][0]; $r = self::RECHT[$liste] ?? 'patienten';
        return $modul === '' ? '' : (in_array($r, array_column($this->modules->rights($modul), 'id'), true) ? $r : 'patienten');
    }

    /** Darf die Person die Listen dieses Teils öffnen? $modul '' = Recall der Basis */
    private array $rechte = [];
    private function darf(int $uid, string $modul, string $recht): bool {
        return $this->rechte[$uid . $modul . '|' . $recht] ??= $modul === '' ? in_array('recall', $this->users->basisRechte($uid), true)
            : (($a = $this->users->access($uid)[$modul] ?? null) !== null && ($a['admin'] || in_array($recht, $a['rights'], true)));
    }

    /**
     * Wem für die gewählten Listen ein Recht fehlt: eine Zeile je Recht, mit dem Namen, den es auf der Rechteseite trägt, und dem Weg dorthin. Kommen die Personen über die
     * Gruppe, genügt dort ein Haken. @param list<int> $wer Zuständige und Vertretung @param list<string> $listen
     */
    private function ohneRecht(array $z, array $wer, array $listen): string {
        $h = View::h(...);
        $o = '';
        foreach (array_unique(array_map(fn(string $l): string => self::LISTEN[$l][0] . ':' . $this->recht($l), $listen)) as $teilRecht) {
            [$modul, $r] = explode(':', $teilRecht);
            if (!($ohne = array_values(array_filter($wer, fn(int $id): bool => !$this->darf($id, $modul, $r))))) continue;
            $teil = $modul === '' ? 'Praxisherz (Basis)' : $this->modules->name($modul);
            $recht = $modul === '' ? 'Recall' : (array_column($this->modules->rights($modul), 'label', 'id')[$r] ?? $r);
            if (str_starts_with($recht, $teil . ': ')) $recht = mb_substr($recht, mb_strlen($teil) + 2);
            $anker = '#rechte-' . ($modul === '' ? 'core' : $modul);
            $namen = implode(', ', array_map(fn(int $id): string => '<a href="/verwaltung/benutzer/' . $id . $anker . '" title="Rechte öffnen">' . $h($this->konten()[$id]['name']) . '</a>', $ohne));
            $gruppe = '';
            if ($z['gruppe'] !== '' && array_filter($ohne, fn(int $id): bool => in_array($z['gruppe'], $this->konten()[$id]['gruppen'], true))) {
                $g = (new Groups($this->db, $this->modules))->all()[$z['gruppe']] ?? null;
                if ($g !== null && !in_array($modul === '' ? 'core:recall' : $modul . ':' . $r, $g['rechte'], true)) {
                    $gruppe = ' <a class="ziel" href="/verwaltung/gruppen?name=' . rawurlencode($z['gruppe']) . $anker . '">Rechte der Gruppe ' . $h($z['gruppe']) . ' öffnen</a>';
                }
            }
            $kopf = '<span class="tag err">Recht fehlt</span> „' . $h($recht) . '“ (' . $h($teil) . ')';
            $o .= count($ohne) <= 3 ? '<p class="vertretung-fehlt">' . $kopf . ': ' . $namen . $gruppe . '</p>'
                : '<div class="vertretung-fehlt">' . $kopf . $gruppe . '<details class="zs-ohne"><summary>' . count($ohne) . ' von ' . count($wer) . ' Personen</summary><p>' . $namen . '</p></details></div>';
        }
        return $o;
    }

    // ---- Karte zum Abarbeiten -------------------------------------------------------------------------------------------

    /** @var array<string,true> Listen, für die eine frische Zahl da ist (auch 0); setzt zeilen() */
    private array $bekannt = [];

    /** Alle Zeilen der Listen mit einer Zahl über 0. @return array<string,list<array{n:int,was:string,dazu:string,tun:string,link:string}>> Liste => Zeilen */
    private function zeilen(): array {
        $jetzt = time();
        $frisch = static fn(mixed $d): bool => is_array($d) && is_int($d['zeit'] ?? null) && $d['zeit'] > $jetzt - self::FRISCH && $d['zeit'] <= $jetzt + 3600;
        $out = $this->bekannt = [];
        $d = isset($this->modules->all()['auswertung']) ? self::datei(Bereiche::ordner('auswertung') . '/zustaendig-listen.json') : null;
        if ($frisch($d)) foreach (self::ZAHLEN as $k => [$liste, $eins, $viele, $tun, $link]) {
            $n = $d['zahlen'][$k] ?? null;
            if (is_int($n)) $this->bekannt[$liste] = true;
            if (is_int($n) && $n > 0 && $n < 1000000) $out[$liste][] = ['n' => $n, 'was' => $n === 1 ? $eins : $viele, 'dazu' => '', 'tun' => $tun, 'link' => $link, 'leise' => in_array($liste, self::LEISE, true)];
        }
        $r = json_decode((string)$this->db->setting('recall.gruppen'), true);
        if ($frisch($r)) foreach (['recall-dmp', 'recall-vorsorge', 'recall-impfung'] as $l) $this->bekannt[$l] = true;
        if ($frisch($r)) foreach ((array)($r['anlaesse'] ?? []) as $a) foreach (self::RECALL as $k => [$eins, $viele, $tun, $gruppe]) {
            $n = (int)($a[$k] ?? 0);
            // Zweimal erinnert und kein Termin: steht im Recall unter „Bitte anrufen“, also keine eigene Zeile
            $ohne = $k === 'anrufen' ? min($n, (int)($a['ohne'] ?? 0)) : 0;
            if ($n > 0 && isset(self::LISTEN['recall-' . ($a['gruppe'] ?? '')])) $out['recall-' . $a['gruppe']][] = ['n' => $n, 'was' => $n === 1 ? $eins : $viele,
                'dazu' => (string)$a['name'] . ($ohne > 0 ? ', ' . ($ohne === $n ? '' : 'davon ' . $ohne . ' ') . 'ohne Antwort' : ''), 'tun' => $tun,
                'link' => RecallSeite::PFAD . '?anlass=' . (int)$a['id'] . '&gruppe=' . $gruppe];
        }
        return $out;
    }

    /** @var array<int,array> je Anfrage einmal gerechnet */
    private array $karten = [];

    /**
     * Was eine Person abzuarbeiten hat: je Zuständigkeit eine Karte, jede Liste nur einmal. Die Vertretung bekommt die Karte, solange alle Zuständigen den ganzen Tag
     * fehlen (Modul Personal) oder keiner von ihnen ein aktives Konto hat. War heute schon etwas da und ist jetzt alles erledigt, nennt „fertig“ die Zuständigkeiten dazu –
     * nur, wenn für alle ihre Listen eine frische Zahl da ist: Fehlende Zahlen sind keine Entwarnung.
     * @return array{karten:list<array{name:string,vertretung:bool,fuer:list<string>,zeilen:list<array{n:int,was:string,dazu:string,tun:string,link:string,darf:bool}>}>, fertig:string, zeigt:list<string>}
     */
    public function fuer(int $uid): array {
        if (isset($this->karten[$uid])) return $this->karten[$uid];
        $leer = ['karten' => [], 'fertig' => '', 'zeigt' => []];
        if (!isset($this->konten()[$uid])) return $leer;
        $meine = [];
        $weg = null;
        foreach ($this->alle() as $z) {
            if (!($listen = $this->gewaehlt($z))) continue;
            $wer = $this->zustaendige($z);
            if (in_array($uid, $wer, true)) { $meine[] = [$z['name'], false, [], $listen]; continue; }
            if ($z['vertretung'] !== $uid) continue;
            $weg ??= StartSeite::ganztagsWeg();
            if (array_filter($wer, fn(int $w): bool => !in_array($this->konten()[$w]['login'], $weg, true))) continue;
            $meine[] = [$z['name'], true, $wer ? array_map(fn(int $w): string => $this->konten()[$w]['name'], $wer) : $this->gesperrte($z), $listen];
        }
        if (!$meine) return $this->karten[$uid] = $leer;
        usort($meine, static fn(array $a, array $b): int => $a[1] <=> $b[1]);       // Eigenes vor Vertretung
        $zeilen = $this->zeilen();
        $schon = $fertig = [];
        $out = $leer;
        foreach ($meine as [$name, $vertretung, $fuer, $listen]) {
            if (!array_diff($listen, array_keys($this->bekannt))) $fertig[] = $name;
            $karte = [];
            foreach ($listen as $l) {
                if (isset($schon[$l]) || !isset($zeilen[$l])) continue;
                $schon[$l] = true;
                $darf = $this->darf($uid, self::LISTEN[$l][0], $this->recht($l));
                foreach ($zeilen[$l] as $x) $karte[] = $x + ['darf' => $darf];
                $out['zeigt'][] = $l;
            }
            if (count($karte) > self::ZEILEN_MAX) {     // nie still weglassen: Der Rest steht als eine Zeile da (überzählig sind immer Anlässe des Recalls, sie kommen zuletzt)
                $rest = array_splice($karte, self::ZEILEN_MAX - 1);
                $karte[] = ['n' => array_sum(array_column($rest, 'n')), 'was' => 'weitere im Recall', 'dazu' => '', 'tun' => 'Recall öffnen', 'link' => RecallSeite::PFAD, 'darf' => $rest[0]['darf']];
            }
            if ($karte) $out['karten'][] = ['name' => $name, 'vertretung' => $vertretung, 'fuer' => array_slice($fuer, 0, 3), 'zeilen' => $karte];
        }
        $merker = 'zustaendig-da.' . $uid;
        if ($out['karten']) { if ($this->db->fluechtig->lesen($merker) !== date('Y-m-d')) $this->db->fluechtig->schreiben($merker, date('Y-m-d')); }
        elseif ($this->db->fluechtig->lesen($merker) === date('Y-m-d')) $out['fertig'] = implode(', ', $fertig);
        return $this->karten[$uid] = $out;
    }

    /** Namen der eingetragenen Personen, deren Konto gesperrt ist (z. B. in Elternzeit). @return list<string> */
    private function gesperrte(array $z): array {
        $out = [];
        foreach ($z['personen'] as $id) if ($u = $this->db->one('SELECT login,display FROM users WHERE id=? AND active=0', [$id])) $out[] = (string)$u['display'] !== '' ? (string)$u['display'] : (string)$u['login'];
        return $out;
    }

    /** Karten für die Startseite; '' = nichts zu zeigen. Gleicher Aufbau wie im Modul Aufgaben (Ansicht::zustaendigKarten). */
    public function karte(int $uid): string {
        $h = View::h(...);
        $d = $this->fuer($uid);
        if ($d['fertig'] !== '') return '<section class="card zk" data-zustaendig><h2>' . $h($d['fertig']) . '</h2><p class="zk-fertig">' . View::icon('haken') . 'Auf diesen Listen ist nichts mehr offen.</p></section>';
        $o = '';
        foreach ($d['karten'] as $k) {
            $o .= '<section class="card zk" data-zustaendig><h2>' . $h($k['name']) . ($k['vertretung'] ? ' <span class="tag">in Vertretung' . ($k['fuer'] ? ' für ' . $h(implode(', ', $k['fuer'])) : '') . '</span>' : '') . '</h2><ul class="zk-liste">';
            foreach ($k['zeilen'] as $z) {
                $o .= '<li' . (($z['leise'] ?? false) ? ' class="leise"' : '') . '><span class="zk-text"><strong>' . number_format($z['n'], 0, ',', '.') . '</strong> ' . $h($z['was']) . ($z['dazu'] !== '' ? ' <small>' . $h($z['dazu']) . '</small>' : '') . '</span>'
                    . ($z['darf'] ? '<a class="button secondary small" href="' . $h($z['link']) . '">' . $h($z['tun']) . '</a>' : '<span class="zk-ohne">Ihnen fehlt das Recht dafür. Bitte bei der Praxisleitung melden.</span>') . '</li>';
            }
            $o .= '</ul></section>';
        }
        return $o;
    }

    /**
     * Für den Kopf X-Praxisherz-Arbeitsplatz: die Liste mit Anmeldenamen (alle Module), die Karte der angemeldeten Person (nur Aufgaben) und welche Listen sie
     * dort oder auf der Startseite schon sieht (nur das Modul, dem die Listen gehören – es meldet dieselbe Zahl dann nicht noch einmal). @return array<string,mixed>
     */
    public function kopf(string $modul, int $uid): array {
        if (!$this->gesetzt()) return [];
        $k = $this->konten();
        $liste = [];
        foreach ($this->alle() as $z) {
            $p = [];
            foreach ($z['personen'] as $id) if (isset($k[$id])) $p[] = $k[$id]['login'];
            $liste[] = ['id' => $z['id'], 'name' => $z['name'], 'gruppe' => $z['gruppe'], 'personen' => $p, 'vertretung' => $k[$z['vertretung']]['login'] ?? ''];
        }
        $out = ['zustaendigkeiten' => $liste, 'zustaendig_uebernommen' => $this->uebernommen()];
        if ($uid > 0 && $modul === 'tasks' && (($d = $this->fuer($uid))['karten'] || $d['fertig'] !== '')) $out['zustaendig_karte'] = ['karten' => $d['karten'], 'fertig' => $d['fertig']];
        if ($uid > 0 && in_array($modul, array_column(self::LISTEN, 0), true) && ($z = $this->fuer($uid)['zeigt'])) $out['zustaendig_zeigt'] = $z;
        return $out;
    }

    // ---- Seite ----------------------------------------------------------------------------------------------------------

    /** Reiter „Zuständigkeiten“ (nur Admins). @param array<string,mixed> $q Adresse @param ?array $eingabe nicht Gespeichertes nach einem Fehler */
    public function seite(string $csrf, array $q, ?string $fehler = null, ?array $eingabe = null): string {
        $h = View::h(...);
        $offen = $eingabe !== null ? (int)$eingabe['id'] : (int)(is_string($q['z'] ?? null) ? $q['z'] : 0);
        $neu = $eingabe !== null ? $offen === 0 : isset($q['neu']);
        $personal = isset($this->modules->all()['personal']);
        $o = View::error($fehler) . '<section class="card" id="zustaendigkeiten"><div class="kartenkopf"><h2>Wer ist wofür zuständig?</h2>'
            . View::hilfe('Wer hier steht, sieht die Aufgaben dazu im Modul Aufgaben und die angehakten Listen als Karte auf der Startseite und in „Mein Tag“. Die Karte zeigt nur Zahlen, nie Namen von Patienten.'
                . "\n\nDie Vertretung sieht die Karte, solange alle Zuständigen den ganzen Tag fehlen oder ihr Konto gesperrt ist." . ($personal ? '' : ' Wer an einem Tag fehlt, meldet das Modul Personal. Ohne dieses Modul zählt nur das gesperrte Konto.'))
            . '<a class="ib haupt" href="' . self::PFAD . '?neu=1#neu" title="Zuständigkeit hinzufügen" aria-label="Zuständigkeit hinzufügen">' . View::icon('st:plus') . '</a></div>';
        $alle = $this->alle();
        if (!$alle && !$neu) $o .= '<p class="leerstand">Noch keine Zuständigkeit. Mit dem Plus legen Sie die erste an, z. B. Impfmanagement oder DMP.</p>';
        if ($neu) $o .= '<div class="zs-zeile offen" data-meldung-hier id="neu"><h3>Neue Zuständigkeit</h3>' . $this->formular($csrf, null, $eingabe) . '</div>';
        $aufgaben = $this->aufgaben();
        $namen = $this->listen();
        foreach ($alle as $z) {
            if ($z['id'] === $offen) { $o .= '<div class="zs-zeile offen" data-meldung-hier id="z-' . $z['id'] . '"><h3>' . $h($z['name']) . '</h3>' . $this->formular($csrf, $z, $eingabe) . '</div>'; continue; }
            $listen = $this->gewaehlt($z);
            $wer = $this->zustaendige($z);
            $chips = '';
            foreach (array_intersect($wer, $z['personen']) as $id) $chips .= '<span class="tag">' . $h($this->konten()[$id]['name']) . '</span> ';
            if ($z['gruppe'] !== '') $chips .= '<span class="tag">Gruppe ' . $h($z['gruppe']) . '</span> ';
            $v = isset($this->konten()[$z['vertretung']]) ? $z['vertretung'] : 0;
            $ohne = $this->ohneRecht($z, [...$wer, ...($v > 0 && !in_array($v, $wer, true) ? [$v] : [])], $listen);
            $n = $aufgaben[$z['id']] ?? 0;
            $o .= '<div class="zs-zeile" data-meldung-hier id="z-' . $z['id'] . '"><div class="zs-kopf"><strong>' . $h($z['name']) . '</strong><span class="zs-wer">' . ($wer ? $chips : ($chips !== '' ? $chips : '') . '<span class="tag warn">' . ($z['personen'] ? 'zurzeit niemand (Konto gesperrt)' : 'noch niemand') . '</span>') . '</span><span class="zs-knoepfe">'
                . '<a class="ib" href="' . self::PFAD . '?z=' . $z['id'] . '#z-' . $z['id'] . '" title="Bearbeiten" aria-label="' . $h($z['name']) . ' bearbeiten">' . View::icon('bearbeiten') . '</a>'
                . '<form method="post" action="' . self::PFAD . '" class="inline">' . View::csrf($csrf) . '<input type="hidden" name="aktion" value="loeschen"><input type="hidden" name="id" value="' . $z['id'] . '"><button class="ib rot" title="'
                . ($n > 0 ? 'Löschen geht erst, wenn im Modul Aufgaben keine Aufgaben mehr dazu gehören' : 'Löschen') . '" aria-label="' . $h($z['name']) . ' löschen" data-loeschen="Löschen?">' . View::icon('st:papierkorb') . '</button></form></span></div>'
                . ($listen || $v > 0 ? '<p class="muted zs-dazu">' . ($listen ? 'Listen: ' . $h(implode(', ', array_map(static fn(string $l): string => $namen[$l], $listen))) . ($z['listen'] === null ? ' (von selbst)' : '') : '')
                    . ($listen && $v > 0 ? ' · ' : '') . ($v > 0 ? 'Vertretung: ' . $h($this->konten()[$v]['name']) : '') . '</p>' : '') . $ohne . '</div>';
        }
        return $o . '</section>';
    }

    private function formular(string $csrf, ?array $z, ?array $eingabe): string {
        $h = View::h(...);
        $wert = $eingabe ?? ($z !== null ? ['name' => $z['name'], 'gruppe' => $z['gruppe'], 'vertretung' => (string)$z['vertretung'], 'personen' => array_map('strval', $z['personen']), 'listen' => $this->gewaehlt($z)]
            : ['name' => '', 'gruppe' => '', 'vertretung' => '', 'personen' => [], 'listen' => []]);
        $o = '<form method="post" action="' . self::PFAD . '">' . View::csrf($csrf) . '<input type="hidden" name="aktion" value="speichern"><input type="hidden" name="id" value="' . ($z['id'] ?? 0) . '"><div class="zs-felder">'
            . View::input('name', 'Name', 'text', (string)$wert['name'], 'maxlength="' . self::NAME_MAX . '" required placeholder="z. B. Impfmanagement"' . ($z === null ? ' autofocus' : ''));
        $g = '<option value="">keine Gruppe</option>';
        foreach (array_keys((new Groups($this->db, $this->modules))->all()) as $n) $g .= '<option value="' . $h((string)$n) . '"' . ((string)$n === $wert['gruppe'] ? ' selected' : '') . '>' . $h((string)$n) . '</option>';
        $v = '<option value="">keine</option>';
        $haken = '';
        foreach ($this->konten() as $id => $k) {
            $v .= '<option value="' . $id . '"' . ((string)$id === $wert['vertretung'] ? ' selected' : '') . '>' . $h($k['name']) . '</option>';
            $haken .= View::checkbox('personen[]', (string)$id, $k['name'], in_array((string)$id, $wert['personen'], true));
        }
        $o .= '<label>Alle aus dieser Gruppe<select name="gruppe">' . $g . '</select></label><label>Vertretung<select name="vertretung">' . $v . '</select></label></div>'
            . '<fieldset class="zs-haken"><legend>Personen</legend>' . $haken . '</fieldset><fieldset class="zs-haken"><legend>Bekommt diese Listen</legend>';
        foreach ($this->listen() as $l => $name) $o .= View::checkbox('listen[]', $l, $name, in_array($l, $wert['listen'], true));
        $anlaesse = [];
        foreach ((array)(json_decode((string)$this->db->setting('recall.gruppen'), true)['anlaesse'] ?? []) as $a) $anlaesse[(string)($a['gruppe'] ?? '')][] = (string)($a['name'] ?? '');
        $teil = [];
        foreach (['dmp' => 'DMP', 'vorsorge' => 'Vorsorge', 'impfung' => 'Impfungen'] as $k => $t) if ($anlaesse[$k] ?? []) $teil[] = $t . ' = ' . implode(', ', $anlaesse[$k]);
        $o .= '</fieldset><p class="muted">' . ($z === null || $z['listen'] === null ? 'Beginnt der Name mit „DMP“, sind die DMP-Listen von selbst angehakt, bis Sie einen Haken ändern. ' : '') . ($teil ? 'Anlässe im Recall: ' . $h(implode('; ', $teil)) . '.' : '') . '</p>';
        return $o . '<p class="actions"><button class="primary">' . ($z === null ? 'Hinzufügen' : 'Speichern') . '</button> <a class="button secondary" href="' . self::PFAD . '">Abbrechen</a></p></form>';
    }
}
