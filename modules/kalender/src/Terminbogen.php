<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Fragebogen zum Termin: Hat ein Anlass einen Fragebogen, geht er nach dem Vergeben per SMS hinaus, die Antworten stehen danach am Termin. Bögen, Versand und Antwortseite gehören dem Modul
 * Fragebogen (dort Kurzbogen.php); ausgetauscht wird über den Ordner fragebogen_kalender (docs/MODUL-SCHNITTSTELLE.md), Angaben zum Patienten und Antworten darin immer verschlüsselt.
 * Alles, was hier ankommt, darf zweimal ankommen.
 * Der Bogen gehört zum Anlass oder, ohne einen solchen, zur Terminart (fuerTermin). Von selbst geht er nur auf einem Weg hinaus: Mit der Buchung, in derselben Schreibsperre, kommt der Termin in bogen_faellig
 * (vormerken), nachholen() schickt ihn. Geht es nicht, steht der Grund dort und am Termin, bis es geht oder jemand „Fragebogen schicken“ drückt.
 */
final class Terminbogen {
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_kalender';
    /** Die Liste gilt eine Stunde; der Abgleich im Modul Fragebogen erneuert sie alle zehn Minuten. */
    public const FRISCH = 3600;
    private const MAX = 400000;
    /** So kurz vor dem Termin geht keiner mehr von selbst hinaus (Sekunden) */
    private const MINDEST = 7200;
    /** Derselbe Bogen geht an denselben Patienten in dieser Zeit nur einmal von selbst (Tage) */
    private const NICHT_WIEDER = 30;
    /** So steht es am Termin, wenn der Patient denselben Bogen schon hat; er geht dann nicht später von selbst hinaus (nachholen) */
    private const SCHON = 'Derselbe Fragebogen ging in den letzten ' . self::NICHT_WIEDER . ' Tagen schon hinaus.';
    /** Was bei der Buchung nicht ging, versucht die Pflege nur zu diesen Stunden noch einmal (wie die Erinnerungen); eine Buchung schickt ihn gleich */
    private const TAGS = [8, 20];
    private const WER = ['online' => 'Online-Buchung', 'telefon' => 'Telefonmenü', 'team' => 'Kalender'];
    public const VERALTET = 'Bitte das Modul Fragebogen aktualisieren.';
    /** Bedingung in terminboegen: Der Patient dieses Termins hat einen gültigen Fragebogen. geloest = er gehörte dem Patienten, der hier vorher stand */
    private const GILT = "stand IN ('unterwegs', 'pruefen', 'da') AND melden <> 'zurueck' AND geloest = 0";
    private const FERTIG = ['da', 'zurueck', 'fehler'];
    /** Texte in der Tagesliste, ohne Titel des Bogens */
    public const STAENDE = ['unterwegs' => 'Fragebogen verschickt', 'pruefen' => 'Fragebogen ausgefüllt, bitte im Modul Fragebogen freigeben', 'da' => 'Fragebogen ausgefüllt', 'abgelaufen' => 'Fragebogen nicht ausgefüllt', 'zurueck' => 'Fragebogen zurückgezogen', 'fehler' => 'Fragebogen nicht verschickt'];

    private static function ordner(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    /** link = Bögen, für die es einen Link ohne SMS gibt (nurLink). @return array{boegen:array<int,array{id:int, titel:string, symbol:string, ab:int}>, schluessel:string, kann:list<string>, link:list<int>}|array{} [] = Modul Fragebogen fehlt oder sein Abgleich steht */
    private static function angebot(): array {
        if (!self::ordner()) return [];
        $d = json_decode((string)@file_get_contents(self::$austausch . '/kurzboegen.json'), true);
        $schluessel = is_array($d) ? base64_decode((string)($d['schluessel'] ?? ''), true) : false;
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_int($d['zeit'] ?? null) || abs(time() - $d['zeit']) > self::FRISCH || !is_string($schluessel) || strlen($schluessel) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) return [];
        $o = [];
        foreach (array_slice((array)($d['boegen'] ?? []), 0, 200) as $b) if (is_array($b) && is_int($b['id'] ?? null) && is_string($b['titel'] ?? null) && $b['titel'] !== '')
            $o[$b['id']] = ['id' => $b['id'], 'titel' => mb_substr($b['titel'], 0, 120), 'symbol' => is_string($b['symbol'] ?? null) && preg_match('/^[a-z0-9-]{1,40}$/D', $b['symbol']) ? $b['symbol'] : 'dokument', 'ab' => max(0, (int)($b['ab'] ?? 0))];
        return ['boegen' => $o, 'schluessel' => $schluessel, 'kann' => array_values(array_filter((array)($d['kann'] ?? []), 'is_string')), 'link' => array_values(array_filter((array)($d['link'] ?? []), 'is_int')), 'labor' => array_values(array_filter((array)($d['labor'] ?? []), 'is_int'))];
    }

    /** Eingeschaltete Fragebögen. @return array<int,array{id:int, titel:string, symbol:string, ab:int}> */
    public static function liste(): array { return self::angebot()['boegen'] ?? []; }

    /** Versteht das Modul Fragebogen das schon? neutral = SMS ohne Bezug an eine nicht hinterlegte Nummer, aenderungen = Absage und spätere Zuordnung */
    public static function kann(string $was): bool { return in_array($was, self::angebot()['kann'] ?? [], true); }

    /** Eingeschaltete Fragebögen mit Zusatzwerten zur Blutabnahme (Blutabnahme). @return list<int> */
    public static function labor(): array { return self::angebot()['labor'] ?? []; }

    /** Fragebogen, der zu diesen Anlässen gehört (der erste, den es gerade gibt). @param list<int> $anliegen */
    public static function zu(array $anliegen): ?array {
        if (!$anliegen) return null;
        $liste = self::liste();
        foreach (Speicher::zeilen('SELECT bogen FROM anliegen WHERE bogen IS NOT NULL AND id IN (SELECT value FROM json_each(?)) ORDER BY pos, id', [json_encode(array_values($anliegen))]) as $z) if (isset($liste[(int)$z['bogen']])) return $liste[(int)$z['bogen']];
        return null;
    }

    /** Fragebogen der Terminart, den es gerade gibt */
    public static function derArt(array $art): ?array { return ($art['bogen'] ?? null) === null ? null : self::liste()[(int)$art['bogen']] ?? null; }

    /** Welcher Bogen gehört zu diesem Termin? War der Patient dazu eingeladen, gelten die Bögen der Einladung (Feld boegen); sonst der des Anlasses, dann der der Terminart, nie mehrere davon. @param array<string,mixed> $t Termine::eins() */
    public static function fuerTermin(array $t): ?array { return self::ausEinladung((int)$t['id']) ?? self::zu(array_map('intval', array_column($t['anliegen'], 'id'))) ?? self::derArt((array)Terminarten::eine((string)$t['terminart'])); }

    /** @return array{id:int, titel:string, symbol:string, ab:int, boegen:list<int>}|null null = es gibt keine Einladung oder ihre Bögen sind ausgeschaltet */
    private static function ausEinladung(int $termin): ?array {
        $b = ($ids = Einladung::boegen($termin)) ? array_values(array_intersect_key(self::liste(), array_flip($ids))) : [];
        return $b ? ['titel' => count($b) === 1 ? $b[0]['titel'] : 'Fragebögen zum Termin', 'ab' => max(array_column($b, 'ab')), 'boegen' => array_column($b, 'id')] + $b[0] : null;
    }

    /** Bei der Buchung auf der Homepage von selbst mitschicken? Vorgabe aus. */
    public static function online(): bool { return Speicher::wert('bogen_online') === '1'; }

    // ---- Schicken ---------------------------------------------------------------------------------------------------

    /** Schlüsselpaar für die Antworten; der geheime Teil liegt verschlüsselt in der Datenbank. */
    private static function paar(\PraxisherzModul $k): string {
        $g = Speicher::wert('bogen_geheim');
        if ($g !== '') return (string)base64_decode($k->entschluesseln($g, 'terminbogen'), true);
        return Speicher::schreiben(static function () use ($k): string {
            if (($g = Speicher::wert('bogen_geheim')) !== '') return (string)base64_decode($k->entschluesseln($g, 'terminbogen'), true);      // eben von einem anderen Klick angelegt
            $p = sodium_crypto_box_keypair();
            Speicher::setzen('bogen_geheim', $k->verschluesseln(base64_encode($p), 'terminbogen'));
            return $p;
        });
    }

    /** Erst anderer Name, dann umbenennen: Das andere Modul sieht nie eine halbe Datei. */
    private static function schreiben(string $datei, string $inhalt): bool {
        $o = dirname($datei);
        if (!is_dir($o) && !@mkdir($o, 0770) && !is_dir($o)) return false;
        if ($o !== self::$austausch) @chmod($o, 0770);
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); return false; }
        @chmod($tmp, 0660);
        return @rename($tmp, $datei);
    }

    /**
     * Fragebogen zu diesem Termin schicken. An eine Nummer, die nicht beim Patienten hinterlegt ist, sagt die SMS nur, dass es Fragen gibt (wohin()).
     * $warten = Sekunden, bis er hinausgeht (solange „Rückgängig“ dasteht), $auto = von selbst nach einer Buchung (online | telefon | team), '' = jemand hat geklickt.
     * $einmal = nicht, wenn der Patient denselben Bogen schon hat: 1 = in den letzten 30 Tagen, 2 = noch nie einen gültigen. $nur = genau diesen Bogen, auch wenn schon einer ausgefüllt ist (ergaenzen). @return string Titel; wirft InvalidArgumentException mit dem Grund
     */
    public static function schicken(\PraxisherzModul $k, int $id, int $warten, string $wer, string $auto = '', int $einmal = 0, int $nur = 0): string {
        $t = Termine::eins($k, $id);
        if (!$t || !in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)) throw new \InvalidArgumentException('Der Termin gilt nicht mehr.');
        $b = $nur ? self::liste()[$nur] ?? null : self::fuerTermin($t);
        $gilt = $nur ? "stand IN ('unterwegs', 'pruefen') AND melden <> 'zurueck' AND geloest = 0" : self::GILT;
        if (!$b) throw new \InvalidArgumentException('Zu diesem Termin gibt es gerade keinen eingeschalteten Fragebogen.');
        if (Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE termin = ? AND ' . $gilt, [$id])) throw new \InvalidArgumentException('Zu diesem Termin ist schon ein Fragebogen unterwegs.');
        $p = $t['patient'];
        if ($auto !== '' && $t['beginn'] - Zeit::jetzt() < self::MINDEST) throw new \InvalidArgumentException('Der Termin war in weniger als zwei Stunden.');
        if ($t['menue'] && $p['nachname'] === Angaben::OHNE_NAMEN) throw new \InvalidArgumentException('Wartet auf die Zuordnung des Patienten.');
        if ($p['geburtsdatum'] === '' || trim($p['nachname']) === '') throw new \InvalidArgumentException('Für den Fragebogen fehlen Name oder Geburtsdatum.');
        $alter = (int)(new \DateTimeImmutable($p['geburtsdatum']))->diff(new \DateTimeImmutable(Zeit::heute()))->y;
        if ($b['ab'] > $alter) throw new \InvalidArgumentException('Der Fragebogen ist erst ab ' . $b['ab'] . ' Jahren.');
        [$handy, $neutral] = self::wohin($t);
        if ($einmal && self::schonGeschickt($k, $t, $b['id'], $neutral, $einmal === 2)) throw new \InvalidArgumentException(self::SCHON);
        $auftrag = bin2hex(random_bytes(16));
        $kennung = (string)Speicher::zeile('SELECT kennung FROM termine WHERE id = ?', [$id])['kennung'];
        $klar = (string)json_encode(['auftrag' => $auftrag, 'anliegen' => $kennung, 'bogen' => $b['id'], 'name' => trim($p['vorname'] . ' ' . $p['nachname']), 'geburtsdatum' => $p['geburtsdatum'], 'nummer' => ltrim($p['nummer'], '0'),
            'geschlecht' => $neutral ? '' : (string)(Kontakt::eintrag($p)['geschlecht'] ?? ''), 'telefon' => $handy, 'wer' => $wer]
            // selbst = Name, Geburtsdatum und Nummer hat der Patient angegeben: Dort wartet der ausgefüllte Bogen, bis das Team ihn zuordnet
            + (isset($b['boegen']) ? ['boegen' => $b['boegen'], 'titel' => 'neutral'] : []) + ($neutral ? ['neutral' => true] : []) + ($nur ? ['ergaenzen' => true] : []) + (in_array($t['quelle'], ['homepage', 'telefon'], true) && $t['handy_von'] !== 'team' ? ['selbst' => true] : []), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!self::antwortSchluessel($k)) throw new \InvalidArgumentException('Der Fragebogen ließ sich nicht ablegen.');
        // Zuerst merken, dann ablegen: So findet jede Antwort ihren Termin. Klicken zwei zugleich, geht nur einer hinaus; wurde eben abgesagt, keiner.
        if (!Speicher::tun("INSERT INTO terminboegen(auftrag, termin, bogen, stand, zeit, daten, wer, neutral) SELECT ?, t.id, ?, 'unterwegs', CAST(? AS INTEGER), ?, ?, CAST(? AS INTEGER) FROM termine t WHERE t.id = ? AND t.stand IN ('gebucht', 'vorgemerkt') AND NOT EXISTS (SELECT 1 FROM terminboegen WHERE termin = t.id AND " . $gilt . ")", [$auftrag, $b['id'], time(), $k->verschluesseln((string)json_encode(['titel' => $b['titel']], JSON_UNESCAPED_UNICODE), 'termin'), mb_substr($wer, 0, 120), (int)$neutral, $id])) throw new \InvalidArgumentException('Der Termin wurde eben geändert, oder ein Fragebogen ist schon unterwegs.');
        if (!self::schreiben(self::$austausch . '/auftraege/' . $auftrag . '.json', (string)json_encode(['format' => 1, 'anliegen' => $kennung, 'ab' => time() + max(0, min(110, $warten)), 'box' => base64_encode(sodium_crypto_box_seal($klar, self::angebot()['schluessel'] ?? ''))]))) {
            Speicher::tun('DELETE FROM terminboegen WHERE auftrag = ?', [$auftrag]);
            throw new \InvalidArgumentException('Der Fragebogen ließ sich nicht ablegen. Es ging nichts hinaus.');
        }
        Speicher::tun('DELETE FROM bogen_faellig WHERE termin = ?', [$id]);
        return $b['titel'];
    }

    /** Den Fragebogen noch einmal schicken, um etwas zu ergänzen (Blutabnahme::erinnern). Ein noch offener Link gilt danach nicht mehr; ein ausgefüllter bleibt am Termin, bis die neue Antwort da ist. Wirft wie schicken(), dann bleibt alles. */
    public static function ergaenzen(\PraxisherzModul $k, int $id, int $bogen, string $wer): void {
        Speicher::schreiben(static function () use ($k, $id, $bogen, $wer): void {
            self::wohin((array)Termine::eins($k, $id));                                               // erst sehen, ob es überhaupt geht
            foreach (Speicher::zeilen("SELECT auftrag FROM terminboegen WHERE termin = ? AND stand = 'unterwegs' AND melden <> 'zurueck' AND geloest = 0", [$id]) as $z) Speicher::tun("UPDATE terminboegen SET melden = 'zurueck', melden_ab = 0 WHERE auftrag = ?", [$z['auftrag']]);
            self::schicken($k, $id, 0, $wer, nur: $bogen);
        });
    }

    /** Damit antwortet das Modul Fragebogen. @return bool liegt bereit */
    private static function antwortSchluessel(\PraxisherzModul $k): bool {
        $pub = base64_encode(sodium_crypto_box_publickey(self::paar($k)));
        return @file_get_contents(self::$austausch . '/antwort-schluessel') === $pub || self::schreiben(self::$austausch . '/antwort-schluessel', $pub);
    }

    /**
     * Nur einen Link holen, für die Nachricht des Recalls (Einladung::bogenHolen): Es geht keine SMS hinaus, der Titel ist neutral, und der Bogen gilt bis $bis. Die Adresse kommt mit der Antwort „bereit“.
     * @param list<int> $boegen @param array{nummer:string, vorname:string, nachname:string, geburtsdatum:string} $p @return bool false = geht gerade nicht
     */
    public static function nurLink(\PraxisherzModul $k, string $auftrag, string $anliegen, array $boegen, array $p, string $bis): bool {
        if (!($a = self::angebot())) return false;
        $alter = (int)(new \DateTimeImmutable($p['geburtsdatum']))->diff(new \DateTimeImmutable(Zeit::heute()))->y;
        $boegen = array_values(array_filter($boegen, static fn(int $b): bool => in_array($b, $a['link'], true) && ($a['boegen'][$b]['ab'] ?? 0) <= $alter));
        if (!$boegen || !self::antwortSchluessel($k)) return false;
        $klar = (string)json_encode(['auftrag' => $auftrag, 'anliegen' => $anliegen, 'bogen' => $boegen[0], 'boegen' => $boegen, 'name' => trim($p['vorname'] . ' ' . $p['nachname']), 'geburtsdatum' => $p['geburtsdatum'], 'nummer' => ltrim($p['nummer'], '0'),
            'geschlecht' => (string)(Kontakt::eintrag($p)['geschlecht'] ?? ''), 'telefon' => '', 'wer' => 'Recall', 'nur_link' => true, 'titel' => 'neutral', 'gilt_bis' => $bis], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return self::schreiben(self::$austausch . '/auftraege/' . $auftrag . '.json', (string)json_encode(['format' => 1, 'anliegen' => $anliegen, 'ab' => time(), 'box' => base64_encode(sodium_crypto_box_seal($klar, $a['schluessel']))]));
    }

    /** Bogen, der noch am Link hängt, ungültig machen (Einladung). */
    public static function linkWeg(\PraxisherzModul $k, string $auftrag, string $einladung): void {
        if (@unlink(self::$austausch . '/auftraege/' . $auftrag . '.json') || !self::kann('aenderungen')) return;
        self::aenderung($auftrag, ['auftrag' => $auftrag, 'art' => 'zurueck', 'einladung' => $einladung]);
    }

    private static function aenderung(string $auftrag, array $was): bool {
        $box = base64_encode(sodium_crypto_box_seal((string)json_encode($was, JSON_UNESCAPED_UNICODE), self::angebot()['schluessel'] ?? ''));
        return self::schreiben(self::$austausch . '/aenderungen/' . bin2hex(random_bytes(16)) . '.json', (string)json_encode(['format' => 1, 'auftrag' => $auftrag, 'box' => $box]));
    }

    /** Der Bogen aus der Einladung gehört jetzt zu diesem Termin (in der Schreibsperre von Einladung::gebucht); weitere Antworten kommen hier an. */
    public static function vomLink(\PraxisherzModul $k, int $termin, string $auftrag, int $bogen, string $stand, int $zeit, array $daten, bool $achtung): void {
        Speicher::tun('INSERT INTO terminboegen(auftrag, termin, bogen, stand, zeit, daten, warn, wer) VALUES(?, CAST(? AS INTEGER), CAST(? AS INTEGER), ?, CAST(? AS INTEGER), ?, CAST(? AS INTEGER), ?)',
            [$auftrag, $termin, $bogen, $stand, $zeit, $k->verschluesseln((string)json_encode(array_filter($daten) + ['titel' => 'Fragebogen'], JSON_UNESCAPED_UNICODE), 'termin'), (int)$achtung, 'Recall']);
        if ($stand === 'da' && ($l = Laborwunsch::pruefen($daten['labor'] ?? null))) Laborwunsch::uebernehmen($k, $termin, $l, $zeit);
    }

    /**
     * An welche Nummer, und darf die SMS den Bogen beim Namen nennen? Hinterlegte Nummer: ja. Sonst neutral. Bei der Erstvorstellung, die jemand selbst online gebucht hat, immer neutral und immer an die Nummer,
     * die er eingetippt hat: Sonst sähe man der SMS an, ob es den Patienten hier schon gibt. Wirft InvalidArgumentException, wenn es gar nicht geht. @return array{0:string, 1:bool}
     */
    private static function wohin(array $t): array {
        if ($t['quelle'] === 'homepage' && $t['handy_von'] !== 'team' && (int)(Terminarten::eine((string)$t['terminart'])['neu'] ?? 0)) {
            if ($t['handy'] === '') throw new \InvalidArgumentException('Keine Handynummer eingetragen.');
            if (Speicher::zahl("SELECT COUNT(*) FROM klaeren WHERE termin = ? AND grund = 'oft'", [$t['id']])) throw new \InvalidArgumentException('An diese Handynummer gingen heute schon mehrere SMS.');
            if (!self::kann('neutral')) throw new \InvalidArgumentException(self::VERALTET);
            return [$t['handy'], true];
        }
        $sms = Kontakt::sms($t);
        if ($sms['grund'] !== '') throw new \InvalidArgumentException($sms['grund']);
        if ($sms['keine']) throw new \InvalidArgumentException('Der Patient möchte keine SMS.');
        if ($sms['eigen']) return [$sms['handy'], false];
        if (!Kontakt::vonSelbst($sms)) throw new \InvalidArgumentException('Die Handynummer ist nicht beim Patienten hinterlegt.');
        if (!self::kann('neutral')) throw new \InvalidArgumentException('Die Handynummer ist nicht beim Patienten hinterlegt. ' . self::VERALTET);
        return [$sms['handy'], true];
    }

    /** Ging derselbe Bogen in letzter Zeit schon an ihn? $je = egal wann und auch ein abgelaufener; nur einer, der mit der Absage seines Termins zurückgezogen wurde, zählt nicht. $genau = nur, wenn auch die Nummer dieselbe ist: Wer mit fremdem Namen bucht, darf daraus nichts lernen. */
    private static function schonGeschickt(\PraxisherzModul $k, array $t, int $bogen, bool $genau, bool $je): bool {
        foreach (Speicher::zeilen("SELECT DISTINCT t.id FROM terminboegen b JOIN termine t ON t.id = b.termin WHERE b.geloest = 0 AND b.bogen = ? AND t.id <> CAST(? AS INTEGER) AND b.zeit > CAST(? AS INTEGER) AND " . ($je ? "b.stand <> 'fehler' AND NOT (b.stand = 'zurueck' AND t.stand = 'abgesagt')" : "b.stand IN ('unterwegs', 'pruefen', 'da') AND b.melden <> 'zurueck'") . " AND t.person IN (SELECT value FROM json_each(?))",
            [$bogen, $t['id'], $je ? 0 : time() - self::NICHT_WIEDER * 86400, json_encode(Termine::personenVon($k, $t['patient']))]) as $z) if (!$genau || (Termine::eins($k, (int)$z['id'])['handy'] ?? '') === $t['handy']) return true;
        return false;
    }

    // ---- Von selbst -------------------------------------------------------------------------------------------------

    /** Soll der Bogen dieses Termins von selbst hinaus? Nach einer Einladung immer. Terminart: Schalter „von selbst“. Anlass: derselbe Schalter oder, nach einer Buchung auf der Homepage, der bei den Anlässen. */
    public static function vonSelbst(int $id, string $quelle): bool {
        if (Einladung::boegen($id)) return true;
        $a = Speicher::zeile('SELECT a.bogen, a.bogen_auto, EXISTS (SELECT 1 FROM termin_anliegen x JOIN anliegen n ON n.id = x.anliegen WHERE x.termin = t.id AND n.bogen IS NOT NULL) AS anlass FROM termine t JOIN terminarten a ON a.kennung = t.terminart WHERE t.id = ?', [$id]);
        return $a !== null && ((int)$a['bogen_auto'] === 1 && ($a['bogen'] !== null || (int)$a['anlass'] === 1) || ((int)$a['anlass'] === 1 && $quelle === 'online' && self::online()));
    }

    /** Mit der Buchung vormerken (in derselben Schreibsperre); $warten = Sekunden, solange „Rückgängig“ dasteht. Hinaus geht er erst mit nachholen(). */
    public static function vormerken(int $id, string $quelle, int $warten = 0): void {
        if (Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE termin = ? AND ' . self::GILT, [$id])) return;      // kam mit der Einladung
        if (self::vonSelbst($id, $quelle)) Speicher::tun('INSERT OR REPLACE INTO bogen_faellig(termin, quelle, zeit) VALUES(CAST(? AS INTEGER), ?, CAST(? AS INTEGER))', [$id, $quelle, $warten ? time() + $warten : 0]);
    }

    /** Am Termin hat sich etwas geändert (Patient zugeordnet, Nummer eingetragen): noch einmal versuchen. Hat er ihn schon, bleibt es dabei. */
    public static function nochmal(int $id): void { Speicher::tun("UPDATE bogen_faellig SET grund = '' WHERE termin = ? AND grund NOT IN ('', ?)", [$id, self::SCHON]); }

    /** Vorgemerkte Fragebögen schicken und Änderungen melden: nach jeder Buchung und jedem Klick, dazu stündlich ($alle = auch die, bei denen es bisher nicht ging,
     * aber nur tagsüber). Ohne Vorgemerktes schreibt es nichts. Ist „geht von selbst mit“ inzwischen aus, geht nichts mehr hinaus. Hat der Patient denselben Bogen schon, wartet dieser höchstens 30 Tage und nur
     * darauf, dass der andere mit seinem Termin zurückgezogen wird. */
    public static function nachholen(\PraxisherzModul $k, bool $alle = false): void {
        $stunde = intdiv(Zeit::minuteVon(Zeit::jetzt()), 60);
        $alle = $alle && $stunde >= self::TAGS[0] && $stunde < self::TAGS[1];
        foreach (Speicher::zeilen('SELECT f.*, t.stand, t.ende FROM bogen_faellig f JOIN termine t ON t.id = f.termin' . ($alle ? '' : " WHERE f.grund = ''") . ' ORDER BY f.termin LIMIT 200') as $z) {
            $id = (int)$z['termin']; $grund = ''; $schon = $z['grund'] === self::SCHON;
            if (!in_array($z['stand'], ['gebucht', 'vorgemerkt'], true) || (int)$z['ende'] <= Zeit::jetzt() || (!(int)$z['wieder'] && !self::vonSelbst($id, (string)$z['quelle'])) || ($schon && (int)$z['zeit'] < time() - self::NICHT_WIEDER * 86400)) { Speicher::tun('DELETE FROM bogen_faellig WHERE termin = ?', [$id]); continue; }
            try { self::schicken($k, $id, max(0, (int)$z['zeit'] - time()), self::WER[$z['quelle']], (string)$z['quelle'], $schon ? 2 : 1); }
            catch (\InvalidArgumentException $e) { $grund = $e->getMessage(); }
            if ($grund === '' || $grund === $z['grund']) continue;
            // Hat ihn eben jemand anderes geschickt, ist nichts offen
            if (Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE termin = ? AND ' . self::GILT, [$id])) Speicher::tun('DELETE FROM bogen_faellig WHERE termin = ?', [$id]);
            else Speicher::tun('UPDATE bogen_faellig SET grund = ?, zeit = CASE WHEN CAST(? AS INTEGER) THEN CAST(? AS INTEGER) ELSE zeit END WHERE termin = ?', [mb_substr($grund, 0, 200), (int)($grund === self::SCHON), time(), $id]);
        }
        self::aendern($k);
    }

    /** Warum ist der Fragebogen noch nicht hinaus? '' = nichts offen. */
    public static function offen(int $id): string { $z = Speicher::zeile('SELECT grund FROM bogen_faellig WHERE termin = ?', [$id]); return !$z ? '' : ((string)$z['grund'] ?: 'Wird gleich verschickt.'); }

    /** Absage oder spätere Zuordnung dem Modul Fragebogen melden (Ordner aenderungen/). Kann es das noch nicht, bleibt es vorgemerkt. */
    private static function aendern(\PraxisherzModul $k): void {
        $offen = Speicher::zeilen("SELECT b.*, t.stand AS termin_stand, t.person FROM terminboegen b JOIN termine t ON t.id = b.termin WHERE b.melden <> '' AND b.melden_ab <= CAST(? AS INTEGER) ORDER BY b.auftrag LIMIT 50", [time()]);
        if (!$offen || !self::kann('aenderungen')) return;
        foreach ($offen as $z) {
            // Ab der Übergabe gilt der Link nicht mehr: Gilt der Termin danach wieder, braucht der Patient einen neuen. War er schneller, zählen seine Antworten trotzdem (annehmen).
            $fertig = ["UPDATE terminboegen SET melden = '', stand = CASE WHEN melden = 'zurueck' THEN 'zurueck' ELSE stand END WHERE auftrag = ? AND melden = ?", [$z['auftrag'], $z['melden']]];
            $was = ['auftrag' => $z['auftrag'], 'art' => $z['melden'], 'einladung' => self::auf($k, $z)['einladung']];
            if ($z['melden'] === 'patient') { $p = Termine::patientVon($k, (int)$z['person']); $was += ['nummer' => ltrim($p['nummer'], '0'), 'name' => trim($p['vorname'] . ' ' . $p['nachname']), 'geburtsdatum' => $p['geburtsdatum']]; }
            if (self::aenderung((string)$z['auftrag'], $was)) Speicher::tun(...$fertig);
        }
    }

    /**
     * Der Patient steht jetzt fest (in der Schreibsperre von Termine::zuordnen): Seine Nummer kommt an den schon verschickten Bogen, ein wartender geht hinaus. $anderer = der Termin gehörte bisher
     * jemand anderem (oder jetzt niemandem mehr): Dessen Bogen und Antworten gehören nicht mehr hierher, ein offener Link gilt nicht mehr, und war einer vorgesehen, bekommt der richtige Patient einen eigenen.
     */
    public static function zugeordnet(int $id, bool $mitNummer, bool $anderer, string $quelle): void {
        if ($anderer) {
            Laborwunsch::weg($id);
            $offen = Speicher::zahl('SELECT COUNT(*) FROM bogen_faellig WHERE termin = ?', [$id]);
            $war = Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE termin = ? AND ' . self::GILT, [$id]);
            self::zurueckziehen($id);
            if ($offen || $war) self::faellig($id, $quelle, (bool)$war);
            Speicher::tun('UPDATE terminboegen SET geloest = 1, warn = 0, daten = CASE WHEN melden = \'\' THEN \'\' ELSE daten END WHERE termin = ? AND geloest = 0', [$id]);
        } elseif ($mitNummer) Speicher::tun("UPDATE terminboegen SET melden = 'patient', melden_ab = 0 WHERE termin = ? AND stand IN ('unterwegs', 'pruefen', 'da') AND melden <> 'zurueck' AND geloest = 0", [$id]);
        self::nochmal($id);
    }

    private static function faellig(int $id, string $quelle, bool $wieder = false): void { Speicher::tun('INSERT OR REPLACE INTO bogen_faellig(termin, quelle, zeit, wieder) VALUES(CAST(? AS INTEGER), ?, 0, CAST(? AS INTEGER))', [$id, $quelle, (int)$wieder]); }

    /**
     * Abgesagter Termin gilt wieder: genau das, was bei der Absage vorgemerkt oder verschickt war. Ist der Link noch nicht zurückgezogen, gilt er weiter; sonst geht ein neuer hinaus.
     * War keiner vorgesehen oder hatte das Team den Haken herausgenommen, bleibt es dabei.
     */
    public static function wieder(int $id): void {
        $war = (string)(Speicher::zeile('SELECT bogen_wieder FROM termine WHERE id = ?', [$id])['bogen_wieder'] ?? '');
        Speicher::tun("UPDATE termine SET bogen_wieder = '' WHERE id = ?", [$id]);
        Speicher::tun("UPDATE terminboegen SET melden = '' WHERE termin = ? AND melden = 'zurueck' AND geloest = 0", [$id]);
        if ($war !== '' && !Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE termin = ? AND ' . self::GILT, [$id])) self::faellig($id, rtrim($war, '+'), str_ends_with($war, '+'));
    }

    /** Termin abgesagt oder zurückgenommen (in der Schreibsperre): Was noch nicht hinausging, geht auch nicht mehr hinaus. Ist der Link schon verschickt, gilt er nach $warten Sekunden („Rückgängig“) nicht mehr; Ausgefülltes bleibt. */
    public static function anhalten(int $termin, int $warten = 0): void {
        $q = Speicher::zeile('SELECT f.quelle AS vorgemerkt, f.wieder, t.quelle FROM termine t LEFT JOIN bogen_faellig f ON f.termin = t.id WHERE t.id = ?', [$termin]);
        $war = self::zurueckziehen($termin, $warten);
        if ($q) Speicher::tun('UPDATE termine SET bogen_wieder = ? WHERE id = ?', [$war ? self::quelle((string)$q['quelle']) . '+' : ($q['vorgemerkt'] === null ? '' : $q['vorgemerkt'] . ((int)$q['wieder'] ? '+' : '')), $termin]);
    }

    /** Woher kam der Termin, in den Worten von bogen_faellig? @param string $q termine.quelle */
    public static function quelle(string $q): string { return ['homepage' => 'online', 'telefon' => 'telefon'][$q] ?? 'team'; }

    /** „Rückgängig“ gleich nach dem Klick: Der Auftrag liegt noch da und wird zurückgeholt. @return bool false = zu spät, dann bleibt alles, wie es ist */
    public static function zuruecknehmen(int $termin): bool {
        foreach (Speicher::zeilen("SELECT auftrag FROM terminboegen WHERE termin = ? AND stand = 'unterwegs' AND geloest = 0", [$termin]) as $z) {
            if (!@unlink(self::$austausch . '/auftraege/' . $z['auftrag'] . '.json')) return false;
            Speicher::tun('DELETE FROM terminboegen WHERE auftrag = ?', [$z['auftrag']]);
        }
        return true;
    }

    /** Vormerkung streichen, offenen Bogen zurückholen oder seinen Link ab dann ungültig machen. @return bool war einer verschickt und noch offen? */
    private static function zurueckziehen(int $termin, int $warten = 0): bool {
        Speicher::tun('DELETE FROM bogen_faellig WHERE termin = ?', [$termin]);
        $offen = Speicher::zeilen("SELECT auftrag FROM terminboegen WHERE termin = ? AND stand = 'unterwegs' AND geloest = 0", [$termin]);
        foreach ($offen as $z)
            if (@unlink(self::$austausch . '/auftraege/' . $z['auftrag'] . '.json')) Speicher::tun('DELETE FROM terminboegen WHERE auftrag = ?', [$z['auftrag']]);
            else Speicher::tun("UPDATE terminboegen SET melden = 'zurueck', melden_ab = CAST(? AS INTEGER) WHERE auftrag = ?", [$warten ? time() + $warten : 0, $z['auftrag']]);
        return $offen !== [];
    }

    // ---- Antworten --------------------------------------------------------------------------------------------------

    /** Antworten abholen (beim Öffnen der Tagesliste und stündlich). Liefert die Zahl der Änderungen; ohne neue Datei schreibt es nichts. */
    public static function einsammeln(\PraxisherzModul $k): int {
        if (!self::ordner()) return 0;
        $dateien = @glob(self::$austausch . '/antworten/*.json.enc') ?: [];
        usort($dateien, static fn(string $a, string $b): int => ((int)@filemtime($a) <=> (int)@filemtime($b)) ?: strcmp($a, $b));
        $n = 0;
        foreach (array_slice($dateien, 0, 50) as $f) {
            if (!preg_match('/^([0-9a-f]{32})-[0-9a-f]{6}\.json\.enc$/D', basename($f), $m) || is_link($f) || (int)@filesize($f) > self::MAX) { @unlink($f); continue; }
            $roh = base64_decode((string)@file_get_contents($f), true);
            $klar = is_string($roh) && strlen($roh) > SODIUM_CRYPTO_BOX_SEALBYTES ? sodium_crypto_box_seal_open($roh, self::paar($k)) : false;
            $x = $klar === false ? null : self::pruefen((array)json_decode($klar, true));
            if ($x !== null && $x['auftrag'] === $m[1]) $n += (int)self::annehmen($k, $x);
            @unlink($f);
        }
        return $n;
    }

    /** Zweimal Angekommenes und Überholtes ändert nichts. */
    private static function annehmen(\PraxisherzModul $k, array $x): bool {
        return Speicher::schreiben(static function () use ($k, $x): bool {
            $z = Speicher::zeile('SELECT b.*, t.kennung, t.ersetzt FROM terminboegen b JOIN termine t ON t.id = b.termin WHERE b.auftrag = ?', [$x['auftrag']]);
            if (!$z) return Einladung::antwort($k, $x);                                              // hängt noch an keinem Termin
            if ($x['stand'] === 'bereit' || $z['stand'] === $x['stand'] || (in_array($z['stand'], self::FERTIG, true) && !($z['stand'] === 'zurueck' && in_array($x['stand'], ['da', 'pruefen'], true)))) return false;
            if ((int)$z['geloest']) { Speicher::tun("UPDATE terminboegen SET stand = ?, daten = '' WHERE auftrag = ?", [$x['stand'], $x['auftrag']]); return false; }      // Antworten des Patienten, der hier vorher stand
            $daten = array_filter(['titel' => $x['titel'] !== '' ? $x['titel'] : self::auf($k, $z)['titel'], 'warn' => $x['warn'], 'zeilen' => $x['zeilen'], 'grund' => $x['grund'], 'einladung' => $x['einladung'], 'labor' => $x['labor']]);
            Speicher::tun('UPDATE terminboegen SET stand = ?, zeit = ?, daten = ?, warn = ?, gesehen = 0 WHERE auftrag = ?', [$x['stand'], $x['zeit'], $k->verschluesseln((string)json_encode($daten, JSON_UNESCAPED_UNICODE), 'termin'), (int)($x['warn'] || $x['achtung']), $x['auftrag']]);
            if ($x['labor']) Laborwunsch::uebernehmen($k, (int)$z['termin'], $x['labor'], $x['zeit']);
            return true;
        });
    }

    /** Nur bekannte Felder in bekannter Form übernehmen. */
    private static function pruefen(array $d): ?array {
        $t = static fn(mixed $x, int $max): string => is_string($x) ? mb_substr(trim((string)preg_replace('/[\x00-\x08\x0b-\x1f\x7f]+/u', ' ', $x)), 0, $max) : '';
        if (($d['format'] ?? 0) !== 1 || !preg_match('/^[0-9a-f]{32}$/D', $t($d['auftrag'] ?? '', 40)) || !in_array($d['stand'] ?? '', ['da', 'pruefen', 'fehler', 'abgelaufen', 'zurueck', 'bereit'], true)) return null;
        $link = is_string($d['link'] ?? null) && strlen($d['link']) <= 200 && preg_match('#^https://[A-Za-z0-9./:_?=&%\#-]+$#D', $d['link']) ? $d['link'] : '';
        if ($d['stand'] === 'bereit' && $link === '') return null;
        $zeilen = [];
        foreach (array_slice((array)($d['zeilen'] ?? []), 0, 200) as $z) if (is_array($z) && $t($z['frage'] ?? '', 160) !== '') $zeilen[] = ['frage' => $t($z['frage'], 160), 'text' => $t($z['text'] ?? '', 3000)] + (($z['hinweis'] ?? false) === true ? ['hinweis' => true] : []);
        return ['auftrag' => (string)$d['auftrag'], 'stand' => (string)$d['stand'], 'link' => $link, 'gilt' => is_int($d['gilt'] ?? null) ? $d['gilt'] : 0, 'zeit' => is_int($d['zeit'] ?? null) ? $d['zeit'] : time(), 'titel' => $t($d['titel'] ?? '', 120), 'einladung' => preg_match('/^[0-9A-Za-z_-]{8,60}$/D', $t($d['einladung'] ?? '', 80)) ? $d['einladung'] : '',
            'warn' => array_values(array_filter(array_map(static fn(mixed $w): string => $t($w, 300), array_slice((array)($d['warn'] ?? []), 0, 40)))), 'achtung' => ($d['achtung'] ?? false) === true, 'zeilen' => $zeilen, 'grund' => $t($d['grund'] ?? '', 300), 'labor' => $d['stand'] === 'da' ? Laborwunsch::pruefen($d['labor'] ?? null) : null];
    }

    private static function auf(\PraxisherzModul $k, array $z): array {
        try { $d = json_decode($k->entschluesseln((string)$z['daten'], 'termin'), true); } catch (\Throwable) { $d = null; }
        return (is_array($d) ? $d : []) + ['titel' => 'Fragebogen', 'warn' => [], 'zeilen' => [], 'grund' => '', 'einladung' => ''];
    }

    /** Fragebögen dieses Termins, neuester zuerst. @return list<array<string,mixed>> */
    public static function am(\PraxisherzModul $k, int $termin): array {
        return array_map(static fn(array $z): array => ['auftrag' => (string)$z['auftrag'], 'stand' => (string)$z['stand'], 'zeit' => (int)$z['zeit'], 'neutral' => (bool)$z['neutral'], 'achtung' => (bool)$z['warn'], 'gesehen' => (bool)$z['gesehen']] + self::auf($k, $z),
            Speicher::zeilen('SELECT * FROM terminboegen WHERE termin = ? AND geloest = 0 ORDER BY zeit DESC, auftrag', [$termin]));
    }

    public static function gesehen(string $auftrag): void { Speicher::tun('UPDATE terminboegen SET gesehen = 1 WHERE auftrag = ? AND gesehen = 0', [$auftrag]); }

    /** Der Bogen gehört zum Termin, der gerade gilt. Hatte die Praxis abgesagt und der Patient wählt eine neue Zeit, gilt dort auch sein Fragebogen wieder. */
    public static function umziehen(int $von, int $nach): void {
        Laborwunsch::umziehen($von, $nach);
        foreach (['terminboegen', 'bogen_faellig', 'einladungen'] as $t) Speicher::tun("UPDATE $t SET termin = ? WHERE termin = ?", [$nach, $von]);
        $war = (string)(Speicher::zeile('SELECT bogen_wieder FROM termine WHERE id = ?', [$von])['bogen_wieder'] ?? '');
        Speicher::tun("UPDATE termine SET bogen_wieder = CASE WHEN id = CAST(? AS INTEGER) THEN ? ELSE '' END WHERE id IN (CAST(? AS INTEGER), CAST(? AS INTEGER))", [$nach, $war, $von, $nach]);
        if ($war !== '') self::wieder($nach);
    }

    public static function pruefwert(): string { $z = (array)Speicher::zeile("SELECT COUNT(*) AS n, COALESCE(MAX(zeit), 0) AS m, COALESCE(SUM(gesehen), 0) AS g, SUM(stand = 'unterwegs') AS u, SUM(stand = 'pruefen') AS p FROM terminboegen"); $f = (array)Speicher::zeile("SELECT COUNT(*) AS n, SUM(grund = '') AS o, COALESCE(MAX(termin), 0) AS t FROM bogen_faellig"); return implode('.', [...$z, ...$f]); }
}
