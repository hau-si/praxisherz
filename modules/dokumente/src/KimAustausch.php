<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * KIM-Textnachrichten und Antworten per KIM (Austauschordner dokumente_telefon, Unterordner kim/; Format in docs/MODUL-SCHNITTSTELLE.md „KIM-Anliegen und
 * Antworten per KIM“). Dokumente gibt reine Textnachrichten als Anliegen ans Telefon und sendet, was dort oder am KIM-Dokument geantwortet wird.
 *
 *  - kim_nachrichten: die Nachricht hinter einem Dokument (dokumente.kim) oder Anliegen (anliegen): Postfach, Kennung, Absender, Betreff, Message-ID. Daraus und nie aus
 *    dem Auftrag kommt der Empfänger.
 *    Bei der Antwort auf ein Fax kommt er aus dem Verzeichnis, über die Faxnummer des Absenders (faxKim).
 *  - kim_antworten: was gesendet werden soll oder wurde. Genau einmal: Vor dem Senden steht „sendet“ in der Datenbank. Bricht der Dienst danach ab, ist der Ausgang
 *    ungeklärt, und nichts geht von selbst noch einmal hinaus; ebenso, was länger als eine Stunde wartet (auch nach dem Zurückspielen einer Sicherung).
 * Im Austauschordner und im Protokoll stehen nie Text, Name oder Adresse im Klartext.
 */
final class KimAustausch {
    public const TEXT_MAX = 20000;
    /** So lange (Tage) bleibt die Nachricht hinter einem Anliegen bekannt, danach lässt sich darauf nicht mehr antworten. Hinter einem Dokument, bis es gelöscht ist. */
    public const BEZUG_TAGE = 180;
    private const KENNUNG = '/^[0-9]{8}_[0-9]{6}_kim-[0-9a-f]{12}$/D';
    private const FAX = 'fax-';               // Kennung statt einer Nachricht: Antwort auf ein Fax, mit der Nummer des Dokuments
    private const WARTEN_MAX = 3600;          // länger wird eine Antwort nicht von selbst gesendet
    private const AUFTRAG_MAX = 86400;
    private const TELEFON_STILL = 900;        // so lange (Sekunden) darf ein Anliegen ungelesen liegen, dann gilt das Telefon als angehalten
    private const JE_LAUF = 10;               // Antworten je Durchgang, damit der Abruf nicht steht
    private const ARTEN = ['antwort', 't2med', 't2med-zurueck'];
    private const OHNE_VERSAND = 'Senden per KIM ist nicht eingerichtet (Einrichtung → Verbindungen → KIM).';
    private const LIEGT = 'Die Antwort lag länger als eine Stunde bereit und wurde nicht mehr von selbst gesendet. Bitte prüfen, ob sie schon hinausging.';

    private static function ordner(): string { return Faxen::$austausch . '/kim'; }

    /** Nimmt das Telefon KIM-Textnachrichten an? */
    public static function bereit(): bool { return self::bekannt() && self::ungelesen() === 0; }

    /** Das Telefon hat sich bereit gemeldet, ob es gerade läuft oder nicht. */
    private static function bekannt(): bool { return @is_file(self::ordner() . '/bereit') && Anliegen::moeglich(); }

    /** Das Telefon hat sich bereit gemeldet, holt aber nichts ab (angehalten, abgestürzt): Nachrichten warten so lange im KIM-Postfach. */
    public static function telefonStill(): bool { return self::bekannt() && self::ungelesen() > 0; }

    /** KIM-Anliegen, die länger als TELEFON_STILL ungelesen im Austauschordner liegen; das Telefon holt sonst jede Minute. */
    public static function ungelesen(): int {
        clearstatcache();
        return count(array_filter(@glob(Faxen::$austausch . '/anfragen/*_kim-*.json.enc') ?: [], static fn(string $f): bool => (int)@filemtime($f) < time() - self::TELEFON_STILL));
    }

    // ---- Die Nachricht hinter Dokument und Anliegen ----------------------------------------------------------------------
    /** Nachricht festhalten ($n = Ergebnis des Abrufs); dieselbe bekommt beim zweiten Versuch dieselbe Nummer. */
    public static function merken(array $p, array $n, string $anliegen = ''): int {
        $zeile = self::zeile(...);
        $von = mb_strtolower($zeile($n['von'] ?? '', 120));
        $zeit = (int)($n['zeit'] ?? 0);
        $kennung = mb_substr((string)$n['kennung'], 0, 250);
        $s = Speicher::pdo()->prepare('SELECT id FROM kim_nachrichten WHERE postfach = ? AND kennung = ? AND von = ? AND zeit = ? AND anliegen = ? LIMIT 1');
        $s->execute([$p['id'], $kennung, $von, $zeit, $anliegen]);
        if (($id = $s->fetchColumn()) !== false) return (int)$id;
        Speicher::pdo()->prepare('INSERT INTO kim_nachrichten (postfach, kennung, anliegen, von, name, betreff, msgid, bezuege, zeit, angelegt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$p['id'], $kennung, $anliegen, $von, $zeile($n['name'] ?? '', 80), $zeile($n['betreff'] ?? '', 150), $zeile($n['antwort_id'] ?? '', 300), $zeile($n['bezuege'] ?? '', 2000), $zeit, time()]);
        return (int)Speicher::pdo()->lastInsertId();
    }

    /** Die Nachricht, mit der ein Dokument kam: postfach, kennung, von, name, betreff, msgid …; null = nicht aus KIM oder vor dieser Fassung eingegangen. */
    public static function zumDokument(array $d): ?array { return (int)($d['kim'] ?? 0) > 0 ? self::suchen('id', (int)$d['kim']) : null; }

    public static function zumAnliegen(string $kennung): ?array { return preg_match(self::KENNUNG, $kennung) ? self::suchen('anliegen', $kennung) : null; }

    private static function suchen(string $spalte, int|string $wert): ?array {
        $s = Speicher::pdo()->prepare("SELECT * FROM kim_nachrichten WHERE $spalte = ?");
        $s->execute([$wert]);
        return $s->fetch() ?: null;
    }

    /** Wer hat geschrieben: Name aus dem Verzeichnis, sonst der Anzeigename, sonst ''. */
    public static function absender(string $von, string $anzeige): string {
        $name = (string)(Faxen::zurAdresse($von)['name'] ?? '');
        return $name !== '' ? $name : (str_contains($anzeige, '@') ? '' : self::zeile($anzeige, 80));
    }

    // ---- Textnachricht als Anliegen ------------------------------------------------------------------------------------------
    /** Reine Textnachricht ($n['nurtext']) ins Telefon geben. false = gerade nicht möglich: nichts merken, sie kommt beim nächsten Abruf wieder. */
    public static function uebergeben(array $p, array $n): bool {
        $von = mb_strtolower(self::zeile($n['von'] ?? '', 120));
        $roh = (int)($n['zeit'] ?? 0);
        $zeit = $roh > 0 && $roh <= time() + 300 ? $roh : time();
        // Aus der Nachricht berechnet: Ein zweiter Versuch nach einem Abbruch ergibt dasselbe Anliegen, kein zweites
        $marke = substr(hash('sha256', 'kim|' . $p['id'] . '|' . $n['kennung'] . '|' . $von . '|' . $roh . '|' . ($n['antwort_id'] ?? '')), 0, 12);
        $s = Speicher::pdo()->prepare('SELECT 1 FROM kim_nachrichten WHERE postfach = ? AND kennung = ? AND anliegen LIKE ?');
        $s->execute([$p['id'], mb_substr((string)$n['kennung'], 0, 250), '%-' . $marke]);
        if ($s->fetchColumn() !== false) return true;
        $kennung = date('Ymd_His', $zeit) . '_kim-' . $marke;
        $text = trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', (string)$n['nurtext']));
        if ($text === '' || mb_strlen($text) > self::TEXT_MAX) throw new \UnexpectedValueException('Text der Nachricht');
        $los = Anliegen::anfrage('kim', $kennung, ['quelle' => 'kim', 'kim' => $von, 'absender' => self::absender($von, (string)($n['name'] ?? '')), 'betreff' => self::zeile($n['betreff'] ?? '', 150),
            'anliegen' => $text, 'kim_kennung' => $kennung, 'echt' => '', '_kienzlefon' => ['erstellt_am' => date('c', $zeit)]], $zeit);
        if ($los) self::merken($p, $n, $kennung);
        return $los;
    }

    // ---- Schlüssel und Angebot ------------------------------------------------------------------------------------------------
    /** Schlüsselpaar (crypto_box) für die Aufträge; entsteht beim ersten Mal, der private Teil bleibt im Datenordner. */
    private static function schluessel(): string {
        $datei = Speicher::$data . '/kim-austausch.key';
        $roh = is_file($datei) ? base64_decode(trim((string)file_get_contents($datei)), true) : false;
        if (is_string($roh) && strlen($roh) === SODIUM_CRYPTO_BOX_KEYPAIRBYTES) return $roh;
        $roh = sodium_crypto_box_keypair();
        Beilagen::schreiben($datei, base64_encode($roh) . "\n");
        return $roh;
    }

    /** kim/dokumente.json: was das Telefon anbieten darf (Dienst verarbeiten, jede Minute; geschrieben nur bei Änderung). */
    public static function anbieten(): void {
        if (!@is_file(self::ordner() . '/bereit')) return;
        $neu = (string)json_encode(['format' => 1, 'pub' => base64_encode(sodium_crypto_box_publickey(self::schluessel())), 'senden' => Post::kimSendefach() !== null,
            't2med' => method_exists(KimFilter::class, 'freigeben') && KimFilter::haelt()], JSON_UNESCAPED_SLASHES);
        if (@file_get_contents(self::ordner() . '/dokumente.json') !== $neu) Anliegen::hinlegen('kim', 'dokumente.json', $neu);
    }

    // ---- Aufträge des Telefons ------------------------------------------------------------------------------------------------
    /** Jede Minute vor dem Abruf (Post::lauf): Aufträge annehmen, senden, Stand melden. @return array{int,int} gesendet, gescheitert */
    public static function lauf(\PraxisherzModul $k): array {
        $n = self::annehmen();
        $pdo = Speicher::pdo();
        foreach ($pdo->query("SELECT * FROM kim_antworten WHERE stand = 'sendet'")->fetchAll() as $a) self::fertig($a, 'ungeklaert', 'Praxisherz wurde beim Senden unterbrochen. Ob die Antwort hinausging, ist ungeklärt.');
        $gut = 0;
        $s = $pdo->prepare("SELECT * FROM kim_antworten WHERE stand = 'wartet' AND ab <= ? ORDER BY ab, id LIMIT " . self::JE_LAUF);
        $s->execute([time()]);
        foreach ($s->fetchAll() as $a) match (self::senden($a, $k)) { 'gesendet' => $gut++, 'wartet' => null, default => $n++ };
        self::melden();
        return [$gut, $n];
    }

    /** Kein Postfach eingeschaltet, also läuft der Abruf nicht: Aufträge ablehnen statt liegen lassen (Dienst verarbeiten). */
    public static function ablehnen(): void {
        self::annehmen();
        foreach (Speicher::pdo()->query("SELECT * FROM kim_antworten WHERE stand IN ('wartet', 'sendet') AND ab <= " . time())->fetchAll() as $a)
            self::fertig($a, $a['stand'] === 'sendet' ? 'ungeklaert' : 'fehler', $a['stand'] === 'sendet' ? 'Ob die Antwort hinausging, ist ungeklärt.' : 'Das KIM-Postfach ist ausgeschaltet.');
        self::melden();
    }

    /** Aufträge in Besitz nehmen und in die Datenbank übernehmen. Liefert, wie viele sich nicht ausführen ließen. */
    private static function annehmen(): int {
        $ordner = self::ordner() . '/auftraege';
        $n = 0;
        $zahl = 0;
        foreach (@scandir($ordner) ?: [] as $name) {
            if (!preg_match('/^(\.?)([0-9a-f]{32})\.json$/D', $name, $m)) continue;
            if (++$zahl > 100) break;
            $meine = $ordner . '/.' . $m[2] . '.json';
            if ($m[1] === '') {
                $a = self::lesen("$ordner/$name");
                if (is_int($a['ab'] ?? null) && $a['ab'] > time() && $a['ab'] <= time() + 600) continue;        // bis dahin nimmt das Telefon ihn mit „Rückgängig“ zurück
                if (!@rename("$ordner/$name", $meine)) continue;                                              // eben zurückgenommen
            }
            $n += self::ausfuehren($m[2], self::lesen($meine)) ? 0 : 1;
            @unlink($meine);
        }
        return $n;
    }

    private static function lesen(string $datei): array {
        $j = is_link($datei) || (int)@filesize($datei) > 262144 ? null : json_decode((string)@file_get_contents($datei), true);
        return is_array($j) ? $j : [];
    }

    /** Einen Auftrag prüfen: Antworten kommen in die Liste zum Senden, der Rest geschieht sofort. Dieselbe Nummer zweimal bewirkt nichts. */
    private static function ausfuehren(string $nr, array $a): bool {
        $pdo = Speicher::pdo();
        $s = $pdo->prepare('SELECT 1 FROM kim_antworten WHERE auftrag = ?');
        $s->execute([$nr]);
        if ($s->fetchColumn() !== false) return true;
        $art = in_array($a['art'] ?? '', self::ARTEN, true) ? $a['art'] : 'antwort';
        $kennung = is_string($a['kennung'] ?? null) && preg_match(self::KENNUNG, $a['kennung']) ? $a['kennung'] : '';
        $box = is_string($a['box'] ?? null) ? base64_decode($a['box'], true) : false;
        $offen = is_string($box) && $box !== '' ? sodium_crypto_box_seal_open($box, self::schluessel()) : false;
        $inhalt = is_string($offen) ? json_decode($offen, true) : null;
        $q = $kennung !== '' ? self::zumAnliegen($kennung) : null;
        $text = is_array($inhalt) ? self::text($inhalt['text'] ?? '') : '';
        $wer = is_array($inhalt) ? self::zeile($inhalt['wer'] ?? '', 80) : '';
        $stand = 'fehler';
        $grund = match (true) {
            ($a['format'] ?? 0) !== 1 || !is_array($inhalt) || $kennung === '' || !in_array($a['art'] ?? '', self::ARTEN, true) => 'Der Auftrag aus dem Telefon ließ sich nicht lesen.',
            (int)($a['ab'] ?? 0) < time() - self::AUFTRAG_MAX => 'Der Auftrag lag länger als einen Tag und wurde nicht mehr ausgeführt.',
            $q === null => 'Diese Nachricht ist in Dokumente nicht mehr bekannt. Neue Nachricht: Dokumente → Ausgang, Weg „Per KIM“.',
            $art === 'antwort' => self::hindernis($q, $text),
            default => '',
        };
        if ($grund === '' && $art === 'antwort') $stand = 'wartet';
        elseif ($grund === '') {
            // Abschnitt F: KimFilter::freigeben() und zurueck() liefern den Stand (frei, weg bzw. zurueck, weg) oder werfen mit festem Satz
            try {
                $los = [KimFilter::class, $art === 't2med' ? 'freigeben' : 'zurueck'];
                if (!is_callable($los)) throw new \InvalidArgumentException('Der KIM-Filter ist nicht eingeschaltet.');
                $stand = (string)$los((string)$q['postfach'], (string)$q['kennung'], $wer);
                if (!in_array($stand, ['frei', 'zurueck', 'weg', 'abgeholt'], true)) $stand = $art === 't2med' ? 'frei' : 'zurueck';
            } catch (\InvalidArgumentException $e) { [$stand, $grund] = ['fehler', $e->getMessage()]; }
        }
        $pdo->prepare('INSERT INTO kim_antworten (auftrag, nachricht, anliegen, art, wer, text, an, stand, grund, ab, zeit, gemeldet) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$nr, (int)($q['id'] ?? 0), $kennung, $art, $wer, $stand === 'wartet' ? $text : '', $art === 'antwort' ? (string)($q['von'] ?? '') : '', $stand, self::zeile($grund, 300), time(), time(), $stand === 'wartet' ? 1 : 0]);
        return $stand !== 'fehler';
    }

    /** Neuer Stand zur Freigabe für T2med (KimFilter: „abgeholt“, „weg“): steht danach am Anliegen im Telefon. */
    public static function t2medStand(string $postfach, string $kennung, string $stand, string $grund = ''): void {
        Speicher::pdo()->prepare("UPDATE kim_antworten SET stand = ?, grund = ?, zeit = ?, gemeldet = 0 WHERE stand = 'frei' AND id = (SELECT MAX(a.id) FROM kim_antworten a JOIN kim_nachrichten n ON n.id = a.nachricht
            WHERE n.postfach = ? AND n.kennung = ? AND a.art LIKE 't2med%')")->execute([$stand, self::zeile($grund, 300), time(), $postfach, $kennung]);
    }

    /** kim/stand/<Auftrag>.json für alles, was das Telefon noch nicht weiß. Klappt es nicht, beim nächsten Mal. */
    private static function melden(): void {
        $pdo = Speicher::pdo();
        foreach ($pdo->query('SELECT * FROM kim_antworten WHERE gemeldet = 0 ORDER BY id LIMIT 200')->fetchAll() as $a) {
            if ($a['dokument'] === null && !Anliegen::hinlegen('kim/stand', $a['auftrag'] . '.json', (string)json_encode(['format' => 1, 'kennung' => $a['anliegen'], 'art' => $a['art'], 'stand' => $a['stand'], 'grund' => $a['grund'], 'zeit' => (int)$a['zeit']],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) return;
            $pdo->prepare('UPDATE kim_antworten SET gemeldet = 1 WHERE id = ? AND stand = ?')->execute([(int)$a['id'], $a['stand']]);
        }
    }

    // ---- Antworten --------------------------------------------------------------------------------------------------------------
    /** Warum sich auf diese Nachricht nicht antworten lässt ('' = es geht). */
    private static function hindernis(array $q, string $text): string {
        return match (true) {
            Kim::adresse((string)$q['von']) === '' => 'Der Absender hat keine KIM-Adresse, an die sich antworten lässt.',
            self::sendefach($q) === null => self::OHNE_VERSAND,
            $text === '' => 'Die Antwort hat keinen Text.',
            mb_strlen($text) > self::TEXT_MAX => 'Die Antwort ist zu lang (höchstens ' . self::TEXT_MAX . ' Zeichen).',
            default => '',
        };
    }

    /** Gesendet wird von der Adresse, an die geschrieben wurde; kann sie nicht senden, von der anderen KIM-Adresse der Praxis. */
    private static function sendefach(array $q): ?array {
        $p = Post::eins((string)$q['postfach']);
        return $p && Post::kimSendet($p) ? $p : Post::kimSendefach();
    }

    /**
     * Lässt sich auf dieses Dokument per KIM antworten? Liefert die Nachricht dahinter, sonst null. Bei einem Fax gibt es keine: Dann steht der Empfänger im
     * Verzeichnis (faxKim), id ist 0, und antworten() legt die Nachricht an. $an = gewählte Adresse, wenn es mehrere gibt.
     */
    public static function antwortbar(array $d, string $an = ''): ?array {
        if (in_array($d['status'], ['neu', 'papierkorb'], true)) return null;
        if ($d['quelle'] === 'fax') {
            $wege = self::faxKim($d);
            $fach = $wege ? Post::kimSendefach() : null;
            if (!$fach) return null;
            $w = $wege[$an] ?? reset($wege);
            return ['id' => 0, 'postfach' => $fach['id'], 'kennung' => self::FAX . (int)$d['id'], 'von' => $w['kim'], 'name' => $w['name'], 'betreff' => 'Antwort auf Ihr Fax vom ' . date('d.m.Y', (int)$d['eingang']), 'zeit' => (int)$d['eingang']];
        }
        $q = $d['quelle'] === 'kim' ? self::zumDokument($d) : null;
        return $q && Kim::adresse((string)$q['von']) !== '' ? $q : null;
    }

    /**
     * KIM-Adressen zum Absender eines Faxes: nur über die übermittelte Faxnummer aus dem Verzeichnis, nie über den Namen im Brief. Steht beim Bereich mit dieser
     * Nummer keine, gilt die der Einrichtung. @return array<string, array{kim:string,name:string}>
     */
    public static function faxKim(array $d): array {
        $nr = Antwort::absender($d)['nummer'];
        if ($nr === '') return [];
        $wege = Faxen::zentralWege() ?? [];
        $passt = array_filter($wege, static fn(array $w): bool => Faxen::nummer((string)($w['fax'] ?? '')) === $nr);
        $haeuser = array_column($passt, 'rid');
        foreach ([$passt, array_filter($wege, static fn(array $w): bool => (int)($w['pos'] ?? 0) === 0 && in_array($w['rid'], $haeuser, true))] as $stufe) {
            $o = [];
            foreach ($stufe as $w) if (($a = Kim::adresse((string)($w['kim'] ?? ''))) !== '') $o[$a] ??= ['kim' => $a, 'name' => Faxen::alsAbsender($w)['name']];
            if ($o) return $o;
        }
        return [];
    }

    /** Geht das Fax als PDF mit? Zu große lehnt das Clientmodul ab, dann geht nur der Text. */
    public static function faxGehtMit(array $d): bool { return (int)@filesize(Dokumente::pfad($d)) <= Kim::PDF_MAX; }

    /**
     * Antwort am KIM-Dokument oder Fax: geht beim nächsten Durchgang des Dienstes hinaus, frühestens nach $warten Sekunden. $schluessel: ein doppelter Klick ist einer.
     * $an = Empfänger, den das Formular gezeigt hat. Kam dieselbe Datei inzwischen von jemand anderem, geht nichts hinaus; der Text steht dann am Dokument.
     */
    public static function antworten(int $id, string $text, string $schluessel, array $wer, int $warten, string $an, string $signatur = ''): int {
        $d = Dokumente::eins($id);
        $q = $d ? self::antwortbar($d, $an) : null;
        if (!$q) throw new \InvalidArgumentException('Auf dieses Dokument lässt sich nicht per KIM antworten.');
        if (!preg_match('/^[0-9a-f]{32}$/D', $schluessel)) throw new \InvalidArgumentException('Bitte die Seite neu laden und noch einmal senden.');
        $text = self::text($text);
        if ($text !== '' && trim($signatur) !== '') $text .= "\n\n" . trim($signatur);
        if (($grund = self::hindernis($q, $text)) !== '') throw new \InvalidArgumentException($grund);
        $fax = (int)$q['id'] === 0;
        if ($fax) $q['id'] = self::merken(['id' => $q['postfach']], $q);
        $pdo = Speicher::pdo();
        $s = $pdo->prepare("INSERT OR IGNORE INTO kim_antworten (auftrag, nachricht, dokument, wer, login, text, an, stand, grund, ab, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $anders = $an !== $q['von'];
        $s->execute([$schluessel, (int)$q['id'], $id, self::zeile($wer['name'] ?? '', 80), (string)($wer['login'] ?? ''), $text, $q['von'], $anders ? 'fehler' : 'wartet',
            $anders ? self::zeile(($fax ? 'Im Verzeichnis steht inzwischen eine andere KIM-Adresse.' : 'Inzwischen kam dieses Dokument von einem anderen Absender.') . ' „Noch einmal senden“ geht an ' . $q['von'] . '.', 300) : '', time() + $warten, time()]);
        $neu = $s->rowCount() === 1;
        if ($anders) {
            if ($neu) Dokumente::vermerken($id, (string)($wer['name'] ?? ''), 'Antwort per KIM nicht gesendet: ' . ($fax ? 'andere KIM-Adresse im Verzeichnis' : 'inzwischen ein anderer Absender'));
            throw new \InvalidArgumentException('Nicht gesendet: ' . ($fax ? 'Im Verzeichnis steht inzwischen eine andere KIM-Adresse.' : 'Inzwischen kam dieses Dokument noch einmal von einem anderen Absender.') . ' Ihr Text steht am Dokument. Bitte den Empfänger prüfen.');
        }
        $s = $pdo->prepare('SELECT id FROM kim_antworten WHERE auftrag = ? AND dokument = ?');
        $s->execute([$schluessel, $id]);
        $nr = (int)$s->fetchColumn();
        if ($neu) { Dokumente::vermerken($id, (string)($wer['name'] ?? ''), 'Antwort per KIM geschrieben'); Dokumente::setzen($id, ['geaendert' => time()]); }
        return $nr;
    }

    public static function eine(int $nr): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM kim_antworten WHERE id = ?');
        $s->execute([$nr]);
        return $s->fetch() ?: null;
    }

    /** @return list<array> Antworten an einem Dokument, die jüngste zuerst */
    public static function liste(int $dok): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM kim_antworten WHERE dokument = ? ORDER BY id DESC LIMIT 20');
        $s->execute([$dok]);
        return $s->fetchAll();
    }

    /** „Rückgängig“: nur die eigene Antwort und nur, solange der Dienst sie nicht hat. Liefert das Dokument. */
    public static function zurueck(int $nr, array $wer): int {
        $a = self::eine($nr);
        if (!$a || $a['dokument'] === null || $a['login'] !== ($wer['login'] ?? '')) throw new \InvalidArgumentException('Das lässt sich nicht rückgängig machen.');
        $s = Speicher::pdo()->prepare("DELETE FROM kim_antworten WHERE id = ? AND stand = 'wartet'");
        $s->execute([$nr]);
        if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Zu spät: Die Antwort ist schon unterwegs.');
        Dokumente::vermerken((int)$a['dokument'], (string)$wer['name'], 'Antwort per KIM zurückgenommen');
        return (int)$a['dokument'];
    }

    /** Nach einem Fehler, von Hand: noch einmal senden oder die Meldung abhaken. */
    public static function entscheiden(int $nr, int $dok, bool $nochmal, array $wer): void {
        $a = self::eine($nr);
        if (!$a || (int)$a['dokument'] !== $dok) throw new \InvalidArgumentException('Antwort nicht gefunden.');
        $s = Speicher::pdo()->prepare("UPDATE kim_antworten SET stand = ?, grund = '', ab = ?, zeit = ? WHERE id = ? AND stand IN ('fehler', 'ungeklaert', 'zurueck')");
        $s->execute([$nochmal ? 'wartet' : 'geklaert', time(), time(), $nr]);
        if ($s->rowCount() === 1) Dokumente::vermerken($dok, (string)$wer['name'], $nochmal ? 'Antwort per KIM noch einmal gesendet' : 'Meldung zur Antwort per KIM abgehakt');
    }

    private static function senden(array $a, \PraxisherzModul $k): string {
        if ((int)$a['ab'] < time() - self::WARTEN_MAX) return self::fertig($a, 'ungeklaert', self::LIEGT);
        $q = self::suchen('id', (int)$a['nachricht']);
        $grund = $q ? self::hindernis($q, (string)$a['text']) : 'Die Nachricht ist nicht mehr bekannt.';
        if ($q === null || $grund !== '') return self::fertig($a, 'fehler', $grund);
        $fach = self::sendefach($q);
        $pdf = '';                                                              // Antwort auf ein Fax: das Fax geht mit, sonst weiß dort niemand, worum es geht
        if (str_starts_with((string)$q['kennung'], self::FAX)) {
            $d = Dokumente::eins((int)$a['dokument']);
            if (!$d || !is_file(Dokumente::pfad($d))) return self::fertig($a, 'fehler', 'Das Fax ist nicht mehr gespeichert.');
            if (self::faxGehtMit($d)) $pdf = Dokumente::pfad($d);
        }
        // Die eigene Message-ID steht vor dem Senden fest: So gehört auch eine spätere Unzustellbar-Meldung sicher zu dieser Antwort
        $msgid = '<' . bin2hex(random_bytes(16)) . '@' . substr((string)strrchr((string)$fach['adresse'], '@'), 1) . '>';
        $s = Speicher::pdo()->prepare("UPDATE kim_antworten SET stand = 'sendet', msgid = ?, an = ?, zeit = ? WHERE id = ? AND stand = 'wartet'");
        $s->execute([$msgid, $q['von'], time(), (int)$a['id']]);
        if ($s->rowCount() !== 1) return 'wartet';                              // eben zurückgenommen
        $betreff = (string)$q['betreff'];
        try {
            Post::kimSenden($fach, ['an' => $q['von'], 'betreff' => str_starts_with((string)$q['kennung'], self::FAX) || preg_match('/^(?:re|aw|antw)\s*:/iu', $betreff) ? $betreff : trim('Re: ' . $betreff), 'text' => (string)$a['text'], 'datei' => $pdf, 'datei_name' => 'Fax.pdf',
                'antwort_auf' => $q['msgid'], 'bezuege' => $q['bezuege'], 'kennung' => $msgid], $k);
        } catch (\InvalidArgumentException) {                                   // Konto belegt, nichts versucht
            Speicher::pdo()->prepare("UPDATE kim_antworten SET stand = 'wartet' WHERE id = ? AND stand = 'sendet'")->execute([(int)$a['id']]);
            return 'wartet';
        } catch (\PraxisherzUnklar $e) {
            return self::fertig($a, 'ungeklaert', $e->getMessage());
        } catch (\RuntimeException $e) {
            return self::fertig($a, 'fehler', (string)preg_replace('/(abgelehnt \([0-9]+\)).*/s', '$1.', $e->getMessage()));          // ohne den Wortlaut des Servers, er nennt oft die Adresse
        }
        return self::fertig($a, 'gesendet', '');
    }

    /** Ausgang festhalten. Der Text einer Antwort aus dem Telefon steht dort und wird hier nicht weiter gebraucht. */
    private static function fertig(array $a, string $stand, string $grund): string {
        Speicher::pdo()->prepare('UPDATE kim_antworten SET stand = ?, grund = ?, zeit = ?, gemeldet = 0' . ($a['dokument'] === null ? ", text = ''" : '') . ' WHERE id = ?')->execute([$stand, self::zeile($grund, 300), time(), (int)$a['id']]);
        $d = $a['dokument'] !== null ? Dokumente::eins((int)$a['dokument']) : null;
        if ($d) {
            Dokumente::vermerken((int)$d['id'], (string)$a['wer'], ['gesendet' => 'Per KIM geantwortet', 'fehler' => 'Antwort per KIM nicht gesendet. ', 'zurueck' => 'Antwort per KIM nicht zugestellt. ', 'ungeklaert' => 'Antwort per KIM: Ausgang ungeklärt. '][$stand] . $grund);
            if ($stand !== 'gesendet' && $d['status'] === 'erledigt') Dokumente::oeffnen((int)$d['id'], '');
            else Dokumente::setzen((int)$d['id'], ['geaendert' => time()]);
        }
        return $stand;
    }

    // ---- Unzustellbar ------------------------------------------------------------------------------------------------------------
    /** Gesendete oder ungeklärte Antworten der letzten Zeit. @return list<array> */
    public static function gesendete(): array {
        $s = Speicher::pdo()->prepare("SELECT * FROM kim_antworten WHERE art = 'antwort' AND msgid != '' AND stand IN ('gesendet', 'ungeklaert', 'geklaert') AND zeit > ? ORDER BY id DESC LIMIT 200");
        $s->execute([time() - Kim::RUECK_TAGE * 86400]);
        return $s->fetchAll();
    }

    /** Eine Antwort kam als unzustellbar zurück (Kim::unzustellbar): am Dokument bzw. am Anliegen im Telefon zeigen. */
    public static function nichtZugestellt(array $a, string $grund): void { self::fertig($a, 'zurueck', $grund); }

    // ---- Aufräumen ---------------------------------------------------------------------------------------------------------------
    /** Erledigte Aufträge des Telefons nach der Zeit für Unzustellbar-Meldungen, Nachrichten ohne Dokument und Anliegen; Antworten am Dokument gehen mit ihm. */
    public static function aufraeumen(?int $jetzt = null): void {
        $jetzt ??= time();
        Speicher::pdo()->prepare("DELETE FROM kim_antworten WHERE dokument IS NULL AND gemeldet = 1 AND stand NOT IN ('wartet', 'sendet') AND zeit < ?")->execute([$jetzt - Kim::RUECK_TAGE * 86400]);
        Speicher::pdo()->prepare("DELETE FROM kim_nachrichten WHERE angelegt < CASE WHEN anliegen = '' THEN ? ELSE ? END AND id NOT IN (SELECT kim FROM dokumente WHERE kim > 0) AND id NOT IN (SELECT nachricht FROM kim_antworten)")
            ->execute([$jetzt - 86400, $jetzt - self::BEZUG_TAGE * 86400]);
    }

    private static function text(mixed $t): string { return trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', str_replace("\r", '', mb_scrub(is_string($t) ? $t : '', 'UTF-8')))); }

    private static function zeile(mixed $v, int $max): string { return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', mb_scrub(is_scalar($v) ? (string)$v : '', 'UTF-8'))), 0, $max); }
}
