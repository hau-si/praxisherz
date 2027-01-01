<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * Gespräche: je Patient und Tag eine Sitzung mit dem Text des Gesprächs und dem Entwurf für die Akte (beides verschlüsselt). Gespräch und Entwurf
 * zählen ihre Fassungen (g_nr, e_nr): Gespeichert wird nur, was auf dem angezeigten Stand beruht, sonst Konflikt (zwei Fenster).
 */
final class Sitzungen {
    /** So viele Tage vorher weist die Startseite darauf hin, dass offene Entwürfe gelöscht werden. */
    public const TAGE_HINWEIS = 3;
    public const GESPRAECH_MAX = 200000;
    public const ANDERES_FENSTER = 'Nicht gespeichert: Der Text wurde inzwischen an anderer Stelle geändert. Bitte die Seite neu laden; Ihren Text vorher kopieren, wenn Sie ihn behalten wollen.';

    public static function markePflege(): string { return Speicher::$data . '/pflege.an'; }

    public static function anlegen(\PraxisherzModul $k, ?array $patient, string $kontext, string $wer, ?int $jetzt = null): string {
        $jetzt ??= time();
        $id = bin2hex(random_bytes(16));
        $p = $patient === null ? '' : $k->verschluesseln((string)json_encode(array_diff_key($patient, ['kontext' => 1, 'bis' => 1]), JSON_UNESCAPED_UNICODE), 'patient');
        Speicher::pdo()->prepare('INSERT INTO sitzungen (id, probe, kontext, patient, erstellt, erstellt_von, geaendert) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $patient === null ? 1 : 0, $kontext, $p, $jetzt, mb_substr($wer, 0, 80), $jetzt]);
        if (!is_file(self::markePflege())) { @file_put_contents(self::markePflege(), "an\n"); @chmod(self::markePflege(), 0600); }
        return $id;
    }

    /** Noch nicht angelegtes Gespräch für die Seite „neu“: Angelegt wird es erst mit der ersten Aufnahme oder dem ersten Buchstaben. */
    public static function neu(): array {
        return ['id' => '', 'stand' => 'offen', 'probe' => 1, 'kontext' => '', 'patient' => [], 'gespraech' => '', 'g_nr' => 1, 'entwurf' => Entwurf::leer(), 'e_nr' => 1, 'e_stand' => '', 'e_quelle' => '', 'e_fehler' => '', 'hand' => 0,
            'marke' => '', 'fehler' => '', 'einverstanden' => 0, 'erstellt' => time(), 'erstellt_von' => '', 'geaendert' => time(), 'gdt' => '', 'gdt_stand' => '', 'aufnahmen' => [], 'diktate' => [], 'vorschlaege' => [], 'a_stand' => '', 'a_fehler' => ''];
    }

    /**
     * Gespräch einem Patienten zuordnen ($p aus Zuordnung::pruefen) oder den Patienten herausnehmen (null). $vorher = Prüfwert des Patienten, den die Seite
     * gezeigt hat. Der Zugang aus T2med gehört zum bisherigen Patienten und wird vergessen, sonst ginge der Eintrag an dessen Auftrag zurück.
     */
    public static function zuordnen(\PraxisherzModul $k, string $id, ?array $p, string $vorher, ?int $jetzt = null): void {
        Speicher::ganz(static function (\PDO $pdo) use ($k, $id, $p, $vorher, $jetzt): void {
            $s = self::offen(self::eins($k, $id));
            $ist = Zuordnung::marke($s);
            if (Zuordnung::marke(['probe' => $p === null ? 1 : 0, 'patient' => $p ?? []]) === $ist) return;                 // zweiter Klick
            if (!hash_equals($ist, $vorher)) throw new Konflikt(Zuordnung::VERALTET);
            if ((new \PraxisherzMarke((string)$s['marke']))->unklar()) throw new \InvalidArgumentException('Bitte zuerst unten klären, ob der Eintrag in T2med steht.');
            // Neue Marke: Eine Übertragung, die den alten Patienten schon gelesen hat, kann danach nichts mehr anmelden
            $pdo->prepare("UPDATE sitzungen SET probe = ?, patient = ?, kontext = '', marke = ?, fehler = '', geaendert = ? WHERE id = ?")
                ->execute([$p === null ? 1 : 0, $p === null ? '' : $k->verschluesseln((string)json_encode($p, JSON_UNESCAPED_UNICODE), 'patient'), json_encode(['n' => bin2hex(random_bytes(6))]), $jetzt ?? time(), $id]);
            Aufgaben::umhaengen($pdo, $k, $id, $p);
        });
    }

    /** Aufruf aus T2med: offene Sitzung desselben Patienten von heute weiterführen (neuer Zugang zur Akte), sonst eine neue. */
    public static function fuerAufruf(\PraxisherzModul $k, array $patient, string $wer, ?int $jetzt = null): string {
        $jetzt ??= time();
        $s = Speicher::pdo()->prepare("SELECT id, patient, erstellt FROM sitzungen WHERE stand = 'offen' AND probe = 0 AND erstellt > ? ORDER BY erstellt DESC");
        $s->execute([$jetzt - 86400]);
        foreach ($s->fetchAll() as $z) {
            if (doku_uhr((int)$z['erstellt'], 'Y-m-d') !== doku_uhr($jetzt, 'Y-m-d') || !self::gleicherPatient(self::lesbar($k, $z['patient'], 'patient', true), $patient)) continue;
            Speicher::pdo()->prepare("UPDATE sitzungen SET kontext = ? WHERE id = ? AND stand = 'offen'")->execute([$patient['kontext'], $z['id']]);
            return (string)$z['id'];
        }
        return self::anlegen($k, $patient, (string)$patient['kontext'], $wer, $jetzt);
    }

    /** Sicher derselbe: gleiche Patientennummer (sonst gleiche T2med-Kennung) und gleiches Geburtsdatum. Fehlt etwas, dann nicht. */
    public static function gleicherPatient(array $a, array $b): bool {
        $nr = static fn(array $p): string => ltrim((string)($p['nummer'] ?? ''), '0');
        $geb = (string)($a['geburtsdatum'] ?? '');
        if ($geb === '' || $geb !== (string)($b['geburtsdatum'] ?? '')) return false;
        if ($nr($a) !== '' || $nr($b) !== '') return $nr($a) === $nr($b);
        return (string)($a['pid'] ?? '') !== '' && $a['pid'] === ($b['pid'] ?? null);
    }

    private static function lesbar(\PraxisherzModul $k, string $wert, string $zweck, bool $json = false): string|array {
        if ($wert === '') return $json ? [] : '';
        $t = $k->entschluesseln($wert, $zweck);
        return $json ? (array)json_decode($t, true) : $t;
    }

    /** Sitzung entschlüsselt, mit „aufnahmen“; null = gibt es nicht. */
    public static function eins(\PraxisherzModul $k, string $id): ?array {
        if (!preg_match('/^[0-9a-f]{32}$/D', $id)) return null;
        $s = Speicher::pdo()->prepare('SELECT * FROM sitzungen WHERE id = ?');
        $s->execute([$id]);
        $z = $s->fetch();
        if (!$z) return null;
        $z['patient'] = self::lesbar($k, $z['patient'], 'patient', true);
        $z['gespraech'] = self::lesbar($k, $z['gespraech'], 'gespraech');
        $z['entwurf'] = self::lesbar($k, $z['entwurf'], 'entwurf', true) + Entwurf::leer();
        $z['diktate'] = self::lesbar($k, $z['diktate'], 'diktate', true);
        $z['vorschlaege'] = array_values(array_filter(self::lesbar($k, $z['vorschlaege'], 'vorschlaege', true), 'is_string'));
        $a = Speicher::pdo()->prepare('SELECT * FROM aufnahmen WHERE sitzung = ? ORDER BY nr');
        $a->execute([$id]);
        $z['aufnahmen'] = $a->fetchAll();
        return $z;
    }

    /** Läuft eine Aufnahme oder ein Diktat, oder wartet etwas auf die Spracherkennung? Solange geht nichts in die Akte. */
    public static function hoertNoch(array $s): bool { return (bool)array_filter($s['aufnahmen'], static fn(array $a): bool => in_array($a['stand'], ['laeuft', 'wartet'], true)); }

    /** Dasselbe ohne Diktate, die direkt in ein Feld gehen: Solange ist der Text des Gesprächs nicht zu ändern. */
    public static function hoertGespraech(array $s): bool { return self::hoertNoch(['aufnahmen' => array_filter($s['aufnahmen'], static fn(array $a): bool => !Aufnahmen::insFeld($a))]); }

    /** Alles, was gesagt wurde: Gespräch und in Felder Diktiertes (für den Abgleich der Zahlen). */
    public static function gesagt(array $s): string { return $s['gespraech'] . "\n" . implode("\n", array_merge([], ...array_values(array_map(static fn(mixed $l): array => array_values((array)$l), $s['diktate'])))); }

    /** Prüfwert des Gesprächs, aus dem ein Entwurf stammt. */
    public static function quelle(string $gespraech): string { return $gespraech === '' ? '' : substr(hash('sha256', $gespraech), 0, 32); }

    private static function offen(?array $s): array {
        if ($s === null) throw new \InvalidArgumentException('Dieses Gespräch gibt es nicht mehr.');
        if ($s['stand'] !== 'offen') throw new \InvalidArgumentException('Der Eintrag ist schon übertragen und lässt sich hier nicht mehr ändern.');
        if ((new \PraxisherzMarke((string)$s['marke']))->laeuft(time())) throw new \InvalidArgumentException(\PraxisherzMarke::LAEUFT);
        return $s;
    }

    public static function gespraechSpeichern(\PraxisherzModul $k, string $id, string $text, int $nr, ?int $jetzt = null): int {
        $text = Entwurf::sauber($text);
        if (mb_strlen($text) > self::GESPRAECH_MAX) throw new \InvalidArgumentException('Das Gespräch ist zu lang (höchstens ' . self::GESPRAECH_MAX . ' Zeichen).');
        return Speicher::ganz(static function (\PDO $pdo) use ($k, $id, $text, $nr, $jetzt): int {
            $s = self::offen(self::eins($k, $id));
            if ($text === $s['gespraech']) return (int)$s['g_nr'];
            if ((int)$s['g_nr'] !== $nr || self::hoertGespraech($s)) throw new Konflikt(self::ANDERES_FENSTER);
            $pdo->prepare('UPDATE sitzungen SET gespraech = ?, g_nr = g_nr + 1, geaendert = ? WHERE id = ?')->execute([$text === '' ? '' : $k->verschluesseln($text, 'gespraech'), $jetzt ?? time(), $id]);
            return $nr + 1;
        });
    }

    /**
     * Änderung von Hand. Wartet die KI noch auf ihren Entwurf, gilt ab jetzt der eigene Text. $vorher = die Felder, wie die Seite sie vor dem Tippen gezeigt hat:
     * Damit zählt nur, was dort wirklich geändert wurde; ein Diktat, das inzwischen in ein Feld gekommen ist, bleibt.
     */
    public static function entwurfSpeichern(\PraxisherzModul $k, string $id, array $felder, int $nr, ?int $jetzt = null, ?array $vorher = null): int {
        $neu = Entwurf::pruefen($felder);
        return Speicher::ganz(static function (\PDO $pdo) use ($k, $id, $neu, $nr, $jetzt, $vorher): int {
            $s = self::offen(self::eins($k, $id));
            $ist = array_intersect_key($s['entwurf'], $neu);
            if ($neu === $ist) return (int)$s['e_nr'];
            if ((int)$s['e_nr'] !== $nr) {
                if ($vorher === null) throw new Konflikt(self::ANDERES_FENSTER);
                $neu = self::zusammen($neu, Entwurf::pruefen($vorher), $ist, $s['diktate']);
                if ($neu === $ist) return (int)$s['e_nr'];
            }
            // Diktiertes, das jemand geändert oder gelöscht hat, soll ein neuer Entwurf der KI nicht zurückholen
            $d = [];
            foreach ($s['diktate'] as $f => $l) if ($l = array_values(array_filter((array)$l, static fn(string $t): bool => str_contains($neu[$f] ?? '', $t)))) $d[$f] = $l;
            self::entwurfSchreiben($pdo, $k, $id, $neu, ['hand' => Entwurf::istLeer($neu) ? 0 : 1, 'e_stand' => ''] + self::diktateFeld($k, $d), $jetzt ?? time());
            return (int)$s['e_nr'] + 1;
        });
    }

    /** Je Feld: hier geändert, inzwischen anderswo geändert oder nur ein Diktat dazugekommen. Beides geändert ist ein Konflikt. */
    private static function zusammen(array $neu, array $vorher, array $ist, array $diktate): array {
        foreach ($neu as $f => $t) {
            if ($ist[$f] === $vorher[$f] || $ist[$f] === $t) continue;
            if ($t === $vorher[$f]) { $neu[$f] = $ist[$f]; continue; }
            $dazu = '';
            foreach (array_reverse((array)($diktate[$f] ?? [])) as $d) {
                $dazu = self::anfuegen($d, $dazu);
                if ($ist[$f] === self::anfuegen($vorher[$f], $dazu)) { $neu[$f] = self::anfuegen($t, $dazu); continue 2; }
            }
            throw new Konflikt(self::ANDERES_FENSTER);
        }
        return $neu;
    }

    private static function anfuegen(string $a, string $b): string { return trim($a . "\n" . $b); }

    /** @param array<string, list<string>> $d */
    private static function diktateFeld(\PraxisherzModul $k, array $d): array { return ['diktate' => $d ? $k->verschluesseln((string)json_encode($d, JSON_UNESCAPED_UNICODE), 'diktate') : '']; }

    private static function entwurfSchreiben(\PDO $pdo, \PraxisherzModul $k, string $id, array $e, array $mehr, int $jetzt): void {
        $mehr += ['entwurf' => Entwurf::istLeer($e) ? '' : $k->verschluesseln((string)json_encode($e, JSON_UNESCAPED_UNICODE), 'entwurf'), 'geaendert' => $jetzt];
        $pdo->prepare('UPDATE sitzungen SET e_nr = e_nr + 1, ' . implode(', ', array_map(static fn(string $f): string => "$f = ?", array_keys($mehr))) . ' WHERE id = ?')->execute([...array_values($mehr), $id]);
    }

    /**
     * Entwurf bei der KI bestellen. Von selbst ($hand = false) nur, wenn niemand den Entwurf von Hand geändert hat und das Gespräch neu ist;
     * mit Knopf auch über eigenen Text, dafür steht dort eine Rückfrage. false = nichts zu tun.
     */
    public static function entwurfBestellen(\PraxisherzModul $k, string $id, bool $hand, ?int $nr = null, ?int $jetzt = null): bool {
        return Speicher::ganz(static function (\PDO $pdo) use ($k, $id, $hand, $nr, $jetzt): bool {
            $s = self::eins($k, $id);
            if ($hand) self::offen($s);
            if (!$s || $s['stand'] !== 'offen') return false;
            if (trim($s['gespraech']) === '' || self::hoertGespraech($s)) { if ($hand) throw new \InvalidArgumentException('Es gibt noch keinen fertigen Text des Gesprächs.'); return false; }
            if ($hand && $nr !== null && (int)$s['e_nr'] !== $nr) throw new Konflikt(self::ANDERES_FENSTER);
            if (!$hand && ((int)$s['hand'] === 1 || $s['e_quelle'] === self::quelle($s['gespraech']))) return false;
            $pdo->prepare("UPDATE sitzungen SET e_stand = 'wartet', e_quelle = ?, e_fehler = '', e_versuche = 0, e_zeit = ?, hand = 0 WHERE id = ?")->execute([self::quelle($s['gespraech']), $jetzt ?? time(), $id]);
            return true;
        });
    }

    /** Antwort der KI übernehmen – nur, wenn noch genau dieser Entwurf erwartet wird. Sonst verfällt sie. */
    public static function entwurfVonKi(\PraxisherzModul $k, string $id, string $quelle, array $e, ?int $jetzt = null): bool {
        return Speicher::ganz(static function (\PDO $pdo) use ($k, $id, $quelle, $e, $jetzt): bool {
            $s = self::eins($k, $id);
            if (!$s || $s['stand'] !== 'offen' || $s['e_stand'] !== 'wartet' || $s['e_quelle'] !== $quelle || (int)$s['hand'] === 1) return false;
            foreach ($s['diktate'] as $f => $l) if (isset($e[$f])) $e[$f] = self::anfuegen($e[$f], implode("\n", (array)$l));          // in ein Feld Diktiertes bleibt stehen
            self::entwurfSchreiben($pdo, $k, $id, $e, ['e_stand' => '', 'e_fehler' => '', 'hand' => 0], $jetzt ?? time());
            return true;
        });
    }

    /** Text einer Aufnahme an das Gespräch bzw. an ihr Feld im Entwurf anhängen und die Aufnahme abschließen (ein Schritt). '' = kein Text erkannt. */
    public static function anhaengen(\PraxisherzModul $k, array $a, string $text, ?int $jetzt = null): bool {
        $text = Entwurf::sauber($a['ziel'] === '' ? $text : (string)preg_replace('/^\h*\[Sprecher \d+\]\h*/mu', '', $text));
        return Speicher::ganz(static function (\PDO $pdo) use ($k, $a, $text, $jetzt): bool {
            $q = $pdo->prepare("UPDATE aufnahmen SET stand = ?, fehler = '' WHERE id = ? AND stand = 'wartet'");
            $q->execute([$text === '' ? 'leer' : 'fertig', $a['id']]);
            if ($q->rowCount() !== 1) return false;
            if ($text === '') return true;
            $s = self::eins($k, (string)$a['sitzung']);
            if (Aufnahmen::insFeld($a)) {
                $f = (string)$a['ziel'];
                $e = array_intersect_key($s['entwurf'], Entwurf::FELDER);
                $e[$f] = self::anfuegen($e[$f], $text);
                $d = $s['diktate'];
                $d[$f][] = $text;
                self::entwurfSchreiben($pdo, $k, (string)$s['id'], $e, self::diktateFeld($k, $d), $jetzt ?? time());
                return true;
            }
            $neu = ltrim($s['gespraech'] . "\n\n--- " . Aufnahmen::name($a, $s['aufnahmen']) . ', ' . doku_uhr((int)$a['beginn'], 'd.m.Y H:i') . " Uhr ---\n" . $text);
            $pdo->prepare('UPDATE sitzungen SET gespraech = ?, g_nr = g_nr + 1, geaendert = ? WHERE id = ?')->execute([$k->verschluesseln($neu, 'gespraech'), $jetzt ?? time(), $s['id']]);
            return true;
        });
    }

    /** So viele Gespräche zeigt die Spalte auf einmal; ältere über „Ältere“. */
    public const LISTE = 200;

    /** Offene Gespräche, neueste zuerst (ohne Text), $ab = so viele überspringen. @return list<array> */
    public static function liste(\PraxisherzModul $k, string $stand = 'offen', int $ab = 0): array {
        $s = Speicher::pdo()->prepare('SELECT id, stand, probe, patient, entwurf != \'\' AS hat_entwurf, gespraech != \'\' AS hat_gespraech, hand, e_stand, marke, fehler, gdt, gdt_stand, erstellt, erstellt_von, geaendert, uebertragen, uebertragen_von FROM sitzungen WHERE stand = ? ORDER BY erstellt DESC LIMIT ' . self::LISTE . ' OFFSET ' . max(0, $ab));
        $s->execute([$stand]);
        return array_map(static function (array $z) use ($k): array {
            try { $z['patient'] = self::lesbar($k, $z['patient'], 'patient', true); } catch (\Throwable) { $z['patient'] = []; }
            return $z;
        }, $s->fetchAll());
    }

    /** Wann das Gespräch nach Frist gelöscht wird; null = nie, oder die Fristen sind gerade nicht bekannt bzw. ruhen. */
    public static function loeschtAm(array $s, \PraxisherzFristen $f): ?int {
        return $s['stand'] === 'uebertragen' ? $f->endet('uebertragen', (int)$s['uebertragen']) : $f->endet('offen', (int)$s['geaendert']);
    }

    /** Wie viele Gespräche unter „Offen“ bzw. „Übertragen“ stehen. */
    public static function anzahl(string $stand): int {
        $s = Speicher::pdo()->prepare('SELECT COUNT(*) FROM sitzungen WHERE stand = ?');
        $s->execute([$stand]);
        return (int)$s->fetchColumn();
    }

    /** Zahlen für Seitenleiste und Startseite (nur Zahlen, ohne Namen). @return array{offen:int,bald:int,gdt:int} */
    public static function zahlen(?int $jetzt = null): array {
        $jetzt ??= time();
        $s = Speicher::pdo()->prepare("SELECT COUNT(*) FILTER (WHERE stand = 'offen' AND (gespraech != '' OR entwurf != '')) AS offen,
            COUNT(*) FILTER (WHERE stand = 'offen' AND (gespraech != '' OR entwurf != '') AND geaendert < CAST(? AS INTEGER)) AS bald, COUNT(*) FILTER (WHERE gdt_stand = 'fehler') AS gdt FROM sitzungen");
        $s->execute([doku_modul()->fristen()->grenze('offen', null, $jetzt + self::TAGE_HINWEIS * 86400) ?? 0]);       // ohne Frist läuft nichts ab
        return array_map('intval', $s->fetch());
    }

    public static function loeschen(\PraxisherzModul $k, string $id): void {
        $s = self::eins($k, $id);
        if (!$s) throw new \InvalidArgumentException('Dieses Gespräch gibt es nicht mehr.');
        if ((new \PraxisherzMarke((string)$s['marke']))->laeuft(time())) throw new \InvalidArgumentException(\PraxisherzMarke::LAEUFT);
        Speicher::pdo()->prepare('DELETE FROM sitzungen WHERE id = ?')->execute([$id]);
        foreach ($s['aufnahmen'] as $a) Aufnahmen::tonWeg($a);
        Ki::weg($k, $s);
    }

    /** Einmal am Tag: Löschfristen anwenden, liegengebliebenen Ton entfernen. @return int Zahl der gelöschten Gespräche */
    public static function aufraeumen(\PraxisherzModul $k, ?int $jetzt = null): int {
        $jetzt ??= time();
        $f = $k->fristen();
        $ids = [];
        foreach (['uebertragen' => "stand = 'uebertragen' AND uebertragen < CAST(? AS INTEGER)", 'offen' => "stand = 'offen' AND geaendert < CAST(? AS INTEGER)",
            'leer' => "stand = 'offen' AND gespraech = '' AND entwurf = '' AND geaendert < CAST(? AS INTEGER) AND NOT EXISTS (SELECT 1 FROM aufnahmen a WHERE a.sitzung = sitzungen.id AND a.stand IN ('laeuft', 'wartet'))"] as $name => $wo) {
            if (($grenze = $f->grenze($name, null, $jetzt)) === null) continue;       // unbegrenzt oder unklar: nichts löschen
            $q = Speicher::pdo()->prepare('SELECT id FROM sitzungen WHERE ' . $wo);
            $q->execute([$grenze]);
            $ids = array_merge($ids, $q->fetchAll(\PDO::FETCH_COLUMN));
        }
        $n = 0;
        foreach (array_unique($ids) as $id) try { self::loeschen($k, (string)$id); $n++; } catch (\InvalidArgumentException) { /* wird gerade übertragen: morgen wieder */ }
        foreach (['starts', 'kontexte'] as $t) Speicher::pdo()->prepare("DELETE FROM $t WHERE bis < ?")->execute([$jetzt]);
        Aufgaben::aufraeumen($jetzt, $f);
        if (!(int)Speicher::pdo()->query('SELECT EXISTS (SELECT 1 FROM sitzungen) OR EXISTS (SELECT 1 FROM aufgaben)')->fetchColumn()) @unlink(self::markePflege());
        return $n;
    }
}
