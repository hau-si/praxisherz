<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Dokumente des Posteingangs: anlegen, Listen, Angaben (Art, Absender, Patient), Vorlage bei Ärztin oder Arzt (Vidieren), Aufgaben,
 * Erledigen, Papierkorb, Aufräumen. Die Aufbereitung steht in Verarbeitung, die Erfassung durch die KI in Ki, T2med in Akte.
 */
final class Dokumente {
    public const QUELLEN = ['fax' => 'Fax', 'scan' => 'Scan', 'upload' => 'Hochgeladen', 'foto' => 'Foto', 'email' => 'E-Mail', 'kim' => 'KIM', 'mail' => 'E-Mail-Nachricht'];
    /** Arten, die die KI unterscheidet (Wunsch des Nutzers: Facharztbrief, Krankenhausbrief, Anfrage vom Pflegeheim, Pflegedienst, Laborbericht, Werbung); alles andere „Sonstiges“. */
    public const ARTEN = ['facharzt' => 'Facharztbrief', 'krankenhaus' => 'Krankenhausbrief', 'pflegeheim' => 'Anfrage Pflegeheim', 'pflegedienst' => 'Pflegedienst', 'labor' => 'Laborbericht', 'anfrage' => 'Anfrage Kasse oder Amt', 'werbung' => 'Werbung', 'sonstiges' => 'Sonstiges'];
    public const OFFEN = ['neu', 'lesen', 'offen', 'vidiert'];
    public const MAX_PDF = 30 * 1024 * 1024;
    public const AUFGABE_MAX = 200;
    private const ZUSATZ = ' – ';          // zwischen Aufgabe und getipptem Text
    public const BETREFF_MAX = 120;

    public static function eins(int $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM dokumente WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    public static function pfad(array $d): string { return Speicher::ordner('dateien') . '/' . $d['datei']; }

    /** Neues Dokument aus einer PDF. Dieselbe Datei (gleiche Prüfsumme) kommt nicht doppelt in den Eingang. Liefert die Nummer oder 0 (schon da). */
    public static function anlegen(string $quelle, string $pdf, string $herkunft = '', ?int $zeit = null): int {
        if (!isset(self::QUELLEN[$quelle])) throw new \InvalidArgumentException('Unbekannte Quelle.');
        if (!str_starts_with($pdf, '%PDF-') || strlen($pdf) > self::MAX_PDF) throw new \InvalidArgumentException('Keine PDF-Datei oder zu groß (höchstens 30 MB).');
        $pruef = hash('sha256', $pdf);
        $pdo = Speicher::pdo();
        $s = $pdo->prepare('SELECT id FROM dokumente WHERE pruef = ?');
        $s->execute([$pruef]);
        if ($s->fetchColumn() !== false) return 0;
        $name = date('Ymd-His', $zeit ?? time()) . '-' . bin2hex(random_bytes(6)) . '.pdf';
        $ziel = Speicher::ordner('dateien') . '/' . $name;
        Beilagen::schreiben($ziel, $pdf);
        $herkunft = mb_substr((string)preg_replace('/[\x00-\x1f\x7f]/u', '', $herkunft), 0, 120);
        try {
            $pdo->prepare('INSERT INTO dokumente (quelle, herkunft, eingang, datei, pruef, groesse, geaendert) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$quelle, $herkunft, $zeit ?? time(), $name, $pruef, strlen($pdf), time()]);
        } catch (\Throwable $e) {
            @unlink($ziel);      // ohne Eintrag bliebe die Datei für immer liegen
            throw $e;
        }
        $id = (int)$pdo->lastInsertId();
        self::vermerken($id, '', self::QUELLEN[$quelle] . ' eingegangen');
        return $id;
    }

    /**
     * Dieselbe PDF kam noch einmal (anlegen() lieferte 0): am vorhandenen Dokument vermerken und aus dem Papierkorb zurückholen, sonst bliebe die neue
     * Nachricht unbemerkt. $eigene: Dokumente derselben Nachricht, $vorgabe: was die Nachricht mitbringt (ihr Text kommt dazu). Liefert die Nummer, 0 = gibt es nicht mehr.
     */
    public static function nochmalEingegangen(string $pdf, string $quelle, array $eigene = [], array $vorgabe = []): int {
        $s = Speicher::pdo()->prepare('SELECT id, status, vor_papierkorb, vorgabe FROM dokumente WHERE pruef = ?');
        $s->execute([hash('sha256', $pdf)]);
        $d = $s->fetch(\PDO::FETCH_ASSOC);
        if (!$d) return 0;
        $id = (int)$d['id'];
        if (in_array($id, $eigene, true)) return $id;
        $felder = [];
        if ($d['status'] === 'papierkorb') $felder['status'] = in_array($d['vor_papierkorb'], ['lesen', 'arzt', 'vidiert'], true) ? $d['vor_papierkorb'] : 'offen';
        $alt = json_decode((string)$d['vorgabe'], true);
        $alt = is_array($alt) ? $alt : [];
        $neu = $alt;
        $text = (string)($vorgabe['text'] ?? '');
        if ($text !== '' && !str_contains((string)($alt['text'] ?? ''), $text)) $neu['text'] = mb_substr($text . (isset($alt['text']) ? "\n\nFrühere Nachricht:\n" . $alt['text'] : ''), 0, 60000);
        if ($neu !== $alt) $felder['vorgabe'] = (string)json_encode($neu, JSON_UNESCAPED_UNICODE);
        self::setzen($id, $felder);
        self::vermerken($id, '', 'Noch einmal eingegangen (' . self::QUELLEN[$quelle] . ')' . (isset($felder['status']) ? ', aus dem Papierkorb zurückgeholt' : ''));
        return $id;
    }

    // ---- Akteneintrag und Telefonate (Wunsch des Nutzers 21.12.2026) -----------------------------------------------
    public const AKTE_TEXT_MAX = 4000;
    public const TELEFONATE_MAX = 20;
    public const NOTIZ_MAX = 500;
    /** Schnellnotizen zu einem Telefonat (Knöpfe neben dem Feld). */
    public const NOTIZ_VORSCHLAEGE = ['Nicht erreicht', 'Auf Anrufbeantworter gesprochen', 'Rückruf erbeten', 'Besprochen'];

    /** Text des Akteneintrags von Hand festlegen ('' oder gleich dem Vorschlag = wieder der Vorschlag). */
    public static function akteTextSpeichern(int $id, string $text, string $wer): void {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $text = trim(str_replace("\r\n", "\n", $text));
        if (mb_strlen($text) > self::AKTE_TEXT_MAX) throw new \InvalidArgumentException('Der Text für die Akte ist zu lang (höchstens ' . self::AKTE_TEXT_MAX . ' Zeichen).');
        if ($text === Akte::vorschlag($d)) $text = '';
        if ($text === (string)$d['akte_text']) return;
        self::setzen($id, ['akte_text' => $text]);
        self::vermerken($id, $wer, $text === '' ? 'Text für die Akte: wieder der Vorschlag' : 'Text für die Akte geändert');
    }

    /** @return list<array{zeit:int,wer:string,an:string,notiz:string}> */
    public static function telefonate(array $d): array {
        $l = json_decode((string)($d['telefonate'] ?? ''), true);
        $aus = [];
        foreach (is_array($l) ? $l : [] as $t) if (is_array($t)) $aus[] = ['zeit' => (int)($t['zeit'] ?? 0), 'wer' => (string)($t['wer'] ?? ''), 'an' => (string)($t['an'] ?? ''), 'notiz' => (string)($t['notiz'] ?? '')];
        return $aus;
    }

    /** Zeile eines Telefonats im Akteneintrag. */
    public static function telefonatZeile(array $t): string {
        return 'Telefonat ' . date('d.m.Y H:i', $t['zeit']) . ($t['an'] !== '' ? ' mit ' . $t['an'] : '') . ($t['wer'] !== '' ? ' (' . $t['wer'] . ')' : '') . ($t['notiz'] !== '' ? ': ' . $t['notiz'] : '');
    }

    /** Angerufen (vom PC aus): vermerken, danach steht das Feld für die Notiz bereit. Nie die Telefonnummer speichern. */
    public static function telefonat(int $id, string $an, string $wer, ?int $jetzt = null): void {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $an = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $an)), 0, 80);
        $l = self::telefonate($d);
        $l[] = ['zeit' => $jetzt ?? time(), 'wer' => mb_substr($wer, 0, 80), 'an' => $an, 'notiz' => ''];
        self::setzen($id, ['telefonate' => (string)json_encode(array_slice($l, -self::TELEFONATE_MAX), JSON_UNESCAPED_UNICODE)]);
        self::vermerken($id, $wer, 'Angerufen' . ($an !== '' ? ': ' . $an : ''));
    }

    /** Notiz zum Telefonat Nummer $nr (0 = erstes). Mit eigenem Text für die Akte wird die Zeile dort angehängt. */
    public static function telefonatNotiz(int $id, int $nr, string $notiz, string $wer): void {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $l = self::telefonate($d);
        if (!isset($l[$nr])) throw new \InvalidArgumentException('Telefonat nicht gefunden.');
        $notiz = trim((string)preg_replace('/\s+/u', ' ', $notiz));
        if ($notiz === '') throw new \InvalidArgumentException('Bitte eine Notiz eingeben, z. B. „Nicht erreicht“.');
        if (mb_strlen($notiz) > self::NOTIZ_MAX) throw new \InvalidArgumentException('Die Notiz ist zu lang (höchstens ' . self::NOTIZ_MAX . ' Zeichen).');
        $vorher = $l[$nr]['notiz'];
        $l[$nr]['notiz'] = $notiz;
        $felder = ['telefonate' => (string)json_encode($l, JSON_UNESCAPED_UNICODE)];
        $eigen = (string)$d['akte_text'];
        if ($eigen !== '') {
            $alt = self::telefonatZeile(['notiz' => $vorher] + $l[$nr]);
            $zeile = self::telefonatZeile($l[$nr]);
            $felder['akte_text'] = mb_substr(str_contains($eigen, $alt) ? str_replace($alt, $zeile, $eigen) : $eigen . "\n" . $zeile, 0, self::AKTE_TEXT_MAX);
        }
        self::setzen($id, $felder);
        self::vermerken($id, $wer, 'Notiz zum Telefonat: ' . $notiz);
    }

    public static function vermerken(int $id, string $wer, string $text): void {
        Speicher::pdo()->prepare('INSERT INTO verlauf (dokument, zeit, wer, text) VALUES (?, ?, ?, ?)')->execute([$id, time(), mb_substr($wer, 0, 80), mb_substr($text, 0, 300)]);
    }

    public static function verlauf(int $id): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM verlauf WHERE dokument = ? ORDER BY id');
        $s->execute([$id]);
        return $s->fetchAll();
    }

    /** Einzelne Spalten setzen (nur bekannte Namen). */
    public static function setzen(int $id, array $felder): void {
        if (!$felder) return;
        if (($felder['status'] ?? '') === 'erledigt') Verarbeitung::vorschauWeg((string)$id);      // niemand arbeitet mehr daran
        foreach (array_keys($felder) as $f) if (!preg_match('/^[a-z_]{1,20}$/D', (string)$f)) throw new \LogicException('Spalte.');
        $los = static function (array $felder) use ($id): void {
            $felder['geaendert'] = time();
            Speicher::pdo()->prepare('UPDATE dokumente SET ' . implode(', ', array_map(fn($f) => "$f = ?", array_keys($felder))) . ' WHERE id = ?')->execute([...array_values($felder), $id]);
        };
        if (isset($felder['text']) && !isset($felder['mail'])) Mailarchiv::gesperrt(static fn() => $los(Mailarchiv::textWechselt($id, $felder)));
        else $los($felder);
    }

    // ---- Listen --------------------------------------------------------------------------------------------------
    /**
     * Bereich: offen (alles, was die Anmeldung noch bearbeitet, auch was gerade gelesen wird), arzt (liegt bei Ärztin/Arzt), erledigt, papierkorb, alle;
     * vidieren = was $login vidieren soll (vorgelegt an diese Person oder an alle, dazu Dringendes, das noch niemand ärztlich gesehen hat).
     * Dringendes steht oben, sonst das Neueste zuerst. $suche: jedes Wort muss in Name, Absender, Betreff, Zusammenfassung, Text oder Text der Nachricht vorkommen.
     */
    public static function liste(string $bereich, string $suche = '', string $login = '', int $max = 300, array $filter = [], bool $alt = false): array {
        // Eine Suche oder ein Filter gilt für alle Bereiche außer dem Papierkorb (dort nur, wenn man im Papierkorb sucht).
        if (($suche !== '' || $filter) && in_array($bereich, ['offen', 'spaeter', 'arzt', 'frist', 'erledigt'], true)) $bereich = 'alle';
        [$wo, $werte] = self::bedingung($bereich, $login);
        foreach (array_slice(preg_split('/\s+/u', trim($suche), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $wort) {
            $wo .= " AND (p_nachname || ' ' || p_vorname || ' ' || absender || ' ' || betreff || ' ' || titel_hand || ' ' || zusammenfassung || ' ' || p_nummer || ' ' || text || ' ' || CASE WHEN json_valid(vorgabe) THEN COALESCE(json_extract(vorgabe, '$.text'), '') ELSE '' END) LIKE ? ESCAPE '\\'";
            $werte[] = '%' . addcslashes(mb_substr($wort, 0, 60), '%_\\') . '%';
        }
        if (isset(self::ARTEN[$filter['art'] ?? ''])) { $wo .= ' AND art = ?'; $werte[] = $filter['art']; }
        if (isset(self::QUELLEN[$filter['quelle'] ?? ''])) { $wo .= ' AND quelle = ?'; $werte[] = $filter['quelle']; }
        if ((int)($filter['tage'] ?? 0) > 0) { $wo .= ' AND eingang > ?'; $werte[] = time() - (int)$filter['tage'] * 86400; }
        $oben = $bereich === 'vidieren' ? 'dringend = 1' : "dringend = 1 AND status != 'erledigt'";
        // Unter „Offen“ danach, was mit einem Auftrag von der Ärztin, dem Arzt zurück ist
        $ordnung = in_array($bereich, ['erledigt', 'papierkorb'], true) ? 'geaendert DESC' : (['spaeter' => 'wieder, eingang DESC', 'frist' => Frist::ORDNUNG][$bereich] ?? null) ?? "CASE WHEN " . Uebergabe::sql() . " THEN 3 WHEN ($oben) OR (fehler != '' AND status IN ('offen','vidiert')) OR (wieder != '' AND wieder <= '" . date('Y-m-d') . "' AND status IN ('offen','vidiert')) OR " . Frist::nahSql() . ' THEN 0'
            . ($bereich === 'offen' ? ' WHEN ' . self::vomArztSql() . ' THEN 1' : '') . ' ELSE 2 END, eingang DESC';
        // „Älteste zuerst“ (Wunsch des Nutzers 21.12.2026): Dringendes und fällige Wiedervorlagen bleiben oben, sonst umgekehrte Zeit
        if ($alt && $bereich !== 'frist') $ordnung = str_replace(['eingang DESC', 'geaendert DESC'], ['eingang ASC', 'geaendert ASC'], $ordnung);
        $s = Speicher::pdo()->prepare('SELECT ' . self::spalten() . ', ' . self::vomArztSql() . ' AS vom_arzt, ' . Uebergabe::sql() . " AS unterwegs,
            EXISTS (SELECT 1 FROM kim_antworten k WHERE k.dokument = dokumente.id AND k.stand IN ('fehler', 'zurueck', 'ungeklaert'))
            OR EXISTS (SELECT 1 FROM mail_antworten m WHERE m.dokument = dokumente.id AND m.stand IN ('fehler', 'unklar')) AS kim_fehler FROM dokumente WHERE $wo ORDER BY $ordnung, id " . ($alt ? 'ASC' : 'DESC') . " LIMIT " . max(1, min(1000, $max)));
        $s->execute($werte);
        return $s->fetchAll();
    }

    /** Von Ärztin oder Arzt zurück und mit Auftrag: ein Vermerk oder eine beim Vidieren gegebene, noch offene Aufgabe. */
    private static function vomArztSql(): string {
        return "(vidiert_zeit > 0 AND status IN ('offen','vidiert') AND (vidiert_notiz != '' OR EXISTS (SELECT 1 FROM aufgaben a WHERE a.dokument = dokumente.id AND a.erledigt = 0 AND a.erstellt >= dokumente.vidiert_zeit AND a.von = dokumente.vidiert_name)))";
    }

    /** Texte der Aufgaben je Dokument, die beim Vidieren entstanden und noch offen sind (Liste „Vom Arzt zurück“). @return array<int,list<string>> */
    public static function auftraege(): array {
        $o = [];
        foreach (Speicher::pdo()->query("SELECT a.dokument, a.text FROM aufgaben a JOIN dokumente d ON d.id = a.dokument WHERE a.erledigt = 0 AND d.vidiert_zeit > 0 AND d.status IN ('offen','vidiert') AND a.erstellt >= d.vidiert_zeit AND a.von = d.vidiert_name ORDER BY a.id") as $a) $o[(int)$a['dokument']][] = (string)$a['text'];
        return $o;
    }

    /** Wartet ein vorgelegtes Dokument seit mehr als einem Praxistag bei Ärztin oder Arzt? */
    public static function wartetBeimArzt(array $d, ?string $heute = null): bool {
        return $d['status'] === 'arzt' && (int)$d['arzt_zeit'] > 0 && Praxistage::seit(date('Y-m-d', (int)$d['arzt_zeit']), $heute) >= 1;
    }

    /**
     * Spalten für Listen, ohne den erkannten Text (bis 200 000 Zeichen je Dokument) und ohne $ohne; aus dem Schema abgeleitet, damit eine neue Spalte
     * von selbst dabei ist. Den Text holt eins().
     */
    public static function spalten(array $ohne = ['mail']): string {
        static $alle = [];
        $alle[Speicher::$data] ??= array_column(Speicher::pdo()->query('PRAGMA table_info(dokumente)')->fetchAll(), 'name');
        return implode(', ', array_diff($alle[Speicher::$data], ['text'], $ohne));
    }

    /** Bedingung eines Bereichs, gemeinsam für Liste und Zähler. @return array{string,list<string>} */
    private static function bedingung(string $bereich, string $login): array {
        return match ($bereich) {
            // E-Mails des Archivs (mail_ordner > 0) stehen unter „E-Mails“, nicht im Posteingang – außer in der Suche, „Beim Arzt“ und „Zu vidieren“
            'offen' => ["mail_ordner = 0 AND status IN ('neu','lesen','offen','vidiert') AND (wieder = '' OR wieder <= ? OR fehler != '')", [date('Y-m-d')]],     // kam es nicht in T2med an, auch vor der Wiedervorlage
            'spaeter' => ["mail_ordner = 0 AND status IN ('offen','vidiert') AND wieder > ? AND fehler = ''", [date('Y-m-d')]],
            'arzt' => ["status = 'arzt'", []],
            'frist' => [Frist::sql(), []],
            'erledigt' => ["mail_ordner = 0 AND status = 'erledigt'", []],
            'papierkorb' => ["mail_ordner = 0 AND status = 'papierkorb'", []],
            'vidieren' => ["((status = 'arzt' AND (arzt = ? OR arzt = ''" . self::vertretene($login) . ")) OR (" . self::dringendSql() . " AND ? = '1'))", [$login, Speicher::wert('dringend_arzt')]],
            default => ["status != 'papierkorb'", []],
        };
    }

    /** SQL-Zusatz für „Zu vidieren“: Dokumente abwesender Ärztinnen und Ärzte, die $login heute vertritt (Anmeldenamen geprüft, daher direkt im Text). */
    private static function vertretene(string $login): string {
        $o = '';
        foreach (Vertretung::fuer($login) as $arzt) if (preg_match('/^[A-Za-z0-9._@-]{1,64}$/D', $arzt)) $o .= " OR arzt = '" . $arzt . "'";
        return $o;
    }

    /** Anzahl je Bereich (für Reiter und Knöpfe). */
    public static function zahlen(string $login): array {
        $pdo = Speicher::pdo();
        $z = ['offen' => 0, 'spaeter' => 0, 'arzt' => 0, 'erledigt' => 0, 'papierkorb' => 0, 'dringend' => 0];
        $s = $pdo->prepare("SELECT status, (status IN ('offen','vidiert') AND wieder > ? AND fehler = '') AS s, COUNT(*) n, SUM(dringend) d FROM dokumente WHERE mail_ordner = 0 OR status = 'arzt' GROUP BY status, s");
        $s->execute([date('Y-m-d')]);
        foreach ($s->fetchAll() as $r) {
            $b = (int)$r['s'] ? 'spaeter' : (in_array($r['status'], self::OFFEN, true) ? 'offen' : $r['status']);
            if (isset($z[$b])) $z[$b] += (int)$r['n'];
            if ($b === 'offen') $z['dringend'] += (int)$r['d'];
        }
        [$wo, $werte] = self::bedingung('vidieren', $login);
        $s = $pdo->prepare("SELECT COUNT(*) FROM dokumente WHERE $wo");
        $s->execute($werte);
        $z['vidieren'] = (int)$s->fetchColumn();
        $z['frist'] = (int)$pdo->query('SELECT COUNT(*) FROM dokumente WHERE ' . Frist::sql())->fetchColumn();
        return $z;
    }

    /** Kurzer Stand für die Abfrage im Hintergrund: ändert sich, sobald etwas ankommt oder sich ändert. */
    public static function stand(): string {
        $r = Speicher::pdo()->query('SELECT COUNT(*) n, COALESCE(MAX(geaendert), 0) g FROM dokumente')->fetch();
        return $r['n'] . '-' . $r['g'];
    }

    // ---- Angaben -------------------------------------------------------------------------------------------------
    public static function datum(string $roh): string {
        $roh = trim($roh);
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $roh, $m)) $roh = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $roh, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 1900 || $roh > date('Y-m-d', time() + 86400)) return '';
        return $roh;
    }

    public static function datumText(string $iso): string { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m) ? "$m[3].$m[2].$m[1]" : ''; }

    public static function zeile(mixed $v, int $max): string {
        return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1f\x7f]/u', ' ', is_scalar($v) ? (string)$v : ''))), 0, $max);
    }

    /** Art, Absender, Datum, Betreff, Zusammenfassung, dringend prüfen (Formular der Anmeldung und Antwort der KI). */
    public static function angaben(array $p): array {
        $art = (string)($p['art'] ?? '');
        $text = trim(mb_substr((string)preg_replace('/[\x00-\x08\x0b-\x1f\x7f]/u', '', str_replace("\r", '', is_scalar($p['zusammenfassung'] ?? null) ? (string)$p['zusammenfassung'] : '')), 0, self::ZUS_MAX));
        $dringend = in_array($p['dringend'] ?? false, [true, 1, '1', 'true', 'ja'], true);
        return ['art' => isset(self::ARTEN[$art]) ? $art : 'sonstiges', 'absender' => self::zeile($p['absender'] ?? '', 120), 'kurz' => self::zeile($p['kurz'] ?? '', 40), 'datum' => self::datum(self::zeile($p['datum'] ?? '', 10)),
            'betreff' => self::zeile($p['betreff'] ?? '', self::BETREFF_MAX), 'zusammenfassung' => $text, 'dringend' => $dringend ? 1 : 0, 'dringend_grund' => $dringend ? self::zeile($p['dringend_grund'] ?? '', 160) : ''];
    }

    public static function angabenSpeichern(int $id, array $p, string $wer): void {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $a = self::angaben($p);
        if (!isset($p['zusammenfassung'])) unset($a['zusammenfassung']);          // wird an Ort und Stelle geändert (zusammenfassungSpeichern)
        // Was die Anmeldung selbst bestätigt hat, gilt nicht mehr als unsichere Angabe der KI.
        $kern = self::kern($d);
        if ($kern['sicher']['absender'] !== '' || $kern['sicher']['datum'] !== '') {
            $kern['sicher']['absender'] = $kern['sicher']['datum'] = '';
            $a['kern'] = (string)json_encode($kern, JSON_UNESCAPED_UNICODE);
        }
        Ki::vorHand($d);
        self::setzen($id, $a);
        Wissen::lernen($d, $a);
        Frist::nachArt($id);
        if ((int)$d['dringend'] !== $a['dringend']) self::vermerken($id, $wer, $a['dringend'] ? 'Als dringend markiert' : 'Nicht mehr dringend');
        else self::vermerken($id, $wer, 'Angaben geändert');
    }

    /**
     * Patient von Hand eintragen oder ändern (danach neu in T2med suchen). quelle = telefonbuch: im Telefonbuch des Moduls Telefon gewählt
     * (mit Patientennummer; die Suche in T2med nimmt dann nur den Treffer mit dieser Nummer).
     */
    public static function patientSpeichern(int $id, array $p, string $wer): void {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $nach = self::zeile($p['nachname'] ?? '', 80);
        $vor = self::zeile($p['vorname'] ?? '', 80);
        $geb = trim((string)($p['geburtsdatum'] ?? ''));
        $nummer = ltrim(trim((string)($p['nummer'] ?? '')), '0');
        if ($geb !== '' && self::datum($geb) === '') throw new \InvalidArgumentException('Geburtsdatum bitte als TT.MM.JJJJ eingeben.');
        if ($nummer !== '' && !preg_match('/^[1-9][0-9]{0,11}$/D', $nummer)) throw new \InvalidArgumentException('Die Patientennummer besteht nur aus Ziffern.');
        $leer = $nach === '' && $vor === '' && $geb === '' && $nummer === '';
        $buch = !$leer && ($p['quelle'] ?? '') === 'telefonbuch' && $nummer !== '';
        Ki::vorHand($d);
        self::setzen($id, ['p_nachname' => $nach, 'p_vorname' => $vor, 'p_geb' => self::datum($geb), 'p_nummer' => $nummer, 'p_pid' => '', 'p_stand' => $leer ? '' : ($buch ? 'telefonbuch' : 'hand'), 'p_treffer' => '']);
        self::vermerken($id, $wer, $leer ? 'Patient entfernt' : ($buch ? 'Patient aus dem Verzeichnis gewählt' : 'Patient von Hand eingetragen'));
        if (!$leer && !$buch && $nummer === '') Telefonbuch::ergaenzen($id);
        // von Hand mit Patientennummer: fehlt er im Verzeichnis, gleich übernehmen
        elseif (!$leer && !$buch) \PraxisherzPatienten::neu(['nummer' => $nummer, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => self::datum($geb)], $wer, true);
        Geschwister::gewaehlt($d, $id, $wer);      // mehrere Anhänge einer Nachricht: einmal zuordnen genügt
    }

    public static function patientName(array $d): string { return trim($d['p_nachname'] . ($d['p_vorname'] !== '' ? ', ' . $d['p_vorname'] : '')); }

    /**
     * Einheitlicher Titel für Liste und Akte. Mit Benennungsregeln (Einstellungen → Benennung) nach dem Muster der Praxis, z. B.
     * „FA Neurologie: Kontrolle Epilepsie“; ohne sie „Krankenhausbrief Klinikum Beispielstadt 08.12.2026“.
     */
    public static function titel(array $d): string {
        return trim((string)($d['titel_hand'] ?? '')) !== '' ? (string)$d['titel_hand'] : self::titelVorschlag($d);
    }

    public const TITEL_MAX = 150;

    /** Titel von Hand setzen ('' oder gleich dem Vorschlag = wieder der Vorschlag). Regeln, KI und Benennung ändern ihn danach nicht mehr. */
    public static function titelSpeichern(int $id, string $titel, string $wer): void {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if ($d['quelle'] === 'mail') throw new \InvalidArgumentException('Der Titel einer E-Mail ist ihr Betreff.');
        if (in_array($d['status'], ['neu', 'papierkorb'], true)) throw new \InvalidArgumentException('Der Titel lässt sich gerade nicht ändern.');
        $titel = self::zeile($titel, self::TITEL_MAX);
        if ($titel === self::titelVorschlag($d)) $titel = '';
        if ($titel === (string)$d['titel_hand']) return;
        self::setzen($id, ['titel_hand' => $titel]);
        self::vermerken($id, $wer, $titel === '' ? 'Titel: wieder der Vorschlag' : 'Titel geändert');
    }

    public const ZUS_MAX = 1500;

    /**
     * Zusammenfassung direkt am Dokument geändert. Der Text der KI bleibt in zus_ki, zus_von nennt, wer zuletzt geändert hat; steht wieder genau der
     * Text der KI da, gilt er auch wieder als ihrer. $text null = Text der KI wiederherstellen.
     */
    public static function zusammenfassungSpeichern(int $id, ?string $text, string $wer): void {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if (in_array($d['status'], ['neu', 'papierkorb'], true)) throw new \InvalidArgumentException('Die Zusammenfassung lässt sich gerade nicht ändern.');
        $alt = (string)$d['zusammenfassung'];
        $ki = $d['zus_von'] === '' && $d['ki_stand'] === 'ok' ? $alt : (string)$d['zus_ki'];
        if ($text === null && $ki === '') throw new \InvalidArgumentException('Es gibt keinen Text der KI zu diesem Dokument.');
        $neu = $text === null ? $ki : self::angaben(['zusammenfassung' => $text])['zusammenfassung'];
        if ($neu === $alt) return;
        Ki::vorHand($d);
        $wiederKi = $ki !== '' && $neu === $ki;
        self::setzen($id, ['zusammenfassung' => $neu, 'zus_ki' => $wiederKi ? '' : $ki, 'zus_von' => $wiederKi ? '' : mb_substr($wer !== '' ? $wer : 'Praxis', 0, 80)]);
        $vermerk = $wiederKi ? 'Zusammenfassung: wieder der Text der KI' : 'Zusammenfassung geändert';
        // Mehrmals nacheinander nachgebessert ist eine Änderung, keine zehn
        $l = self::verlauf($id);
        $letzter = end($l);
        if (!$letzter || $letzter['text'] !== $vermerk || $letzter['wer'] !== mb_substr($wer, 0, 80) || (int)$letzter['zeit'] < time() - 900) self::vermerken($id, $wer, $vermerk);
    }

    /** Einträge ohne Person: Dienste und Automatik, die sich mit einem Namen vermerken. */
    public const OHNE_PERSON = ['', 'KI', 'Regel', 'Telefon'];

    /** Was Menschen mit dem Dokument gemacht haben, das Neueste zuerst: ohne Eingang, KI, Suche in T2med und (wenn die Telefonate eigens dastehen) ohne diese. */
    public static function bearbeitung(array $d): array {
        $ohne = 'Patient in T2med gesucht|Für T2med übernommen|Hochgeladen|Fotografiert|Neu lesen lassen' . (self::telefonate($d) ? '|Angerufen|Notiz zum Telefonat' : '');
        return array_reverse(array_values(array_filter(self::verlauf((int)$d['id']), static fn(array $v): bool => !in_array($v['wer'], self::OHNE_PERSON, true) && !preg_match('/^(' . $ohne . ')/u', (string)$v['text']))));
    }

    /** Titel ohne Eingriff von Hand. */
    public static function titelVorschlag(array $d): string {
        if (($d['quelle'] ?? '') === 'mail') return mb_substr('E-Mail: ' . ($d['betreff'] !== '' ? $d['betreff'] : 'ohne Betreff') . ($d['absender'] !== '' ? ' (' . $d['absender'] . ')' : ''), 0, 120);
        $regeln = Benennung::laden();
        if ($regeln['an'] && ($d['art'] !== '' || $d['betreff'] !== '' || $d['absender'] !== '')) return Benennung::name($d, $regeln);
        $art = self::ARTEN[$d['art']] ?? '';
        $datum = self::datumText($d['datum'] !== '' ? $d['datum'] : date('Y-m-d', (int)$d['eingang']));
        $t = trim(($art !== '' && $d['art'] !== 'sonstiges' ? $art : ($d['betreff'] !== '' ? $d['betreff'] : 'Dokument')) . ' ' . $d['absender']);
        return mb_substr($t, 0, 100) . ' ' . $datum;
    }

    /** Einheitlicher Dateiname: Datum_Art_Absender_Nachname.pdf (nur einfache Zeichen). */
    public static function dateiname(array $d): string {
        $teil = static function (string $s, int $max): string {
            $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss']);
            return mb_substr(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'), 0, $max);
        };
        $teile = array_filter([$d['datum'] !== '' ? $d['datum'] : date('Y-m-d', (int)$d['eingang']), $teil(self::ARTEN[$d['art']] ?? 'Dokument', 30), $teil($d['absender'], 40), $teil($d['p_nachname'], 30)], fn($x) => $x !== '');
        return implode('_', $teile) . '.pdf';
    }

    // ---- Vorlage bei Ärztin oder Arzt, Vidieren ------------------------------------------------------------------
    /** Personen, die vidieren dürfen (Recht „vidieren“ oder Admin), aus der Personenliste der Basis. */
    public static function aerzte(array $personen): array {
        return array_values(array_filter($personen, fn($p) => $p['admin'] || in_array('vidieren', $p['rechte'], true)));
    }

    /** An eine Ärztin, einen Arzt (oder mit '' an alle mit dem Recht) zur Ansicht schicken. */
    public static function anArzt(int $id, string $arzt, string $frage, array $wer, array $personen): void {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if (!in_array($d['status'], ['offen', 'vidiert', 'arzt'], true)) throw new \InvalidArgumentException('Dieses Dokument lässt sich gerade nicht vorlegen.');
        $name = '';
        if ($arzt !== '') {
            foreach (self::aerzte($personen) as $p) if ($p['login'] === $arzt) $name = $p['name'];
            if ($name === '') throw new \InvalidArgumentException('Diese Person darf nicht vidieren.');
        }
        self::setzen($id, ['status' => 'arzt', 'arzt' => $arzt, 'arzt_name' => $name, 'arzt_von' => mb_substr($wer['name'], 0, 80), 'arzt_frage' => self::zeile($frage, 300), 'arzt_zeit' => time(),
            'vidiert_von' => '', 'vidiert_name' => '', 'vidiert_zeit' => 0, 'vidiert_notiz' => '']);
        self::vermerken($id, $wer['name'], 'Vorgelegt: ' . ($name !== '' ? $name : 'alle Ärztinnen und Ärzte') . ($frage !== '' ? ' – „' . self::zeile($frage, 200) . '“' : ''));
    }

    /**
     * Dringend und noch von keiner Ärztin, keinem Arzt gesehen (Entscheidung des Nutzers 21.12.2026): bleibt unter „Zu vidieren“, auch wenn die Anmeldung
     * das Dokument schon abgelegt oder erledigt hat (erledigt ab dem Zeitpunkt dringend_ab, damit beim Update nichts Altes zurückkommt).
     */
    public static function dringendSql(): string {
        return "(dringend = 1 AND vidiert_zeit = 0 AND (status IN ('offen','arzt') OR (status = 'erledigt' AND erledigt >= " . (int)Speicher::wert('dringend_ab', '0') . ')))';
    }

    public static function dringendOffen(array $d): bool {
        return (int)$d['dringend'] === 1 && !(int)$d['vidiert_zeit'] && (in_array($d['status'], ['offen', 'arzt'], true) || ($d['status'] === 'erledigt' && (int)$d['erledigt'] >= (int)Speicher::wert('dringend_ab', '0')
            && Speicher::wert('dringend_arzt') === '1'));
    }

    /** Steht das Dokument als dringend bei allen Ärztinnen und Ärzten unter „Zu vidieren“ (Einstellung), auch wenn es jemandem vorgelegt ist? */
    public static function dringendFuerAlle(array $d): bool { return self::dringendOffen($d) && Speicher::wert('dringend_arzt') === '1'; }

    /**
     * Ärztlich gesehen. Ein vorgelegtes Dokument geht damit zurück an die Anmeldung; ein dringendes, das noch dort liegt, bleibt dort. War es schon
     * erledigt, öffnet ein Vermerk es wieder (sonst erführe die Anmeldung nichts davon). Dringendes darf jede Ärztin, jeder Arzt sehen, auch wenn es
     * jemand anderem vorgelegt ist: ohne Vermerk bleibt es dort liegen, mit Vermerk geht es an die Anmeldung zurück. Eine Aufgabe ($mitAufgabe) wirkt wie ein Vermerk.
     */
    public static function vidieren(int $id, string $notiz, array $wer, bool $mitAufgabe = false): void {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if (!in_array($d['status'], ['arzt', 'offen'], true) && !self::dringendOffen($d)) throw new \InvalidArgumentException($d['vidiert_name'] !== '' ? $d['vidiert_name'] . ' hat dieses Dokument schon gesehen.' : 'Dieses Dokument ist nicht (mehr) zu vidieren.');
        $fremd = $d['status'] === 'arzt' && !Vertretung::sieht($wer['login'], (string)$d['arzt']);
        if ($fremd && !self::dringendFuerAlle($d)) throw new \InvalidArgumentException('Dieses Dokument wurde einer anderen Person vorgelegt.');
        $notiz = self::zeile($notiz, 400);
        $anAnmeldung = $mitAufgabe || $notiz !== '';
        $status = match (true) {
            $d['status'] === 'arzt' => $fremd && !$anAnmeldung ? 'arzt' : 'vidiert',
            $d['status'] === 'erledigt' && $anAnmeldung && !(!$mitAufgabe && (int)$d['abgelegt'] && $notiz === Vidierknoepfe::NUR_ABLEGEN) => 'vidiert',
            default => $d['status'],
        };
        self::setzen($id, ($d['status'] === 'erledigt' && $status === 'vidiert' ? ['erledigt' => 0, 'erledigt_von' => ''] : []) + ['status' => $status, 'vidiert_von' => $wer['login'], 'vidiert_name' => mb_substr($wer['name'], 0, 80), 'vidiert_zeit' => time(),
            'vidiert_notiz' => $notiz]);
        self::vermerken($id, $wer['name'], 'Vidiert' . ($fremd ? ' (dringend, vorgelegt war es ' . $d['arzt_name'] . ')' : ($d['status'] === 'arzt' && $d['arzt'] !== '' && $d['arzt'] !== $wer['login'] ? ' (in Vertretung für ' . $d['arzt_name'] . ')' : ''))
            . ($d['status'] === 'erledigt' && $status === 'vidiert' ? ($mitAufgabe ? ' – mit Aufgabe, deshalb wieder offen' : ' – mit Vermerk, deshalb wieder offen') : '') . ($notiz !== '' ? ': „' . mb_substr($notiz, 0, 180) . '“' : ''));
    }

    /**
     * „Gesehen“ und dabei gleich Aufgaben geben (Entscheidung des Nutzers 21.12.2026): angetippte Punkte aus „Zu tun“ ($punkte = ihre Nummern), auf
     * Wunsch der eigene Vermerk und ein Knopf der Praxis (Vidierknoepfe, $knopf = Kennung; der getippte Vermerk hängt daran). Was es als Aufgabe schon
     * gibt, kommt nicht doppelt. $nachricht: Der Knopf schickt dem Patienten gleich eine Nachricht (Mitteilen::beimVidieren); darf sie nicht hinausgehen, wird
     * daraus die Aufgabe „Patient anrufen“. Liefert die Nummern der neuen Aufgaben.
     * @return list<int>
     */
    public static function vidierenMitAufgaben(int $id, string $notiz, array $punkte, bool $vermerkAlsAufgabe, array $wer, array $personen, string $knopf = '', bool $nachricht = false): array {
        $d = self::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $notiz = self::zeile($notiz, 400);
        $bis = '';
        if ($knopf !== '') {
            $b = Vidierknoepfe::eins($knopf) ?? throw new \InvalidArgumentException('Diesen Knopf gibt es nicht mehr. Bitte noch einmal wählen.');
            $text = Vidierknoepfe::nachricht($b['art']);
            if ($text === '' || !$nachricht) $notiz = ($text !== '' ? 'Patient anrufen: ' . Mitteilen::TEXTE[$text] : $b['text']) . ($notiz !== '' ? self::ZUSATZ . $notiz : '');
            $vermerkAlsAufgabe = $vermerkAlsAufgabe || $b['art'] === 'aufgabe' || ($text !== '' && !$nachricht);
            $bis = Vidierknoepfe::bis($b);
        }
        $texte = [];
        foreach (self::kern($d)['zu_tun'] as $nr => $text) if (in_array((string)$nr, array_map(static fn($p) => is_scalar($p) ? (string)$p : '', $punkte), true)) $texte[$text] = '';
        // Ein Punkt aus dem Brief und ein getippter Text gehören zusammen, wie bei den Knöpfen der Praxis. Zu lang für eine Aufgabe: Der Text bleibt Vermerk am Dokument.
        if (count($texte) === 1 && $notiz !== '' && !$vermerkAlsAufgabe && $knopf === '') {
            $punkt = (string)array_key_first($texte);
            $beides = $punkt . self::ZUSATZ . $notiz;
            if (mb_strlen($beides) <= self::AUFGABE_MAX && !self::aufgabeGibtEs($id, $punkt)) [$notiz, $texte] = [$beides, [$beides => '']];
        }
        if ($vermerkAlsAufgabe) {
            if ($notiz === '') throw new \InvalidArgumentException('Bitte zuerst den Vermerk schreiben, der zur Aufgabe werden soll.');
            if (mb_strlen($notiz) > self::AUFGABE_MAX) throw new \InvalidArgumentException('Für eine Aufgabe ist der Vermerk zu lang (höchstens ' . self::AUFGABE_MAX . ' Zeichen).');
            $texte[$notiz] = $bis;
        }
        self::vidieren($id, $notiz, $wer, $texte !== []);
        $neu = [];
        $offen = array_column(array_filter(self::aufgaben($id), static fn(array $a): bool => !(int)$a['erledigt']), 'text');
        foreach ($texte as $t => $frist) {
            $t = (string)$t;
            if (in_array($t, $offen, true) || ($t !== $notiz && self::aufgabeGibtEs($id, $t))) continue;
            self::aufgabeNeu($id, $t, '', '', $wer, $personen, $frist);
            $s = Speicher::pdo()->prepare('SELECT MAX(id) FROM aufgaben WHERE dokument = ?');
            $s->execute([$id]);
            $neu[] = (int)$s->fetchColumn();
        }
        return $neu;
    }

    /** Vorlage zurückholen (Anmeldung). */
    public static function zurueckholen(int $id, string $wer): void {
        $d = self::eins($id);
        if (!$d || $d['status'] !== 'arzt') throw new \InvalidArgumentException('Dieses Dokument liegt nicht bei Ärztin oder Arzt.');
        self::setzen($id, ['status' => 'offen', 'arzt' => '', 'arzt_name' => '']);
        self::vermerken($id, $wer, 'Vorlage zurückgeholt');
    }

    // ---- Kernaussagen, Wiedervorlage, frühere Dokumente ----------------------------------------------------------
    public const KERN_LISTEN = ['diagnosen' => 'Diagnosen', 'medikation' => 'Medikation', 'zu_tun' => 'Zu tun'];
    public const SICHER = ['hoch', 'mittel', 'niedrig'];
    /** Art einer Zeile der Medikation ('' = ohne Angabe, z. B. aus älteren Erfassungen). */
    public const MED_ARTEN = ['neu' => 'Neu', 'abgesetzt' => 'Abgesetzt', 'geaendert' => 'Dosis geändert'];

    /**
     * Kernaussagen prüfen (Antwort der KI oder gespeicherte Spalte): je Liste höchstens sechs kurze Zeilen, „sicher“ je Angabe hoch|mittel|niedrig
     * oder '', „stellen“ = wörtliche Zitate für die Markierung im Seitenbild.
     * Zeilen der Medikation dürfen Text oder {art, text} sein; „med_art“ nennt je Zeile neu|abgesetzt|geaendert oder ''.
     * @return array{diagnosen:list<string>,medikation:list<string>,med_art:list<string>,zu_tun:list<string>,sicher:array<string,string>,stellen:array<string,string>}
     */
    public static function kernPruefen(mixed $j): array {
        $j = is_array($j) ? $j : [];
        $o = ['diagnosen' => [], 'medikation' => [], 'med_art' => [], 'zu_tun' => [], 'sicher' => ['patient' => '', 'datum' => '', 'absender' => ''], 'stellen' => ['diagnose' => '', 'medikation' => '']];
        foreach (self::KERN_LISTEN as $f => $_) {
            $arten = is_array($j['med_art'] ?? null) ? array_values($j['med_art']) : [];
            foreach (array_slice(is_array($j[$f] ?? null) ? array_values($j[$f]) : [], 0, 6) as $i => $z) {
                $art = $f === 'medikation' ? (is_array($z) ? ($z['art'] ?? '') : ($arten[$i] ?? '')) : '';
                $z = self::zeile(is_array($z) ? ($z['text'] ?? '') : $z, 140);
                if ($z === '') continue;
                $o[$f][] = $z;
                if ($f === 'medikation') $o['med_art'][] = is_string($art) && isset(self::MED_ARTEN[$art]) ? $art : '';
            }
        }
        foreach ($o['sicher'] as $f => $_) if (is_array($j['sicher'] ?? null) && in_array($j['sicher'][$f] ?? '', self::SICHER, true)) $o['sicher'][$f] = $j['sicher'][$f];
        foreach ($o['stellen'] as $f => $_) if (is_array($j['stellen'] ?? null)) $o['stellen'][$f] = self::zeile($j['stellen'][$f] ?? '', 120);
        return $o;
    }

    public static function kern(array $d): array { return self::kernPruefen(json_decode((string)($d['kern'] ?? ''), true)); }

    /** Medikation nach Art geordnet (neu, abgesetzt, Dosis geändert, dann ohne Angabe). @return array<string,list<string>> */
    public static function medikation(array $kern): array {
        $o = [];
        foreach ([...array_keys(self::MED_ARTEN), ''] as $art) foreach ($kern['medikation'] as $i => $z) if (($kern['med_art'][$i] ?? '') === $art) $o[$art][] = $z;
        return $o;
    }

    /** Gibt es zu dem Dokument schon eine Aufgabe mit diesem Text (aus „Zu tun“)? */
    public static function aufgabeGibtEs(int $id, string $text): bool {
        $text = self::zeile($text, self::AUFGABE_MAX);
        $s = Speicher::pdo()->prepare('SELECT 1 FROM aufgaben WHERE dokument = ? AND (text = ? OR substr(text, 1, length(?)) = ?) AND weg = 0');
        $s->execute([$id, $text, $text . self::ZUSATZ, $text . self::ZUSATZ]);      // auch mit angehängtem Text
        return (bool)$s->fetchColumn();
    }

    /** Ist an dem Dokument noch eine Aufgabe offen (auch eine erst später fällige)? */
    public static function aufgabeOffen(int $id): bool {
        $s = Speicher::pdo()->prepare('SELECT 1 FROM aufgaben WHERE dokument = ? AND erledigt = 0');
        $s->execute([$id]);
        return (bool)$s->fetchColumn();
    }

    /** Angaben, bei denen die KI nicht sicher war (patient nur, solange niemand den Patienten bestätigt hat). @return list<string> */
    public static function unsicher(array $d): array {
        $o = [];
        foreach (self::kern($d)['sicher'] as $f => $s) if (in_array($s, ['mittel', 'niedrig'], true) && ($f !== 'patient' || $d['p_stand'] === 'ki')) $o[] = $f;
        return $o;
    }

    /** Auf Wiedervorlage legen: Bis zu dem Tag steht das Dokument unter „Später“, danach wieder oben im Posteingang. */
    public static function wiedervorlage(int $id, string $datum, string $notiz, string $wer, ?string $heute = null): void {
        $d = self::eins($id);
        if (!$d || !in_array($d['status'], ['offen', 'vidiert'], true)) throw new \InvalidArgumentException('Dieses Dokument lässt sich gerade nicht auf Wiedervorlage legen.');
        $heute ??= date('Y-m-d');
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', trim($datum), $m)) $datum = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $datum, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) throw new \InvalidArgumentException('Bitte den Tag der Wiedervorlage wählen.');
        if ($datum <= $heute) throw new \InvalidArgumentException('Die Wiedervorlage muss in der Zukunft liegen.');
        if ($datum > date('Y-m-d', strtotime($heute . ' 12:00:00') + 731 * 86400)) throw new \InvalidArgumentException('Wiedervorlage höchstens zwei Jahre voraus.');
        self::setzen($id, ['wieder' => $datum, 'wieder_notiz' => self::zeile($notiz, 200)]);
        self::vermerken($id, $wer, 'Wiedervorlage am ' . self::datumText($datum));
    }

    public static function wiedervorlageWeg(int $id, string $wer): void {
        $d = self::eins($id);
        if (!$d || $d['wieder'] === '') throw new \InvalidArgumentException('Dieses Dokument liegt nicht auf Wiedervorlage.');
        self::setzen($id, ['wieder' => '', 'wieder_notiz' => '']);
        self::vermerken($id, $wer, 'Wiedervorlage aufgehoben');
    }

    /** Ist die Wiedervorlage fällig (Tag erreicht, Dokument noch offen)? */
    public static function wiederFaellig(array $d, ?string $heute = null): bool {
        return ($d['wieder'] ?? '') !== '' && $d['wieder'] <= ($heute ?? date('Y-m-d')) && in_array($d['status'], ['offen', 'vidiert'], true);
    }

    /**
     * Frühere Dokumente desselben Patienten (gleiche T2med-Kennung, sonst gleiche Patientennummer, sonst Nachname und Geburtsdatum), neueste zuerst.
     * Die vom selben Absender stehen vorn.
     */
    public static function fruehere(array $d, int $max = 6): array {
        // Doppelt gesagt, damit die Verzeichnisse dokumente_pid und dokumente_nummer gelten
        if ($d['p_pid'] !== '') { $wo = "p_pid != '' AND p_pid = ?"; $w = [$d['p_pid']]; }
        elseif ($d['p_nummer'] !== '') { $wo = "ltrim(p_nummer, '0') = ltrim(?, '0') AND p_nummer = ?"; $w = [$d['p_nummer'], $d['p_nummer']]; }
        elseif ($d['p_nachname'] !== '' && $d['p_geb'] !== '') { $wo = 'p_nachname = ? COLLATE NOCASE AND p_geb = ?'; $w = [$d['p_nachname'], $d['p_geb']]; }
        else return [];
        $s = Speicher::pdo()->prepare('SELECT ' . self::spalten() . " FROM dokumente WHERE $wo AND id != ? AND status NOT IN ('papierkorb','neu') ORDER BY (absender != '' AND absender = ?) DESC, eingang DESC LIMIT " . max(1, min(20, $max)));
        $s->execute([...$w, (int)$d['id'], (string)$d['absender']]);
        // Neu vergebene Patientennummer: Dokumente der früheren Person gehören nicht dazu (method_exists: ältere Basis)
        $k = 'Praxisherz\\Core\\Verzeichnis';
        if (class_exists('PraxisherzPatienten')) \PraxisherzPatienten::verzeichnis();      // lädt die Klasse der Basis
        if ($d['p_pid'] !== '' || !method_exists($k, 'anderePerson')) return $s->fetchAll();
        $p = static fn(array $x): array => ['vorname' => (string)$x['p_vorname'], 'nachname' => (string)$x['p_nachname'], 'geburt' => (string)$x['p_geb']];
        return array_values(array_filter($s->fetchAll(), static fn(array $x): bool => !$k::anderePerson($p($d), $p($x))));
    }

    // ---- Erledigen, Papierkorb -----------------------------------------------------------------------------------
    public static function erledigen(int $id, string $wer): void {
        $d = self::eins($id);
        if (!$d || !in_array($d['status'], ['offen', 'vidiert'], true)) throw new \InvalidArgumentException('Dieses Dokument lässt sich gerade nicht erledigen.');
        // „Erledigt“ beendet auch die Frist einer Anfrage (der Knopf fragt vorher nach)
        $frist = Frist::laeuft($d);
        self::setzen($id, ['status' => 'erledigt', 'erledigt' => time(), 'erledigt_von' => mb_substr($wer, 0, 80), 'wieder' => '', 'wieder_notiz' => ''] + ($frist ? ['beantwortet' => time(), 'beantwortet_von' => mb_substr($wer, 0, 80)] : []));
        self::vermerken($id, $wer, $frist ? 'Beantwortet und erledigt (Frist ' . self::datumText((string)$d['frist']) . ')' : 'Erledigt');
    }

    public static function oeffnen(int $id, string $wer): void {
        $d = self::eins($id);
        if (!$d || $d['status'] !== 'erledigt') throw new \InvalidArgumentException('Dieses Dokument ist nicht erledigt.');
        self::setzen($id, ['status' => $d['vidiert_zeit'] ? 'vidiert' : 'offen', 'erledigt' => 0, 'erledigt_von' => '']);
        self::vermerken($id, $wer, 'Wieder geöffnet');
    }

    public static function inPapierkorb(int $id, string $wer): void {
        $d = self::eins($id);
        if (!$d || $d['status'] === 'papierkorb') throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if ($d['status'] === 'neu') throw new \InvalidArgumentException('Das Dokument wird gerade aufbereitet. Bitte einen Moment warten.');
        self::setzen($id, ['status' => 'papierkorb', 'vor_papierkorb' => $d['status']]);
        self::vermerken($id, $wer, 'In den Papierkorb');
    }

    public static function wiederherstellen(int $id, string $wer): void {
        $d = self::eins($id);
        if (!$d || $d['status'] !== 'papierkorb') throw new \InvalidArgumentException('Das Dokument liegt nicht im Papierkorb.');
        self::setzen($id, ['status' => in_array($d['vor_papierkorb'], ['lesen', 'offen', 'arzt', 'vidiert', 'erledigt'], true) ? $d['vor_papierkorb'] : 'offen']);
        self::vermerken($id, $wer, 'Wiederhergestellt');
    }

    /** Endgültig löschen (nur aus dem Papierkorb): Zeile, Datei, Vorschaubilder. */
    public static function loeschen(int $id): void {
        $d = self::eins($id);
        if (!$d || $d['status'] !== 'papierkorb') throw new \InvalidArgumentException('Endgültig löschen geht nur aus dem Papierkorb.');
        self::entfernen($d);
    }

    private static function entfernen(array $d): void {
        @unlink(self::pfad($d));
        Beilagen::loeschen((int)$d['id']);
        if ((int)($d['mail_ordner'] ?? 0) > 0) Mailarchiv::anhaengeLoeschen((int)$d['id']);
        Verarbeitung::vorschauWeg((string)(int)$d['id']);
        Speicher::pdo()->prepare('DELETE FROM dokumente WHERE id = ?')->execute([$d['id']]);
        Ki::vorherWeg((int)$d['id']);
    }

    /** T2med hat die Annahme bestätigt, und nichts verweist mehr auf das Dokument (Fax, Übergabe an einen PC, vorgemerkte Erinnerung, Mitteilung unterwegs, Hinweis „gibt es schon“). */
    private const AKTE_SQL = "(dok_ok = 1 AND dok_bestaetigt > 0 AND akte_unklar = '' AND fehler = '' AND NOT EXISTS (SELECT 1 FROM faxe f WHERE f.dokument = dokumente.id)
        AND NOT EXISTS (SELECT 1 FROM uebergaben u WHERE u.dokument = dokumente.id) AND NOT EXISTS (SELECT 1 FROM erinnerungen e WHERE e.dokument = dokumente.id AND e.weg = 0)
        AND NOT EXISTS (SELECT 1 FROM mitteilungen m WHERE m.dokument = dokumente.id AND m.stand IN ('wartet','fehler')) AND NOT EXISTS (SELECT 1 FROM dokumente x WHERE x.gleich = dokumente.id AND x.status NOT IN ('erledigt','papierkorb')))";

    /** Erledigtes im Posteingang, das einer Frist unterliegt: $name = akte (Annahme bestätigt) oder erledigt (alles andere). Nie ungesehenes Dringendes, offene Aufgaben, laufende Fristen. */
    private static function erledigtSql(string $name): string {
        return "mail_ordner = 0 AND status = 'erledigt' AND erledigt > 0 AND NOT (? = '1' AND " . self::dringendSql() . ") AND NOT (frist != '' AND beantwortet = 0)
            AND NOT EXISTS (SELECT 1 FROM aufgaben a WHERE a.dokument = dokumente.id AND a.erledigt = 0) AND " . ($name === 'akte' ? '' : 'NOT ') . self::AKTE_SQL;
    }

    /**
     * Aufräumen (Dienst) nach den Löschfristen der Basis: Papierkorb und Erledigtes; das Original liegt dann in der Akte bzw. beim Absender. Die frühere eigene
     * Einstellung „aufbewahren“ galt für alles Erledigte und gilt deshalb für beide Fristen weiter. Liefert die Anzahl.
     */
    public static function aufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        $f = dk_modul()->fristen();
        $n = 0;
        Speicher::pdo()->prepare('DELETE FROM aufgaben WHERE weg = 1 AND erledigt < ?')->execute([$jetzt - self::VERGEBEN_TAGE * 86400]);
        Speicher::pdo()->prepare('DELETE FROM rueck WHERE zeit < ?')->execute([$jetzt - 86400]);
        $loeschen = static function (string $wo, array $werte) use (&$n): void {
            $s = Speicher::pdo()->prepare('SELECT * FROM dokumente WHERE ' . $wo);
            $s->execute($werte);
            foreach ($s->fetchAll() as $d) { self::entfernen($d); $n++; }
        };
        // null = unbegrenzt oder unklar: nichts löschen
        if (($grenze = $f->grenze('papierkorb', null, $jetzt)) !== null) $loeschen("status = 'papierkorb' AND geaendert < CAST(? AS INTEGER)", [$grenze]);
        $bisher = Speicher::fristBisher('aufbewahren');
        foreach (['akte', 'erledigt'] as $name) {
            if (($grenze = $f->grenze($name, $bisher, $jetzt)) !== null) $loeschen('erledigt < CAST(? AS INTEGER) AND ' . self::erledigtSql($name), [$grenze, Speicher::wert('dringend_arzt')]);
        }
        Beilagen::aufraeumen($jetzt);
        KimAnhang::aufraeumen($jetzt);
        return $n;
    }

    /** Was je Frist liegt, für den Platzbedarf in den Übersichten: [Zeit, Bytes, Anzahl] je Tag. $name = papierkorb | akte | erledigt */
    public static function posten(string $name): iterable {
        $zeit = $name === 'papierkorb' ? 'geaendert' : 'erledigt';
        $s = Speicher::pdo()->prepare("SELECT MIN($zeit), SUM(groesse + LENGTH(CAST(text AS BLOB)) + 1000 + (SELECT COALESCE(SUM(b.groesse), 0) FROM beilagen b WHERE b.dokument = dokumente.id)), COUNT(*) FROM dokumente WHERE " . ($name === 'papierkorb' ? "status = 'papierkorb'" : self::erledigtSql($name)) . " GROUP BY $zeit / 86400");
        $s->execute($name === 'papierkorb' ? [] : [Speicher::wert('dringend_arzt')]);
        $s->setFetchMode(\PDO::FETCH_NUM);
        return $s;
    }

    /** Offene Aufgabe oder laufende Frist: „Mehrere erledigen“ lässt es liegen. */
    public static function haelt(int $id): bool { return self::aufgabeOffen($id) || (($d = self::eins($id)) !== null && Frist::laeuft($d)); }

    /**
     * Mehrere Dokumente auf einmal erledigen oder in den Papierkorb legen (höchstens 100). Was gerade nicht geht, bleibt. Liefert die Anzahl; $offen nennt
     * die Dokumente, die wegen einer offenen Aufgabe oder einer laufenden Frist nicht erledigt wurden.
     */
    public static function stapel(array $ids, string $was, string $wer, array &$offen = []): int {
        if (!in_array($was, ['erledigen', 'papierkorb'], true)) throw new \InvalidArgumentException('Unbekannte Aktion.');
        $n = 0;
        foreach (array_slice(array_unique(array_map('intval', $ids)), 0, 100) as $id) {
            if ($was === 'erledigen' && self::haelt($id)) { $offen[] = $id; continue; }
            try { $was === 'erledigen' ? self::erledigen($id, $wer) : self::inPapierkorb($id, $wer); $n++; } catch (\InvalidArgumentException) { /* liegt z. B. beim Arzt */ }
        }
        if ($n === 0 && !$offen) throw new \InvalidArgumentException('Keines der gewählten Dokumente ließ sich ' . ($was === 'erledigen' ? 'erledigen' : 'in den Papierkorb legen') . '.');
        return $n;
    }

    // ---- Aufgaben zum Dokument -----------------------------------------------------------------------------------
    public static function aufgaben(int $id): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM aufgaben WHERE dokument = ? AND weg = 0 ORDER BY erledigt > 0, id');
        $s->execute([$id]);
        return $s->fetchAll();
    }

    /**
     * Offene Aufgaben für $login (eigene, die für alle und die für einen Arbeitsplatz), mit dem Dokument; für die Übersicht und die Hinweise. Aufgaben mit Fälligkeit
     * in der Zukunft sind noch nicht offen (z. B. „Kontrolle PSA in 6 Monaten“, Wunsch des Nutzers 16.12.2026), sondern erst ab dem Tag.
     */
    public static function aufgabenOffen(string $login, ?string $heute = null): array {
        $s = Speicher::pdo()->prepare("SELECT a.*, d.status AS d_status, (d.mail_ordner = 0 AND d.vidiert_zeit > 0 AND a.erstellt >= d.vidiert_zeit AND a.von = d.vidiert_name AND (d.wieder = '' OR d.wieder <= ?)) AS vom_arzt FROM aufgaben a JOIN dokumente d ON d.id = a.dokument
            WHERE a.erledigt = 0 AND d.status != 'papierkorb' AND (a.fuer = '' OR a.fuer = ? OR a.fuer LIKE 'p:%') AND (a.faellig = '' OR a.faellig <= ?) ORDER BY a.faellig || a.bis = '', a.faellig || a.bis, a.id");
        $s->execute([$heute ?? date('Y-m-d'), $login, $heute ?? date('Y-m-d')]);
        return $s->fetchAll();
    }

    /** So lange (Tage) steht Erledigtes unter „Von mir vergeben“. */
    public const VERGEBEN_TAGE = 7;
    /** Praxistage, nach denen ein Auftrag zu lange offen ist (dringende Briefe schneller). */
    public const AUFTRAG_TAGE = 3;
    public const AUFTRAG_DRINGEND = 1;

    /**
     * Alles, was diese Person angeordnet hat (24.12.2026): Aufgaben an andere, an einen Arbeitsplatz oder ohne Empfänger (= Anmeldung) und Vermerke beim
     * Vidieren, die keine Aufgabe wurden (id 0; erledigt mit dem Dokument). Offen: das Älteste zuerst; erledigt: die letzten Tage, das Neueste zuerst.
     * $name gilt für Aufgaben aus der Zeit, als nur der Name an der Aufgabe stand.
     * @return array{offen:list<array<string,mixed>>,fertig:list<array<string,mixed>>}
     */
    public static function aufgabenVergeben(string $name, string $login, ?int $jetzt = null): array {
        $o = ['offen' => [], 'fertig' => []];
        if ($login === '') return $o;
        $jetzt ??= time();
        $heute = date('Y-m-d', $jetzt);
        $seit = $jetzt - self::VERGEBEN_TAGE * 86400;
        $spalten = 'd.status AS d_status, d.dringend, d.p_vorname, d.p_nachname, d.id AS dokument';
        $meine = "(a.von_login = ? OR (a.von_login = '' AND a.von != '' AND a.von = ?))";
        $s = Speicher::pdo()->prepare("SELECT a.*, $spalten FROM aufgaben a JOIN dokumente d ON d.id = a.dokument WHERE (a.erledigt = 0 OR a.erledigt >= ?) AND d.status != 'papierkorb' AND $meine AND a.fuer != ? ORDER BY a.erstellt, a.id");
        $s->execute([$seit, $login, $name, $login]);
        $alle = $s->fetchAll();
        $s = Speicher::pdo()->prepare("SELECT $spalten, d.vidiert_notiz AS text, d.vidiert_zeit AS erstellt, d.vidiert_name AS von, d.erledigt, d.erledigt_von FROM dokumente d WHERE d.vidiert_von = ? AND d.vidiert_zeit > 0 AND d.vidiert_notiz != ''
            AND (d.status IN ('offen','vidiert') OR (d.status = 'erledigt' AND d.erledigt >= ? AND d.erledigt >= d.vidiert_zeit)) AND NOT EXISTS (SELECT 1 FROM aufgaben a WHERE a.dokument = d.id AND a.text = d.vidiert_notiz AND $meine) ORDER BY d.vidiert_zeit, d.id");
        $s->execute([$login, $seit, $login, $name]);
        $nurInfo = Vidierknoepfe::vermerke();
        foreach ($s->fetchAll() as $v) if (!in_array($v['text'], $nurInfo, true)) $alle[] = $v + ['id' => 0, 'fuer' => '', 'fuer_name' => '', 'faellig' => '', 'bis' => '', 'weg' => 0];
        foreach ($alle as $a) {
            if ((int)$a['erledigt'] > 0) { $o['fertig'][] = $a; continue; }
            $a['lange'] = self::auftragLange($a, $heute);
            $o['offen'][] = $a;
        }
        usort($o['offen'], static fn(array $a, array $b): int => [$a['faellig'] > $heute, (int)$a['erstellt'], (int)$a['id']] <=> [$b['faellig'] > $heute, (int)$b['erstellt'], (int)$b['id']]);
        usort($o['fertig'], static fn(array $a, array $b): int => (int)$b['erledigt'] <=> (int)$a['erledigt']);
        return $o;
    }

    /** Zu lange offen: Frist vorbei, sonst drei Praxistage nach dem Auftrag bzw. nach dem Tag, ab dem er gilt (dringender Brief: einer). */
    private static function auftragLange(array $a, string $heute): bool {
        if ($a['bis'] !== '') return $heute > $a['bis'];
        return Praxistage::seit(max(date('Y-m-d', (int)$a['erstellt']), (string)$a['faellig']), $heute) >= ((int)$a['dringend'] === 1 ? self::AUFTRAG_DRINGEND : self::AUFTRAG_TAGE);
    }

    /** Geplante Aufgaben für $login: Fälligkeit nach heute, frühere zuerst. */
    public static function aufgabenGeplant(string $login, ?string $heute = null): array {
        $s = Speicher::pdo()->prepare("SELECT a.*, d.status AS d_status FROM aufgaben a JOIN dokumente d ON d.id = a.dokument WHERE a.erledigt = 0 AND d.status != 'papierkorb' AND (a.fuer = '' OR a.fuer = ? OR a.fuer LIKE 'p:%')
            AND a.faellig > ? ORDER BY a.faellig, a.id");
        $s->execute([$login, $heute ?? date('Y-m-d')]);
        return $s->fetchAll();
    }

    /**
     * Fälligkeit aus dem Text einer Aufgabe: „in 6 Monaten“, „nach 3 Wochen“, „in einem Jahr“, „in einem halben Jahr“, „in 3–6 Monaten“
     * (der frühere Zeitpunkt), gerechnet ab $ab (Datum des Briefs). '' = keine Zeitangabe im Text.
     */
    public static function faelligAus(string $text, string $ab): string {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $ab)) return '';
        $t = mb_strtolower($text);
        $zahl = '(\d{1,3}|eine[mnr]?|ein|zwei|drei|vier|fünf|sechs|sieben|acht|neun|zehn|elf|zwölf|achtzehn|vierundzwanzig)';
        $worte = ['ein' => 1, 'eine' => 1, 'einem' => 1, 'einen' => 1, 'einer' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4, 'fünf' => 5, 'sechs' => 6, 'sieben' => 7, 'acht' => 8,
            'neun' => 9, 'zehn' => 10, 'elf' => 11, 'zwölf' => 12, 'achtzehn' => 18, 'vierundzwanzig' => 24];
        $wert = static fn(string $w): int => ctype_digit($w) ? (int)$w : ($worte[$w] ?? 0);
        if (preg_match('/\b(?:in|nach|binnen|innerhalb von)\s+(?:ca\.\s*|etwa\s+|circa\s+)?(?:einem\s+)?halben\s+jahr/u', $t)) {
            $menge = 6; $einheit = 'month';
        } elseif (preg_match('/\b(?:in|nach|binnen|innerhalb von)\s+(?:ca\.\s*|etwa\s+|circa\s+)?' . $zahl . '(?:\s*(?:-|–|bis)\s*' . $zahl . ')?\s+(tag|tagen|woche|wochen|monat|monaten|jahr|jahren)\b/u', $t, $m)) {
            $menge = $wert($m[1]);
            $einheit = ['tag' => 'day', 'woc' => 'week', 'mon' => 'month', 'jah' => 'year'][mb_substr($m[3], 0, 3)];
        } else {
            return '';
        }
        if ($menge < 1 || $menge > 120) return '';
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $ab);
        return $d ? $d->modify('+' . $menge . ' ' . $einheit)->format('Y-m-d') : '';
    }

    /**
     * Legt die Aufgabe an; liefert die Fälligkeit (ohne Angabe aus dem Text ab dem Datum des Briefs, sonst ab Eingang). Mit Frist $bis ist sie sofort
     * offen und soll bis dahin erledigt sein.
     */
    public static function aufgabeNeu(int $id, string $text, string $fuer, string $faellig, array $wer, array $personen, string $bis = ''): string {
        $d = self::eins($id) ?: throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $text = self::zeile($text, self::AUFGABE_MAX);
        if ($text === '') throw new \InvalidArgumentException('Bitte schreiben Sie, was zu tun ist.');
        $name = '';
        if (preg_match('/^p:([0-9]{1,9})$/D', $fuer, $m)) {
            // Arbeitsplatz aus dem Modul Aufgaben (z. B. Anmeldung): die Aufgabe sehen alle, in „Mein Tag“ zählt sie für diesen Platz
            $name = AufgabenModul::plaetze()[(int)$m[1]] ?? '';
            if ($name === '') throw new \InvalidArgumentException('Diesen Arbeitsplatz gibt es im Modul Aufgaben nicht (mehr).');
        } elseif ($fuer !== '') {
            foreach ($personen as $p) if ($p['login'] === $fuer) $name = $p['name'];
            if ($name === '') throw new \InvalidArgumentException('Diese Person gibt es nicht (mehr).');
        }
        if ($faellig !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $faellig)) throw new \InvalidArgumentException('Fälligkeit bitte als Datum wählen.');
        if ($faellig === '' && $bis === '') {
            $ab = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$d['datum']) && $d['datum'] <= date('Y-m-d') ? (string)$d['datum'] : date('Y-m-d', (int)$d['eingang']);
            $faellig = self::faelligAus($text, $ab);
        }
        Speicher::pdo()->prepare('INSERT INTO aufgaben (dokument, text, fuer, fuer_name, faellig, bis, erstellt, von, von_login) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $text, $fuer, $name, $faellig, $bis, time(), mb_substr($wer['name'], 0, 80), (string)($wer['login'] ?? '')]);
        self::vermerken($id, $wer['name'], $faellig > date('Y-m-d') ? 'Aufgabe angelegt, offen ab ' . self::datumText($faellig) : 'Aufgabe angelegt');
        Speicher::pdo()->prepare('UPDATE dokumente SET geaendert = ? WHERE id = ?')->execute([time(), $id]);
        return $faellig;
    }

    public static function aufgabeErledigt(int $aufgabe, bool $erledigt, string $wer): int {
        $s = Speicher::pdo()->prepare('SELECT * FROM aufgaben WHERE id = ?');
        $s->execute([$aufgabe]);
        $a = $s->fetch();
        if (!$a || (int)$a['weg'] > 0) throw new \InvalidArgumentException('Aufgabe nicht gefunden.');
        Speicher::pdo()->prepare('UPDATE aufgaben SET erledigt = ?, erledigt_von = ? WHERE id = ?')->execute([$erledigt ? time() : 0, $erledigt ? mb_substr($wer, 0, 80) : '', $aufgabe]);
        self::vermerken((int)$a['dokument'], $wer, $erledigt ? 'Aufgabe erledigt' : 'Aufgabe wieder offen');
        return (int)$a['dokument'];
    }

    /** Löschen; wer sie gegeben hat, sieht eine von jemand anderem gelöschte offene Aufgabe noch einige Tage unter „Von mir vergeben“. */
    public static function aufgabeLoeschen(int $aufgabe, array $wer = ['login' => '', 'name' => '']): int {
        $s = Speicher::pdo()->prepare('SELECT * FROM aufgaben WHERE id = ? AND weg = 0');
        $s->execute([$aufgabe]);
        $a = $s->fetch() ?: throw new \InvalidArgumentException('Aufgabe nicht gefunden.');
        if ($wer['login'] !== '' && $a['von_login'] !== '' && $a['von_login'] !== $wer['login'] && !(int)$a['erledigt']) {
            Speicher::pdo()->prepare('UPDATE aufgaben SET weg = 1, erledigt = ?, erledigt_von = ? WHERE id = ?')->execute([time(), mb_substr($wer['name'], 0, 80), $aufgabe]);
        } else Speicher::pdo()->prepare('DELETE FROM aufgaben WHERE id = ?')->execute([$aufgabe]);
        self::vermerken((int)$a['dokument'], $wer['name'], 'Aufgabe gelöscht');
        Speicher::pdo()->prepare('UPDATE dokumente SET geaendert = ? WHERE id = ?')->execute([time(), (int)$a['dokument']]);
        return (int)$a['dokument'];
    }

    // ---- Hinweise für die Basis, Einrichtungs-Überblick ----------------------------------------------------------
    /** Vorgelegtes, das seit mehr als einem Praxistag wartet ($login: nur, was diese Person vidieren soll); Dringendes hat seinen eigenen Hinweis. */
    public static function wartenBeimArzt(string $login = ''): int {
        $stunden = Wissen::dringendStunden() > 0;
        return count(array_filter($login === '' ? self::liste('arzt') : self::liste('vidieren', '', $login), static fn(array $d): bool => self::wartetBeimArzt($d) && !($stunden && self::dringendOffen($d))));
    }

    /** Hinweis „warten beim Arzt“: höchstens einmal am Tag – nach einem Blick auf „Beim Arzt“ ist er für diese Person bis morgen still. */
    public static function wartenGesehen(string $login): void {
        if (Speicher::wert($s = 'warten.' . $login, '') !== date('Y-m-d')) Speicher::setzen($s, date('Y-m-d'));
    }

    /** Nur Zahlen, nie Namen oder Inhalte. */
    public static function hinweise(array $r, string $login, string $base, string $name = ''): array {
        $h = [];
        $z = self::zahlen($login);
        $praxistag = Praxistage::offen(date('Y-m-d'));
        $s = Speicher::pdo()->prepare('SELECT COUNT(*) FROM dokumente WHERE mail_ordner = 0 AND (wieder = \'\' OR wieder <= ?) AND ' . self::vomArztSql());
        $s->execute([date('Y-m-d')]);
        $zurueck = $r['eingang'] ? (int)$s->fetchColumn() : 0;
        if ($r['eingang'] && $z['offen'] > 0) $h[] = ['titel' => $z['offen'] === 1 ? '1 Dokument im Posteingang' : $z['offen'] . ' Dokumente im Posteingang', 'text' => $zurueck > 0 ? ($zurueck === 1 ? 'Eines davon ist' : $zurueck . ' davon sind') . ' mit Auftrag vom Arzt zurück' : 'Faxe und gescannte Post zum Bearbeiten',
            'marke' => $z['dringend'] > 0 ? $z['dringend'] . ' dringend' : '', 'stufe' => $z['dringend'] > 0 ? 'err' : 'warn', 'zahl' => $z['offen'], 'link' => $base . '/', 'ton' => true];
        $nicht = $r['eingang'] ? Speicher::pdo()->query("SELECT id, mail_ordner FROM dokumente WHERE fehler != '' AND status IN ('offen','vidiert') ORDER BY id")->fetchAll() : [];
        if ($nicht) $h[] = ['titel' => count($nicht) === 1 ? '1 Dokument nicht in T2med angekommen' : count($nicht) . ' Dokumente nicht in T2med angekommen', 'text' => 'Wieder offen, der Grund steht am Dokument',
            'marke' => '', 'stufe' => 'err', 'zahl' => 0, 'link' => $base . ((int)$nicht[0]['mail_ordner'] > 0 ? '/emails?id=' : '/?id=') . $nicht[0]['id']];
        if ($r['eingang']) {
            $m = Mailarchiv::zaehler(dk_modul());   // ohne die Anliegen, die das Telefon schon zählt
            if ($m['eingang'] > 0) $h[] = ['titel' => $m['eingang'] === 1 ? '1 E-Mail im Eingang' : $m['eingang'] . ' E-Mails im Eingang', 'text' => 'Unter Dokumente → E-Mails einsortieren oder bearbeiten',
                'marke' => $m['dringend'] > 0 ? $m['dringend'] . ' dringend' : '', 'stufe' => $m['dringend'] > 0 ? 'err' : 'warn', 'zahl' => $m['eingang'], 'link' => $base . '/emails'];
        }
        $unlesbar = $r['eingang'] ? count(Verarbeitung::scanFehler()) : 0;
        if ($unlesbar > 0) $h[] = ['titel' => $unlesbar === 1 ? '1 Scan nicht lesbar' : $unlesbar . ' Scans nicht lesbar', 'text' => 'Die Datei aus dem Scaneingang ließ sich nicht übernehmen. Bitte ansehen oder neu scannen.',
            'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/#scan-fehler'];
        if ($r['vidieren'] && $z['vidieren'] > 0) $h[] = ['titel' => $z['vidieren'] === 1 ? '1 Dokument zu vidieren' : $z['vidieren'] . ' Dokumente zu vidieren', 'text' => 'Vorgelegt oder von der KI als dringend erkannt',
            'marke' => $praxistag && ($n = self::wartenBeimArzt($login)) > 0 ? $n . ($n === 1 ? ' wartet' : ' warten') . ' länger als einen Tag' : '', 'stufe' => 'err', 'zahl' => $z['vidieren'], 'link' => $base . '/vidieren', 'ton' => true];
        if ($r['eingang'] && $praxistag && Speicher::wert('warten.' . $login, '') !== date('Y-m-d') && ($n = self::wartenBeimArzt() - ($r['vidieren'] ? self::wartenBeimArzt($login) : 0)) > 0) $h[] = ['titel' => $n === 1 ? '1 Dokument wartet beim Arzt' : $n . ' Dokumente warten beim Arzt',
            'text' => 'Seit mehr als einem Praxistag vorgelegt und noch nicht vidiert', 'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/?bereich=arzt'];
        if ($r['eingang'] || $r['vidieren']) {
            $a = self::aufgabenOffen($login);
            $ueber = count(array_filter($a, fn($x) => ($x['faellig'] !== '' && $x['faellig'] < date('Y-m-d')) || ($x['bis'] !== '' && $x['bis'] < date('Y-m-d'))));
            // Aufträge vom Arzt stehen schon am Dokument im Posteingang („Vom Arzt zurück“): nicht doppelt zählen
            $schon = $r['eingang'] ? array_filter($a, fn($x) => $x['d_status'] !== 'arzt' && $x['d_status'] !== 'erledigt' && (int)$x['vom_arzt'] === 1) : [];
            if ($a) $h[] = ['titel' => count($a) === 1 ? '1 Aufgabe zu einem Dokument' : count($a) . ' Aufgaben zu Dokumenten', 'text' => 'Im Posteingang angelegt', 'marke' => $ueber ? $ueber . ' überfällig' : '',
                'stufe' => $ueber ? 'err' : 'warn', 'zahl' => count($a) - count($schon), 'link' => $base . '/aufgaben'];
            $lange = $praxistag ? count(array_filter(self::aufgabenVergeben($name, $login)['offen'], static fn(array $x): bool => $x['lange'])) : 0;
            if ($lange > 0) $h[] = ['titel' => $lange === 1 ? '1 Auftrag von Ihnen ist noch offen' : $lange . ' Aufträge von Ihnen sind noch offen', 'text' => 'Dokumente: nach ' . self::AUFTRAG_TAGE . ' Praxistagen, bei dringenden Briefen nach einem',
                'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/aufgaben#vergeben'];
        }
        if ($r['eingang'] || $r['vidieren']) {
            // Fristen von Anfragen: ab drei Praxistagen vorher; wer nur vidiert, sieht die, die bei ihm liegen
            $f = Frist::zahlen($r['eingang'] ? null : array_map(static fn(array $x): int => (int)$x['id'], self::liste('vidieren', '', $login)));
            if (($n = $f['warn'] + $f['err']) > 0) $h[] = ['titel' => $n === 1 ? '1 Anfrage mit Frist' : $n . ' Anfragen mit Frist', 'text' => 'Kasse, Amt oder Versicherung wartet auf eine Antwort',
                'marke' => $f['err'] > 0 ? $f['err'] . ' heute oder vorbei' : '', 'stufe' => $f['err'] > 0 ? 'err' : 'warn', 'zahl' => 0, 'link' => $base . ($r['eingang'] ? '/?bereich=frist' : '/vidieren')];
            if ($r['eingang'] && ($m = Mitteilen::gescheitert())) $h[] = ['titel' => count($m) === 1 ? '1 Nachricht an einen Patienten nicht verschickt' : count($m) . ' Nachrichten an Patienten nicht verschickt', 'text' => 'Befund mitteilen: bitte anrufen oder noch einmal senden',
                'marke' => '', 'stufe' => 'err', 'zahl' => 0, 'link' => $base . '/?id=' . $m[0]];
            $mb = Merkblatt::gescheitert();
            if ($mb) $h[] = ['titel' => count($mb) === 1 ? '1 Merkblatt nicht verschickt' : count($mb) . ' Merkblätter nicht verschickt', 'text' => 'Bitte noch einmal geben', 'marke' => '', 'stufe' => 'err', 'zahl' => 0, 'link' => $base . '/merkblaetter'];
            $spaet = Wissen::dringendUeberfaellig();
            if ($spaet > 0) $h[] = ['titel' => $spaet === 1 ? '1 dringendes Dokument wartet zu lange' : $spaet . ' dringende Dokumente warten zu lange', 'text' => 'Seit mehr als ' . Wissen::dringendStunden() . ' Stunden von keiner Ärztin und keinem Arzt gesehen',
                'marke' => '', 'stufe' => 'err', 'zahl' => 0, 'link' => $base . ($r['vidieren'] ? '/vidieren' : '/')];
        }
        if ($r['admin'] ?? false) {
            array_push($h, ...KimFilter::hinweise($base));
            if (($n = KimAustausch::ungelesen()) > 0) $h[] = ['titel' => $n === 1 ? '1 KIM-Nachricht kommt nicht im Telefon an' : $n . ' KIM-Nachrichten kommen nicht im Telefon an',
                'text' => 'Das Modul Telefon holt sie nicht ab. Neue Textnachrichten bleiben so lange im KIM-Postfach', 'marke' => '', 'stufe' => 'err', 'zahl' => 0, 'link' => $base . '/einstellungen#post'];
            $gestoert = Post::gestoert();
            if ($gestoert > 0) $h[] = ['titel' => $gestoert === 1 ? 'Ein Postfach wird nicht abgerufen' : $gestoert . ' Postfächer werden nicht abgerufen', 'text' => 'E-Mail oder KIM: Der Abruf scheitert seit mehr als 30 Minuten',
                'marke' => '', 'stufe' => 'err', 'zahl' => 0, 'link' => $base . '/einstellungen#post'];
            $viren = Virenscan::gestoertSeit();
            if ($viren > 0 && time() - $viren >= 600) $h[] = ['titel' => 'Virenschutz antwortet nicht', 'text' => 'Anhänge aus E-Mail und KIM warten oder kommen ungeprüft an. Bitte unter Einrichtung → Sicherheit → Virenschutz nachsehen',
                'marke' => '', 'stufe' => 'err', 'zahl' => 0, 'link' => $base . '/einstellungen#post'];
            $gruende = [];
            foreach (Post::ansehen() as $je) foreach ($je as $g => $n) $gruende[$g] = ($gruende[$g] ?? 0) + $n;
            $teil = array_sum($gruende);
            if ($teil > 0) $h[] = ['titel' => $teil === 1 ? 'Eine Nachricht im Postfach bitte ansehen' : $teil . ' Nachrichten im Postfach bitte ansehen',
                'text' => 'E-Mail oder KIM: ' . implode('; ', Post::ansehenText($gruende)) . '. Gelöscht wird davon nichts.',
                'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/einstellungen#post'];
        }
        return $h;
    }

    /** Punkte für „Einrichtung“; Links nur unter /dokumente (die Basis nimmt keine anderen an), dort führt der Hinweis weiter. */
    public static function ueberblick(): array {
        $ki = Ki::laden();
        try { $t2 = Akte::hinweis(dk_modul()); } catch (\Throwable) { $t2 = ['text' => 'Zugang zu T2med gerade nicht prüfbar.']; }
        return [
            ['title' => 'Benötigte Hardware', 'state' => 'done', 'optional' => true, 'hint' => 'Ein Scanner oder Multifunktionsgerät, das in einen Netzwerkordner scannt (Freigabe „Scaneingang“). Für Faxe das Modul Telefon mit einer Faxleitung. Für eine KI im Praxisnetz ein eigener Rechner mit Grafikkarte.'],
            ['title' => 'KI zum Erfassen der Dokumente gewählt', 'state' => Ki::an() ? 'done' : 'open', 'optional' => true, 'link' => '/dokumente/einstellungen#ki',
                'hint' => $ki['anbieter'] === '' ? 'Ohne KI kommen die Dokumente aufbereitet in den Posteingang; Absender, Art und Patient tragen Sie dann von Hand ein. Den Anbieter richten Sie zuerst ein (Einrichtung → Verbindungen → KI).' : (Ki::zustand()['grund'] ?: 'Eingestellt.')],
            ['title' => 'Ablage in T2med freigeschaltet', 'state' => $t2 === null ? 'done' : 'open', 'optional' => true, 'link' => '/dokumente/einstellungen#t2med',
                'hint' => $t2['text'] ?? 'Dokumente gehen mit einem Klick in die Akte.'],
        ];
    }
}
