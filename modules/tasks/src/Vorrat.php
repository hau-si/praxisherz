<?php
declare(strict_types=1);
namespace PraxisherzTasks;

use InvalidArgumentException;

/**
 * Vorrat mit Ablaufdatum je Lagerort (Notfallkoffer, Medikamentenvorrat und eigene Orte), Wahl des Nutzers 02.12.2026: Entwurf A.
 * Eine einstellbare Zeit vor dem Ablauf (Standard 2 Monate, je Artikel änderbar) erscheint die Aufgabe „Nachbestellen“; auf Wunsch
 * (Einstellung) kommt ein verknüpfter Bestellartikel dann von selbst auf die Bestellliste. Keine Patientendaten.
 */
final class Vorrat {
    public const VORLAUF = 2;          // Monate, Vorgabe
    public const MAX_VORLAUF = 24;
    public const MAX_POSITIONEN = 1000;
    public const MAX_ORTE = 20;
    public const ARTEN = ['' => 'ohne Angabe', 'medikament' => 'Medikament', 'medizinprodukt' => 'Medizinprodukt'];
    /** Name, unter dem die Automatik auf der Bestellliste meldet. */
    public const AUTOMATIK = 'Automatisch (Ablaufdatum)';

    private static function pdo(): \PDO { return Speicher::pdo(); }

    // ---- Einstellungen ---------------------------------------------------------------------------------------------

    /** Monate vor dem Ablauf, ab denen nachbestellt werden soll (Standard für alle Artikel ohne eigenen Wert). */
    public static function vorlauf(): int {
        $v = (int)Aufgaben::einstellung('vorrat_vorlauf', (string)self::VORLAUF);
        return $v >= 1 && $v <= self::MAX_VORLAUF ? $v : self::VORLAUF;
    }

    /** Sollen verknüpfte Bestellartikel im Vorlauf von selbst auf die Bestellliste kommen? */
    public static function automatisch(): bool { return Aufgaben::einstellung('vorrat_auto', '0') === '1'; }

    public static function einstellungenSpeichern(mixed $monate, bool $auto): void {
        if (!is_string($monate) || !preg_match('/^\s*[0-9]{1,2}\s*$/D', $monate) || (int)$monate < 1 || (int)$monate > self::MAX_VORLAUF) {
            throw new InvalidArgumentException('Vorlauf: bitte 1 bis ' . self::MAX_VORLAUF . ' Monate.');
        }
        $st = self::pdo()->prepare('INSERT INTO einstellungen (name, wert) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert');
        $st->execute(['vorrat_vorlauf', (string)(int)$monate]);
        $st->execute(['vorrat_auto', $auto ? '1' : '0']);
    }

    // ---- Lagerorte -------------------------------------------------------------------------------------------------

    /** @return list<array> aktive Lagerorte in ihrer Reihenfolge */
    public static function orte(): array {
        return self::pdo()->query('SELECT * FROM lagerorte WHERE aktiv = 1 ORDER BY pos, id')->fetchAll();
    }

    public static function ort(int $id): ?array {
        foreach (self::orte() as $o) if ((int)$o['id'] === $id) return $o;
        return null;
    }

    public static function ortSpeichern(int $id, mixed $name): int {
        $name = Aufgaben::zeile($name, 'Name des Lagerorts', 40);
        $alle = self::orte();
        foreach ($alle as $o) if ((int)$o['id'] !== $id && mb_strtolower($o['name']) === mb_strtolower($name)) throw new InvalidArgumentException('Diesen Lagerort gibt es schon.');
        $p = self::pdo();
        if ($id > 0) {
            if (!self::ort($id)) throw new InvalidArgumentException('Diesen Lagerort gibt es nicht.');
            $p->prepare('UPDATE lagerorte SET name = ? WHERE id = ?')->execute([$name, $id]);
            return $id;
        }
        if (count($alle) >= self::MAX_ORTE) throw new InvalidArgumentException('Höchstens ' . self::MAX_ORTE . ' Lagerorte.');
        $p->prepare('INSERT INTO lagerorte (name, pos) VALUES (?, ?)')->execute([$name, (int)$p->query('SELECT COALESCE(MAX(pos), -1) + 1 FROM lagerorte')->fetchColumn()]);
        return (int)$p->lastInsertId();
    }

    /** Nur leere Lagerorte; die Artikel vorher löschen oder an einen anderen Ort legen. */
    public static function ortLoeschen(int $id): void {
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM vorrat WHERE ort = ? AND aktiv = 1');
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) throw new InvalidArgumentException('An diesem Lagerort liegen noch Artikel. Bitte diese zuerst löschen oder an einen anderen Ort legen.');
        self::pdo()->prepare('UPDATE lagerorte SET aktiv = 0 WHERE id = ?')->execute([$id]);
    }

    // ---- Ablaufdatum -----------------------------------------------------------------------------------------------

    /**
     * Ablaufdatum aus der Eingabe: „2027-01-31“ (Datumsfeld), „31.01.2027“ oder nur der Monat wie auf der Packung („01/2027“, „01.2027“,
     * „2027-01“ = letzter Tag des Monats). Leer = kein Ablauf. Liefert J-M-T oder ''.
     */
    public static function ablauf(mixed $wert, string $feld = 'Ablaufdatum'): string {
        $t = is_string($wert) ? trim($wert) : '';
        if ($t === '') return '';
        $d = null;
        if (preg_match('#^([0-9]{4})-([0-9]{2})-([0-9]{2})$#D', $t, $m)) $d = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('#^([0-9]{1,2})\.([0-9]{1,2})\.([0-9]{4})$#D', $t, $m)) $d = [(int)$m[3], (int)$m[2], (int)$m[1]];
        elseif (preg_match('#^([0-9]{1,2})\s*[/.-]\s*([0-9]{4})$#D', $t, $m)) $d = [(int)$m[2], (int)$m[1], 0];
        elseif (preg_match('#^([0-9]{4})-([0-9]{2})$#D', $t, $m)) $d = [(int)$m[1], (int)$m[2], 0];
        if (!$d || $d[1] < 1 || $d[1] > 12 || $d[0] < 2000 || $d[0] > 2100) throw new InvalidArgumentException($feld . ': bitte ein Datum (31.01.2027) oder den Monat von der Packung (01/2027) angeben.');
        if ($d[2] === 0) $d[2] = (int)date('t', mktime(0, 0, 0, $d[1], 1, $d[0]));
        if (!checkdate($d[1], $d[2], $d[0])) throw new InvalidArgumentException($feld . ': dieses Datum gibt es nicht.');
        return sprintf('%04d-%02d-%02d', $d[0], $d[1], $d[2]);
    }

    /**
     * Zustand einer Position: abgelaufen (err), im Vorlauf (warn) oder in Ordnung. $p braucht ablauf und vorlauf (0 = Standard).
     * Das Ablaufdatum selbst ist der letzte brauchbare Tag. @return array{0:string,1:string} Stufe und Text
     */
    public static function stufe(array $p, ?string $heute = null, ?int $standard = null): array {
        $ablauf = (string)($p['ablauf'] ?? '');
        if ($ablauf === '') return ['ok', 'in Ordnung'];
        $h = new \DateTimeImmutable($heute ?? date('Y-m-d'));
        $a = new \DateTimeImmutable($ablauf);
        $tage = (int)$h->diff($a)->days;
        if ($a < $h) return ['err', 'abgelaufen'];
        $monate = (int)($p['vorlauf'] ?? 0) > 0 ? (int)$p['vorlauf'] : ($standard ?? self::vorlauf());
        if ($h >= $a->modify('-' . $monate . ' months')) return ['warn', $tage === 0 ? 'läuft heute ab' : ($tage === 1 ? 'in 1 Tag' : 'in ' . $tage . ' Tagen')];
        return ['ok', 'in Ordnung'];
    }

    // ---- Positionen ------------------------------------------------------------------------------------------------

    /**
     * @return list<array> aktive Positionen (alle Orte oder einer), nach Ablaufdatum (ohne Ablauf zuletzt); mit ort_name, stufe, stufe_text,
     *   artikel_name und artikel_offen (verknüpfter Bestellartikel steht gerade auf der Bestellliste)
     */
    public static function liste(int $ort = 0, ?string $heute = null): array {
        $out = self::pdo()->query('SELECT v.*, o.name AS ort_name, COALESCE(a.name, \'\') AS artikel_name, b.id IS NOT NULL AS artikel_offen
            FROM vorrat v JOIN lagerorte o ON o.id = v.ort AND o.aktiv = 1 LEFT JOIN artikel a ON a.id = v.artikel AND a.aktiv = 1 LEFT JOIN bestellungen b ON b.artikel = a.id AND b.bestellt = 0
            WHERE v.aktiv = 1' . ($ort > 0 ? ' AND v.ort = ' . $ort : '') . ' ORDER BY v.ablauf = \'\', v.ablauf, v.name COLLATE NOCASE, v.id')->fetchAll();
        $standard = self::vorlauf();
        foreach ($out as &$p) {
            [$p['stufe'], $p['stufe_text']] = self::stufe($p, $heute, $standard);
            $p['artikel_offen'] = (int)$p['artikel_offen'] === 1;
            if ($p['artikel_name'] === '') $p['artikel'] = 0;
        }
        return $out;
    }

    public static function position(int $id, ?string $heute = null): ?array {
        foreach (self::liste(0, $heute) as $p) if ((int)$p['id'] === $id) return $p;
        return null;
    }

    /** Abgelaufenes und alles im Vorlauf, Dringendes zuerst. @return list<array> */
    public static function faellig(int $ort = 0, ?string $heute = null): array {
        return array_values(array_filter(self::liste($ort, $heute), fn($p) => $p['stufe'] !== 'ok'));
    }

    /**
     * Zahlen für Kacheln und Zähler. „offen“ = es ist etwas zu tun: abgelaufen (bis ersetzt) oder im Vorlauf und noch nicht nachbestellt.
     * @return array{abgelaufen:int,bald:int,ok:int,offen:int,naechster:string}
     */
    public static function zaehlung(int $ort = 0, ?string $heute = null): array {
        $z = ['abgelaufen' => 0, 'bald' => 0, 'ok' => 0, 'offen' => 0, 'naechster' => ''];
        $h = $heute ?? date('Y-m-d');
        foreach (self::liste($ort, $heute) as $p) {
            $z[['err' => 'abgelaufen', 'warn' => 'bald', 'ok' => 'ok'][$p['stufe']]]++;
            if ($p['stufe'] === 'err' || ($p['stufe'] === 'warn' && !self::nachbestellt($p))) $z['offen']++;
            if ($z['naechster'] === '' && $p['ablauf'] !== '' && $p['ablauf'] >= $h) $z['naechster'] = (string)$p['ablauf'];
        }
        return $z;
    }

    /** Ist für diese Position schon nachbestellt (gemerkt oder der verknüpfte Artikel steht auf der Bestellliste)? */
    public static function nachbestellt(array $p): bool { return (int)$p['nachbestellt'] > 0 || !empty($p['artikel_offen']); }

    public static function speichern(int $id, array $in): int {
        $ort = (int)($in['ort'] ?? 0);
        if (!self::ort($ort)) throw new InvalidArgumentException('Bitte einen Lagerort wählen.');
        $art = is_string($in['art'] ?? null) && isset(self::ARTEN[$in['art']]) ? $in['art'] : '';
        $vorlauf = is_string($in['vorlauf'] ?? null) ? trim($in['vorlauf']) : '';
        if ($vorlauf !== '' && (!preg_match('/^[0-9]{1,2}$/D', $vorlauf) || (int)$vorlauf > self::MAX_VORLAUF)) throw new InvalidArgumentException('Vorlauf: bitte 1 bis ' . self::MAX_VORLAUF . ' Monate oder leer lassen (Standard).');
        $artikel = (int)($in['artikel'] ?? 0);
        if ($artikel !== 0 && !Bestellung::einArtikel($artikel)) throw new InvalidArgumentException('Diesen Bestellartikel gibt es nicht.');
        // Gescannter Code der Packung: Kennung merken; Ablaufdatum und Charge daraus, wenn die Felder leer sind.
        $scan = is_string($in['code'] ?? null) && trim($in['code']) !== '' ? Scan::lesen($in['code']) : null;
        if (is_string($in['code'] ?? null) && trim($in['code']) !== '' && (!$scan || $scan['artikel'] > 0)) throw new InvalidArgumentException('Code der Packung: nicht lesbar. Bitte noch einmal scannen oder das Feld leeren.');
        if ($scan && $scan['ablauf'] !== '' && trim((string)($in['ablauf'] ?? '')) === '') $in['ablauf'] = $scan['ablauf'];
        if ($scan && $scan['charge'] !== '' && trim((string)($in['charge'] ?? '')) === '') $in['charge'] = mb_substr($scan['charge'], 0, 40);
        $w = [
            'ort' => $ort,
            'code' => $scan['schluessel'] ?? '',
            'name' => Aufgaben::zeile($in['name'] ?? '', 'Name des Artikels', 100),
            'fach' => Aufgaben::zeile($in['fach'] ?? '', 'Fach', 60, false),
            'art' => $art,
            'ssb' => in_array($in['ssb'] ?? '', ['1', 1, true, 'on'], true) ? 1 : 0,
            'menge' => Aufgaben::zeile($in['menge'] ?? '', 'Menge', 30, false),
            'charge' => Aufgaben::zeile($in['charge'] ?? '', 'Charge', 40, false),
            'ablauf' => self::ablauf($in['ablauf'] ?? ''),
            'vorlauf' => (int)$vorlauf,
            'artikel' => $artikel,
            'notiz' => Aufgaben::zeile($in['notiz'] ?? '', 'Notiz', 300, false),
        ];
        // Ohne gescannte Packung: Kennung des Bestellartikels (dann kennt auch der nächste Scan derselben Packung den Artikel)
        if ($w['code'] === '' && $artikel > 0 && $id === 0) $w['code'] = (string)(Bestellung::einArtikel($artikel)['code'] ?? '');
        if ($artikel > 0) Bestellung::codeErgaenzen($artikel, $w['code']);
        $p = self::pdo();
        if ($id > 0) {
            $alt = self::position($id);
            if (!$alt) throw new InvalidArgumentException('Diesen Artikel gibt es nicht mehr.');
            // Neues Ablaufdatum = neue Ware: „nachbestellt“ gilt dafür nicht mehr.
            if ((string)$alt['ablauf'] !== $w['ablauf']) $w += ['nachbestellt' => 0, 'nachbestellt_name' => '', 'auto' => 0];
            $p->prepare('UPDATE vorrat SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($w))) . ' WHERE id = ?')->execute([...array_values($w), $id]);
            self::merken($w);
            return $id;
        }
        if ((int)$p->query('SELECT COUNT(*) FROM vorrat WHERE aktiv = 1')->fetchColumn() >= self::MAX_POSITIONEN) throw new InvalidArgumentException('Es sind schon ' . self::MAX_POSITIONEN . ' Artikel im Vorrat.');
        $p->prepare('INSERT INTO vorrat (' . implode(', ', array_keys($w)) . ') VALUES (' . implode(', ', array_fill(0, count($w), '?')) . ')')->execute(array_values($w));
        $neu = (int)$p->lastInsertId();
        self::merken($w);
        return $neu;
    }

    // ---- Scannen ---------------------------------------------------------------------------------------------------

    /**
     * Code einer Packung für das Formular „Artikel hinzufügen“ lesen (schreibt nichts).
     * @return array{ok: bool, text: string, schluessel?: string, ablauf?: string, charge?: string, unsicher?: bool, anderer?: string}
     */
    public static function packungLesen(mixed $roh, int $artikel = 0): array {
        $s = Scan::lesen($roh);
        if (!$s) return ['ok' => false, 'text' => 'Der Code war nicht lesbar. Bitte noch einmal scannen oder Ablaufdatum und Charge von Hand eintragen.'];
        if ($s['artikel'] > 0) return ['ok' => false, 'text' => 'Das ist das QR-Etikett eines Bestellartikels. Hier bitte den Code auf der Packung scannen.'];
        $teile = [Scan::inWorten($s['schluessel'])];
        if ($s['ablauf'] !== '') $teile[] = 'Ablauf ' . date('d.m.Y', (int)strtotime($s['ablauf']));
        if ($s['charge'] !== '') $teile[] = 'Charge ' . mb_substr($s['charge'], 0, 40);
        $text = implode(' · ', $teile) . ($s['ablauf'] === '' ? ' – dieser Code enthält kein Ablaufdatum, bitte von Hand eintragen' : ' übernommen')
            . ($s['unsicher'] ? '. Der Scanner hat kein Trennzeichen mitgeschickt – bitte Charge und Ablaufdatum mit der Packung vergleichen' : '') . '.';
        // Gehört der Code schon zu einem anderen Bestellartikel? Dann lieber nachfragen als still falsch verknüpfen.
        $anderer = Bestellung::zumCode($s['schluessel']);
        return ['ok' => true, 'text' => $text, 'schluessel' => $s['schluessel'], 'ablauf' => $s['ablauf'], 'charge' => mb_substr($s['charge'], 0, 40), 'unsicher' => $s['unsicher'],
            'anderer' => $anderer && $artikel > 0 && (int)$anderer['id'] !== $artikel ? (string)$anderer['name'] : ''];
    }

    /** Zu einer Kennung merken, was von Hand eingetragen wurde: beim nächsten Scannen derselben Packung ist es vorbelegt. */
    private static function merken(array $w): void {
        if (($w['code'] ?? '') === '') return;
        self::pdo()->prepare('INSERT INTO vorrat_codes (code, name, art, ssb, menge, vorlauf, artikel, fach) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(code) DO UPDATE SET name = excluded.name, art = excluded.art, ssb = excluded.ssb, menge = excluded.menge, vorlauf = excluded.vorlauf, artikel = excluded.artikel, fach = excluded.fach')
            ->execute([$w['code'], $w['name'], $w['art'], $w['ssb'], $w['menge'], $w['vorlauf'], $w['artikel'], $w['fach']]);
    }

    /**
     * Vorbelegung für eine gescannte Packung: das Gemerkte zur Kennung, sonst Name und Verknüpfung eines Bestellartikels mit demselben Code.
     * @return array<string,mixed> Felder wie in der Tabelle vorrat (ohne ort); leer, wenn die Kennung neu ist
     */
    public static function gemerkt(string $schluessel): array {
        $st = self::pdo()->prepare('SELECT name, art, ssb, menge, vorlauf, artikel, fach FROM vorrat_codes WHERE code = ?');
        $st->execute([$schluessel]);
        $g = $st->fetch();
        if ($g) {
            if ((int)$g['artikel'] > 0 && !Bestellung::einArtikel((int)$g['artikel'])) $g['artikel'] = 0;
            return $g;
        }
        $a = Bestellung::zumCode($schluessel);
        return $a ? ['name' => (string)$a['name'], 'artikel' => (int)$a['id'], 'ssb' => (int)$a['ssb']] : [];
    }

    /** Position mit dieser Kennung, die als Nächstes zu ersetzen ist (frühestes Ablaufdatum); zuerst am Lagerort $ort, sonst anderswo. */
    public static function zumCode(string $schluessel, int $ort = 0, ?string $heute = null): ?array {
        if ($schluessel === '') return null;
        $alle = array_values(array_filter(self::liste(0, $heute), fn($p) => (string)$p['code'] === $schluessel));
        foreach ($alle as $p) if ((int)$p['ort'] === $ort) return $p;
        return $alle[0] ?? null;
    }

    public static function loeschen(int $id): void {
        self::pdo()->prepare('UPDATE vorrat SET aktiv = 0 WHERE id = ?')->execute([$id]);
    }

    /**
     * Nachbestellen: Ein verknüpfter Bestellartikel kommt mit seiner Standardmenge auf die Bestellliste (steht er schon dort, bleibt es dabei);
     * ohne Verknüpfung wird nur gemerkt, dass nachbestellt ist. Liefert „liste“ oder „gemerkt“.
     */
    public static function nachbestellen(int $id, array $wer, ?int $zeit = null): string {
        $p = self::position($id);
        if (!$p) throw new InvalidArgumentException('Diesen Artikel gibt es nicht mehr.');
        $zeit ??= time();
        $art = 'gemerkt';
        if ((int)$p['artikel'] > 0) {
            if (!$p['artikel_offen']) Bestellung::melden((int)$p['artikel'], 'melden', null, $wer, $zeit, true);
            $art = 'liste';
        }
        self::pdo()->prepare('UPDATE vorrat SET nachbestellt = ?, nachbestellt_name = ? WHERE id = ?')->execute([$zeit, (string)$wer['name'], $id]);
        return $art;
    }

    /** „Nachbestellt“ zurücknehmen (versehentlich gedrückt); eine Meldung auf der Bestellliste bleibt, sie lässt sich dort entfernen. */
    public static function nachbestelltZurueck(int $id): void {
        self::pdo()->prepare('UPDATE vorrat SET nachbestellt = 0, nachbestellt_name = \'\' WHERE id = ?')->execute([$id]);
    }

    /** Ware ersetzt: neues Ablaufdatum (leer = kein Ablauf), auf Wunsch neue Menge und Charge; „nachbestellt“ ist damit erledigt. */
    public static function ersetzt(int $id, mixed $ablauf, mixed $menge = null, mixed $charge = null, ?string $heute = null): void {
        $p = self::position($id);
        if (!$p) throw new InvalidArgumentException('Diesen Artikel gibt es nicht mehr.');
        $neu = self::ablauf($ablauf, 'Neues Ablaufdatum');
        if ($neu !== '' && $neu < ($heute ?? date('Y-m-d'))) throw new InvalidArgumentException('Das neue Ablaufdatum liegt in der Vergangenheit.');
        $m = is_string($menge) && trim($menge) !== '' ? Aufgaben::zeile($menge, 'Menge', 30, false) : (string)$p['menge'];
        $c = is_string($charge) ? Aufgaben::zeile($charge, 'Charge', 40, false) : (string)$p['charge'];
        self::pdo()->prepare('UPDATE vorrat SET ablauf = ?, menge = ?, charge = ?, nachbestellt = 0, nachbestellt_name = \'\', auto = 0 WHERE id = ?')->execute([$neu, $m, $c, $id]);
    }

    /**
     * Automatik (nur wenn eingeschaltet): Was im Vorlauf oder abgelaufen ist, einen Bestellartikel hat und noch nicht nachbestellt wurde,
     * kommt einmal je Ablaufdatum auf die Bestellliste. Läuft beim Öffnen des Moduls und bei der Abfrage der Hinweise. Liefert die Anzahl.
     */
    public static function automatik(?int $zeit = null, ?string $heute = null): int {
        if (!self::automatisch()) return 0;
        $n = 0;
        foreach (self::faellig(0, $heute) as $p) {
            if ((int)$p['artikel'] === 0 || (int)$p['auto'] === 1 || self::nachbestellt($p)) continue;
            self::pdo()->prepare('UPDATE vorrat SET auto = 1 WHERE id = ?')->execute([(int)$p['id']]);
            try {
                self::nachbestellen((int)$p['id'], ['login' => '', 'name' => self::AUTOMATIK], $zeit);
                $n++;
            } catch (InvalidArgumentException) {
                // Artikel inzwischen gelöscht: bleibt als Aufgabe von Hand.
            }
        }
        return $n;
    }
}
