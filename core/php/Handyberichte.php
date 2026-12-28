<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Was vom Handy zurückkommt („Unterwegs“): je Besuch und Handy ein Bericht mit Zähler n, Inhalt verschlüsselt, in hausbesuche.sqlite (Tabelle berichte).
 *
 * Die Praxis entscheidet: Haken und „erledigt“ gelten nur, wo in der Praxis inzwischen nichts anderes steht; Notiz, Werte und Wünsche stehen daneben als „Vom Handy“,
 * bis jemand „Übernommen“ tippt. Erst wird der Bericht gespeichert (wirkung 0), dann Besuch und Liste geändert, dann wirkung 1: Bricht es dazwischen ab, holt
 * nachholen() es nach. folgen merkt, was genau dieser Bericht geändert hat – nur das nimmt er später auch wieder zurück.
 */
final class Handyberichte {
    public const NOTIZ_MAX = 2000;
    public const WUNSCH_MAX = 120;
    public const WUENSCHE_MAX = 10;
    /** Zum Antippen am Handy, unter „Für die Anmeldung“. */
    public const WUNSCHARTEN = ['Rezept', 'Labor', 'Verordnung', 'Überweisung'];
    /** Werte: Feld => [Name, Einheit]; die Einheit des Blutzuckers kommt vom Handy mit (Einstellung der Praxis beim Laden). */
    public const WERTE = ['rr' => ['RR', 'mmHg'], 'puls' => ['Puls', '/min'], 'spo2' => ['SpO2', '%'], 'temp' => ['Temperatur', '°C'], 'bz' => ['Blutzucker', '']];
    private const TEXTE = ['anamnese' => 'Anamnese', 'befund' => 'Befund', 'therapie' => 'Therapie', 'notiz' => 'Notiz'];
    private const ZWECK = 'hausbesuch-bericht:';

    public function __construct(private \PDO $pdo, private Hausbesuche $h, private Secrets $geheim, private ?Kontaktliste $liste = null) {}

    /** Tabelle anlegen (Fassung 5 der hausbesuche.sqlite); von = wer besucht hat, wie besuche.von; läuft unter der Schreibsperre von Hausbesuche. */
    public static function anlegen(\PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS berichte (id INTEGER PRIMARY KEY AUTOINCREMENT, bericht TEXT NOT NULL UNIQUE, n INTEGER NOT NULL, besuch INTEGER NOT NULL DEFAULT 0, rid INTEGER NOT NULL DEFAULT 0, geraet TEXT NOT NULL,
            wer TEXT NOT NULL DEFAULT '', von TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL DEFAULT 0, angekommen INTEGER NOT NULL, inhalt TEXT NOT NULL, frueher TEXT NOT NULL DEFAULT '', wirkung INTEGER NOT NULL DEFAULT 0, gesperrt INTEGER NOT NULL DEFAULT 0,
            folgen TEXT NOT NULL DEFAULT '{}', wunsch TEXT NOT NULL DEFAULT '', wunsch_wer TEXT NOT NULL DEFAULT '', wunsch_zeit INTEGER NOT NULL DEFAULT 0, stand TEXT NOT NULL DEFAULT 'offen', geprueft_wer TEXT NOT NULL DEFAULT '', geprueft_zeit INTEGER NOT NULL DEFAULT 0)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS berichte_besuch ON berichte (besuch)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS berichte_stand ON berichte (stand, wirkung)');
    }

    private function alle(string $sql, array $werte = []): array { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchAll(); }
    private function tun(string $sql, array $werte = []): int { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->rowCount(); }
    private function eins(string $sql, array $werte = []): mixed { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchColumn(); }

    private function sperre(callable $f): mixed {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try { $o = $f(); $this->pdo->exec('COMMIT'); return $o; } catch (\Throwable $e) { $this->pdo->exec('ROLLBACK'); throw $e; }
    }

    private function zu(array $m, string $bericht): string { return $this->geheim->encrypt((string)json_encode($m, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), self::ZWECK . $bericht); }
    private function auf(string $text, string $bericht): array {
        if ($text === '') return [];
        try { $d = json_decode($this->geheim->decrypt($text, self::ZWECK . $bericht), true); } catch (\Throwable) { return []; }
        return is_array($d) ? $d : [];
    }

    // ---- Mappe prüfen ---------------------------------------------------------------------------------------------------------

    private static function text(mixed $v, int $max): string {
        $t = trim((string)preg_replace(['/\R/u', '/[^\P{C}\n]+/u', '/\n{3,}/'], ["\n", ' ', "\n\n"], is_scalar($v) ? (string)$v : ''));
        return mb_strlen($t) > $max ? mb_substr($t, 0, $max - 1) . '…' : $t;
    }
    private static function zahl(mixed $v): int { return is_int($v) && $v > 0 ? $v : 0; }

    /**
     * Mappe vom Handy in feste Form bringen. Ein Wert in falscher Form verwirft sie nie: Er steht als Text unter „Bitte prüfen“ (pruefen).
     * null = gar keine Mappe (kein Besuch genannt).
     */
    public static function pruefen(mixed $m): ?array {
        if (!is_array($m) || !is_array($m['besuch'] ?? null) || self::zahl($m['besuch']['id'] ?? null) === 0) return null;
        $b = $m['besuch'];
        $pruefen = [];
        $o = ['besuch' => ['id' => self::zahl($b['id']), 'rid' => self::zahl($b['rid'] ?? null), 'fassung' => self::zahl($b['fassung'] ?? null), 'name' => self::text($b['name'] ?? '', 160),
            'geb' => is_string($b['geb'] ?? null) && preg_match('/^\d{4}-\d\d-\d\d$/D', $b['geb']) ? $b['geb'] : ''],
            'tour' => is_string($m['tour'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $m['tour']) ? $m['tour'] : '', 'zeit' => self::zahl($m['zeit'] ?? null), 'erledigt' => self::zahl($m['erledigt'] ?? null)];
        $o['haken'] = array_slice(array_values(array_unique(array_filter(is_array($m['haken'] ?? null) ? $m['haken'] : [], static fn($x): bool => is_int($x) && $x > 0))), 0, 200);
        foreach (self::TEXTE as $k => $name) {
            $roh = $m[$k] ?? '';
            if (is_scalar($roh)) {
                $o[$k] = self::text($roh, self::NOTIZ_MAX);
                if (mb_strlen(trim((string)$roh)) > self::NOTIZ_MAX) $pruefen[] = "$name war zu lang und ist gekürzt.";
            } else { $o[$k] = ''; $pruefen[] = $name . ': ' . self::text(json_encode($roh, JSON_UNESCAPED_UNICODE), 300); }
        }
        $w = is_array($m['werte'] ?? null) ? $m['werte'] : [];
        $o['werte'] = [];
        foreach (self::WERTE as $k => [$name, $einheit]) {
            $v = $w[$k] ?? '';
            if ($k === 'rr' && is_array($v)) $v = implode('/', array_map(static fn($x): string => is_scalar($x) ? trim((string)$x) : '?', array_slice(array_values($v), 0, 3)));
            $v = is_scalar($v) ? trim((string)$v) : (string)json_encode($v, JSON_UNESCAPED_UNICODE);
            if ($v === '' || $v === '/') continue;
            $form = $k === 'rr' ? '/^\d{2,3}\/\d{2,3}$/D' : '/^\d{1,4}([.,]\d{1,2})?$/D';
            if (preg_match($form, $v)) $o['werte'][$k] = str_replace('.', ',', $v);
            else $pruefen[] = $name . ': ' . self::text($v, 80);
        }
        $o['einheit'] = ($w['einheit'] ?? '') === 'mmol/l' ? 'mmol/l' : 'mg/dl';
        $o['wertezeit'] = $o['werte'] ? self::zahl($w['zeit'] ?? null) : 0;
        $wu = is_array($m['wunsch'] ?? null) ? $m['wunsch'] : [];
        $zeilen = array_values(array_filter(array_map(static fn($z): string => trim(str_replace("\n", ' ', self::text($z, 1000))), is_array($wu['zeilen'] ?? null) ? $wu['zeilen'] : []), 'strlen'));
        $o['wunsch'] = ['zeilen' => [], 'arten' => array_values(array_intersect(self::WUNSCHARTEN, is_array($wu['arten'] ?? null) ? array_filter($wu['arten'], 'is_string') : []))];
        foreach ($zeilen as $i => $z) if ($i < self::WUENSCHE_MAX && mb_strlen($z) <= self::WUNSCH_MAX) $o['wunsch']['zeilen'][] = $z; elseif ($i < 40) $pruefen[] = 'Für die Anmeldung: ' . $z;
        $o['pruefen'] = array_slice($pruefen, 0, 60);
        return $o;
    }

    /** Was Menschen lesen; Haken und „erledigt“ gehören nicht dazu (kein neuer Bericht nur deshalb). */
    private static function lesbar(array $m): array { return array_filter(array_intersect_key($m, array_flip(['anamnese', 'befund', 'therapie', 'notiz', 'werte', 'pruefen'])) + ['wunsch' => self::wuensche($m)]); }

    /** @return list<string> Wünsche für die Anmeldung */
    public static function wuensche(array $m): array { return [...($m['wunsch']['zeilen'] ?? []), ...($m['wunsch']['arten'] ?? [])]; }

    // ---- Annehmen -------------------------------------------------------------------------------------------------------------

    /**
     * Mappe speichern und anwenden. Älteres oder gleiches n: nichts tun, quittieren. $g = [id, wer, von (wie besuche.von, '' = ohne Rolle), gesperrt (bool)], $geladen = Zeitpunkt der Tour (0 = Tour oder Besuch gehört nicht zu diesem Handy).
     * @return bool quittieren; false = gehört einem anderen Handy
     */
    public function annehmen(string $bericht, int $n, array $m, array $g, int $geladen, ?int $jetzt = null): bool {
        $jetzt ??= time();
        $ja = $this->sperre(function () use ($bericht, $n, $m, $g, $jetzt): ?bool {
            $alt = $this->alle('SELECT * FROM berichte WHERE bericht = ?', [$bericht])[0] ?? null;
            if ($alt && $alt['geraet'] !== $g['id']) return null;
            if ($alt && (int)$alt['n'] >= $n) return false;
            $warnen = $g['gesperrt'] ? 1 : 0;
            $lesbar = self::lesbar($m);
            if (!$alt) {
                // Ohne Text (nur Haken oder „erledigt“) gibt es für die Praxis nichts zu übernehmen – außer die Wirkung bleibt aus (anwenden setzt den Stand dann auf offen)
                $this->tun('INSERT INTO berichte (bericht, n, rid, geraet, wer, von, zeit, angekommen, inhalt, gesperrt, wunsch, stand) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$bericht, $n, $m['besuch']['rid'], $g['id'], mb_substr($g['wer'], 0, 80), $g['von'] ?? '', $m['zeit'], $jetzt, $this->zu($m, $bericht), $warnen, !$warnen && self::wuensche($m) ? 'offen' : '', $lesbar || $warnen ? 'offen' : 'leer']);
                return true;
            }
            $vor = $this->auf((string)$alt['inhalt'], $bericht);
            $neu = ['n' => $n, 'von' => $g['von'] ?? '', 'zeit' => $m['zeit'], 'angekommen' => $jetzt, 'inhalt' => $this->zu($m, $bericht), 'wirkung' => 0, 'gesperrt' => $warnen];
            if (self::wuensche($m) !== self::wuensche($vor)) $neu += ['wunsch' => $warnen || !self::wuensche($m) ? '' : 'offen', 'wunsch_wer' => '', 'wunsch_zeit' => 0];
            if ($lesbar != self::lesbar($vor) || $warnen) {
                // Schon Übernommenes bleibt stehen, das Neue kommt als Nachtrag darunter
                if ($alt['stand'] === 'uebernommen') $neu['frueher'] = $this->zu([...$this->auf((string)$alt['frueher'], $bericht), ['m' => $vor, 'wer' => $alt['geprueft_wer'], 'zeit' => (int)$alt['geprueft_zeit']]], $bericht);
                $neu += ['stand' => $lesbar || $warnen || $alt['frueher'] !== '' ? 'offen' : 'leer', 'geprueft_wer' => '', 'geprueft_zeit' => 0];
            }
            $this->tun('UPDATE berichte SET ' . implode(', ', array_map(static fn(string $k): string => "$k = ?", array_keys($neu))) . ' WHERE id = CAST(? AS INTEGER)', [...array_values($neu), (int)$alt['id']]);
            return true;
        });
        if ($ja) $this->anwenden($bericht, $geladen, $jetzt);
        return $ja !== null;
    }

    /** Wirkung eines gespeicherten Berichts auf Besuch und Liste; darf doppelt laufen. */
    private function anwenden(string $bericht, int $geladen, int $jetzt): void {
        $z = $this->alle('SELECT * FROM berichte WHERE bericht = ? AND wirkung = 0', [$bericht])[0] ?? null;
        if (!$z) return;
        $m = $this->auf((string)$z['inhalt'], $bericht);
        $f = ((array)json_decode((string)$z['folgen'], true)) + ['haken' => [], 'erledigt' => -1, 'um' => 0, 'lage' => '', 'hinweise' => []];
        $b = $m ? $this->besuchDazu($m) : null;
        $neu = ['wirkung' => 1, 'besuch' => (int)($b['id'] ?? $z['besuch'])];          // von Hand zugeordnet bleibt zugeordnet
        $darf = $b !== null && !(int)$z['gesperrt'] && $geladen > 0;
        if (!$b || !$darf) { $neu['stand'] = $z['stand'] === 'leer' ? 'offen' : $z['stand']; if ($b && !(int)$z['gesperrt']) $f['hinweise'] = ['Gehört zu keiner geladenen Tour. Bitte prüfen.']; }
        else {
            $rid = (int)$b['rid']; $id = (int)$b['id'];
            if ($b['stand'] === 'offen' && (int)$b['fassung'] !== ($f['fassung'] ?? $m['besuch']['fassung'])) $f['hinweise'][] = 'In der Praxis um ' . date('H:i', (int)$b['geaendert']) . ' geändert.';
            foreach ($m['haken'] as $p) if (!array_key_exists($p, $f['haken'])) {
                $o = $this->liste ? $this->liste->erledigen($p, (string)$z['wer'], $rid) : [];
                $f['haken'][$p] = (int)($o[0][1] ?? 0);          // 0 = war schon abgehakt oder gelöscht: bleibt so
            }
            foreach ($f['haken'] as $p => $fassung) if (!in_array((int)$p, $m['haken'], true)) {
                if ($fassung > 0) try { $this->liste?->zurueck([[(int)$p, $fassung]], $rid); } catch (\InvalidArgumentException) { /* in der Praxis inzwischen geändert: bleibt */ }
                unset($f['haken'][$p]);
            }
            $vorher = count($f['hinweise']);
            // Zurückgenommen, oder zurückgenommen und vor dem nächsten Abgleich mit anderer Uhrzeit neu erledigt: Dann gilt die neue. Hat die Praxis etwas berichtigt, bleibt es dabei
            if ($f['erledigt'] >= 0 && ($m['erledigt'] === 0 || ($f['erledigt'] > 0 && $m['erledigt'] !== $f['um']))) {
                if ($f['erledigt'] > 0 && $b['stand'] === 'erledigt') try {
                    $this->h->zurueck($id, $f['erledigt'], $f['lage']);
                    $b = $this->besuchDazu($m) ?? $b;
                } catch (\InvalidArgumentException) { if ($m['erledigt'] === 0) $f['hinweise'][] = 'Am Handy wieder geöffnet. In der Praxis bleibt der Besuch erledigt.'; }
                $f['erledigt'] = -1;
            }
            if ($m['erledigt'] > 0 && $f['erledigt'] < 0) {
                if ($b['stand'] === 'offen') {
                    $wann = $m['erledigt'];
                    // Uhrzeit vom Handy nur zwischen dem Laden der Tour und jetzt
                    if ($wann < $geladen || $wann > $jetzt + 120) { $wann = $jetzt; $f['hinweise'][] = 'Die Uhrzeit am Handy passte nicht. Eingetragen ist die Zeit des Abgleichs.'; }
                    elseif (Hausbesuche::bestelltAm($b) > $wann) $f['hinweise'][] = 'Nach der Uhrzeit am Handy (' . date('H:i', $wann) . ') war der Besuch vor der Bestellung. Bitte die Uhrzeiten prüfen.';
                    $f['erledigt'] = $this->h->erledigen($id, (string)$z['wer'], von: (string)$z['von'], zeit: min($wann, $jetzt))['fassung'];
                    [$f['um'], $f['lage']] = [$m['erledigt'], $this->h->erledigtLage($id)];
                } else {
                    $f['erledigt'] = 0;
                    $f['hinweise'][] = 'Der Besuch war in der Praxis schon um ' . date('H:i', Hausbesuche::besuchtAm($b)) . ' erledigt, am Handy um ' . date('H:i', $m['erledigt']) . '.';
                }
            }
            // Praxis und Handy sagen Verschiedenes zu „erledigt“ oder zur Uhrzeit (zählt für die Ziffern): Dann soll jemand hinsehen, auch ohne Text und nach „Übernommen“
            if (count($f['hinweise']) > $vorher) $neu['stand'] = 'offen';
            $f['fassung'] = (int)$this->eins('SELECT fassung FROM besuche WHERE id = CAST(? AS INTEGER)', [$id]);
        }
        $f['hinweise'] = array_slice(array_values(array_unique($f['hinweise'])), -4);
        $f['haken'] = (object)$f['haken'];
        $neu['folgen'] = (string)json_encode($f, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->tun('UPDATE berichte SET ' . implode(', ', array_map(static fn(string $k): string => "$k = ?", array_keys($neu))) . ' WHERE id = CAST(? AS INTEGER) AND n = CAST(? AS INTEGER)', [...array_values($neu), (int)$z['id'], (int)$z['n']]);
        $this->h->merken();
    }

    /** Berichte, deren Wirkung unterbrochen wurde. $geladen(Handy, Tour, Besuch) = Zeitpunkt der Tour. */
    public function nachholen(callable $geladen): void {
        foreach ($this->alle('SELECT * FROM berichte WHERE wirkung = 0 LIMIT 50') as $z) {
            $m = $this->auf((string)$z['inhalt'], (string)$z['bericht']);
            $this->anwenden((string)$z['bericht'], $m ? (int)$geladen((string)$z['geraet'], $m['tour'], $m['besuch']['id']) : 0, (int)$z['angekommen']);
        }
    }

    /** Berichte dieses Handys seit $ab, ohne den genannten: Ein gestohlener Zugang soll die Datei nicht füllen. $fremd = unter anderer Kennung abgegeben: zählt mit allen, die ohne Wirkung blieben. */
    public function anzahl(string $geraet, string $ohne, int $ab, bool $fremd = false): int { return (int)$this->eins('SELECT COUNT(*) FROM berichte WHERE (geraet = ?' . ($fremd ? ' OR gesperrt = 1' : '') . ') AND bericht <> ? AND angekommen > CAST(? AS INTEGER)', [$geraet, $ohne, $ab]); }

    /** Der Besuch zur Mappe; null, wenn er gestrichen oder gelöscht ist oder hinter der Nummer eine andere Person steht. */
    private function besuchDazu(array $m): ?array {
        $b = $this->alle("SELECT * FROM besuche WHERE id = CAST(? AS INTEGER) AND rid = CAST(? AS INTEGER) AND stand <> 'weg'", [$m['besuch']['id'], $m['besuch']['rid']])[0] ?? null;
        $e = $b ? Verzeichnis::eintrag((int)$b['rid']) : null;
        if (!$e || $e['art'] !== 'patient') return null;
        return $m['besuch']['geb'] !== '' && $e['geburt'] !== '' && $m['besuch']['geb'] !== $e['geburt'] ? null : $b;
    }

    // ---- In der Praxis --------------------------------------------------------------------------------------------------------

    private function zeile(int $id): array { return $this->alle('SELECT * FROM berichte WHERE id = CAST(? AS INTEGER)', [$id])[0] ?? throw new \InvalidArgumentException('Diesen Bericht gibt es nicht mehr.'); }

    /** Ein Bericht zum Übernehmen in die Dokumentation (Besuchsdoku::ausBericht). $n wie bei uebernehmen(). */
    public function einer(int $id, int $n): array {
        $r = $this->lesen($this->zeile($id));
        if ($r['n'] !== $n) throw new \InvalidArgumentException('Vom Handy kam inzwischen ein Nachtrag. Bitte noch einmal ansehen.');
        return $r;
    }

    /** Hat der Bericht etwas für die Dokumentation (Texte oder Werte)? */
    public static function fuerDoku(array $m): bool { return array_filter(array_intersect_key($m, self::TEXTE), 'strlen') !== [] || ($m['werte'] ?? []) !== []; }

    /** „Übernommen“; $n = Stand, den die Seite gezeigt hat: Kam inzwischen ein Nachtrag, bleibt der Bericht offen. */
    public function uebernehmen(int $id, int $n, string $wer): void {
        $z = $this->zeile($id);
        if ((int)$z['n'] !== $n) throw new \InvalidArgumentException('Vom Handy kam inzwischen ein Nachtrag. Bitte noch einmal ansehen.');
        if ($z['stand'] === 'uebernommen') return;
        // Wünsche eines gesperrten Handys gelten erst, wenn jemand sie gesehen hat
        $wunsch = (int)$z['gesperrt'] && $z['wunsch'] === '' && self::wuensche($this->auf((string)$z['inhalt'], (string)$z['bericht'])) ? 'offen' : $z['wunsch'];
        $this->tun("UPDATE berichte SET stand = 'uebernommen', geprueft_wer = ?, geprueft_zeit = ?, wunsch = ? WHERE id = CAST(? AS INTEGER) AND n = CAST(? AS INTEGER)", [mb_substr($wer, 0, 80), time(), $wunsch, $id, $n]);
        $this->h->merken();
    }

    /** Die Anmeldung hakt die Wünsche ab; $zurueck nimmt es zurück. */
    public function wunschErledigt(int $id, string $wer, bool $zurueck = false): void {
        $this->zeile($id);
        $this->tun('UPDATE berichte SET wunsch = ?, wunsch_wer = ?, wunsch_zeit = ? WHERE id = CAST(? AS INTEGER) AND wunsch = ?', [$zurueck ? 'offen' : 'erledigt', $zurueck ? '' : mb_substr($wer, 0, 80), $zurueck ? 0 : time(), $id, $zurueck ? 'erledigt' : 'offen']);
        $this->h->merken();
    }

    /** Bericht ohne Besuch von Hand zu einem Besuch legen (nur derselbe Patient). Am Besuch ändert sich nichts. */
    public function zuordnen(int $id, int $besuch): void {
        $z = $this->zeile($id);
        if ((int)$z['besuch'] > 0) throw new \InvalidArgumentException('Der Bericht gehört schon zu einem Besuch.');
        if (!in_array($besuch, array_column($this->passende($z), 'id'), true)) throw new \InvalidArgumentException('Dieser Besuch gehört zu einem anderen Patienten.');
        $this->tun('UPDATE berichte SET besuch = CAST(? AS INTEGER) WHERE id = CAST(? AS INTEGER)', [$besuch, $id]);
        $this->h->merken();
    }

    /** Besuche desselben Patienten, zu denen ein Bericht ohne Besuch passt. @return list<array{id:int, text:string}> */
    private function passende(array $z): array {
        $m = $this->auf((string)$z['inhalt'], (string)$z['bericht']);
        $e = Verzeichnis::eintrag((int)$z['rid']);
        if (!$m || !$e || $e['art'] !== 'patient' || ($m['besuch']['geb'] !== '' && $e['geburt'] !== '' && $e['geburt'] !== $m['besuch']['geb'])) return [];
        return array_map(static fn(array $b): array => ['id' => (int)$b['id'], 'text' => $b['stand'] === 'offen' ? 'Besuch ' . Hausbesuche::tagText((string)$b['tag']) : 'Besuch vom ' . date('d.m.Y', Hausbesuche::besuchtAm($b))],
            $this->alle("SELECT id, tag, stand, erledigt, besucht FROM besuche WHERE rid = CAST(? AS INTEGER) AND stand <> 'weg' ORDER BY stand = 'offen' DESC, erledigt DESC LIMIT 5", [(int)$z['rid']]));
    }

    private function lesen(array $z): array {
        $k = (string)$z['bericht'];
        $f = (array)json_decode((string)$z['folgen'], true);
        return ['id' => (int)$z['id'], 'n' => (int)$z['n'], 'besuch' => (int)$z['besuch'], 'wer' => (string)$z['wer'], 'zeit' => (int)$z['zeit'] ?: (int)$z['angekommen'], 'angekommen' => (int)$z['angekommen'], 'gesperrt' => (int)$z['gesperrt'] === 1,
            'stand' => (string)$z['stand'], 'geprueft_wer' => (string)$z['geprueft_wer'], 'geprueft_zeit' => (int)$z['geprueft_zeit'], 'wunsch' => (string)$z['wunsch'], 'wunsch_wer' => (string)$z['wunsch_wer'], 'wunsch_zeit' => (int)$z['wunsch_zeit'],
            'hinweise' => is_array($f['hinweise'] ?? null) ? array_values(array_filter($f['hinweise'], 'is_string')) : [], 'm' => $this->auf((string)$z['inhalt'], $k), 'frueher' => $this->auf((string)$z['frueher'], $k),
            'passende' => (int)$z['besuch'] === 0 ? $this->passende($z) : []];
    }

    /** Berichte eines Besuchs. @return list<array> */
    public function zumBesuch(int $besuch): array { return array_map($this->lesen(...), $this->alle("SELECT * FROM berichte WHERE besuch = CAST(? AS INTEGER) AND wirkung = 1 AND stand <> 'leer' ORDER BY id", [$besuch])); }

    /** Noch nicht übernommen, älteste zuerst; „ohne Besuch“ steht dabei. @return list<array> */
    public function offene(): array { return array_map($this->lesen(...), $this->alle("SELECT * FROM berichte WHERE stand = 'offen' AND wirkung = 1 ORDER BY besuch > 0, angekommen, id LIMIT 100")); }

    /** Offene Wünsche für die Anmeldung. @return list<array> */
    public function wunschliste(): array { return array_map($this->lesen(...), $this->alle("SELECT * FROM berichte WHERE wunsch = 'offen' ORDER BY angekommen, id LIMIT 100")); }

    // ---- Ausgabe als Text -----------------------------------------------------------------------------------------------------

    /** Werte in einer Zeile: „RR 135/80 mmHg · Puls 72/min“. */
    public static function werteText(array $m): string {
        $o = [];
        foreach (self::WERTE as $k => [$name, $einheit]) if (isset($m['werte'][$k])) $o[] = $name . ' ' . $m['werte'][$k] . ($k === 'bz' ? ' ' . $m['einheit'] : ($k === 'puls' ? $einheit : ' ' . $einheit));
        return implode(' · ', $o);
    }

    /** @return list<array{0:string, 1:string}> Überschrift und Text */
    public static function teile(array $m): array {
        $o = [];
        foreach (self::TEXTE as $k => $name) if (($m[$k] ?? '') !== '') $o[] = [$name, $m[$k]];
        if (($w = self::werteText($m)) !== '') $o[] = ['Werte' . (($m['wertezeit'] ?? 0) > 0 ? ' ' . date('H:i', $m['wertezeit']) : ''), $w];
        if ($w = self::wuensche($m)) $o[] = ['Für die Anmeldung', implode("\n", $w)];
        if ($m['pruefen'] ?? []) $o[] = ['Bitte prüfen', implode("\n", $m['pruefen'])];
        return $o;
    }

    /** Zum Einfügen in T2med: ohne Name, ohne Wünsche. */
    public static function kopie(array $m): string {
        $o = [];
        foreach (self::teile($m) as [$titel, $text]) if ($titel !== 'Für die Anmeldung' && $titel !== 'Bitte prüfen') $o[] = $titel === 'Notiz' ? $text : $titel . ': ' . $text;
        return implode("\n", $o);
    }
}
