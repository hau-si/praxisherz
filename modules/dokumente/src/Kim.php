<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Ausgang, Weg „kim“ (Wunsch des Nutzers 19.12.2026): ein Dokument als PDF per KIM senden – an eine KIM-Adresse aus dem Verzeichnis der
 * Praxis (feste Nummern) oder von Hand. Gesendet wird per SMTP an das KIM-Clientmodul des eingerichteten KIM-Postfachs (Post::kimSenden);
 * das Clientmodul signiert und verschlüsselt. Freie Nachricht mit Anhang, kein eArztbrief. Angaben in faxe.kim (JSON: an, name, betreff,
 * text, kennung = Message-ID). Betreff und Text sind Vorgaben ohne Patientendaten; was die Praxis dazuschreibt, geht verschlüsselt mit.
 * Eine neue Nachricht (neu(), Quelle „kimtext“) steht in derselben Tabelle, ohne eigene Datei und mit 0 Seiten; ihr Weg ist immer KIM. Weitere PDFs: KimAnhang.
 * Genau einmal: Vor dem Senden steht der Eintrag auf „wartet“. Bricht es danach ab, ist der Ausgang ungeklärt (KIMUNKLAR, abgleichen()).
 * Nicht an einem echten Clientmodul geprüft.
 */
final class Kim {
    public const PDF_MAX = 10 * 1024 * 1024;       // die Nachricht darf 15 MB haben; Base64 macht die PDF um ein Drittel größer
    public const TEXT_MAX = 2000;
    public const NACHRICHT_MAX = 10000;            // Nachricht nur mit Text
    private const HAENGT = 600;                    // so lange (Sekunden) darf ein Versand dauern, danach ist sein Ausgang ungeklärt

    /** Gibt es ein eingeschaltetes KIM-Postfach, auch wenn die Angaben zum Senden noch fehlen? */
    public static function postfach(): bool { return (bool)array_filter(Post::alle(), static fn(array $p): bool => $p['art'] === 'kim' && $p['an']); }

    public static function bereit(): bool { return Post::kimSendefach() !== null; }

    /** Neue Nachricht ohne eigenes Dokument; PDFs können angehängt sein (KimAnhang). */
    public static function nurText(array $f): bool { return ($f['quelle'] ?? '') === 'kimtext'; }

    public static function adresse(string $roh): string {
        $a = strtolower(trim($roh));
        return preg_match('/^[a-z0-9._+-]{1,64}@[a-z0-9.-]{3,100}\.kim\.telematik$/D', $a) ? $a : '';
    }

    /** Angaben eines Eintrags: an, name, betreff, text, kennung. */
    public static function daten(array $f): array {
        $d = json_decode((string)($f['kim'] ?? ''), true);
        $d = is_array($d) ? $d : [];
        return ['an' => (string)($d['an'] ?? ''), 'name' => (string)($d['name'] ?? ''), 'betreff' => (string)($d['betreff'] ?? ''), 'text' => (string)($d['text'] ?? ''), 'kennung' => (string)($d['kennung'] ?? '')];
    }

    /** Empfänger mit KIM-Adresse aus dem Verzeichnis der Praxis: [[name, kim, symbol]]. */
    public static function empfaenger(): array {
        $o = [];
        foreach (Faxen::zentralWege() ?? [] as $w) {
            $a = self::adresse((string)($w['kim'] ?? ''));
            if ($a === '' || isset($o[$a])) continue;
            $o[$a] = ['name' => trim((string)$w['name'] . ((string)($w['bereich'] ?? '') !== '' ? ' · ' . $w['bereich'] : '')), 'kim' => $a, 'symbol' => (string)($w['symbol'] ?? '')];
        }
        return array_values($o);
    }

    /**
     * Neue Nachricht als Entwurf anlegen. $schluessel aus dem Formular: Ein doppelter Klick ergibt denselben Eintrag.
     * Liefert [Nummer, neu, Fehler]: Passt die Adresse nicht, liegt der Text trotzdem als Entwurf da.
     */
    public static function neu(array $p, string $schluessel, string $wer, string $login = ''): array {
        if (!preg_match('/^[0-9a-f]{32}$/D', $schluessel)) throw new \InvalidArgumentException('Bitte die Seite neu laden und noch einmal senden.');
        $pdo = Speicher::pdo();
        $pdo->beginTransaction();
        try {
            $s = $pdo->prepare("INSERT OR IGNORE INTO faxe (status, datei, titel, seiten, groesse, quelle, erstellt, von, geaendert, weg, schluessel) VALUES ('entwurf', ?, 'KIM-Nachricht', 0, 0, 'kimtext', ?, ?, ?, 'kim', ?)");
            $s->execute(['text-' . bin2hex(random_bytes(8)) . '.pdf', time(), mb_substr($wer, 0, 80), time(), $schluessel]);
            $neu = $s->rowCount() === 1;
            $id = (int)(Faxen::zumSchluessel($schluessel)['id'] ?? 0);
            $fehler = '';
            try { if ($neu) self::setzen($id, $p, $wer, $login); } catch (\InvalidArgumentException $e) { $fehler = $e->getMessage(); }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return [$id, $neu, $fehler];
    }

    /** Was der Eintrag selbst mitbringt: [Zahl der PDFs, Bytes]. @return array{int,int} */
    private static function eigene(array $f): array { return self::nurText($f) ? [0, 0] : [1, (int)@filesize(Faxen::pfad($f))]; }

    /**
     * KIM-Adresse eines festen Eintrags: die des Bereichs, sonst die der Einrichtung ($bid 0 = Einrichtung). null = dort steht keine. Wer einen Empfänger nur mit
     * Kennungen nennt (Verzeichnis, Telefon), bekommt hier die Adresse, die jetzt gilt. @return array{kim:string,name:string}|null
     */
    public static function zumEintrag(int $rid, int $bid): ?array {
        $haupt = $bereich = null;
        foreach (Faxen::zentralWege() ?? [] as $w) {
            if ((int)$w['rid'] !== $rid) continue;
            if ((int)($w['pos'] ?? 0) === 0) $haupt = $w;
            if ($bid > 0 && (int)$w['bid'] === $bid) $bereich = $w;
        }
        foreach ([$bereich, $haupt] as $w) if ($w && ($a = self::adresse((string)($w['kim'] ?? ''))) !== '') return ['kim' => $a, 'name' => Faxen::alsAbsender($bereich ?? $w)['name']];
        return null;
    }

    /**
     * Ein Dokument mit einem Klick per KIM senden (Aufklappfeld „Senden“): legt den Eintrag im Ausgang an und sendet ihn. $an = Name aus dem Verzeichnis oder Adresse;
     * derselbe $schluessel sendet nie zweimal. Liefert [Nummer, Fehler]: Scheitert es, liegt der Eintrag mit dem Grund im Ausgang. @return array{int,string}
     */
    public static function dokumentSenden(array $d, string $an, string $schluessel, \PraxisherzModul $k, array $wer): array {
        if (!preg_match('/^[0-9a-f]{32}$/D', $schluessel)) throw new \InvalidArgumentException('Bitte die Seite neu laden und noch einmal senden.');
        if (!self::bereit()) throw new \InvalidArgumentException('Senden per KIM ist noch nicht eingerichtet (Einrichtung → Verbindungen → KIM).');
        $roh = trim($an);
        if (self::adresse($roh) === '' && !in_array($roh, array_column(self::empfaenger(), 'name'), true)) throw new \InvalidArgumentException('Bitte den Empfänger aus der Liste wählen oder die vollständige KIM-Adresse eintragen.');
        $pdf = Dokumente::pfad($d);
        if ((int)@filesize($pdf) > self::PDF_MAX) throw new \InvalidArgumentException('Das Dokument ist für KIM zu groß (höchstens 10 MB).');
        [$id, $neu] = Faxen::nacheinander(function () use ($d, $roh, $schluessel, $wer, $pdf): array {
            if (($da = Faxen::zumSchluessel($schluessel)) !== null) return [(int)$da['id'], false];
            $id = Faxen::entwurf((string)file_get_contents($pdf), 'dokument', Dokumente::titel($d), (string)$wer['name']);
            self::schreiben($id, ['weg' => 'kim', 'schluessel' => $schluessel]);
            self::setzen($id, ['an' => $roh], (string)$wer['name']);
            return [$id, true];
        });
        if (!$neu) return [$id, ''];
        try { self::senden($id, $k, $wer, (string)($k->praxis()['name'] ?? '')); } catch (\InvalidArgumentException | \RuntimeException $e) { return [$id, $e->getMessage()]; }
        $name = self::daten((array)Faxen::eins($id));
        Dokumente::vermerken((int)$d['id'], (string)$wer['name'], 'Per KIM gesendet' . ($name['name'] !== '' ? ' an ' . $name['name'] : ''));
        return [$id, ''];
    }

    /** Neue KIM-Adresse mit Namen als feste Einrichtung ins Verzeichnis der Praxis melden (nie doppelt, nie überschreibend: Verzeichnis::festMelden). false = steht schon da. */
    public static function insVerzeichnis(string $an, string $name): bool {
        $an = self::adresse($an);
        $name = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name)), 0, 80);
        if ($an === '' || $name === '' || in_array($an, array_column(self::empfaenger(), 'kim'), true)) return false;
        if (!\PraxisherzPatienten::melden(['fest' => ['name' => $name, 'kim' => $an]])) throw new \InvalidArgumentException('Das Verzeichnis ist gerade nicht erreichbar. Es wurde nichts gesendet. Bitte noch einmal senden oder das Feld für das Verzeichnis leer lassen.');
        return true;
    }

    public static function vorgabeBetreff(string $praxis, bool $nurText = false): string { return ($nurText ? 'Nachricht' : 'Dokument') . ($praxis !== '' ? ' von ' . mb_substr($praxis, 0, 80) : ' aus der Praxis'); }
    public static function vorgabeText(string $praxis): string {
        return "Guten Tag,\n\nanbei erhalten Sie ein Dokument" . ($praxis !== '' ? " von $praxis" : '') . ".\n\nMit freundlichen Grüßen";
    }

    private static function entwurf(int $id): array {
        $f = Faxen::eins($id) ?? throw new \InvalidArgumentException('Entwurf nicht gefunden.');
        if ($f['status'] !== 'entwurf') throw new \InvalidArgumentException('Dieser Eintrag ist schon gesendet.');
        return $f;
    }

    private static function schreiben(int $id, array $felder): void {
        $felder['geaendert'] = time();
        Speicher::pdo()->prepare('UPDATE faxe SET ' . implode(', ', array_map(fn($f) => "$f = ?", array_keys($felder))) . ' WHERE id = ?')->execute([...array_values($felder), $id]);
    }

    private static function vermerk(array $f, string $wer, string $text): string {
        $v = Faxen::verlauf($f);
        $v[] = ['z' => time(), 'w' => mb_substr($wer, 0, 80), 't' => mb_substr($text, 0, 200)];
        return (string)json_encode(array_slice($v, -40), JSON_UNESCAPED_UNICODE);
    }

    /** Entwurf auf den Weg „kim“ stellen bzw. zurück (Patientenpost::wegSetzen ruft das für kim). */
    public static function wegSetzen(int $id, string $wer): void {
        $f = self::entwurf($id);
        if ($f['weg'] === 'kim') return;
        if (!self::bereit()) throw new \InvalidArgumentException('Zum Senden per KIM fehlen beim KIM-Postfach der SMTP-Port und der Mailserver für den Versand (Einrichtung → Verbindungen → KIM).');
        $d = self::daten($f);
        self::schreiben($id, ['weg' => 'kim', 'sofort' => 0, 'nummer' => '', 'name' => $d['name'] !== '' ? $d['name'] : $d['an'], 'verlauf' => self::vermerk($f, $wer, 'Weg: KIM')]);
    }

    /** Empfänger, Betreff, Text und Anhänge eines Entwurfs speichern; $login = wem neu hochgeladene Anhänge gehören. */
    public static function setzen(int $id, array $p, string $wer, string $login = ''): void {
        $f = self::entwurf($id);
        if ($f['weg'] !== 'kim') throw new \InvalidArgumentException('Dieser Entwurf geht nicht per KIM.');
        $alt = self::daten($f);
        $roh = trim((string)(is_scalar($p['an'] ?? null) ? $p['an'] : ''));
        $name = '';
        // Auswahl aus dem Verzeichnis: der Name steht für die Adresse
        foreach (self::empfaenger() as $e) if ($roh === $e['name'] || strtolower($roh) === $e['kim']) { $name = $e['name']; $roh = $e['kim']; break; }
        if ($name === '' && $roh !== '' && $roh === $alt['name'] && $alt['an'] !== '') [$name, $roh] = [$alt['name'], $alt['an']];       // gerade erst ans Verzeichnis gemeldet
        $an = self::adresse($roh);
        $falsch = $roh !== '' && $an === '';
        if ($falsch) [$an, $name] = [$alt['an'], $alt['name']];                // Text und Betreff trotzdem speichern, damit nichts Geschriebenes verloren geht
        $zeile = fn(string $k, int $max) => mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)(is_scalar($p[$k] ?? null) ? $p[$k] : ''))), 0, $max);
        if ($name === '' && $an !== '') $name = $zeile('buchname', 80);
        $text = mb_substr(trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', str_replace("\r", '', (string)(is_scalar($p['text'] ?? null) ? $p['text'] : '')))), 0, self::nurText($f) ? self::NACHRICHT_MAX : self::TEXT_MAX);
        $d = ['an' => $an, 'name' => $name, 'betreff' => $zeile('betreff', 120), 'text' => $text, 'kennung' => ''];
        if ($d !== $alt) self::schreiben($id, ['kim' => (string)json_encode($d, JSON_UNESCAPED_UNICODE), 'name' => $name !== '' ? $name : $an, 'titel' => self::nurText($f) && $d['betreff'] !== '' ? $d['betreff'] : $f['titel'],
            'verlauf' => $an !== $alt['an'] ? self::vermerk($f, $wer, 'Empfänger gewählt') : (string)$f['verlauf']]);
        if (!empty($p['anhaenge'])) KimAnhang::binden('fax', $id, $p['anhang'] ?? [], $login, self::eigene($f));
        if ($falsch) throw new \InvalidArgumentException('Das ist keine KIM-Adresse (sie endet auf .kim.telematik). Empfänger aus dem Verzeichnis wählen oder die Adresse vollständig eintragen.');
    }

    /** Senden: sofort, über das Clientmodul. Fehler bleiben am Eintrag stehen (Status fehler) und lassen sich als Entwurf erneut senden. */
    public static function senden(int $id, \PraxisherzModul $k, array $wer, string $praxis = ''): void {
        $f = self::entwurf($id);
        if ($f['weg'] !== 'kim') throw new \InvalidArgumentException('Dieser Entwurf geht nicht per KIM.');
        $fach = Post::kimSendefach() ?? throw new \InvalidArgumentException('Zum Senden per KIM fehlen beim KIM-Postfach der SMTP-Port und der Mailserver für den Versand.');
        $d = self::daten($f);
        if ($d['an'] === '') throw new \InvalidArgumentException('Bitte einen Empfänger mit KIM-Adresse wählen.');
        $nurText = self::nurText($f);
        if ($nurText && $d['text'] === '') throw new \InvalidArgumentException('Bitte einen Text schreiben.');
        $pdf = $nurText ? '' : Faxen::pfad($f);
        if (!$nurText && !is_file($pdf)) throw new \InvalidArgumentException('Das Dokument ist nicht mehr gespeichert.');
        if (!$nurText && (int)filesize($pdf) > self::PDF_MAX) throw new \InvalidArgumentException('Das Dokument ist für KIM zu groß (' . round(filesize($pdf) / 1048576, 1) . ' MB, höchstens 10 MB).');
        $weitere = KimAnhang::liste('fax', $id);
        KimAnhang::grenze(count($weitere) + self::eigene($f)[0], (int)array_sum(array_column($weitere, 'groesse')) + self::eigene($f)[1]);
        try { $dateien = [...($nurText ? [] : [['datei' => $pdf, 'name' => 'Dokument.pdf']]), ...KimAnhang::dateien('fax', $id)]; } catch (\UnexpectedValueException $e) { throw new \InvalidArgumentException($e->getMessage() . ' Bitte noch einmal anhängen.'); }
        $name = (string)($wer['name'] ?? '');
        $jetzt = time();
        // Erst in Besitz nehmen, dann senden: Ein zweiter Klick oder PC sendet nichts ein zweites Mal
        $s = Speicher::pdo()->prepare("UPDATE faxe SET status = 'wartet', stand = 'kim', auftrag_zeit = ?, geaendert = ? WHERE id = ? AND status = 'entwurf' AND weg = 'kim'");
        $s->execute([$jetzt, $jetzt, $id]);
        if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Dieser Eintrag wird gerade gesendet oder ist schon gesendet.');
        $nichtGesendet = ['status' => 'fehler', 'stand' => '', 'fertig' => $jetzt, 'von' => mb_substr($name, 0, 80)];
        try {
            $kennung = Post::kimSenden($fach, ['an' => $d['an'], 'betreff' => $d['betreff'] !== '' ? $d['betreff'] : self::vorgabeBetreff($praxis, $nurText),
                'text' => $d['text'] !== '' ? $d['text'] : self::vorgabeText($praxis), 'dateien' => $dateien], $k);
        } catch (\InvalidArgumentException $e) {                                  // Konto belegt, nichts versucht
            self::schreiben($id, ['status' => 'entwurf', 'stand' => '', 'auftrag_zeit' => 0]);
            throw $e;
        } catch (\PraxisherzUnklar $e) {
            self::schreiben($id, $nichtGesendet + ['grund' => 'KIMUNKLAR', 'fehlertext' => mb_substr($e->getMessage(), 0, 300), 'verlauf' => self::vermerk($f, $name, 'KIM: Ausgang ungeklärt')]);
            throw new \InvalidArgumentException($e->getMessage());
        } catch (\RuntimeException $e) {
            self::schreiben($id, $nichtGesendet + ['grund' => 'KIM', 'fehlertext' => mb_substr($e->getMessage(), 0, 300), 'verlauf' => self::vermerk($f, $name, 'KIM: nicht gesendet')]);
            throw new \InvalidArgumentException($e->getMessage());
        }
        $d['kennung'] = mb_substr($kennung, 0, 200);
        self::schreiben($id, ['status' => 'gesendet', 'stand' => '', 'grund' => '', 'fehlertext' => '', 'auftrag_zeit' => $jetzt, 'fertig' => $jetzt, 'von' => mb_substr($name, 0, 80),
            'kim' => (string)json_encode($d, JSON_UNESCAPED_UNICODE), 'verlauf' => self::vermerk($f, $name, 'Per KIM an das Clientmodul übergeben')]);
    }

    /** Abgebrochener Versand (Server neu gestartet, Absturz): nie von selbst noch einmal, sondern als ungeklärt zeigen. */
    public static function abgleichen(int $jetzt): void {
        foreach (Speicher::pdo()->query("SELECT * FROM faxe WHERE weg = 'kim' AND status = 'wartet' AND auftrag_zeit < " . ($jetzt - self::HAENGT))->fetchAll() as $f) self::schreiben((int)$f['id'], ['status' => 'fehler', 'stand' => '', 'grund' => 'KIMUNKLAR',
            'fertig' => $jetzt, 'fehlertext' => 'Praxisherz wurde beim Senden unterbrochen. Ob die Nachricht hinausging, ist ungeklärt.', 'verlauf' => self::vermerk($f, '', 'KIM: Ausgang ungeklärt')]);
    }

    public const RUECK_TAGE = 30;                  // so lange wird zu einer gesendeten Nachricht auf eine Unzustellbar-Meldung geachtet

    /** Message-IDs der zuletzt gesendeten Nachrichten: Damit erkennt das Abrufprogramm Unzustellbar-Meldungen dazu. */
    public static function kennungen(): array {
        $s = Speicher::pdo()->prepare("SELECT kim FROM faxe WHERE weg = 'kim' AND status = 'gesendet' AND auftrag_zeit > ? ORDER BY auftrag_zeit DESC LIMIT 200");
        $s->execute([time() - self::RUECK_TAGE * 86400]);
        return array_values(array_filter([...array_map(static fn(array $f): string => self::daten($f)['kennung'], $s->fetchAll()), ...array_column(KimAustausch::gesendete(), 'msgid')], static fn(string $x): bool => strlen($x) > 5));
    }

    private static function rueckGrund(string $code): string {
        return match (true) {
            in_array($code, ['5.1.0', '5.1.1', '5.1.2', '5.1.3', '5.1.10', '5.4.4'], true) => 'Diese KIM-Adresse gibt es nicht (mehr).',
            in_array($code, ['5.2.2', '5.2.3', '5.3.4'], true) => 'Das Postfach des Empfängers ist voll, oder die Nachricht ist ihm zu groß.',
            in_array($code, ['5.2.0', '5.2.1'], true) => 'Das Postfach des Empfängers nimmt nichts an.',
            default => 'Der Empfänger war nicht erreichbar.',
        };
    }

    /**
     * Unzustellbar-Meldung {kennung, an, code} aus dem KIM-Postfach: der gesendete Eintrag steht wieder unter „Offen“, rot und mit Grund; war sein Dokument
     * schon erledigt, geht es wieder auf. Zugeordnet wird über die Message-ID. Nennt die Meldung sie nicht, gilt der Empfänger: Gingen in den Tagen davor
     * mehrere Nachrichten an ihn, werden alle rot, mit der Bitte nachzusehen – eine verlorene Nachricht soll nie als gesendet stehen bleiben.
     */
    public static function unzustellbar(array $m, int $zeit): int {
        $zeile = static fn(string $k): string => is_string($m[$k] ?? null) ? $m[$k] : '';
        if ($zeit <= 0 || $zeit > time() + 300) $zeit = time();
        $s = Speicher::pdo()->prepare("SELECT * FROM faxe WHERE weg = 'kim' AND status = 'gesendet' AND auftrag_zeit > ? ORDER BY auftrag_zeit DESC");
        $s->execute([time() - self::RUECK_TAGE * 86400]);
        $alle = $s->fetchAll();
        $treffer = $zeile('kennung') !== '' ? array_filter($alle, static fn(array $f): bool => self::daten($f)['kennung'] === $zeile('kennung')) : [];
        // Ohne Message-ID: an diesen Empfänger, höchstens eine Woche vor der Meldung (Uhren dürfen fünf Minuten auseinandergehen)
        $an = self::adresse($zeile('an'));
        if ($zeile('kennung') === '' && $an !== '') $treffer = array_filter($alle, static fn(array $f): bool => self::daten($f)['an'] === $an
            && (int)$f['auftrag_zeit'] <= $zeit + 300 && (int)$f['auftrag_zeit'] > $zeit - 7 * 86400);
        // Antworten am KIM-Dokument und aus dem Telefon, nach denselben Regeln
        $antworten = array_filter(KimAustausch::gesendete(), static fn(array $a): bool => $zeile('kennung') !== '' ? $a['msgid'] === $zeile('kennung')
            : $an !== '' && $a['stand'] === 'gesendet' && $a['an'] === $an && (int)$a['zeit'] <= $zeit + 300 && (int)$a['zeit'] > $zeit - 7 * 86400);
        $mehrere = count($treffer) + count($antworten) > 1;
        $nachsehen = ' An diesen Empfänger gingen mehrere Nachrichten, und die Meldung nennt nicht, welche es war. Bitte im KIM-Postfach nachsehen.';
        $grund = self::rueckGrund($zeile('code'));
        foreach ($antworten as $a) KimAustausch::nichtZugestellt($a, $grund . ($mehrere ? $nachsehen : ''));
        foreach ($treffer as $f) {
            self::schreiben((int)$f['id'], ['status' => 'fehler', 'grund' => 'KIMZURUECK', 'fertig' => $zeit, 'verlauf' => self::vermerk($f, '', 'KIM: nicht zugestellt. ' . $grund),
                'fehlertext' => $grund . ($mehrere ? $nachsehen : '')]);
            if (!($d = (int)$f['dokument'] > 0 ? Dokumente::eins((int)$f['dokument']) : null)) continue;
            Dokumente::vermerken((int)$d['id'], '', 'KIM-Nachricht an ' . $f['name'] . ' nicht zugestellt. ' . $grund);
            if ($d['status'] === 'erledigt') Dokumente::oeffnen((int)$d['id'], '');
        }
        return count($treffer) + count($antworten);
    }

    /** Gescheiterten Versand zurück zu den Entwürfen. */
    public static function nochmal(int $id, string $wer): void {
        $f = Faxen::eins($id) ?? throw new \InvalidArgumentException('Eintrag nicht gefunden.');
        if ($f['weg'] !== 'kim' || $f['status'] !== 'fehler' || (!self::nurText($f) && !is_file(Faxen::pfad($f)))) throw new \InvalidArgumentException('Dieser Eintrag lässt sich nicht erneut senden.');
        self::schreiben($id, ['status' => 'entwurf', 'stand' => '', 'grund' => '', 'fehlertext' => '', 'verlauf' => self::vermerk($f, $wer, 'Zurück zu den Entwürfen')]);
    }
}
