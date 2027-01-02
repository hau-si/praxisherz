<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Aufgesprochene Anliegen (Rezept, Überweisung, Termin, Rückruf, Sonstiges) aus dem Whisper-Worker von Kienzlefon.
 *
 * Der Worker legt jeden Vorgang verschlüsselt ab (Format von Kienzlefon: AES-256-CBC, Schlüssel per RSA mit dem öffentlichen
 * Schlüssel des Moduls) unter <daten>/kienzlefon/vorgaenge/<id>.json.enc. Den geheimen RSA-Schlüssel erzeugt diese Klasse einmal;
 * er liegt nur verschlüsselt mit dem Modulschlüssel der Basis vor. Der Worker kann Vorgänge also schreiben, aber nicht lesen.
 * „Erledigt“ verschiebt nach vorgaenge/erledigt/; dort löscht die Pflege nach der Frist „erledigt“ (lib/anlage.py, fristen.json).
 * Inhalte von Vorgängen kommen nie ins Protokoll.
 */
final class Vorgaenge {
    public const TYPEN = ['rezeptbestellung' => 'Rezept', 'ueb_req' => 'Überweisung', 'termin' => 'Termin', 'rueckruf_details' => 'Rückruf',
        'rueckruf_tel_grund' => 'Rückruf', 'sonstiges' => 'Sonstiges', 'email' => 'E-Mail', 'kim' => 'KIM', 'sms' => 'SMS', 'mehrere_anliegen' => 'Mehrere Anliegen', 'aufgelegt' => 'Hat aufgelegt', 'kienzlefon_error' => 'Technischer Fehler'];
    public const FELDER = ['vorname' => 'Vorname', 'nachname' => 'Nachname', 'geburtsdatum' => 'Geburtsdatum', 'telefon' => 'Rückrufnummer',
        'medikamente' => 'Medikamente', 'fachrichtung' => 'Fachrichtung', 'grund' => 'Grund', 'anliegen' => 'Anliegen', 'abgabe' => 'Abgabe'];
    private const ID = '/^[A-Za-z0-9_-]{1,80}$/D';
    private const MAX_DATEI = 2 * 1024 * 1024;

    private static function ordner(): string { return Anlage::$data . '/kienzlefon/vorgaenge'; }

    /** Austauschordner mit dem Modul Homepage (Online-Anfragen von der WordPress-Homepage). */
    public static string $austauschHomepage = '/var/spool/praxisherz/austausch/homepage_telefon';
    /** Austauschordner mit dem Modul Dokumente: E-Mails von Patienten als Anliegen (anfragen/), Wunsch „Anhang in den Posteingang“ (uebernehmen/). */
    public static string $austauschDokumente = '/var/spool/praxisherz/austausch/dokumente_telefon';

    /** Herkunft eines Anliegens aus seiner Kennung (ohne zu entschlüsseln): email | kim | homepage | hand | aufgelegt | anruf. */
    /** Antworten von Patienten per SMS (eigenes Gerät mit SIM-Karte, core/lib/praxisherz/sms_geraet.py der Basis). */
    public static string $eingangSms = '/var/spool/praxisherz/nachrichten/telefon/eingang';

    public static function herkunft(string $id): string {
        if (preg_match('/_sms-[0-9a-f]{12}$/D', $id)) return 'sms';
        if (preg_match('/_kim-[0-9a-f]{12}$/D', $id)) return 'kim';
        return preg_match('/_mails?-[0-9a-f]{12}$/D', $id) ? 'email' : (preg_match('/_web-[0-9a-f]{6,}$/D', $id) ? 'homepage' : (preg_match('/_hand-[0-9a-f]{12}$/D', $id) ? 'hand' : (preg_match('/_auf-[0-9a-f]{12}$/D', $id) ? 'aufgelegt' : 'anruf')));
    }
    public const HERKUNFT = ['anruf' => 'Anrufe', 'email' => 'E-Mails', 'kim' => 'KIM', 'homepage' => 'Online-Anfragen', 'sms' => 'SMS', 'hand' => 'Selbst aufgeschrieben', 'aufgelegt' => 'Hat aufgelegt'];

    /**
     * Spam (nur E-Mails): Dokumente kennzeichnet Verdächtiges in der Kennung („_mails-“). Im Stand steht die Entscheidung der Praxis
     * (spam true = von Hand als Spam markiert, false = „kein Spam“). Spam liegt im eigenen Bereich und nie unter „Neu“.
     */
    public static function istSpam(string $id, array $stand): bool {
        return ($stand['spam'] ?? null) === true || (($stand['spam'] ?? null) !== false && (bool)preg_match('/_mails-[0-9a-f]{12}$/D', $id));
    }

    public static function spamSetzen(string $id, bool $spam): void {
        self::gesperrt(static function () use ($id, $spam): void {
            if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Nur offene Anliegen.');
            if (self::herkunft($id) !== 'email') throw new \InvalidArgumentException('Nur E-Mails lassen sich als Spam einordnen.');
            self::standSchreiben($id, 'offen', ['spam' => $spam] + self::stand($id, 'offen'));
        });
        self::spamMelden($id, $spam);
    }

    /**
     * Dem lernenden Spamfilter in Dokumente eine Entscheidung melden (dokumente_telefon/spam-lernen/<kennung>.json {kennung, spam}):
     * „Als Spam“ und gelöschter Spam = Spam; „Kein Spam“, beantwortet und erledigt = erwünscht. Nur die Kennung, nie Inhalte.
     */
    /** true, während ein Anliegen auf Wunsch von Dokumente zurückgenommen wird (dann keine Rückmeldung dorthin). */
    private static bool $mailStill = false;

    /**
     * Dem E-Mail-Archiv in Dokumente den Stand eines E-Mail-Anliegens melden (mail-stand/<kennung>-<zufall>.json): antwort (mit Text und Name),
     * erledigt, offen, papierkorb. Dort steht die Antwort danach im Verlauf der archivierten E-Mail. Spam wird nicht archiviert und nicht gemeldet.
     * $ab (Unixzeit): vorher übernimmt Dokumente die Meldung nicht – so lange lässt sich die Antwort zurücknehmen. Liegt schon eine wartende
     * Meldung zu dieser E-Mail da, wartet die neue mit; die 8 Hex sind die Zeit, mindestens eins mehr als bei der letzten
     * noch liegenden Meldung: So kommen sie in ihrer Reihenfolge an, und keine ersetzt eine andere.
     * Liefert den Dateinamen ('' = nichts gemeldet).
     */
    public static function mailMelden(string $id, string $stand, string $name = '', string $text = '', int $ab = 0, array $mehr = []): string {
        if (self::$mailStill || !preg_match('/^[0-9]{8}_[0-9]{6}_mails?-[0-9a-f]{12}$/D', $id) || !@is_dir(self::$austauschDokumente)) return '';
        return self::gesperrt(static function () use ($id, $stand, $name, $text, $ab, $mehr): string {
            $o = self::$austauschDokumente . '/mail-stand';
            if (!@is_dir($o)) { @mkdir($o, 0770); @chmod($o, 0770); }
            $nr = time();
            foreach (@glob("$o/$id-*.json") ?: [] as $f) {
                if (preg_match('/-([0-9a-f]{8})\.json$/D', $f, $m)) $nr = max($nr, hexdec($m[1]) + 1);
                $d = json_decode((string)@file_get_contents($f), true);
                if (is_int($d['ab'] ?? null)) $ab = max($ab, $d['ab']);
            }
            if ($nr > 0xffffffff) for ($nr = 0xffffffff; is_file("$o/$id-" . sprintf('%08x', $nr) . '.json');) $nr--;
            $datei = $id . '-' . sprintf('%08x', $nr);
            $inhalt = (string)json_encode(['kennung' => $id, 'stand' => $stand, 'zeit' => time(), 'name' => mb_substr($name, 0, 80)] + ($text !== '' ? ['text' => mb_substr($text, 0, 4000)] : []) + ($ab > time() ? ['ab' => $ab] : []) + $mehr, JSON_UNESCAPED_UNICODE);
            if (@file_put_contents("$o/.$datei", $inhalt) === false) return '';
            @chmod("$o/.$datei", 0660);
            return @rename("$o/.$datei", "$o/$datei.json") ? "$datei.json" : '';
        });
    }

    /**
     * Dokumente hat eine E-Mail in einen Ordner gelegt (zurueck/<kennung>.json): das Anliegen verschwindet hier, solange es noch niemand
     * angefasst hat (Stand „neu“, kein Kommentar, keine Antwort, keine Wiedervorlage, nicht auf der Liste für den nächsten Kontakt) und kein vergeblicher Anruf daran hängt. Es liegt dann im Papierkorb. Sonst meldet das Telefon
     * „bleibt“, damit die E-Mail dort nicht ein zweites Mal beantwortet wird (Meldung vor dem Löschen des Wunschs). Mit ab (Zeit, höchstens 120 Sekunden voraus) bleibt
     * die Datei bis dahin liegen: So lange kann Dokumente sie mit „Rückgängig“ noch löschen. Liefert die Zahl.
     */
    private static function zurueckgenommen(string $ax): int {
        $n = 0;
        foreach (@glob($ax . '/zurueck/*.json') ?: [] as $f) {
            $w = is_link($f) || (int)@filesize($f) > 1024 ? null : json_decode((string)@file_get_contents($f), true);
            if (is_array($w) && is_int($w['ab'] ?? null) && $w['ab'] > time() && $w['ab'] <= time() + 120) continue;
            $id = is_array($w) && preg_match('/^[0-9]{8}_[0-9]{6}_mail-[0-9a-f]{12}$/D', (string)($w['kennung'] ?? '')) ? (string)$w['kennung'] : '';
            if ($id === '' || self::ort($id) !== 'offen') { @unlink($f); continue; }
            $s = self::stand($id, 'offen');
            $weg = $s['status'] === 'neu' && $s['wv'] === null && !Kontaktliste::drauf($s) && $s['patient'] === null && !is_array($s['mail']) && self::vergeblich(['stand' => $s]) === 0 && !is_file(self::pfad($id, 'offen', '.kommentare'));
            if ($weg) {
                self::$mailStill = true;
                try { self::verschieben($id, 'papierkorb'); $n++; } catch (\Throwable) { $weg = false; } finally { self::$mailStill = false; }
            }
            if (!$weg) self::mailMelden($id, 'bleibt');
            @unlink($f);
        }
        return $n;
    }

    /**
     * Dokumente gibt eine E-Mail (wieder) als Anliegen hierher: wieder/<kennung>.json {kennung}. Hat das Telefon es noch (erledigt oder im Papierkorb), geht es
     * wieder auf; sonst kam es eben als neue Anfrage. Mit grund „fehlt“ hat Dokumente die E-Mail nicht (mehr): ein Satz dazu ans Anliegen. Die Datei „bereit“ sagt Dokumente, dass diese Fassung das kann.
     */
    private static function wiederDa(string $ax): int {
        $o = $ax . '/wieder';
        if (!@is_dir($o) || @is_link($o)) return 0;
        if (!@is_file("$o/bereit")) { @touch("$o/bereit"); @chmod("$o/bereit", 0660); }
        $n = 0;
        foreach (@glob("$o/*.json") ?: [] as $f) {
            $w = is_link($f) || (int)@filesize($f) > 1024 ? null : json_decode((string)@file_get_contents($f), true);
            $id = is_array($w) && preg_match('/^[0-9]{8}_[0-9]{6}_mails?-[0-9a-f]{12}$/D', (string)($w['kennung'] ?? '')) ? (string)$w['kennung'] : '';
            if (!@unlink($f) || $id === '' || self::ort($id) === null) continue;
            self::$mailStill = true;
            try {
                if (self::ort($id) !== 'offen') { self::verschieben($id, 'offen'); $n++; }
                self::gesperrt(static function () use ($id): void { self::standSchreiben($id, 'offen', ['spam' => false] + self::stand($id, 'offen')); });
                if (($w['grund'] ?? '') === 'fehlt') self::kommentieren(tf_modul(), $id, 'Zurück aus Dokumente: Dort gibt es diese E-Mail nicht mehr. Bitte hier weiter bearbeiten.', '', 'Dokumente');
            } catch (\Throwable) { /* bleibt, wo es ist */ } finally { self::$mailStill = false; }
        }
        return $n;
    }

    /** Geht das ganze Anliegen an Dokumente? Nur E-Mails (sie liegen dort schon im Archiv), nie Spam, und nur wenn Dokumente es annimmt. */
    public static function nachDokumenteMoeglich(string $id): bool {
        return self::herkunft($id) === 'email' && @is_dir(self::$austauschDokumente . '/wieder') && self::ort($id) === 'offen' && !self::istSpam($id, self::stand($id, 'offen'));
    }

    /**
     * Das ganze E-Mail-Anliegen nach Dokumente geben: Dort wird es weiter bearbeitet, mit dem Patienten von hier und den Notizen. Hier liegt es im
     * Papierkorb (Meldung vor dem Verschieben: Ohne sie bliebe es dort ein Anliegen des Telefons, das es hier nicht mehr gibt).
     */
    public static function nachDokumente(\PraxisherzModul $k, string $id, ?array $patient): void {
        if (!self::nachDokumenteMoeglich($id)) throw new \InvalidArgumentException('Dieses Anliegen lässt sich nicht an Dokumente geben.');
        $geb = (string)($patient['geburt'] ?? '');
        $notizen = [];
        foreach (self::kommentare($k, $id) as $c) if (in_array($c['art'] ?? '', ['', 'frage', 'antwort'], true) && trim((string)($c['text'] ?? '')) !== '') $notizen[] = mb_substr(trim((string)($c['name'] ?? '') . ': ' . trim((string)$c['text'])), 0, 300);
        $mehr = ($patient ? ['patient' => ['nachname' => (string)($patient['nachname'] ?? ''), 'vorname' => (string)($patient['vorname'] ?? ''), 'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) ? $geb : '',
            'nummer' => preg_match('/^\d{1,12}$/D', (string)($patient['nummer'] ?? '')) ? (string)$patient['nummer'] : '']] : []) + ($notizen ? ['notizen' => array_slice($notizen, -20)] : []);
        if (self::mailMelden($id, 'abgegeben', $k->name() ?: $k->benutzer(), '', 0, $mehr) === '') throw new \RuntimeException('Der Austauschordner mit Dokumente ist nicht beschreibbar. Das Anliegen bleibt hier.');
        self::$mailStill = true;
        try { self::verschieben($id, 'papierkorb'); } finally { self::$mailStill = false; }
        self::tat($k, $id, 'hat das Anliegen nach Dokumente gegeben');
    }

    /**
     * Dokumente sagen, wer hier Anliegen lesen darf (dokumente_telefon/anliegen-personen.json {personen: [Anmeldenamen]}): Nur diese Personen bekommen
     * dort „Im Telefon beantworten“. Schreibt nur bei einer Änderung; ohne Personenliste der Basis nichts.
     */
    public static function personenMelden(array $personen): void {
        if (!$personen || !@is_dir(self::$austauschDokumente) || is_link(self::$austauschDokumente)) return;
        $l = [];
        foreach ($personen as $p) if ($p['admin'] || in_array('vorgaenge', $p['rechte'], true)) $l[] = $p['login'];
        sort($l);
        $neu = (string)json_encode(['personen' => $l]);
        $datei = self::$austauschDokumente . '/anliegen-personen.json';
        if (@file_get_contents($datei) === $neu) return;
        try { self::schreiben($datei, $neu, 0660); } catch (\Throwable) { /* nächster Aufruf */ }
    }

    /** Noch nicht abgeholte Rückmeldung an den Spamfilter (null = keine); zuruecknehmen() stellt sie wieder her. */
    private static function spamWertung(string $id): ?bool {
        $d = json_decode((string)@file_get_contents(self::$austauschDokumente . '/spam-lernen/' . $id . '.json'), true);
        return is_bool($d['spam'] ?? null) ? $d['spam'] : null;
    }

    public static function spamMelden(string $id, bool $spam): void {
        if (self::herkunft($id) !== 'email' || !@is_dir(self::$austauschDokumente)) return;
        $o = self::$austauschDokumente . '/spam-lernen';
        if (!@is_dir($o)) { @mkdir($o, 0770); @chmod($o, 0770); }
        $tmp = $o . '/.' . $id . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, (string)json_encode(['kennung' => $id, 'spam' => $spam])) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, "$o/$id.json");
    }

    /** Art zur Anzeige; Anfragen von der Homepage tragen „Homepage · “ davor. */
    public static function typText(array $v): string {
        $t = self::TYPEN[$v['typ'] ?? ''] ?? (($v['typ'] ?? '') !== '' ? (string)$v['typ'] : 'Anliegen');
        // Einfacher Telefonablauf (Taste 1): Kienzlefon kennt nur „Sonstiges“, die Kategorie steht im Paket.
        if (($v['daten']['_kienzlefon']['ivr_kategorie'] ?? '') === 'rezept_ueberweisung') $t = 'Rezept/Überweisung';
        if (($v['daten']['_kienzlefon']['ivr_kategorie'] ?? '') === 'ki_gespraech') $t = 'Anliegen';
        if (($v['typ'] ?? '') === 'aufgelegt' && ($v['stand']['anrufe']['rueckruf'] ?? 0) > 0) $t = 'Rückruf zugesagt';      // Taste in der Warteschlange
        if (($akut = Akut::marke($v['daten'] ?? null)) !== null) $t = 'Termin · ' . ($akut['art'] ?: 'Akut');      // im Telefonmenü gewählt (lib/kzf_akut.py, kzf_termin.py)
        // Im Gespräch mit der KI aufgenommen (lib/kzf_live.py): Marke dahinter, ohne Anbieter oder Modell
        return (($v['daten']['quelle'] ?? '') === 'homepage' ? 'Homepage · ' : '') . $t . (($v['daten']['_kienzlefon']['ki_gespraech'] ?? false) === true ? ' · KI-Gespräch' : '');
    }

    /**
     * Online-Anfragen aus dem Modul Homepage übernehmen: Es legt sie verschlüsselt (öffentlicher Schlüssel dieses Moduls, Format 2) in
     * homepage_telefon/anfragen/ ab; hier werden sie unverändert in den eigenen Ordner verschoben. Den öffentlichen Schlüssel stellt
     * diese Funktion dort bereit. Liefert die Zahl der übernommenen Anfragen.
     */
    public static function einsammeln(): int {
        $n = self::vomBand();
        foreach ([self::$austauschHomepage, self::$austauschDokumente] as $ax) $n += self::einsammelnAus($ax);
        $n += self::smsEingang();
        Kontaktliste::abgleichen();
        Kurzbogen::einsammeln();
        Kalenderlink::einsammeln();
        Kalendertermin::einsammeln();
        if (@is_dir(self::$austauschDokumente) && !is_link(self::$austauschDokumente)) { self::zustellfehler(self::$austauschDokumente); self::zurueckgenommen(self::$austauschDokumente); $n += self::wiederDa(self::$austauschDokumente); self::kimStand(); }
        return $n;
    }

    /**
     * Von der Basis abgeholte SMS übernehmen (Format wie Online-Anfragen, Format 2). Der Ordner gehört diesem Modul: Hier entsteht er samt dem öffentlichen
     * Schlüssel, sobald die Basis den Nachrichten-Ausgang eingerichtet hat; ohne ihn lässt die Basis empfangene SMS im Gerät.
     */
    private static function smsEingang(): int {
        $o = self::$eingangSms;
        if (!@is_dir(dirname($o)) || @is_link($o)) return 0;       // ohne die Verbindung „nachrichten“ steht der Ordner nicht in open_basedir
        if (!is_dir($o)) {
            if (!is_file(self::oeffentlich())) return 0;
            // Die Gruppe des Ausgangs (ph-nachrichten, vom Ordner darüber geerbt) schreibt hinein. Nicht über chmod: Das nähme das geerbte setgid weg, weil der
            // Benutzer dieses Moduls nicht in der Gruppe ist. Die Dienste laufen mit UMask 0077.
            $u = umask(0007);
            $da = @mkdir($o, 0770);
            umask($u);
            if (!$da) return 0;
        }
        foreach (@glob($o . '/.*_sms-*') ?: [] as $f) if (@filemtime($f) < time() - 3600) @unlink($f);      // abgebrochenes Ablegen
        return self::einsammelnAus($o, '');
    }

    /** Anliegen zu einem SMS-Auftrag (letzte SMS der Praxis an diese Nummer), null = unbekannt oder inzwischen gelöscht. */
    public static function zumSmsAuftrag(string $job): ?string {
        if (!preg_match('/^[0-9A-Za-z_-]{8,80}$/D', $job)) return null;
        foreach (self::smsListe() as $id => $liste) {
            if (in_array($job, array_column(array_filter((array)$liste, 'is_array'), 'job'), true)) return self::ort((string)$id) !== null ? (string)$id : null;
        }
        return null;
    }

    /** Öffentlichen Schlüssel der Anliegen für ein anderes Modul in den Austauschordner legen; false = geht nicht ($ohne: Antwort, solange es noch gar keinen gibt). */
    public static function schluesselBereitstellen(string $ax, bool $ohne = false, int $modus = 0660): bool {
        $pub = @file_get_contents(self::oeffentlich());
        if (!is_string($pub) || !str_contains($pub, 'BEGIN PUBLIC KEY')) return $ohne;
        if (@file_get_contents($ax . '/telefon-schluessel.pem') === $pub) return true;
        try { self::schreiben($ax . '/telefon-schluessel.pem', $pub, $modus); } catch (\Throwable) { return false; }
        return true;
    }

    private static function einsammelnAus(string $ax, string $unter = '/anfragen'): int {
        if (!@is_dir($ax) || is_link($ax)) return 0;   // ohne das andere Modul fehlt der Ordner (und steht dann nicht in open_basedir)
        if (!self::schluesselBereitstellen($ax, true, $unter === '' ? 0644 : 0660)) return 0;
        if ($ax === self::$austauschDokumente) Kim::bereitMelden();
        $n = 0;
        foreach (@glob($ax . $unter . '/*.json.enc') ?: [] as $f) {
            $id = substr(basename($f), 0, -strlen('.json.enc'));
            if (!preg_match(self::ID, $id) || is_link($f) || filesize($f) > self::MAX_DATEI) { @unlink($f); continue; }
            if (self::ort($id) === null) {
                $inhalt = @file_get_contents($f);
                if (!is_string($inhalt)) continue;
                if (!is_dir(self::ordner())) mkdir(self::ordner(), 0700, true);
                self::schreiben(self::pfad($id, 'offen'), $inhalt, 0600);
                $n++;
            }
            @unlink($f);
        }
        return $n;
    }

    // ---- Anrufbeantworter: Anliegen gleich zeigen, Text später ergänzen (Wunsch des Nutzers 22.12.2026) ---------------------------------
    /** So lange darf die Umwandlung dauern (Sekunden), danach heißt sie „verzögert“, und Admins bekommen einen Hinweis. */
    public const UMWANDLUNG_FRIST = 900;
    /** Zusammen kürzere Aufnahmen (Sekunden) gelten als „ohne Ton“: gleich wieder aufgelegt. */
    private const OHNE_TON = 0.5;
    /** So lange unverändert (Sekunden) in spool/recording: hängen geblieben (Anlage abgebrochen, Server neu gestartet); gleich in lib/kzf_anpassung.py. */
    public const AUFNAHME_HAENGT = 1800;
    /** So lange (Sekunden) darf die call.json fehlen oder unlesbar sein, bevor sie aus den Aufnahmen neu entsteht. */
    private const UNLESBAR = 300;
    private const ANRUF_ID = '/^\d{8}_\d{6}_\d{6}$/D';

    private static function spoolOrdner(): string { return Anlage::$data . '/kienzlefon/spool'; }
    private static function textOrdner(): string { return self::ordner() . '/text'; }

    /**
     * Anrufe vom Band übernehmen, ohne auf die Umwandlung zu warten. Der Anrufbeantworter legt jeden Anruf nach spool/queue; daraus wird sofort ein
     * Anliegen mit derselben Kennung (Stand umwandlung = folgt). Den Text schreibt der Worker nach vorgaenge/text/ (lib/kzf_anpassung.py,
     * text_getrennt); hier kommt er in dasselbe Anliegen, wo immer es inzwischen liegt – Stand, Zuordnung, Kommentare und Handangaben bleiben.
     * Marken im Ordner des Anrufs wandern mit ihm durch den Spool: „angezeigt“ = es gab schon ein Anliegen (kommt nie ein zweites Mal),
     * „geloescht“ = endgültig gelöscht, während die Umwandlung lief. Bleibt ein Anruf in spool/recording hängen, zählt er nach AUFNAHME_HAENGT wie wartend.
     * Hat sich an den Ordnern nichts geändert, bleibt es bei sechs Abfragen der Änderungszeit. Fehler stören nie die Seite. Liefert die Zahl der neuen Anliegen.
     */
    private static function vomBand(): int {
        $merk = Anlage::$data . '/kienzlefon/vom-band.json';
        $ordner = [...array_map(fn($s) => self::spoolOrdner() . '/' . $s, ['recording', 'queue', 'processing', 'ready', 'error']), self::textOrdner()];
        $zeiten = static function () use ($ordner): array {
            foreach ($ordner as $o) clearstatcache(true, $o);
            return array_map(static fn(string $o): int => (int)@filemtime($o), $ordner);
        };
        $ist = $zeiten();
        if (max($ist) === 0 || !is_file(self::oeffentlich())) return 0;
        $alt = json_decode((string)@file_get_contents($merk), true);
        // Änderungszeiten sind nur auf die Sekunde genau: erst merken, wenn die letzte Änderung sicher vor dem letzten Durchgang lag
        if (is_array($alt) && ($alt['ist'] ?? null) === $ist && max($ist) < (int)($alt['zeit'] ?? 0) - 1 && (($alt['wieder'] ?? 0) === 0 || time() < $alt['wieder'])) return 0;
        try {
            return self::gesperrt(static function () use ($merk, $zeiten): int {
                $zeit = time();
                $ist = $zeiten();
                $offen = false;          // noch nicht entschieden (der Worker schiebt gerade): beim nächsten Mal wieder nachsehen
                $n = 0;
                foreach (glob(self::textOrdner() . '/*.json.enc') ?: [] as $f) {
                    try { $n += self::textErgaenzen($f); } catch (\Throwable $e) { $offen = true; error_log('telefon: Text vom Band: ' . get_class($e)); }     // z. B. Platte voll: der Text bleibt liegen
                }
                foreach (['queue', 'processing'] as $s) foreach (@scandir(self::spoolOrdner() . '/' . $s) ?: [] as $id) {
                    if (!preg_match(self::ANRUF_ID, $id)) continue;
                    try { $n += self::vorlaeufig($id, self::spoolOrdner() . "/$s/$id", $offen); } catch (\Throwable $e) { $offen = true; error_log('telefon: Anruf vom Band: ' . get_class($e)); }
                }
                $wieder = 0;
                foreach (@scandir(self::spoolOrdner() . '/recording') ?: [] as $id) {
                    $d = self::spoolOrdner() . "/recording/$id";
                    if (!preg_match(self::ANRUF_ID, $id) || is_file("$d/angezeigt")) continue;
                    if (!self::haengt($d)) { $wieder = min($wieder ?: PHP_INT_MAX, (int)@filemtime($d) + self::AUFNAHME_HAENGT); continue; }
                    try { $n += self::vorlaeufig($id, $d, $offen); } catch (\Throwable $e) { $offen = true; error_log('telefon: Anruf vom Band: ' . get_class($e)); }
                }
                self::ohneText($offen);
                foreach (glob(self::spoolOrdner() . '/{ready,error}/*/geloescht', GLOB_BRACE) ?: [] as $f) self::aufnahmenLoeschen(basename(dirname($f)));
                Anlage::atomar($merk, (string)json_encode(['zeit' => $zeit, 'ist' => $offen ? [] : $ist, 'wieder' => $wieder]), 0600);
                return $n;
            });
        } catch (\Throwable $e) {
            error_log('telefon: Anrufe vom Band: ' . get_class($e));
            return 0;
        }
    }

    /** Vorläufiges Anliegen zu einem Anruf, der noch auf die Umwandlung wartet: Art aus dem Telefonmenü, Nummer, Zeit und Aufnahmen. */
    private static function vorlaeufig(string $id, string $d, bool &$offen): int {
        if (is_link($d) || is_file("$d/angezeigt")) return 0;
        if (self::ort($id) !== null) { self::marke($id, 'angezeigt'); return 0; }
        $r = json_decode((string)@file_get_contents("$d/call.json"), true);
        if (!is_array($r) || !is_array($r['_kienzlefon'] ?? null)) {
            if (time() - self::anrufZeit($id) < self::UNLESBAR) { $offen = true; return 0; }
            $r = self::neuBeschreiben($id, $d);
        }
        if (($r['typ'] ?? '') === 'kienzlefon_error' || self::ohneTon($d, $r)) return 0;
        // Im Gespräch mit der KI steht der Text schon an der Aufnahme
        foreach ((array)($r['_kienzlefon']['audio'] ?? []) as $a) {
            if (!is_array($a) || ($a['status'] ?? '') !== 'transcribed' || isset($a['anliegen_id']) || isset($a['index']) || !is_string($a['transkript'] ?? null)) continue;
            if (array_key_exists((string)($a['feld'] ?? ''), $r)) $r[(string)$a['feld']] = $a['transkript'];
        }
        $zeit = (string)($r['_kienzlefon']['erstellt_am'] ?? '') ?: date('c');
        self::ablegen(null, $id, ['typ' => (string)($r['typ'] ?? ''), 'received_at' => $zeit, 'payload' => $r],
            ['umwandlung' => 'folgt'] + (($r['_kienzlefon']['abschluss'] ?? '') === 'ki_notfall' || Akut::dringend(Akut::marke($r)) ? ['dringend' => true] : []));
        self::marke($id, 'angezeigt');
        return 1;
    }

    /** Aufnahme abgebrochen (Anlage oder Server gestoppt): seit AUFNAHME_HAENGT hat sich am Ordner des Anrufs nichts getan. */
    private static function haengt(string $d): bool {
        clearstatcache(true, $d);
        return ($t = @filemtime($d)) !== false && time() - $t >= self::AUFNAHME_HAENGT;
    }

    /** call.json fehlt oder ist unlesbar (der Worker bricht daran ab): aus Kennung und Aufnahmen neu anlegen, ohne Nummer und Menüwahl. */
    private static function neuBeschreiben(string $id, string $d): array {
        $zeit = date('c', self::anrufZeit($id));
        $audio = [];
        foreach (glob("$d/audio/*.wav") ?: [] as $f) {
            $name = basename($f, '.wav');
            if (is_link($f) || !preg_match('/^[A-Za-z0-9_-]{1,76}$/D', $name)) continue;
            $audio[] = ['feld' => $name === 'name' ? 'nachname' : (in_array($name, ['vorname', 'nachname', 'geburtsdatum'], true) ? $name : 'anliegen'), 'datei' => "audio/$name.wav", 'status' => 'recorded',
                'transkript' => '', 'versuche' => 0, 'transkribieren' => filesize($f) > 44, 'datei_vorhanden' => filesize($f) > 44];
        }
        $r = ['typ' => 'sonstiges', 'id' => 'unbekannt', 'telefon' => 'unbekannt', 'zusammenfassung' => 'keine Zusammenfassung vorhanden', 'vorname' => '', 'nachname' => '', 'geburtsdatum' => '', 'anliegen' => '',
            '_kienzlefon' => ['version' => '1.0', 'vorgang_id' => $id, 'erstellt_am' => $zeit, 'aktualisiert_am' => $zeit, 'ivr_kategorie' => '', 'status' => basename(dirname($d)), 'abschluss' => 'neu_beschrieben', 'audio' => $audio, 'errors' => []]];
        self::schreiben("$d/call.json", (string)json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0640);
        return $r;
    }

    /** Gleich wieder aufgelegt: keine Aufnahme oder zusammen kürzer als OHNE_TON. Im Zweifel (technischer Fehler, Datei fehlt oder ist nicht lesbar) nein. */
    public static function ohneTon(string $d, ?array $call = null): bool {
        $call ??= json_decode((string)@file_get_contents("$d/call.json"), true);
        if (!is_array($call) || ($call['_kienzlefon']['errors'] ?? []) !== [] || Akut::fest(Akut::marke($call))) return false;
        $summe = 0.0;
        foreach ((array)($call['_kienzlefon']['audio'] ?? []) as $a) {
            if (!is_array($a) || ($a['status'] ?? '') === 'empty' || ($a['datei_vorhanden'] ?? true) === false) continue;
            $f = "$d/audio/" . basename((string)($a['datei'] ?? ''));
            $groesse = @filesize($f);
            if ($groesse === false) return false;
            if ($groesse <= 44) continue;
            if ($groesse > 64000) return false;        // so groß ist jede Aufnahme länger; nichts weiter lesen
            $w = Welle::lesen($f, 1);
            if ($w === null) return false;
            $summe += $w['dauer'];
        }
        return $summe < self::OHNE_TON;
    }

    private static function marke(string $id, string $name): bool {
        for ($i = 0; $i < 3; $i++) if (($d = self::spool($id)) !== null) {
            $alt = basename(dirname($d)) === 'recording' ? (int)@filemtime($d) : 0;
            if (!@touch("$d/$name")) continue;      // der Worker kann den Ordner gerade verschieben
            if ($alt > 0) @touch($d, $alt);         // er holt hängen gebliebene Aufnahmen nach diesem Alter ab
            return true;
        }
        return false;
    }

    /** Text des Workers in sein Anliegen legen; ohne vorläufiges Anliegen ist es ein neues. 1 = neu. */
    private static function textErgaenzen(string $f): int {
        $id = substr(basename($f), 0, -strlen('.json.enc'));
        if (!preg_match(self::ID, $id) || is_link($f) || filesize($f) > self::MAX_DATEI) { @unlink($f); return 0; }
        $d = self::spool($id);
        $ort = self::ort($id);
        // Schon gelöscht oder nach dem Erledigen aufgeräumt: nicht wieder aufmachen
        if ($d !== null && (is_file("$d/geloescht") || ($ort === null && is_file("$d/angezeigt")))) { @unlink($f); return 0; }
        // Gleich wieder aufgelegt: wird auch über den Text kein Anliegen (steht schon als „Hat aufgelegt“ da)
        if ($ort === null && $d !== null && self::ohneTon($d)) { @unlink($f); return 0; }
        $ziel = self::pfad($id, $ort ?? 'offen');
        $alt = $ort !== null ? (int)filemtime($ziel) : 0;
        chmod($f, 0600);
        // Erst der Stand, dann der Text: Bricht es dazwischen ab, liegt der Text noch da und kommt beim nächsten Mal
        if ($ort !== null && ($s = self::stand($id, $ort))['umwandlung'] !== null) self::standSchreiben($id, $ort, ['umwandlung' => null] + $s);
        if (!rename($f, $ziel)) throw new \RuntimeException('Der Text ließ sich nicht übernehmen.');
        if ($ort === null) {
            if ($d !== null && Akut::dringend(Akut::marke(json_decode((string)@file_get_contents("$d/call.json"), true)))) self::standSchreiben($id, 'offen', ['dringend' => true] + self::stand($id, 'offen'));
            self::marke($id, 'angezeigt');
            return 1;
        }
        if ($ort !== 'offen') touch($ziel, $alt); else touch($ziel);       // die Löschfrist erledigter Anliegen läuft weiter
        return 0;
    }

    /**
     * Wartende Anliegen, zu denen kein Text mehr kommt: Hat der Worker die Aufnahme als leer abgeschlossen, verschwindet das Anliegen, solange es
     * niemand angefasst hat; sonst bleibt es mit „Aufnahme leer“. Leer ist sie nur, wenn der Worker es an jeder Aufnahme vermerkt hat.
     */
    private static function ohneText(bool &$offen): void {
        foreach (array_keys(self::ORTE) as $ort) foreach (glob(self::ordner() . self::ORTE[$ort] . '/*.stand.json') ?: [] as $f) {
            if (!str_contains((string)@file_get_contents($f), '"umwandlung":"folgt"')) continue;
            $id = substr(basename($f), 0, -strlen('.stand.json'));
            if (!preg_match(self::ANRUF_ID, $id) || !is_file(self::pfad($id, $ort))) continue;
            $wo = self::spoolStand($id) ?? self::spoolStand($id);            // zweimal: Der Worker kann den Ordner gerade verschieben
            if (in_array($wo, ['recording', 'queue', 'processing'], true)) continue;
            if (is_file(self::textOrdner() . "/$id.json.enc")) { $offen = true; continue; }     // eben fertig geworden
            $s = self::stand($id, $ort);
            $leer = $wo === 'ready' && self::alleLeer($id);
            if ($leer && !Akut::fest(self::akutImSpool($id)) && self::unberuehrt($id, $ort, $s)) {
                foreach (['.json.enc', '.stand.json'] as $e) @unlink(self::pfad($id, $ort, $e));
                continue;
            }
            self::standSchreiben($id, $ort, ['umwandlung' => $leer ? 'leer' : 'fehler'] + $s);
        }
    }

    /** Marke „Akuttermin im Telefonmenü“ eines Anrufs, solange er im Spool liegt (Akut::marke). */
    private static function akutImSpool(string $id): ?array {
        return ($d = self::spool($id)) === null ? null : Akut::marke(json_decode((string)@file_get_contents("$d/call.json"), true));
    }

    private static function alleLeer(string $id): bool {
        $r = json_decode((string)@file_get_contents(self::spoolOrdner() . "/ready/$id/call.json"), true);
        if (!is_array($r['_kienzlefon']['audio'] ?? null)) return false;
        foreach ($r['_kienzlefon']['audio'] as $a) if (($a['status'] ?? '') !== 'empty') return false;
        return true;
    }

    /** War dies ein Anliegen vom Band, das von selbst verschwand, weil die Aufnahme leer war? */
    public static function warLeer(string $id): bool {
        return (bool)preg_match(self::ANRUF_ID, $id) && self::ort($id) === null && is_file(self::spoolOrdner() . "/ready/$id/angezeigt") && self::alleLeer($id);
    }

    /** Jemand bearbeitet gerade so ein Anliegen (es war auf dem Bildschirm noch offen): Es kommt mit „Aufnahme leer“ zurück, nichts Eingegebenes geht verloren. */
    public static function leerZurueck(string $id): void {
        self::gesperrt(static function () use ($id): void {
            if (!self::warLeer($id)) return;
            $r = json_decode((string)file_get_contents(self::spoolOrdner() . "/ready/$id/call.json"), true);
            self::ablegen(null, $id, ['typ' => (string)($r['typ'] ?? ''), 'received_at' => (string)($r['_kienzlefon']['erstellt_am'] ?? ''), 'payload' => $r], ['umwandlung' => 'leer']);
        });
    }

    /** Wo steht ein Anruf im Spool? In der Reihenfolge, in der er wandert. */
    public static function spoolStand(string $id): ?string {
        foreach (['recording', 'queue', 'processing', 'ready', 'error'] as $s) {
            clearstatcache(true, self::spoolOrdner() . "/$s/$id");
            if (is_dir(self::spoolOrdner() . "/$s/$id")) return $s;
        }
        return null;
    }

    private static function unberuehrt(string $id, string $ort, array $s): bool {
        return $ort === 'offen' && $s['status'] === 'neu' && !$s['dringend'] && $s['wv'] === null && $s['liste'] === null && $s['patient'] === null && $s['hand'] === null && $s['akte'] === null && $s['antwort'] === null && ($s['termin'] ?? null) === null
            && !($s['anrufe']['k'] ?? []) && !$s['anliegen'] && !is_file(self::pfad($id, $ort, '.kommentare')) && !isset(self::smsListe()[$id]);
    }

    /** Seit wann (Unixzeit) wartet die älteste Aufnahme schon zu lange auf die Umwandlung? 0 = alles in Ordnung. */
    public static function umwandlungSteht(?int $jetzt = null): int {
        $alt = 0;
        foreach (['queue', 'processing'] as $s) foreach (@scandir(self::spoolOrdner() . '/' . $s) ?: [] as $id) {
            if (!preg_match(self::ANRUF_ID, $id)) continue;
            $t = self::anrufZeit($id);
            if ($alt === 0 || $t < $alt) $alt = $t;
            break;        // nach Kennung sortiert: der erste ist der älteste
        }
        foreach (@scandir(self::spoolOrdner() . '/recording') ?: [] as $id) {
            if (!preg_match(self::ANRUF_ID, $id) || !self::haengt(self::spoolOrdner() . "/recording/$id")) continue;
            if ($alt === 0 || self::anrufZeit($id) < $alt) $alt = self::anrufZeit($id);
            break;
        }
        return $alt > 0 && ($jetzt ?? time()) - $alt > self::UMWANDLUNG_FRIST ? $alt : 0;
    }

    private static function anrufZeit(string $id): int { return (int)strtotime(substr($id, 0, 8) . 'T' . substr($id, 9, 6)); }

    /** Umwandlung eines Anrufs vom Band: '' (fertig), folgt, verzoegert, leer, fehler oder ohne (ohne Whisper angenommen, nur Ton). */
    public static function umwandlung(array $v, ?int $jetzt = null): string {
        $u = (string)($v['stand']['umwandlung'] ?? '');
        if ($u === 'folgt') return ($jetzt ?? time()) - self::anrufZeit((string)$v['id']) > self::UMWANDLUNG_FRIST ? 'verzoegert' : 'folgt';
        if ($u !== '') return $u;
        foreach (($v['typ'] ?? '') === 'kienzlefon_error' ? [] : (array)($v['daten']['_kienzlefon']['audio'] ?? []) as $a) if (is_array($a) && ($a['status'] ?? '') === 'error') return 'fehler';
        $ohne = false;
        $daten = (array)($v['daten'] ?? []);
        array_walk_recursive($daten, static function ($t) use (&$ohne): void { $ohne = $ohne || $t === self::OHNE_TEXT; });
        return $ohne ? 'ohne' : '';
    }

    /**
     * Name und Art von Hand (nach dem Anhören), verschlüsselt im Stand (Zweck „vorgaenge-hand“): Sie gelten vor dem Menü und vor dem Text, auch wenn
     * dieser erst später kommt. Beides leer hebt sie auf.
     */
    public static function handSetzen(\PraxisherzModul $k, string $id, string $art, string $name): void {
        if (self::herkunft($id) !== 'anruf') throw new \InvalidArgumentException('Das geht nur bei einem Anruf vom Band.');
        if ($art !== '' && !isset(self::HAND[$art])) throw new \InvalidArgumentException('Unbekannte Art.');
        $name = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f\s]+/u', ' ', $name)), 0, 120);
        self::gesperrt(static function () use ($k, $id, $art, $name): void {
            $ort = self::ortOderFehler($id);
            self::standSchreiben($id, $ort, ['hand' => $art . $name === '' ? null : ['d' => $k->verschluesseln((string)json_encode(['art' => $art, 'name' => $name], JSON_UNESCAPED_UNICODE), 'vorgaenge-hand'), 'zeit' => time()]] + self::stand($id, $ort));
        });
        Akut::zuordnen($k, $id);
        self::tat($k, $id, $art . $name === '' ? 'hat Name und Art zurückgesetzt' : 'hat eingetragen: ' . implode(', ', array_filter([$name, self::HAND[$art][1] ?? ''])));
    }

    /** @return array{art:string, name:string} */
    public static function hand(\PraxisherzModul $k, array $stand): array {
        $d = null;
        if (is_string($stand['hand']['d'] ?? null)) try { $d = json_decode($k->entschluesseln($stand['hand']['d'], 'vorgaenge-hand'), true); } catch (\Throwable) { $d = null; }
        return ['art' => isset(self::HAND[$d['art'] ?? '']) ? (string)$d['art'] : '', 'name' => is_string($d['name'] ?? null) ? $d['name'] : ''];
    }

    private static function oeffentlich(): string { return Anlage::$data . '/kienzlefon/telepraxis-public.pem'; }
    private static function geheim(): string { return Anlage::$data . '/vorgaenge-schluessel'; }

    /** Schlüsselpaar anlegen, falls es fehlt (vor dem Start des Workers, aus Anlage::anwenden). */
    public static function schluesselSicherstellen(\PraxisherzModul $k): void {
        if (is_file(self::oeffentlich()) && is_file(self::geheim())) return;
        $key = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || !openssl_pkey_export($key, $pem)) throw new \RuntimeException('Schlüssel für die Vorgänge ließ sich nicht erzeugen.');
        $pub = (string)(openssl_pkey_get_details($key)['key'] ?? '');
        if (!str_contains($pub, 'BEGIN PUBLIC KEY')) throw new \RuntimeException('Schlüssel für die Vorgänge ließ sich nicht erzeugen.');
        // Erst den geheimen Teil (verschlüsselt), dann den öffentlichen: ohne geheimen Teil darf der Worker nichts ablegen.
        self::schreiben(self::geheim(), $k->verschluesseln($pem, 'vorgaenge'), 0600);
        if (!is_dir(dirname(self::oeffentlich()))) mkdir(dirname(self::oeffentlich()), 0700, true);
        self::schreiben(self::oeffentlich(), $pub, 0644);
    }

    private static function schreiben(string $ziel, string $inhalt, int $modus): void { Anlage::atomar($ziel, $inhalt, $modus); }

    /**
     * Stand, Kommentare, SMS-Liste und der Ort eines Anliegens werden gelesen, geändert und ganz zurückgeschrieben. Alles, was so
     * ändert, läuft hierdurch (eine Sperre für alle Anliegen, die Schritte sind kurz): Zwei Plätze, die gleichzeitig dasselbe Anliegen
     * kommentieren, übernehmen oder erledigen, kommen nacheinander dran, und keine Änderung geht verloren.
     */
    private static function gesperrt(callable $tun): mixed { return Anlage::gesperrt('vorgaenge', $tun); }

    public const BEREICHE = ['neu' => 'Neu', 'bearbeitung' => 'In Arbeit', 'ruecksprache' => 'Beim Arzt', 'spaeter' => 'Später', 'spam' => 'Spam', 'erledigt' => 'Erledigt', 'papierkorb' => 'Papierkorb'];
    /** Bereiche, die aus dem Bearbeitungsstand offener Anliegen kommen. */
    private const STATUS = ['neu', 'bearbeitung', 'ruecksprache'];
    private const ORTE = ['offen' => '', 'erledigt' => '/erledigt', 'papierkorb' => '/papierkorb'];

    private static function pfad(string $id, string $ort, string $endung = '.json.enc'): string { return self::ordner() . self::ORTE[$ort] . '/' . $id . $endung; }

    /** Wo liegt der Vorgang (offen, erledigt, papierkorb)? */
    public static function ort(string $id): ?string {
        if (!preg_match(self::ID, $id)) return null;
        foreach (array_keys(self::ORTE) as $ort) if (is_file(self::pfad($id, $ort)) && !is_link(self::pfad($id, $ort))) return $ort;
        return null;
    }

    private static function ortOderFehler(string $id): string {
        $ort = self::ort($id);
        if ($ort === null) throw new \InvalidArgumentException('Unbekannter Vorgang.');
        return $ort;
    }

    /**
     * Bearbeitungsstand ohne Patientendaten (Klartext): status neu|bearbeitung|ruecksprache, bearbeiter, name, seit, dringend, anliegen (abgehakt),
     * rs (Rücksprache: an, an_name, von, von_name, seit) und antwort (Rückgabe vom Arzt: von_name, zeit, gesehen). Frage und Antwort selbst
     * stehen nur in den verschlüsselten Kommentaren.
     */
    public static function stand(string $id, ?string $ort = null): array {
        $ort ??= self::ort($id) ?? 'offen';
        $d = json_decode((string)@file_get_contents(self::pfad($id, $ort, '.stand.json')), true);
        $d = is_array($d) ? $d : [];
        $rs = is_array($d['rs'] ?? null) ? $d['rs'] : null;
        $status = in_array($d['status'] ?? '', self::STATUS, true) ? (string)$d['status'] : 'neu';
        if ($status === 'ruecksprache' && $rs === null) $status = 'bearbeitung';
        return ['status' => $status, 'rs' => $status === 'ruecksprache' ? $rs : null, 'antwort' => is_array($d['antwort'] ?? null) ? $d['antwort'] : null, 'bearbeiter' => (string)($d['bearbeiter'] ?? ''), 'name' => (string)($d['name'] ?? ''),
            'seit' => (int)($d['seit'] ?? 0), 'dringend' => (bool)($d['dringend'] ?? false), 'anliegen' => is_array($d['anliegen'] ?? null) ? $d['anliegen'] : [], 'mal' => max(1, (int)($d['mal'] ?? 1)),
            // akte_marke: Akteneintrag, dessen Ausgang in T2med noch offen ist (PraxisherzMarke, ohne Inhalt); '' = nichts offen
            'akte_marke' => is_string($d['akte_marke'] ?? null) ? $d['akte_marke'] : '',
            'akte' => is_array($d['akte'] ?? null) ? $d['akte'] : null, 'erledigt' => is_array($d['erledigt'] ?? null) ? $d['erledigt'] : null,
            'patient' => is_array($d['patient'] ?? null) && is_string($d['patient']['n'] ?? null) ? $d['patient'] : null,
            'wv' => is_array($d['wv'] ?? null) && is_string($d['wv']['tag'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d['wv']['tag']) ? $d['wv'] : null,
            // E-Mail: Entscheidung über Spam, verschickte Antworten (Zeit, Name – nie der Text) und in den Posteingang gegebene Anhänge
            'spam' => is_bool($d['spam'] ?? null) ? $d['spam'] : null, 'mail' => is_array($d['mail'] ?? null) ? $d['mail'] : null,
            // KIM: Antworten und „an T2med geben“ mit ihrem Stand (Kim) – nie Text oder Adresse
            'kim' => is_array($d['kim'] ?? null) ? $d['kim'] : null,
            // Anrufe ohne Gespräch (Anrufer): k = Kennung → Zeit, gespraech = Zeit des nächsten Gesprächs, rueckruf = Zeit des Anrufs mit zugesagtem Rückruf; selbst = von selbst erledigt oder zusammengelegt
            'anrufe' => is_array($d['anrufe']['k'] ?? null) ? ['k' => array_filter($d['anrufe']['k'], 'is_int'), 'leer' => ($d['anrufe']['leer'] ?? false) === true, 'gespraech' => (int)($d['anrufe']['gespraech'] ?? 0), 'rueckruf' => (int)($d['anrufe']['rueckruf'] ?? 0), 'vielleicht' => (int)($d['anrufe']['vielleicht'] ?? 0)] : null,
            'selbst' => is_array($d['selbst'] ?? null) && is_string($d['selbst']['art'] ?? null) ? $d['selbst'] : null,
            // zuletzt verschickte SMS oder E-Mail, solange sie sich zurücknehmen lässt (zuruecknehmen): job, art, von, zeit, ab … und vor = Stand vor dem Erledigen
            'rueck' => is_array($d['rueck'] ?? null) && is_string($d['rueck']['job'] ?? null) ? $d['rueck'] : null,
            // Rückrufe aus dem Anliegen: rief = letzter Anruf (zeit, von, name), versuch = vergebliche Versuche (n, zeit, name, offen = noch nicht entschieden, wie es weitergeht)
            'rief' => is_int($d['rief']['zeit'] ?? null) ? $d['rief'] : null, 'versuch' => is_int($d['versuch']['n'] ?? null) && $d['versuch']['n'] > 0 ? $d['versuch'] : null,
            // eben erledigt oder in den Papierkorb gelegt, solange „Rückgängig“ dasteht (abschlussZurueck): kennung, von, art, zeit und vor = Stand davor
            'abschluss' => is_array($d['abschluss'] ?? null) && is_string($d['abschluss']['kennung'] ?? null) ? $d['abschluss'] : null,
            // Anruf vom Band: folgt = Text kommt noch, leer = nichts darauf, fehler = kein Text zu bekommen; hand = Name und Art von Hand (verschlüsselt)
            'umwandlung' => in_array($d['umwandlung'] ?? null, ['folgt', 'leer', 'fehler'], true) ? $d['umwandlung'] : null,
            'hand' => is_string($d['hand']['d'] ?? null) ? $d['hand'] : null,
            // Liste „Für den nächsten Kontakt“ der Basis (Kontaktliste): stand, marke, seit, an, dringend, wv, wvda
            'liste' => is_string($d['liste']['stand'] ?? null) && is_string($d['liste']['marke'] ?? null) ? ['stand' => $d['liste']['stand'], 'marke' => $d['liste']['marke'], 'seit' => (int)($d['liste']['seit'] ?? 0),
                'an' => ($d['liste']['an'] ?? true) === true, 'dringend' => ($d['liste']['dringend'] ?? false) === true, 'wv' => is_string($d['liste']['wv']['tag'] ?? null) ? $d['liste']['wv'] : null,
                'wvda' => is_string($d['liste']['wvda']['tag'] ?? null) ? $d['liste']['wvda'] : null] : null,
            // Kurzfragebogen an den Patienten (Kurzbogen): nur Kennung, Zeit und Stand; Titel und Antworten liegen verschlüsselt neben den Kommentaren
            'kurz' => is_string($d['kurz']['auftrag'] ?? null) && is_string($d['kurz']['stand'] ?? null) ? ['auftrag' => $d['kurz']['auftrag'], 'zeit' => (int)($d['kurz']['zeit'] ?? 0), 'stand' => $d['kurz']['stand'],
                'warn' => ($d['kurz']['warn'] ?? false) === true, 'gesehen' => ($d['kurz']['gesehen'] ?? false) === true] : null,
            // Termin aus dem Modul Kalender (Kalendertermin): termin, fassung, beginn, stand, sms, wer, zeit, fuer (verschlüsselt), getan = damit erledigt und wie es davor war
            'termin' => Kalendertermin::ausStand($d['termin'] ?? null),
            // Terminlink „Patient wählt selbst“ (Kalenderlink): vorgang, fassung, stand, bis, sms, wer, zeit, fuer (verschlüsselt), vorher = Wiedervorlage davor
            'link' => Kalenderlink::ausStand($d['link'] ?? null),
            // Patient zum Akuttermin aus dem Telefonmenü an den Kalender gegeben (Akut::zuordnen): fassung, da = false: Wahl wieder aufgehoben
            'zuordnung' => is_int($d['zuordnung']['fassung'] ?? null) ? ['fassung' => $d['zuordnung']['fassung'], 'da' => ($d['zuordnung']['da'] ?? false) === true] : null];
    }

    public static function zuordnungSetzen(string $id, array $z): void {
        self::gesperrt(static function () use ($id, $z): void {
            $ort = self::ortOderFehler($id);
            self::standSchreiben($id, $ort, ['zuordnung' => $z] + self::stand($id, $ort));
        });
    }

    /** Reiter eines offenen Anliegens: der Bearbeitungsstand; eine liegen gebliebene Antwort des Arztes steht für alle unter „Neu“ (Rueckfragen). */
    public static function reiter(array $stand): string { return Rueckfragen::fuerAlle($stand) ? 'neu' : $stand['status']; }

    /** Wiedervorlage im Stand setzen oder (null) entfernen; liefert die vorige. Nur offene Anliegen. */
    public static function wiedervorlageSetzen(string $id, ?array $wv): ?array {
        return self::gesperrt(static function () use ($id, $wv): ?array {
            if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Nur offene Anliegen lassen sich wieder vorlegen.');
            $s = self::stand($id, 'offen');
            $alt = $s['wv'];
            self::standSchreiben($id, 'offen', ['wv' => $wv] + $s);
            Wiedervorlage::melden();
            return $alt;
        });
    }

    /** Alle offenen Wiedervorlagen (nur der Stand: tag, fuer …; ohne Patientendaten). @return list<array> */
    public static function wiedervorlagen(): array {
        $out = [];
        foreach (glob(self::ordner() . '/*.stand.json') ?: [] as $f) {
            $id = substr(basename($f), 0, -strlen('.stand.json'));
            if (!preg_match(self::ID, $id) || !is_file(self::pfad($id, 'offen'))) continue;
            $wv = self::stand($id, 'offen')['wv'];
            if ($wv !== null) $out[] = $wv;
        }
        return $out;
    }

    // ---- Liste „Für den nächsten Kontakt“ (Kontaktliste ruft das unter der Sperre) ------------------------------------------------------
    /** Kennungen aller Anliegen, die auf der Liste stehen oder standen. @return list<string> */
    public static function mitListe(): array {
        $out = [];
        foreach (self::ORTE as $o) foreach (glob(self::ordner() . $o . '/*.stand.json') ?: [] as $f) {
            if (str_contains((string)@file_get_contents($f), '"liste":{')) $out[] = substr(basename($f), 0, -strlen('.stand.json'));
        }
        return $out;
    }

    /** Seit wann ein Anliegen an seinem Ort liegt (verschieben setzt die Zeit der Datei). */
    public static function seit(string $id, string $ort): int { return (int)@filemtime(self::pfad($id, $ort)); }

    public static function listeSetzen(string $id, string $ort, ?array $liste, ?array $wv): void {
        self::standSchreiben($id, $ort, ['liste' => $liste, 'wv' => $wv] + self::stand($id, $ort));
    }

    /** In der Liste abgehakt: hier erledigt, mit dem Namen aus der Basis (ein Anmeldename steht dort nicht) und $tat im Verlauf. $offen = bleibt offen, nur der Verlauf nennt es. */
    public static function erledigtVon(\PraxisherzModul $k, string $id, string $name, int $zeit, string $tat, bool $offen = false): void {
        self::gesperrt(static function () use ($k, $id, $name, $zeit, $tat, $offen): void {
            if (!$offen) {
                self::verschieben($id, 'erledigt');
                self::standSchreiben($id, 'erledigt', ['erledigt' => ['von' => '', 'name' => $name, 'zeit' => $zeit], 'abschluss' => null] + self::stand($id, 'erledigt'));
            }
            $ort = $offen ? 'offen' : 'erledigt';
            $verlauf = self::kommentare($k, $id, $ort);
            $verlauf[] = ['von' => '', 'name' => $name, 'zeit' => $zeit, 'text' => $tat, 'art' => 'tat'];
            self::kommentareSchreiben($k, $id, $ort, $verlauf);
        });
    }

    /** Der jüngste Schritt mit diesem Wortlaut wurde zurückgenommen: aus dem Verlauf nehmen. */
    public static function tatWeg(\PraxisherzModul $k, string $id, string $tat): void {
        self::gesperrt(static function () use ($k, $id, $tat): void {
            $ort = self::ortOderFehler($id);
            $verlauf = self::kommentare($k, $id, $ort);
            for ($i = count($verlauf) - 1; $i >= 0; $i--) if (($verlauf[$i]['art'] ?? '') === 'tat' && ($verlauf[$i]['text'] ?? '') === $tat) { array_splice($verlauf, $i, 1); self::kommentareSchreiben($k, $id, $ort, $verlauf); return; }
        });
    }

    /**
     * Patient zum Anliegen von Hand wählen (Regeln: docs/MODUL-GESTALTUNG.md „Patient wählen“): nur ein Patient aus dem Telefonbuch mit dieser
     * Patientennummer. Im Stand steht die Nummer nur verschlüsselt (Zweck „vorgaenge-patient“), dazu wer und wann; '' hebt die Wahl auf.
     * @return string Name des gewählten Patienten ('' beim Aufheben)
     */
    public static function patientWaehlen(\PraxisherzModul $k, string $id, string $nummer): string {
        self::ortOderFehler($id);
        $nummer = ltrim(trim($nummer), '0');
        $p = null;
        if ($nummer !== '') {
            $p = Verzeichnis::nachPatientennummer($nummer);
            if ($p === null) throw new \InvalidArgumentException('Diese Patientennummer steht nicht (eindeutig) im Verzeichnis.');
        }
        self::gesperrt(static function () use ($k, $id, $nummer, $p): void {
            $ort = self::ortOderFehler($id);
            $st = self::stand($id, $ort);
            unset($st['patient']);
            if ($p !== null) $st = ['patient' => ['n' => $k->verschluesseln($nummer, 'vorgaenge-patient'), 'von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => time()]] + $st;
            self::standSchreiben($id, $ort, $st);
        });
        $wer = $p !== null ? Verzeichnis::name($p) . ' (Nr. ' . $nummer . ')' : '';
        Akut::zuordnen($k, $id);
        self::tat($k, $id, $p !== null ? 'hat den Patienten gewählt: ' . $wer : 'hat die Wahl des Patienten aufgehoben');
        return $wer;
    }

    /** Von Hand gewählter Patient des Anliegens (Eintrag aus dem Telefonbuch) oder null. */
    public static function gewaehlt(\PraxisherzModul $k, array $v): ?array {
        $nummer = self::gewaehlteNummer($k, $v);
        return $nummer !== '' ? Verzeichnis::nachPatientennummer($nummer) : null;
    }

    /** Patientennummer der Wahl, auch wenn das Verzeichnis sie gerade nicht (mehr) kennt; '' = niemand gewählt oder die Nummer gehört inzwischen jemand anderem. */
    public static function gewaehlteNummer(\PraxisherzModul $k, array $v): string {
        $n = $v['stand']['patient']['n'] ?? null;
        if (!is_string($n) || $n === '') return '';
        try { $n = $k->entschluesseln($n, 'vorgaenge-patient'); } catch (\Throwable) { return ''; }
        // Seit der Wahl ging die Nummer beim Einlesen an jemand anderen: Gemeint war der Frühere (method_exists: ältere Basis)
        return method_exists('PraxisherzPatienten', 'nummerSeit') && \PraxisherzPatienten::nummerSeit($n) > (int)($v['stand']['patient']['zeit'] ?? 0) ? '' : $n;
    }

    /**
     * „Erledigt“ mit Person und Zeit vermerken (für den Akteneintrag; Klartext ohne Patientendaten). $job: gehört zu einer eben verschickten SMS
     * oder E-Mail (smsSenden, mailSenden) – dann merkt sich der Stand, wie es vorher war, und zuruecknehmen() öffnet das Anliegen wieder.
     */
    public static function erledigen(\PraxisherzModul $k, string $id, string $job = ''): void {
        self::gesperrt(static function () use ($k, $id, $job): void {
            $vorOrt = self::ortOderFehler($id);
            $s = self::stand($id, $vorOrt);
            $r = $job !== '' && ($s['rueck']['job'] ?? '') === $job ? $s['rueck'] : null;
            if ($r !== null) $r['vor'] = ['ort' => $vorOrt, 'wv' => $s['wv'], 'erledigt' => $s['erledigt'], 'datei' => (int)@filemtime(self::pfad($id, $vorOrt)), 'spam' => self::spamWertung($id), 'zeit' => time()];
            $meldung = self::verschieben($id, 'erledigt', (int)($r['ab'] ?? 0));
            if ($r !== null && $meldung !== '') $r['meldungen'][] = $meldung;
            $ort = self::ortOderFehler($id);
            self::standSchreiben($id, $ort, ['erledigt' => ['von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => $r['vor']['zeit'] ?? time()]] + ($r !== null ? ['rueck' => $r] : []) + self::stand($id, $ort));
        });
        self::tat($k, $id, 'hat das Anliegen erledigt');
    }

    /** Eben verschickte SMS oder E-Mail am Stand merken, solange sie sich zurücknehmen lässt ($warten Sekunden; 0 = nichts merken). */
    private static function rueckMerken(\PraxisherzModul $k, string $id, string $job, string $art, int $zeit, int $warten, array $mehr = []): void {
        if ($warten <= 0) return;
        self::gesperrt(static function () use ($k, $id, $job, $art, $zeit, $warten, $mehr): void {
            $ort = self::ortOderFehler($id);
            self::standSchreiben($id, $ort, ['rueck' => ['job' => $job, 'art' => $art, 'von' => $k->benutzer(), 'zeit' => $zeit, 'ab' => $zeit + $warten] + $mehr] + self::stand($id, $ort));
        });
    }

    /**
     * „Rückgängig“ nach dem Verschicken (Wunsch des Nutzers 22.12.2026): die Nachricht aus dem Ausgang nehmen und das Anliegen herstellen, wie es
     * vorher war – nur für die Person, die sie geschickt hat, und nur, solange die Basis sie noch nicht verschickt. Wurde das Anliegen damit
     * erledigt, ist es wieder offen (Bereich, Bearbeitung und Wiedervorlage wie zuvor). In „Bearbeitung“ steht, dass sie zurückgenommen wurde.
     * @return array{art: string, geoeffnet: bool, akte: bool, schon: bool} akte = der Eintrag in der T2med-Akte steht schon und bleibt; schon = war bereits
     *   zurückgenommen (Seite neu geladen, zweiter Klick), nichts geändert
     */
    public static function zuruecknehmen(\PraxisherzModul $k, string $id, string $job): array {
        $aus = self::gesperrt(static function () use ($k, $id, $job): array {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            $r = $s['rueck'];
            $alt = Sms::schonZurueck($k, $job, $id);
            if ($alt !== null) return $alt + ['geoeffnet' => false, 'schon' => true];
            if ($r === null || $r['job'] !== $job || ($r['von'] ?? '') !== $k->benutzer() || !($r['art'] === 'kim' ? Kim::wegnehmen($job) : method_exists($k, 'nachrichtZurueck') && $k->nachrichtZurueck($job))) {
                throw new \InvalidArgumentException('Zu spät: Die ' . (($r['job'] ?? '') === $job ? Sms::wort((string)$r['art']) : 'Nachricht') . ' ist schon unterwegs.');
            }
            // Ab hier geht nichts mehr hinaus: alles, was vom Versand gemerkt wurde, zurücknehmen
            $mail = $r['art'] === 'mail';
            $kim = $r['art'] === 'kim';
            $zeit = (int)$r['zeit'];
            $akte = (int)($s['akte']['zeit'] ?? 0) >= $zeit;
            Sms::zurueckMerken($k, $job, $id, $mail ? 'mail' : ($kim ? 'kim' : 'sms'), $akte);
            $vor = is_array($r['vor'] ?? null) ? $r['vor'] : null;
            if ($mail) {
                $m = (array)($s['mail'] ?? []);
                $antworten = (array)($m['antworten'] ?? []);
                for ($i = count($antworten) - 1; $i >= 0; $i--) if (($antworten[$i]['job'] ?? '') === $job) array_splice($antworten, $i, 1);
                $m['antworten'] = $antworten;
                if (!$antworten) unset($m['antworten']);
                $s['mail'] = $m ?: null;
                $marken = self::marken();
                unset($marken[(string)($r['marke'] ?? '')]);
                self::schreiben(self::markenDatei(), (string)json_encode($marken ?: new \stdClass()), 0600);
                $abgeholt = false;
                foreach ((array)($r['meldungen'] ?? []) as $f) if (is_string($f) && preg_match('/^[0-9A-Za-z_-]+\.json$/D', $f) && !@unlink(self::$austauschDokumente . '/mail-stand/' . $f)) $abgeholt = true;
            } elseif ($kim) {
                $s['kim'] = array_values(array_filter(Kim::auftraege($s), static fn(array $x): bool => $x['job'] !== $job)) ?: null;
            } else {
                $liste = self::smsListe();
                $liste[$id] = array_values(array_filter((array)($liste[$id] ?? []), static fn($x) => ($x['job'] ?? '') !== $job));
                if (!$liste[$id]) unset($liste[$id]);
                self::schreiben(self::ordner() . '/sms.json', (string)json_encode($liste), 0600);
            }
            $verlauf = self::kommentare($k, $id, $ort);
            $weg = static function (string $art, string $text) use (&$verlauf, $k, $zeit): void {
                for ($i = count($verlauf) - 1; $i >= 0; $i--) {
                    $x = $verlauf[$i];
                    if (($x['art'] ?? '') !== $art || ($x['von'] ?? '') !== $k->benutzer() || (int)($x['zeit'] ?? 0) < $zeit || !str_starts_with((string)($x['text'] ?? ''), $text)) continue;
                    array_splice($verlauf, $i, 1);
                    return;
                }
            };
            $mail || $kim ? $weg($mail ? 'mail' : 'kim', '') : $weg('tat', 'hat eine SMS geschickt: ');
            $s['rueck'] = null;
            // „Karte fehlt“ und „Nicht erreicht“ haben mit der Nachricht auch den Tag gesetzt: der gehört zu diesem Klick und geht mit zurück
            if (is_array($r['dazu'] ?? null) && $ort === 'offen' && ($s['wv']['seit'] ?? 0) === ($r['dazu']['seit'] ?? -1)) {
                $s['wv'] = $r['dazu']['wv'];
                $s['versuch'] = $r['dazu']['versuch'];
                $weg('', 'Wiedervorlage ');
                $wvZurueck = true;
            }
            // Nur wieder öffnen, was durch dieses Senden erledigt wurde und seitdem niemand bewegt hat
            $auf = $vor !== null && $ort === 'erledigt' && ($s['erledigt']['von'] ?? '') === $k->benutzer() && (int)($s['erledigt']['zeit'] ?? 0) === (int)$vor['zeit'];
            if ($auf) {
                $weg('tat', 'hat das Anliegen erledigt');
                $s['wv'] = $vor['wv'];
                $s['erledigt'] = $vor['erledigt'];
            }
            self::kommentareSchreiben($k, $id, $ort, $verlauf);
            self::standSchreiben($id, $ort, $s);
            if (isset($wvZurueck)) Wiedervorlage::melden();
            if ($auf && $vor['ort'] !== 'erledigt') {
                self::$mailStill = true;
                try { self::verschieben($id, (string)$vor['ort']); } finally { self::$mailStill = false; }
                if ((int)$vor['datei'] > 0) @touch(self::pfad($id, (string)$vor['ort']), (int)$vor['datei']);
                if ($vor['wv'] !== null) Wiedervorlage::melden();
                if ($mail && $abgeholt) self::mailMelden($id, 'offen', $k->name() ?: $k->benutzer());   // ältere Fassung von Dokumente ohne „ab“
            }
            // Rückmeldung an den Spamfilter wie vor dem Senden (die E-Mail) bzw. vor dem Erledigen (die SMS)
            if (self::herkunft($id) === 'email' && ($mail || $auf)) {
                $wertung = $mail ? ($r['spam_vor'] ?? null) : ($vor['spam'] ?? null);
                if (is_bool($wertung)) self::spamMelden($id, $wertung);
                else @unlink(self::$austauschDokumente . '/spam-lernen/' . $id . '.json');
            }
            return ['art' => $mail ? 'mail' : ($kim ? 'kim' : 'sms'), 'geoeffnet' => $auf && $vor['ort'] === 'offen', 'akte' => $akte, 'schon' => false];
        });
        if (!$aus['schon']) self::tat($k, $id, 'hat die ' . Sms::wort($aus['art']) . ' zurückgenommen, nicht verschickt');
        return $aus;
    }

    // ---- Erledigt und Papierkorb zurücknehmen (Wunsch des Nutzers 24.12.2026) -----------------------------------------------------------
    /**
     * Anliegen erledigen oder in den Papierkorb legen und für $sekunden merken, wie es davor war. Liefert die Kennung für „Rückgängig“ ('' = nichts gemerkt).
     * Bei E-Mail-Anliegen erfährt Dokumente davon erst, wenn die Zeit um ist.
     */
    public static function abschliessen(\PraxisherzModul $k, string $id, string $art, int $sekunden): string {
        if (!in_array($art, ['erledigt', 'papierkorb'], true)) throw new \InvalidArgumentException('Unbekanntes Ziel.');
        return self::gesperrt(static function () use ($k, $id, $art, $sekunden): string {
            $vorOrt = self::ortOderFehler($id);
            $s = self::stand($id, $vorOrt);
            $jetzt = time();
            // Zweiter Klick oder neu geladene Seite: nichts noch einmal tun, „Rückgängig“ gehört weiter zum ersten Klick
            if ($vorOrt === $art) {
                $a = $s['abschluss'];
                return $a !== null && ($a['von'] ?? '') === $k->benutzer() && ($a['art'] ?? '') === $art && ($a['zurueck'] ?? false) !== true && $jetzt - (int)$a['zeit'] <= $sekunden ? $a['kennung'] : '';
            }
            $kennung = $sekunden > 0 ? bin2hex(random_bytes(8)) : '';
            $vor = ['ort' => $vorOrt, 'wv' => $s['wv'], 'erledigt' => $s['erledigt'], 'datei' => (int)@filemtime(self::pfad($id, $vorOrt)), 'spam' => self::spamWertung($id)];
            $meldung = self::verschieben($id, $art, $kennung !== '' ? $jetzt + $sekunden + 7 : 0);
            $neu = $art === 'erledigt' ? ['erledigt' => ['von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => $jetzt]] : [];
            $neu['abschluss'] = $kennung !== '' ? ['kennung' => $kennung, 'von' => $k->benutzer(), 'art' => $art, 'zeit' => $jetzt, 'bis' => $jetzt + $sekunden + 60, 'vor' => $vor, 'meldung' => $meldung] : null;
            self::standSchreiben($id, $art, $neu + self::stand($id, $art));
            self::tat($k, $id, $art === 'erledigt' ? 'hat das Anliegen erledigt' : 'hat das Anliegen in den Papierkorb gelegt');
            return $kennung;
        });
    }

    /**
     * „Rückgängig“ zu abschliessen(): das Anliegen liegt wieder, wo es war (Reiter, Bearbeitung, Wiedervorlage, Platz in der Liste). Nur die Person selbst und nur,
     * solange es niemand weiterbewegt hat. @return array{schon:bool, akte:bool, sms:bool} schon = steht längst wieder dort (zweiter Klick); akte, sms = bleibt bestehen
     */
    public static function abschlussZurueck(\PraxisherzModul $k, string $id, string $kennung): array {
        return self::gesperrt(static function () use ($k, $id, $kennung): array {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            $a = $s['abschluss'];
            if ($a !== null && hash_equals($a['kennung'], $kennung) && ($a['zurueck'] ?? false) === true) return ['schon' => true, 'akte' => false, 'sms' => false];
            if ($a === null || !hash_equals($a['kennung'], $kennung) || ($a['von'] ?? '') !== $k->benutzer() || $ort !== $a['art'] || time() > (int)$a['bis']
                || ($ort === 'erledigt' && (int)($s['erledigt']['zeit'] ?? 0) !== (int)$a['zeit'])) {
                throw new \InvalidArgumentException('Zu spät zum Zurücknehmen. ' . ($ort === 'papierkorb' ? 'Unter „Papierkorb“ lässt es sich wiederherstellen.' : ($ort === 'erledigt' ? 'Unter „Erledigt“ lässt es sich wieder öffnen.' : 'Das Anliegen hat inzwischen jemand bewegt.')));
            }
            $vor = (array)$a['vor'];
            $verlauf = self::kommentare($k, $id, $ort);
            if (isset($a['auftrag'])) {         // „Kurzfragebogen schicken“: erst den Auftrag wegnehmen – gelingt das, geht sicher nichts mehr hinaus
                if (!Kurzbogen::zuruecknehmen((string)$a['auftrag'])) throw new \InvalidArgumentException('Zu spät: Die SMS mit dem Kurzfragebogen ist schon unterwegs.');
                self::kurzWeg($k, $id, $ort, (string)$a['auftrag'], ['abschluss' => ['zurueck' => true] + $a] + $s, $vor);
                return ['schon' => false, 'akte' => false, 'sms' => false];
            }
            if ($a['art'] === 'offen') {        // „Nicht erreicht“: Wiedervorlage und Zählung wie vorher
                if (($s['wv']['seit'] ?? 0) !== $vor['seit']) throw new \InvalidArgumentException('Das Anliegen hat inzwischen jemand bewegt.');
                for ($i = count($verlauf) - 1; $i >= 0; $i--) if (($verlauf[$i]['art'] ?? '') === '' && ($verlauf[$i]['von'] ?? '') === $k->benutzer() && str_starts_with((string)$verlauf[$i]['text'], 'Wiedervorlage ')) { array_splice($verlauf, $i, 1); break; }
                self::kommentareSchreiben($k, $id, $ort, $verlauf);
                self::standSchreiben($id, $ort, ['wv' => $vor['wv'], 'versuch' => $vor['versuch'], 'abschluss' => ['zurueck' => true] + $a] + $s);
                Wiedervorlage::melden();
                return ['schon' => false, 'akte' => false, 'sms' => false];
            }
            $t2med = isset($a['t2med']) && ($x = Kim::beiT2med($s)) !== null && $x['stand'] !== 'holt';
            if ($t2med) $s = self::kimHolen($k, $id, $s);        // „Ausnahme: an T2med geben“: erst die Freigabe zurücknehmen
            $tat = $a['art'] === 'erledigt' ? 'hat das Anliegen erledigt' : 'hat das Anliegen in den Papierkorb gelegt';
            for ($i = count($verlauf) - 1; $i >= 0; $i--) if (($verlauf[$i]['art'] ?? '') === 'tat' && ($verlauf[$i]['von'] ?? '') === $k->benutzer() && $verlauf[$i]['text'] === $tat) { array_splice($verlauf, $i, 1); break; }
            self::kommentareSchreiben($k, $id, $ort, $verlauf);
            self::standSchreiben($id, $ort, ['wv' => $vor['wv'], 'erledigt' => $vor['erledigt'], 'abschluss' => ['zurueck' => true] + $a] + $s);
            $mail = self::herkunft($id) === 'email';
            $datei = (string)($a['meldung'] ?? '');
            $gelesen = $mail && preg_match('/^[0-9A-Za-z_-]+\.json$/D', $datei) && !@unlink(self::$austauschDokumente . '/mail-stand/' . $datei);
            self::$mailStill = true;
            try { self::verschieben($id, (string)$vor['ort']); } finally { self::$mailStill = false; }
            if ((int)$vor['datei'] > 0) @touch(self::pfad($id, (string)$vor['ort']), (int)$vor['datei']);
            if ($vor['wv'] !== null) Wiedervorlage::melden();
            if ($gelesen) self::mailMelden($id, (string)$vor['ort'], $k->name() ?: $k->benutzer());
            if ($t2med) self::tat($k, $id, self::T2MED_ZURUECK);
            if ($mail) { if (is_bool($vor['spam'] ?? null)) self::spamMelden($id, $vor['spam']); else @unlink(self::$austauschDokumente . '/spam-lernen/' . $id . '.json'); }
            return ['schon' => false, 'akte' => is_array($s['akte']), 'sms' => (self::smsListe()[$id] ?? []) !== [] || (array)($s['mail']['antworten'] ?? []) !== [] || array_filter(Kim::antworten($s), static fn(array $x): bool => $x['stand'] !== 'fehler') !== []];
        });
    }

    // ---- Rückruf aus dem Anliegen (Gerade, Wunsch des Nutzers 24.12.2026) ----------------------------------------------------------------
    /** So lange nach einem vergeblichen Anruf gehört „Nicht erreicht“ noch zu diesem Versuch und zählt ihn nicht doppelt. */
    public const VERSUCH_FRIST = 900;

    /** Rückruf aus dem Anliegen begonnen: „zuletzt 10:12 Anna“ in der Liste. */
    public static function anrufBegonnen(\PraxisherzModul $k, string $id): void {
        self::gesperrt(static function () use ($k, $id): void {
            if (self::ort($id) !== 'offen') return;
            self::standSchreiben($id, 'offen', ['rief' => ['zeit' => time(), 'von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer()]] + self::stand($id, 'offen'));
        });
        self::tat($k, $id, 'hat angerufen');
    }

    /** Ende eines Rückrufs laut Anlage (Gerade::abgleichen, unter der Sperre): vergeblich zählt einen Versuch, ein Gespräch hebt die Zählung auf. */
    public static function anrufEnde(string $id, array $r): void {
        if (self::ort($id) !== 'offen') return;
        $s = self::stand($id, 'offen');
        // Ein Gespräch beendet die Zählung nur in der Anzeige: War es der Anrufbeantworter, zählt „Nicht erreicht“ von Hand weiter
        if ($r['stand'] === 'erreicht') { if ($s['versuch'] === null) return; $s['versuch'] = ['gespraech' => $r['seit'] ?: time(), 'offen' => false] + $s['versuch']; }
        elseif ($r['stand'] === 'vergeblich') $s['versuch'] = ['n' => (int)($s['versuch']['n'] ?? 0) + 1, 'zeit' => $r['seit'] ?: time(), 'von' => $r['von'], 'name' => $r['name'], 'offen' => true];
        else return;
        self::standSchreiben($id, 'offen', $s);
    }

    /**
     * „Nicht erreicht“ – wie es weitergeht: Wiedervorlage in einer Stunde (stunde) oder am nächsten Praxistag (morgen, auch nach der SMS). Hat die Anlage den
     * vergeblichen Anruf eben schon gezählt, zählt er nicht noch einmal. Liefert die Meldung; $davor bekommt den Stand vor dem Klick (für „Rückgängig“ der SMS).
     */
    public static function nichtErreicht(\PraxisherzModul $k, string $id, string $was, int $sekunden = 0, ?array &$davor = null, ?string &$kennung = null): string {
        if (!in_array($was, ['stunde', 'morgen'], true)) throw new \InvalidArgumentException('Bitte wählen, wann es noch einmal versucht werden soll.');
        $h = Wiedervorlage::heute();
        [$tag, $uhr] = $was === 'stunde' ? Wiedervorlage::inEinerStunde() : [Wiedervorlage::naechster(Wiedervorlage::paket($k), $h), ''];
        $kennung = $sekunden > 0 ? bin2hex(random_bytes(8)) : '';
        return self::gesperrt(static function () use ($k, $id, $tag, $uhr, $sekunden, &$kennung, &$davor): string {
            if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Dieses Anliegen ist nicht mehr offen.');
            $s = self::stand($id, 'offen');
            $v = $s['versuch'];
            // Doppelklick: derselbe Klick zählt keinen zweiten Versuch
            if (($s['wv']['grund'] ?? '') === 'nicht' && ($s['wv']['von'] ?? '') === $k->benutzer() && ($s['wv']['tag'] ?? '') === $tag && time() - (int)($s['wv']['seit'] ?? 0) < 5 && ($s['abschluss']['zurueck'] ?? false) !== true) {
                $kennung = (string)($s['abschluss']['kennung'] ?? '');
                return 'Nicht erreicht. Das Anliegen kommt ' . Wiedervorlage::wannText($s['wv']) . ' von selbst wieder nach oben.';
            }
            $gezaehlt = $v !== null && ($v['offen'] ?? false) === true && time() - (int)$v['zeit'] < self::VERSUCH_FRIST;
            $wv = self::wvStand($k, $tag, $uhr, 'nicht');
            $davor = ['wv' => $s['wv'], 'versuch' => $v, 'seit' => $wv['seit']];
            $n = $gezaehlt ? (int)$v['n'] : (int)($v['n'] ?? 0) + 1;
            self::standSchreiben($id, 'offen', ['wv' => $wv, 'versuch' => ['n' => $n, 'zeit' => $gezaehlt ? (int)$v['zeit'] : time(), 'von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'offen' => false],
                'abschluss' => $kennung !== '' ? ['kennung' => $kennung, 'von' => $k->benutzer(), 'art' => 'offen', 'zeit' => time(), 'bis' => time() + $sekunden + 60, 'vor' => ['ort' => 'offen'] + $davor, 'meldung' => ''] : null] + $s);
            self::kommentieren($k, $id, 'Wiedervorlage ' . Wiedervorlage::wannText($wv) . ': nicht erreicht, ' . self::versuchText($n) . '.');
            Wiedervorlage::melden();
            return 'Nicht erreicht. Das Anliegen kommt ' . Wiedervorlage::wannText($wv) . ' von selbst wieder nach oben.';
        });
    }

    /** Wiedervorlage „für alle“ mit Grund (und Uhrzeit), wie sie im Stand steht. */
    public static function wvStand(\PraxisherzModul $k, string $tag, string $uhr, string $grund): array {
        return ['tag' => $tag, 'uhr' => $uhr, 'grund' => $grund, 'fuer' => '', 'fuer_name' => '', 'von' => $k->benutzer(), 'von_name' => $k->name() ?: $k->benutzer(), 'seit' => time()];
    }

    /** Was zu einer eben verschickten Nachricht gehört (Wiedervorlage, Versuche): geht mit „Rückgängig“ zurück. */
    public static function rueckDazu(string $id, string $job, array $davor): void {
        self::gesperrt(static function () use ($id, $job, $davor): void {
            $s = self::stand($id, self::ortOderFehler($id));
            if (($s['rueck']['job'] ?? '') !== $job) return;
            $s['rueck']['dazu'] = $davor;
            self::standSchreiben($id, self::ortOderFehler($id), $s);
        });
    }

    // ---- Kurzfragebogen (Kurzbogen) --------------------------------------------------------------------------------------------------------
    /** Kurzfragebogen ist beauftragt: Stand, Wiedervorlage bis zum nächsten Praxistag, Zeile unter „Bearbeitung“. Liefert die Kennung für „Rückgängig“ ('' = keine). */
    public static function kurzBeginnen(\PraxisherzModul $k, string $id, string $auftrag, string $titel, int $sekunden, array $fuer = []): string {
        return self::gesperrt(static function () use ($k, $id, $auftrag, $titel, $sekunden, $fuer): string {
            if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Dieses Anliegen ist nicht mehr offen.');
            $s = self::stand($id, 'offen');
            $jetzt = time();
            // Dringendes und Fragen beim Arzt bleiben oben; ein schon vereinbarter Zeitpunkt gilt weiter
            $wv = $s['dringend'] || $s['status'] === 'ruecksprache' || Wiedervorlage::spaeter($s) ? null : self::wvStand($k, Wiedervorlage::naechster(Wiedervorlage::paket($k), Wiedervorlage::heute()), '', 'kurz');
            $vor = ['ort' => 'offen', 'kurz' => $s['kurz'], 'wv' => $s['wv'], 'gesetzt' => $wv['seit'] ?? 0];
            $kennung = $sekunden > 0 ? bin2hex(random_bytes(8)) : '';
            self::standSchreiben($id, 'offen', ['kurz' => ['auftrag' => $auftrag, 'zeit' => $jetzt, 'stand' => 'unterwegs', 'warn' => false, 'gesehen' => true],
                'abschluss' => $kennung !== '' ? ['kennung' => $kennung, 'von' => $k->benutzer(), 'art' => 'offen', 'zeit' => $jetzt, 'bis' => $jetzt + $sekunden + 60, 'vor' => $vor, 'meldung' => '', 'auftrag' => $auftrag] : null]
                + ($wv !== null ? ['wv' => $wv] : []) + $s);
            $liste = self::kommentare($k, $id, 'offen');
            $wer = ['von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => $jetzt];
            $liste[] = $wer + ['text' => 'hat den Kurzfragebogen „' . $titel . '“ geschickt', 'art' => 'tat', 'auftrag' => $auftrag];
            $liste[] = ['von' => '', 'name' => '', 'zeit' => $jetzt, 'text' => '', 'art' => 'kurz', 'kurz' => ['auftrag' => $auftrag, 'stand' => 'unterwegs', 'titel' => $titel, 'fuer' => $fuer]];      // fuer: Patient, an den er ging
            self::kommentareSchreiben($k, $id, 'offen', $liste);
            if ($wv !== null) Wiedervorlage::melden();
            return $kennung;
        });
    }

    /** Der Auftrag ließ sich nicht ablegen: alles wie vorher (auch ohne „Rückgängig“). */
    public static function kurzVerwerfen(\PraxisherzModul $k, string $id, string $auftrag): void {
        self::gesperrt(static function () use ($k, $id, $auftrag): void {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            $vor = ($s['abschluss']['auftrag'] ?? '') === $auftrag ? $s['abschluss']['vor'] : ['kurz' => null, 'wv' => null, 'gesetzt' => ($s['wv']['grund'] ?? '') === 'kurz' ? $s['wv']['seit'] : 0];
            self::kurzWeg($k, $id, $ort, $auftrag, ['abschluss' => null] + $s, $vor);
        });
    }

    /** Spuren eines nicht verschickten Kurzfragebogens entfernen ($s = Stand, $vor = davor); die Wiedervorlage nur, wenn sie seitdem niemand geändert hat. */
    private static function kurzWeg(\PraxisherzModul $k, string $id, string $ort, string $auftrag, array $s, array $vor): void {
        self::kommentareSchreiben($k, $id, $ort, array_filter(self::kommentare($k, $id, $ort), static fn($x) => ($x['auftrag'] ?? $x['kurz']['auftrag'] ?? '') !== $auftrag));
        $wv = (int)$vor['gesetzt'] > 0 && ($s['wv']['grund'] ?? '') === 'kurz' && (int)($s['wv']['seit'] ?? 0) === (int)$vor['gesetzt'];
        self::standSchreiben($id, $ort, ['kurz' => $vor['kurz']] + ($wv ? ['wv' => $vor['wv']] : []) + $s);
        if ($wv) Wiedervorlage::melden();
    }

    /**
     * Antwort oder neuer Stand eines Kurzfragebogens ($x geprüft von Kurzbogen): neben die Kommentare legen und das Anliegen wieder nach oben holen. Warnzeichen machen
     * es dringend und öffnen es wieder, auch wenn es inzwischen erledigt oder gelöscht wurde. Eine späte Antwort auf einen früheren Bogen zählt genauso, auch wenn danach
     * ein weiterer hinausging. false = betrifft kein Anliegen mehr oder steht schon da.
     */
    public static function kurzAngekommen(\PraxisherzModul $k, array $x): bool {
        return self::gesperrt(static function () use ($k, $x): bool {
            $id = $x['anliegen'];
            $ort = self::ort($id);
            $s = $ort === null ? [] : self::stand($id, $ort);
            // Inzwischen in ein anderes Anliegen gelegt (zusammenlegen): Der Bogen ist mitgewandert
            if (($s['selbst']['art'] ?? '') === 'zusammen' && $s['kurz'] === null && is_string($s['selbst']['ziel'] ?? null) && $s['selbst']['ziel'] !== $id) {
                $ort = self::ort($id = $s['selbst']['ziel']);
                $s = $ort === null ? [] : self::stand($id, $ort);
            }
            if ($ort === null) return false;                    // endgültig gelöscht: Die Antworten stehen weiter im Modul Fragebogen
            if ($s['kurz'] === null) return false;
            $aktuell = $s['kurz']['auftrag'] === $x['auftrag'];
            $alt = array_column(array_filter(array_column(self::kommentare($k, $id, $ort), 'kurz'), 'is_array'), null, 'auftrag')[$x['auftrag']] ?? null;
            if (!Kurzbogen::gilt($aktuell ? $s['kurz'] : $alt, $x)) return false;
            $warn = $x['warn'] !== [] || $x['achtung'];
            $da = in_array($x['stand'], ['da', 'pruefen', 'fehler'], true);
            $liste = self::kommentare($k, $id, $ort);
            $neu = ['von' => '', 'name' => '', 'zeit' => $x['zeit'], 'text' => '', 'art' => 'kurz', 'kurz' => array_diff_key($x, ['anliegen' => 1])];
            foreach ($liste as $i => $y) {
                if (($y['art'] ?? '') !== 'kurz' || ($y['kurz']['auftrag'] ?? '') !== $x['auftrag']) continue;
                if ($x['titel'] === '') $neu['kurz']['titel'] = (string)($y['kurz']['titel'] ?? '');
                if (is_array($y['kurz']['fuer'] ?? null)) $neu['kurz']['fuer'] = $y['kurz']['fuer'];
                unset($liste[$i]);
            }
            $liste[] = $neu;
            $auf = $warn || ($aktuell && ($s['wv']['grund'] ?? '') === 'kurz');
            // Noch nicht gesehene Warnzeichen eines früheren Bogens bleiben stehen
            $kurz = ['warn' => $warn || (!$s['kurz']['gesehen'] && $s['kurz']['warn']), 'gesehen' => $s['kurz']['gesehen'] && !$da] + ($aktuell ? ['stand' => $x['stand']] : []) + $s['kurz'];
            $stand = static fn() => self::standSchreiben($id, $ort, ['kurz' => $kurz] + ($warn ? ['dringend' => true] : []) + ($auf ? ['wv' => null] : []) + $s);
            // Zuletzt, woran gilt() es erkennt: Bricht es dazwischen ab, kommt dieselbe Meldung beim nächsten Mal noch einmal
            if (!$aktuell) $stand();
            self::kommentareSchreiben($k, $id, $ort, $liste);
            if ($aktuell) $stand();
            if ($warn && $ort !== 'offen') self::verschieben($id, 'offen');
            if ($auf && $s['wv'] !== null) Wiedervorlage::melden();
            return true;
        });
    }

    // ---- Termin aus dem Modul Kalender (Kalendertermin) ----------------------------------------------------------------------------------
    /**
     * Neuer Stand eines Termins ($x geprüft von Kalendertermin): am Anliegen und im Verlauf vermerken. Weiß der Patient davon (SMS), ist das Anliegen damit einmal erledigt;
     * wird der Termin zurückgenommen, liegt es wieder, wo es war – außer jemand hat es inzwischen bewegt. „still“ (der Arzt fällt aus): Der Kalender führt seine eigene
     * Liste, hier steht es nur im Verlauf. Nur eine neuere Fassung zählt. false = nichts zu tun.
     */
    public static function terminAngekommen(\PraxisherzModul $k, array $x): bool {
        return self::gesperrt(static function () use ($k, $x): bool {
            if (($wo = self::wohin($x['vorgang'], 'termin')) === null) return false;
            [$id, $ort, $s] = $wo;
            $alt = $s['termin'];
            if ($alt !== null && $x['fassung'] <= $alt['fassung']) return false;
            $galt = Kalendertermin::gilt($s);
            $getan = $galt !== null || $x['stand'] === 'zurueck' ? $alt['getan'] ?? null : null;
            $t = ['getan' => $getan] + array_diff_key($x, ['vorgang' => 1]);
            $menue = ($x['menue'] ?? false) === true;
            // Am Telefon gebucht, aber aufgelegt, bevor die Zeit angesagt war: Der Anrufer weiß es nur mit einer SMS (Kalendertermin::weiss)
            if ($menue && ($alt === null ? (self::akutImSpool($id)['gesagt'] ?? true) === false : ($alt['ungesagt'] ?? false) && $alt['beginn'] === $x['beginn'])) $t['ungesagt'] = true;
            $gilt = in_array($x['stand'], ['gebucht', 'verlegt'], true);
            // Selbst gewählt: Damit ist der Link verbraucht, auch wenn dessen Standdatei noch fehlt
            $link = $gilt && $galt === null && $x['wer'] === Kalendertermin::PATIENT && Kalenderlink::lebt($s['link']) ? ['link' => ['stand' => 'gebucht'] + $s['link']] : [];
            $wann = Kalendertermin::wann($x['beginn']);
            $tat = match (true) {
                $x['still'] => ($alt['still'] ?? false) ? '' : 'hat eingetragen: Termin ' . $wann . ' entfällt, wird im Kalender geklärt',
                $x['stand'] === 'zurueck' => ($alt['stand'] ?? '') === 'zurueck' ? '' : 'hat den Termin ' . $wann . ' zurückgenommen',
                !$gilt => ($alt['stand'] ?? '') === 'abgesagt' ? '' : 'hat den Termin ' . $wann . ' abgesagt',
                $galt !== null => $galt['beginn'] === $x['beginn'] ? '' : 'hat den Termin verlegt: ' . $wann . ' (vorher ' . Kalendertermin::wann($galt['beginn']) . ')',
                $alt !== null && $alt['termin'] === $x['termin'] => 'hat den Termin ' . $wann . ' zurückgeholt',
                $x['wer'] === Kalendertermin::PATIENT => 'hat den Termin ' . $wann . ($menue ? ' am Telefon' : '') . ' selbst gewählt',
                default => 'hat den Termin ' . $wann . ' vergeben',
            };
            self::kalenderTat($k, $id, $ort, $x, $tat);
            $jetzt = time();
            // Aus dem Telefonmenü: Name und Beschwerden sind auf Band, das muss jemand hören. Das Anliegen erledigt sich nie von selbst
            if (!$menue && Kalendertermin::weiss($t) && $getan === null && $s['status'] !== 'ruecksprache' && ($ort === 'offen' || ($ort === 'erledigt' && $s['erledigt'] === null))) {
                $t['getan'] = ['zeit' => $jetzt, 'vor' => ['wv' => $s['wv'], 'datei' => (int)@filemtime(self::pfad($id, $ort)), 'spam' => self::spamWertung($id)]];
                self::verschieben($id, 'erledigt');
                $ich = $k->benutzer() !== '' && $x['wer'] === ($k->name() ?: $k->benutzer()) ? $k->benutzer() : '';
                self::standSchreiben($id, 'erledigt', ['termin' => $t, 'erledigt' => ['von' => $ich, 'name' => $x['wer'], 'zeit' => $jetzt], 'abschluss' => null, 'rueck' => null] + $link + self::stand($id, 'erledigt'));
                return true;
            }
            if ($x['stand'] === 'zurueck' && !$x['still'] && $getan !== null && $ort === 'erledigt' && (int)($s['erledigt']['zeit'] ?? 0) === (int)$getan['zeit']) {
                $vor = (array)$getan['vor'];
                self::verschieben($id, 'offen');
                if ((int)($vor['datei'] ?? 0) > 0) @touch(self::pfad($id, 'offen'), (int)$vor['datei']);
                self::standSchreiben($id, 'offen', ['termin' => ['getan' => null] + $t, 'erledigt' => null, 'wv' => $wv = Kalenderlink::wvPruefen($vor['wv'] ?? null, $s)] + self::stand($id, 'offen'));
                if ($wv !== null) Wiedervorlage::melden();
                if (self::herkunft($id) === 'email') { if (is_bool($vor['spam'] ?? null)) self::spamMelden($id, $vor['spam']); else @unlink(self::$austauschDokumente . '/spam-lernen/' . $id . '.json'); }
                return true;
            }
            // Zuletzt, woran die Fassung zu erkennen ist: Bricht es davor ab, kommt derselbe Stand beim nächsten Blick noch einmal
            self::standSchreiben($id, $ort, ['termin' => $t] + $link + $s);
            return true;
        });
    }

    /** Wo eine Meldung des Kalenders hingehört; wurde das Anliegen inzwischen in ein anderes gelegt (zusammenlegen), ist $feld mitgewandert. @return ?array{0:string, 1:string, 2:array} Kennung, Ort, Stand */
    private static function wohin(string $id, string $feld): ?array {
        if (($ort = self::ort($id)) === null) return null;
        $s = self::stand($id, $ort);
        if (($s['selbst']['art'] ?? '') === 'zusammen' && $s[$feld] === null && is_string($s['selbst']['ziel'] ?? null) && $s['selbst']['ziel'] !== $id) {
            if (($ort = self::ort($id = $s['selbst']['ziel'])) === null) return null;
            $s = self::stand($id, $ort);
        }
        return [$id, $ort, $s];
    }

    /** Was im Kalender geschah ($x: wer, zeit), unter „Bearbeitung“ vermerken. Brach es danach ab, steht die Zeile schon da und kommt nicht noch einmal. */
    private static function kalenderTat(\PraxisherzModul $k, string $id, string $ort, array $x, string $tat): void {
        if ($tat === '') return;
        $verlauf = self::kommentare($k, $id, $ort);
        if (array_filter($verlauf, static fn($y): bool => is_array($y) && ($y['text'] ?? '') === $tat && ($y['zeit'] ?? 0) === $x['zeit'])) return;
        self::kommentareSchreiben($k, $id, $ort, [...$verlauf, ['von' => '', 'name' => $x['wer'] !== '' ? $x['wer'] : 'Kalender', 'zeit' => $x['zeit'], 'text' => $tat, 'art' => 'tat']]);
    }

    /**
     * Neuer Stand eines Terminlinks ($x geprüft von Kalenderlink). Solange er gilt, wartet das Anliegen unter „Später“ (Dringendes, Fragen beim Arzt und ein eigener
     * Zeitpunkt bleiben, wo sie sind). Hat niemand gewählt, steht es wieder unter „Neu“; kam die SMS nicht an, auch trotz eines eigenen Zeitpunkts. Ein gewählter Termin kommt über terminAngekommen.
     * Bewegt wird nur ein offenes Anliegen: Wer es von Hand erledigt hat, hat das letzte Wort. false = nichts zu tun.
     */
    public static function linkAngekommen(\PraxisherzModul $k, array $x): bool {
        return self::gesperrt(static function () use ($k, $x): bool {
            if (($wo = self::wohin($x['vorgang'], 'link')) === null) return false;
            [$id, $ort, $s] = $wo;
            $alt = $s['link'];
            $lebt = Kalenderlink::lebt($x);
            // Nach dem Zusammenlegen kann hier der Link eines anderen Anliegens stehen: Er weicht nur einem neuen
            if ($alt !== null && ($alt['vorgang'] === $x['vorgang'] ? $x['fassung'] <= $alt['fassung'] : !$lebt || Kalenderlink::unterwegs($s) || $x['zeit'] < $alt['zeit'])) return false;
            $war = Kalenderlink::lebt($alt);
            self::kalenderTat($k, $id, $ort, $x, match (true) {
                $lebt && (!$war || $alt['bis'] !== $x['bis']) => 'hat den Terminlink geschickt, er gilt bis ' . Wiedervorlage::datumKurz($x['bis']),
                $x['stand'] === 'zurueck' && ($alt['stand'] ?? '') !== 'zurueck' => 'hat den Terminlink zurückgezogen',
                default => '',
            });
            $l = ['vorher' => $war || !$lebt ? $alt['vorher'] ?? null : null] + $x;
            $neu = [];
            $anders = ($alt['stand'] ?? '') !== $x['stand'];       // dieselbe Nachricht noch einmal nimmt niemandem die Arbeit aus der Hand
            if ($ort === 'offen') {
                $eigene = Wiedervorlage::spaeter($s) && !Kalenderlink::vomLink($s['wv']);
                if ($lebt && $x['bis'] >= Wiedervorlage::heute() && !$s['dringend'] && $s['status'] !== 'ruecksprache' && !$eigene && (!$war || $alt['bis'] !== $x['bis'])) {
                    if (!Kalenderlink::vomLink($s['wv'])) $l['vorher'] = $s['wv'];
                    $neu['wv'] = Kalenderlink::wiedervorlage($k, $x);
                } elseif (!$lebt && Kalenderlink::vomLink($s['wv'])) $neu['wv'] = in_array($x['stand'], ['zurueck', 'erledigt'], true) ? $l['vorher'] : null;
                // Kam die SMS nicht an, muss gleich jemand anrufen: Das wartet auch nicht auf einen eigenen Tag
                elseif ($x['stand'] === 'fehler' && $anders && $eigene && $s['status'] !== 'ruecksprache') $neu['wv'] = null;
                if ($anders && in_array($x['stand'], ['abgelaufen', 'fehler'], true) && $s['status'] === 'bearbeitung') $neu += ['status' => 'neu', 'bearbeiter' => '', 'name' => '', 'seit' => 0];
            }
            self::standSchreiben($id, $ort, ['link' => $l] + $neu + $s);
            if (array_key_exists('wv', $neu)) Wiedervorlage::melden();
            return true;
        });
    }

    /** Jemand hat das Anliegen mit den Antworten geöffnet: Marke und Hinweis verschwinden (dringend bleibt es). */
    public static function kurzGesehen(string $id): void {
        if (Kurzbogen::neu(self::stand($id)) === '') return;
        self::gesperrt(static function () use ($id): void {
            if (($ort = self::ort($id)) === null || Kurzbogen::neu($s = self::stand($id, $ort)) === '') return;
            self::standSchreiben($id, $ort, ['kurz' => ['gesehen' => true] + $s['kurz']] + $s);
        });
    }

    /** „1-mal versucht“, „2-mal versucht“. */
    public static function versuchText(int $n): string { return $n . '-mal versucht'; }

    /**
     * Name als eine Aufnahme (einfacher Ablauf seit Telefon beta.81: „Bitte nennen Sie Ihren Vor- und Nachnamen“, Feld nachname, Datei name.wav):
     * alles vor dem letzten Wort wird Vorname, das letzte Wort Nachname. Ältere Anliegen mit zwei Aufnahmen bleiben unverändert.
     */
    /** Text des Whisper-Ersatzes ohne Umwandlung (gleich `kzf_anpassung.OHNE_TEXT`). */
    public const OHNE_TEXT = '(Aufnahme anhören)';

    /**
     * Namen aus dem KI-Text der Aufnahmen (Einstellung „Name mit umwandeln“, Ki::laden()['namen']): steht zu einer Aufnahme von Vor- oder Nachname
     * ein KI-Text, gilt er statt des Textes von Whisper (bzw. „(Aufnahme anhören)“).
     */
    public static function kiNamen(array $p, array $kommentare): array {
        $kitext = [];
        foreach ($kommentare as $x) if (is_array($x) && ($x['art'] ?? '') === 'kitext' && is_array($x['dateien'] ?? null)) $kitext = $x['dateien'];
        if (!$kitext) return $p;
        foreach ((array)($p['_kienzlefon']['audio'] ?? []) as $a) {
            $feld = is_array($a) ? (string)($a['feld'] ?? '') : '';
            $datei = is_array($a) ? (string)($a['datei'] ?? '') : '';
            if (!in_array($feld, ['vorname', 'nachname'], true) || !is_string($kitext[$datei] ?? null)) continue;
            $t = trim((string)preg_replace('/[.,;:!?]+$/u', '', trim($kitext[$datei])));
            if ($t === '' || mb_strlen($t) > 80) continue;
            $p[$feld] = $t;
            if ($datei === 'name.wav') $p['vorname'] = '';   // eine Aufnahme für beide: nameTeilen teilt danach
        }
        return $p;
    }

    /**
     * Name des zugeordneten Patienten je Anliegen für die linke Spalte (Wunsch des Nutzers 16.12.2026): von Hand gewählt, sonst – mit Recht auf
     * das Telefonbuch – der eindeutige Treffer (Verzeichnis::zuordnen). @return array<string, string> id => „Vorname Nachname“, mit $nachname „Nachname, Vorname“
     */
    public static function patientNamen(\PraxisherzModul $k, array $liste, bool $telefonbuch, bool $nachname = false): array {
        $out = [];
        $verz = $telefonbuch ? Verzeichnis::fassung() : '';
        $merk = $verz !== '' ? json_decode((string)@file_get_contents(self::zuordnungDatei()), true) : null;
        $merk = is_array($merk) ? $merk : [];
        $neu = [];
        foreach ($liste as $v) {
            if (isset($v['fehler']) || self::systemfehler($v)) continue;
            $p = self::gewaehlt($k, $v);
            if ($p === null && $telefonbuch) {
                // Suche im Verzeichnis nur, wenn sich Anliegen, Kommentare (KI-Text) oder Verzeichnis geändert haben; gemerkt wird nur die Kennung des Eintrags
                $id = (string)$v['id'];
                $schl = substr(hash('sha256', implode('|', ['1', $id, (int)($v['geaendert'] ?? 0), (int)@filemtime(self::pfad($id, (string)($v['ort'] ?? 'offen'), '.kommentare')), count((array)($v['kommentare'] ?? [])), $verz, (string)($v['stand']['umwandlung'] ?? ''), (string)($v['stand']['hand']['d'] ?? '')])), 0, 24);
                $alt = $merk[$id] ?? null;
                if ($verz !== '' && is_array($alt) && ($alt[0] ?? '') === $schl && is_int($alt[1] ?? null)) $p = $alt[1] > 0 ? Verzeichnis::eintrag($alt[1]) : null;
                else {
                    $p = Verzeichnis::zuordnen(Verzeichnis::zumAnliegen((array)$v['daten']))['p'];
                    if ($verz !== '') $neu[$id] = [$schl, (int)($p['rid'] ?? 0)];
                }
            }
            if ($p !== null) $out[(string)$v['id']] = $nachname ? Verzeichnis::name($p) : trim($p['vorname'] . ' ' . $p['nachname']);
        }
        if ($neu) {
            try { Anlage::atomar(self::zuordnungDatei(), (string)json_encode(array_slice(array_diff_key($merk, $neu) + $neu, -self::ZUORDNUNG_MAX, null, true)), 0600); } catch (\RuntimeException) {}
        }
        return $out;
    }

    /** Gemerkte Zuordnungen für die linke Spalte: Kennung des Anliegens → [Prüfwert, Kennung im Verzeichnis (0 = keiner)]. Keine Namen. */
    private const ZUORDNUNG_MAX = 1500;
    private static function zuordnungDatei(): string { return Anlage::$data . '/zuordnung-zwischen.json'; }

    public static function nameTeilen(array $p): array {
        $audio = (array)($p['_kienzlefon']['audio'] ?? []);
        $einzeln = false;
        foreach ($audio as $a) if (is_array($a) && ($a['feld'] ?? '') === 'nachname' && ($a['datei'] ?? '') === 'name.wav') $einzeln = true;
        $vor = is_scalar($p['vorname'] ?? null) ? trim((string)$p['vorname']) : '';
        $nach = is_scalar($p['nachname'] ?? null) ? trim((string)$p['nachname']) : '';
        if (!$einzeln || ($vor !== '' && $vor !== 'unbekannt') || $nach === '' || $nach === 'unbekannt' || $nach === self::OHNE_TEXT) return $p;
        $woerter = preg_split('/\s+/u', (string)preg_replace('/[.,;:!?]+$/u', '', $nach)) ?: [];
        if (count($woerter) < 2) return $p;
        $p['nachname'] = (string)array_pop($woerter);
        $p['vorname'] = implode(' ', $woerter);
        return $p;
    }

    private static function standSchreiben(string $id, string $ort, array $stand): void {
        self::schreiben(self::pfad($id, $ort, '.stand.json'), (string)json_encode($stand, JSON_UNESCAPED_UNICODE), 0600);
    }

    /** Kommentare (können Patientendaten enthalten): verschlüsselt mit dem Modulschlüssel. */
    public static function kommentare(\PraxisherzModul $k, string $id, ?string $ort = null): array {
        $ort ??= self::ort($id) ?? 'offen';
        $wert = @file_get_contents(self::pfad($id, $ort, '.kommentare'));
        if ($wert === false || trim($wert) === '') return [];
        try {
            $d = json_decode($k->entschluesseln(trim($wert), 'vorgaenge-kommentare'), true);
        } catch (\Throwable) {
            return [['von' => '', 'name' => '', 'zeit' => 0, 'text' => '(Kommentare ließen sich nicht entschlüsseln.)']];
        }
        return is_array($d) ? $d : [];
    }

    /** Vorgänge eines Bereichs (neu, bearbeitung, erledigt, papierkorb; „offen“ = neu und bearbeitung), dringende zuerst, offene sonst älteste zuerst, erledigte und gelöschte neueste zuerst. */
    public static function liste(\PraxisherzModul $k, string $bereich = 'neu'): array {
        self::einsammeln();
        $ort = in_array($bereich, ['erledigt', 'papierkorb'], true) ? $bereich : 'offen';
        $dateien = glob(self::ordner() . self::ORTE[$ort] . '/*.json.enc') ?: [];
        if (!$dateien) return [];
        if ($ort !== 'offen' && count($dateien) > self::ZEIGEN) {        // die zuletzt erledigten bzw. gelöschten: Mit einer langen Frist sind es beliebig viele
            $zeit = [];
            foreach ($dateien as $f) $zeit[$f] = (int)@filemtime($f);
            arsort($zeit);
            $dateien = array_slice(array_keys($zeit), 0, self::ZEIGEN);
        }
        $geheim = self::geheimerSchluessel($k);
        $out = [];
        foreach ($dateien as $f) {
            $id = substr(basename($f), 0, -strlen('.json.enc'));
            if (!preg_match(self::ID, $id) || is_link($f)) continue;
            $stand = self::stand($id, $ort);
            // Wiedervorlage: bis zum Tag nur unter „Später“, danach wieder im Reiter ihres Bearbeitungsstands
            $spaeter = $ort === 'offen' && Wiedervorlage::spaeter($stand);
            // Spam: nur im eigenen Bereich, sonst nirgends unter den offenen
            if ($ort === 'offen' && self::istSpam($id, $stand) !== ($bereich === 'spam')) continue;
            if ($bereich === 'spam') { $out[] = self::lesen($k, $id, $ort, $stand, $geheim, $f); continue; }
            if ($bereich === 'spaeter' ? !$spaeter : ($ort === 'offen' && in_array($bereich, self::STATUS, true) && ($spaeter || self::reiter($stand) !== $bereich))) continue;
            $out[] = self::lesen($k, $id, $ort, $stand, $geheim, $f);
        }
        self::inhaltsschluesselMerken($k);
        // Offene Anliegen: älteste zuerst (wer am längsten wartet, steht oben); Erledigte und Papierkorb: neueste zuerst. Dringende immer oben.
        $alter = fn($v) => ($t = strtotime((string)$v['zeit'])) !== false ? $t : $v['geaendert'];
        $aufsteigend = $ort === 'offen';
        $wv = fn($v) => $bereich !== 'spaeter' ? '' : ($v['stand']['wv'] === null ? '9' : (string)$v['stand']['wv']['tag'] . Wiedervorlage::uhrVon($v['stand']['wv']));      // auf der Liste ohne Tag: ganz unten
        $dran = fn($v) => $ort === 'offen' && $bereich !== 'spaeter' && Wiedervorlage::faellig($v['stand']);
        // „Beim Arzt“: Fragen an mich (oder die ich vertrete) stehen oben
        $mir = fn($v) => $bereich === 'ruecksprache' && Rueckfragen::sieht($k->benutzer(), (string)($v['stand']['rs']['an'] ?? '')) ? (self::selbst($v['stand']) > 0 && $v['stand']['rs']['an'] === $k->benutzer() ? 2 : 1) : 0;
        // Mehrfach angerufen, ohne jemanden zu erreichen: weiter oben (wer öfter anrief, zuerst)
        $oft = fn($v) => $ort === 'offen' ? Vorgaenge::vergeblich($v) : 0;
        // Zugesagte Rückrufe stehen gleich hinter den dringenden
        $zu = fn($v) => $ort === 'offen' && Vorgaenge::rueckruf($v['stand']) > 0;
        usort($out, fn($a, $b) => [$mir($b), $b['stand']['dringend'], $zu($b), $dran($b), $oft($b), $wv($a), $aufsteigend ? $alter($a) : $alter($b), $aufsteigend ? $a['id'] : $b['id']]
            <=> [$mir($a), $a['stand']['dringend'], $zu($a), $dran($a), $oft($a), $wv($b), $aufsteigend ? $alter($b) : $alter($a), $aufsteigend ? $b['id'] : $a['id']]);
        return $out;
    }

    private static function lesen(\PraxisherzModul $k, string $id, string $ort, array $stand, \OpenSSLAsymmetricKey $geheim, string $f): array {
        $eintrag = ['id' => $id, 'zeit' => '', 'typ' => '', 'daten' => [], 'ort' => $ort, 'stand' => $stand, 'kommentare' => self::kommentare($k, $id, $ort),
            'geaendert' => (int)filemtime($f)];
        try {
            $r = self::entschluesseln((string)file_get_contents($f, false, null, 0, self::MAX_DATEI), $geheim);
            $p = is_array($r['payload'] ?? null) ? $r['payload'] : [];
            // Der Worker schreibt „audio/name.wav“; überall sonst zählt der Dateiname
            foreach ((array)($p['_kienzlefon']['audio'] ?? []) as $i => $a) if (is_string($a['datei'] ?? null)) $p['_kienzlefon']['audio'][$i]['datei'] = basename($a['datei']);
            $p = self::nameTeilen(self::kiNamen($p, $eintrag['kommentare']));
            $hand = self::hand($k, $stand);
            if ($hand['name'] !== '') {
                $woerter = explode(' ', $hand['name']);
                $p['nachname'] = (string)array_pop($woerter);
                $p['vorname'] = implode(' ', $woerter);
            }
            if ($hand['art'] !== '') { $r['typ'] = self::HAND[$hand['art']][0]; $p['_kienzlefon']['ivr_kategorie'] = ''; }
            $rr = ($r['typ'] ?? '') === 'aufgelegt' ? (int)($stand['anrufe']['rueckruf'] ?? 0) : 0;      // die Uhrzeit der Zusage zählt, nicht die eines früheren Anrufs
            return ['zeit' => $rr > 0 ? date('c', $rr) : (string)($p['_kienzlefon']['erstellt_am'] ?? $r['received_at'] ?? ''), 'typ' => (string)($r['typ'] ?? ''), 'daten' => $p] + $eintrag;
        } catch (\Throwable) {
            error_log('telefon: Vorgang ' . $id . ' ließ sich nicht entschlüsseln.');
            return ['fehler' => 'Ließ sich nicht entschlüsseln.'] + $eintrag;
        }
    }

    /** Kennungen der offenen Anliegen ohne Spam (dringende zuerst, dann zugesagte Rückrufe, sonst älteste zuerst), ohne eines zu entschlüsseln. @return list<string> */
    public static function offeneKennungen(): array {
        self::einsammeln();
        $out = [];
        foreach (glob(self::ordner() . '/*.json.enc') ?: [] as $f) {
            $id = substr(basename($f), 0, -strlen('.json.enc'));
            if (!preg_match(self::ID, $id) || is_link($f)) continue;
            $st = self::stand($id, 'offen');
            if (!self::istSpam($id, $st)) $out[] = [!$st['dringend'], self::rueckruf($st) === 0, $id];
        }
        sort($out);
        return array_column($out, 2);
    }

    /**
     * Anliegen eines Orts ohne sie zu lesen: Kennung → Kennzeichen aus Zeit und Größe ihrer Dateien (PatientIndex). '' = eben erst geändert oder nur eine
     * Nummer („Hat aufgelegt“ – wem sie gehört, steht im Verzeichnis): jedes Mal neu ansehen. @return array<string, string>
     */
    public static function dateien(string $ort): array {
        $out = [];
        $frisch = time() - 1;
        foreach (glob(self::ordner() . self::ORTE[$ort] . '/*.json.enc') ?: [] as $f) {
            $id = substr(basename($f), 0, -strlen('.json.enc'));
            if (!preg_match(self::ID, $id) || is_link($f)) continue;
            $marke = ''; $neu = self::herkunft($id) === 'aufgelegt';
            foreach (['.json.enc', '.stand.json', '.kommentare'] as $e) {
                $x = @stat(self::pfad($id, $ort, $e));
                $marke .= $x ? $x['mtime'] . ':' . $x['size'] . ':' . $x['ino'] . '|' : '|';
                $neu = $neu || ($x && $x['mtime'] >= $frisch);
            }
            $out[$id] = $neu ? '' : $marke;
        }
        return $out;
    }

    /** Löschfrist als Satz: $mit mit „{frist}“, $ohne, wenn nie gelöscht wird. */
    public static function fristSatz(string $name, string $mit, string $ohne, bool $nach = false): string {
        $f = tf_modul()->fristen();
        return $f->wert($name) === null ? $ohne : str_replace('{frist}', $f->text($name, null, $nach), $mit);
    }

    /** Was einer Frist unterliegt, für den Platzbedarf: je Anliegen bzw. Aufnahme [Zeit, Bytes]. $name = erledigt | papierkorb | ton. */
    public static function posten(string $name): \Generator {
        if ($name !== 'ton') {
            foreach (glob(self::ordner() . self::ORTE[$name] . '/*.json.enc') ?: [] as $f) {
                $b = 0;
                foreach (['.json.enc', '.stand.json', '.kommentare'] as $e) $b += (int)@filesize(substr($f, 0, -strlen('.json.enc')) . $e);
                yield [(int)@filemtime($f), $b];
            }
            return;
        }
        foreach (['ready', 'error'] as $st) foreach (glob(self::spoolOrdner() . "/$st/*", GLOB_ONLYDIR) ?: [] as $o) {
            $id = basename($o);
            if (is_file(self::pfad($id, 'offen')) || is_file(self::textOrdner() . "/$id.json.enc")) continue;       // offene Anliegen behalten ihre Aufnahme
            $b = 0;
            foreach (glob("$o/audio/*") ?: [] as $f) $b += (int)@filesize($f);
            $t = \DateTimeImmutable::createFromFormat('Ymd_His', substr($id, 0, 15));
            yield [$t ? $t->getTimestamp() : (int)@filemtime($o), $b];
        }
    }

    /** Seit wann ein Anliegen unter „Erledigt“ liegt (ab da läuft die Löschfrist). */
    public static function seitErledigt(string $id): int { return (int)@filemtime(self::pfad($id, 'erledigt')); }

    /** Ein Anliegen (wie ein Eintrag von liste()), null wenn es es nicht gibt. */
    public static function eins(\PraxisherzModul $k, string $id): ?array {
        $ort = self::ort($id);
        if ($ort === null) return null;
        return self::lesen($k, $id, $ort, self::stand($id, $ort), self::geheimerSchluessel($k), self::pfad($id, $ort));
    }

    /** Systemfehler ohne Anruf (z. B. ein Dienst, der beim Start abstürzt)? Fehler zu einem Anruf tragen dessen Art in „ursprungstyp“. */
    public static function systemfehler(array $v): bool {
        return ($v['typ'] ?? '') === 'kienzlefon_error' && ($v['daten']['ursprungstyp'] ?? '') === 'kienzlefon_error';
    }

    /**
     * Gleiche Systemfehler (Code und Meldung) unter „Neu“ zu einer Karte zusammenfassen: die neueste bleibt und zählt mit („mal“),
     * die älteren gehen in den Papierkorb. Ein abstürzender Dienst füllte sonst die Liste. Angefasste Karten (dringend, kommentiert) bleiben.
     */
    public static function fehlerZusammenfassen(array $liste): array {
        // Die neueste Karte je Fehler bleibt (unabhängig von der Reihenfolge der Liste: nach Kennung, neueste zuerst), die anderen gehen in den Papierkorb.
        $liste = array_values($liste);
        $reihe = array_keys($liste);
        usort($reihe, fn($a, $b) => strcmp((string)$liste[$b]['id'], (string)$liste[$a]['id']));
        $erste = [];
        $weg = [];
        foreach ($reihe as $i) {
            $v = $liste[$i];
            $st = $v['stand'] ?? [];
            if (!self::systemfehler($v) || ($v['ort'] ?? '') !== 'offen' || ($st['status'] ?? '') !== 'neu' || ($st['dringend'] ?? false) || ($v['kommentare'] ?? [])) continue;
            $key = (string)($v['daten']['fehlercode'] ?? '') . "\n" . (string)($v['daten']['fehlermeldung'] ?? '');
            if (!isset($erste[$key])) { $erste[$key] = $i; continue; }
            try {
                self::verschieben((string)$v['id'], 'papierkorb');
                $liste[$erste[$key]]['stand']['mal'] += max(1, (int)($st['mal'] ?? 1));
                $liste[$erste[$key]]['geaendert_mal'] = true;
                $weg[$i] = true;
            } catch (\Throwable) {
            }
        }
        $out = [];
        foreach ($liste as $i => $v) if (!isset($weg[$i])) $out[] = $v;
        foreach ($out as &$v) {
            if (!($v['geaendert_mal'] ?? false)) continue;
            unset($v['geaendert_mal']);
            $id = (string)$v['id'];
            $mal = (int)$v['stand']['mal'];
            self::gesperrt(static function () use ($id, $mal): void { if (self::ort($id) === 'offen') self::standSchreiben($id, 'offen', ['mal' => $mal] + self::stand($id, 'offen')); });
        }
        unset($v);
        return $out;
    }

    /** Anzahl je Bereich (ohne Schlüssel, nur aus dem Bearbeitungsstand). */
    public static function anzahl(): array {
        self::einsammeln();
        $n = ['neu' => 0, 'bearbeitung' => 0, 'ruecksprache' => 0, 'spaeter' => 0, 'spam' => 0, 'erledigt' => count(glob(self::ordner() . '/erledigt/*.json.enc') ?: []), 'papierkorb' => count(glob(self::ordner() . '/papierkorb/*.json.enc') ?: [])];
        foreach (glob(self::ordner() . '/*.json.enc') ?: [] as $f) {
            $id = substr(basename($f), 0, -strlen('.json.enc'));
            $st = self::stand($id, 'offen');
            $n[self::istSpam($id, $st) ? 'spam' : (Wiedervorlage::spaeter($st) ? 'spaeter' : self::reiter($st))]++;
        }
        return $n;
    }

    /** Stand der Umwandlung für die offene Seite (app.js): folgt, fertig, leer (Anliegen entfernt) oder weg. Nur aus dem Stand, ohne Inhalte. */
    public static function umwandlungFertig(string $id): string {
        if (self::ort($id) !== null) return self::stand($id)['umwandlung'] === 'folgt' ? 'folgt' : 'fertig';
        return self::warLeer($id) ? 'leer' : 'weg';
    }

    /** Für einen Benutzer: Anliegen, die zur Rücksprache bei ihm liegen, und unbesehene Antworten auf eigene Rückfragen. */
    public static function meine(string $login): array {
        $n = ['ruecksprache' => 0, 'antworten' => 0, 'dringend' => 0, 'aelteste' => 0, 'antwort_id' => '', 'rueckrufe' => 0, 'liegen' => 0, 'vertreten' => 0];
        if ($login === '') return $n;
        foreach (glob(self::ordner() . '/*.json.enc') ?: [] as $f) {
            $id = substr(basename($f), 0, -strlen('.json.enc'));
            $s = self::stand($id, 'offen');
            if (($t = self::selbst($s)) > 0) {
                // „Ich rufe selbst an“: keine Frage mehr, sondern eine Zusage; am nächsten Praxistag noch offen ⇒ Punkt auf der eigenen Startseite
                if (!Rueckfragen::sieht($login, (string)$s['rs']['an'])) continue;
                // Fehlt die Ärztin bzw. der Arzt heute, kann die Vertretung den zugesagten Rückruf übernehmen
                if ($s['rs']['an'] !== $login) { $n['vertreten']++; continue; }
                $n['rueckrufe']++;
                if (!Wiedervorlage::spaeter($s) && Wiedervorlage::naechster($paket ??= Wiedervorlage::paket(tf_modul()), date('Y-m-d', $t)) <= Wiedervorlage::heute()) $n['liegen']++;
            } elseif ($s['status'] === 'ruecksprache' && Rueckfragen::sieht($login, (string)($s['rs']['an'] ?? ''))) {
                $n['ruecksprache']++;
                if ($s['dringend']) $n['dringend']++;
                $seit = (int)($s['rs']['seit'] ?? 0);
                if ($seit > 0 && ($n['aelteste'] === 0 || $seit < $n['aelteste'])) $n['aelteste'] = $seit;
            }
            if ($s['status'] === 'bearbeitung' && $s['bearbeiter'] === $login && $s['antwort'] !== null && !($s['antwort']['gesehen'] ?? false)) { $n['antworten']++; $n['antwort_id'] = $id; }
        }
        return $n;
    }

    /**
     * Was ansteht, für Seitenleiste und Startseite der Basis: neue Anliegen (Recht „vorgaenge“), Rücksprachen an den Benutzer
     * (Recht „ruecksprache“) und Antworten darauf. Nur Zahlen. @return list<array>
     */
    public static function hinweise(string $base, string $login = '', bool $vorgaenge = true, bool $ruecksprache = false, bool $admin = false): array {
        $n = self::anzahl();
        $m = self::meine($login);
        $out = [];
        if ($ruecksprache && $m['ruecksprache'] > 0) $out[] = ['titel' => $m['ruecksprache'] === 1 ? '1 Rückfrage an Sie' : $m['ruecksprache'] . ' Rückfragen an Sie',
            'text' => ($m['dringend'] > 0 ? $m['dringend'] . ' dringend · ' : '') . ($m['ruecksprache'] > 1 ? 'älteste ' : '') . self::seitText($m['aelteste']), 'marke' => 'rücksprache', 'stufe' => 'warn', 'zahl' => $m['ruecksprache'], 'ton' => true, 'link' => $base . '/?bereich=ruecksprache'];
        if ($ruecksprache && $m['liegen'] > 0) $out[] = ['titel' => $m['liegen'] === 1 ? '1 Rückruf wollten Sie selbst machen' : $m['liegen'] . ' Rückrufe wollten Sie selbst machen', 'text' => 'Noch nicht erledigt', 'marke' => 'zurückrufen', 'stufe' => 'warn',
            'zahl' => $m['liegen'], 'link' => $base . '/?bereich=ruecksprache#meine-rueckrufe'];
        if ($ruecksprache && $m['vertreten'] > 0) $out[] = ['titel' => $m['vertreten'] === 1 ? '1 zugesagter Rückruf ohne Arzt' : $m['vertreten'] . ' zugesagte Rückrufe ohne Arzt', 'text' => 'Wer anrufen wollte, fehlt heute', 'marke' => 'zurückrufen', 'stufe' => 'warn',
            'zahl' => $m['vertreten'], 'link' => $base . '/?bereich=ruecksprache'];
        if (!$vorgaenge) return $out;
        if (($zf = self::zustellfehlerOffen()) > 0) $out[] = ['titel' => $zf === 1 ? '1 E-Mail kam nicht an' : $zf . ' E-Mails kamen nicht an',
            'text' => 'Antwort unzustellbar – bitte anders erreichen', 'marke' => 'unzustellbar', 'stufe' => 'err', 'zahl' => $zf, 'link' => $base . '/'];
        if ($kf = self::kimFehlerOffen()) $out[] = ['titel' => count($kf) === 1 ? '1 Nachricht per KIM ging nicht sicher hinaus' : count($kf) . ' Nachrichten per KIM gingen nicht sicher hinaus',
            'text' => 'Bitte am Anliegen ansehen', 'marke' => 'KIM', 'stufe' => 'err', 'zahl' => count($kf), 'link' => $base . '/' . (count($kf) === 1 ? '?id=' . $kf[0] : '')];
        // Antworten auf Kurzfragebögen, die noch niemand angesehen hat; Warnzeichen zuerst und in Rot
        $kurz = ['warn' => [], 'da' => [], 'pruefen' => [], 'fehler' => []];
        foreach (glob(self::ordner() . '/*.json.enc') ?: [] as $f) if (($was = Kurzbogen::neu(self::stand($x = substr(basename($f), 0, -strlen('.json.enc')), 'offen'))) !== '') $kurz[$was][] = $x;
        foreach ([['warn', 'Kurzfragebogen mit Warnzeichen', 'Kurzfragebögen mit Warnzeichen', 'Bitte sofort ansehen', 'Warnzeichen', 'err'], ['da', 'Kurzfragebogen beantwortet', 'Kurzfragebögen beantwortet', 'Antworten stehen am Anliegen', 'Fragebogen', 'warn'],
            ['pruefen', 'Kurzfragebogen zu prüfen', 'Kurzfragebögen zu prüfen', 'Das Geburtsdatum passt nicht', 'prüfen', 'warn'], ['fehler', 'Kurzfragebogen kam nicht an', 'Kurzfragebögen kamen nicht an', 'Bitte anders erreichen', 'nicht verschickt', 'warn']] as [$was, $eins, $viele, $text, $marke, $stufe]) {
            if ($kurz[$was]) $out[] = ['titel' => ($z = count($kurz[$was])) . ' ' . ($z === 1 ? $eins : $viele), 'text' => $text, 'marke' => $marke, 'stufe' => $stufe, 'zahl' => $z, 'ton' => true, 'link' => $base . '/' . ($z === 1 ? '?id=' . $kurz[$was][0] : '')];
        }
        if ($m['antworten'] > 0) $out[] = ['titel' => $m['antworten'] === 1 ? '1 Antwort vom Arzt' : $m['antworten'] . ' Antworten vom Arzt',
            'text' => 'Zurück zur Bearbeitung', 'marke' => 'antwort', 'stufe' => 'warn', 'zahl' => $m['antworten'], 'ton' => true, 'link' => $base . ($m['antworten'] === 1 ? '/?id=' . $m['antwort_id'] : '/?bereich=bearbeitung')];
        // „Hat aufgelegt“ zählt eigens und ohne Ton (die Person hat nichts hinterlassen)
        $auf = $zu = 0;
        foreach (self::aufgelegtIds() as $id) {
            $s = self::stand($id, 'offen');
            if ($s['status'] !== 'neu' || Wiedervorlage::spaeter($s)) continue;
            if (self::rueckruf($s) > 0) $zu++; else $auf++;
        }
        $n['neu'] -= $auf + $zu;
        if ($zu > 0) $out[] = ['titel' => $zu === 1 ? '1 Rückruf zugesagt' : $zu . ' Rückrufe zugesagt', 'text' => 'Aus der Warteschlange', 'marke' => 'zurückrufen', 'stufe' => 'warn', 'zahl' => $zu, 'ton' => true, 'link' => $base . '/'];
        if ($auf > 0) $out[] = ['titel' => $auf === 1 ? '1 Anrufer hat aufgelegt' : $auf . ' Anrufer haben aufgelegt', 'text' => 'Zurückrufen', 'marke' => 'aufgelegt', 'stufe' => 'warn', 'zahl' => $auf, 'link' => $base . '/'];
        if ($n['neu'] > 0) $out[] = ['titel' => $n['neu'] === 1 ? '1 neues Anliegen' : $n['neu'] . ' neue Anliegen', 'text' => 'Vom Anrufbeantworter oder von der Homepage' . ($n['bearbeitung'] > 0 ? ' · ' . $n['bearbeitung'] . ' in Bearbeitung' : ''),
            'marke' => 'neu', 'stufe' => 'warn', 'zahl' => $n['neu'], 'ton' => true, 'link' => $base . '/'];
        return $out;
    }

    /** „seit heute 9:12“, „seit gestern“, „seit 18.12.“ */
    public static function seitText(int $zeit): string {
        if ($zeit <= 0) return 'offen';
        $tag = date('Y-m-d', $zeit);
        return 'seit ' . ($tag === date('Y-m-d') ? 'heute ' . date('G:i', $zeit) : ($tag === date('Y-m-d', time() - 86400) ? 'gestern' : date('d.m.', $zeit)));
    }

    public static function anzahlOffen(): int { self::einsammeln(); return count(glob(self::ordner() . '/*.json.enc') ?: []); }

    /** Vorgang samt Stand und Kommentaren an einen anderen Ort legen (offen, erledigt, papierkorb). $ab und Ergebnis wie bei mailMelden. */
    public static function verschieben(string $id, string $nach = 'erledigt', int $ab = 0): string {
        if (!isset(self::ORTE[$nach])) throw new \InvalidArgumentException('Unbekanntes Ziel.');
        self::gesperrt(static function () use ($id, $nach): void {
            $von = self::ortOderFehler($id);
            if ($von === $nach) return;
            // E-Mail-Anliegen: Erledigen zählt für den Spamfilter als erwünscht, Löschen aus dem Bereich Spam als Spam
            if ($von === 'offen' && self::herkunft($id) === 'email') {
                $istSpam = self::istSpam($id, self::stand($id, 'offen'));
                if ($nach === 'erledigt' && !$istSpam) self::spamMelden($id, false);
                elseif ($nach === 'papierkorb' && $istSpam) self::spamMelden($id, true);
            }
            if (!is_dir(self::ordner() . self::ORTE[$nach])) mkdir(self::ordner() . self::ORTE[$nach], 0700, true);
            // Stand und Kommentare zuerst, das Anliegen selbst zuletzt: Es bestimmt den Ort (ort()), Beilagen bleiben so nie zurück.
            foreach (['.stand.json', '.kommentare', '.json.enc'] as $e) {
                if (!is_file(self::pfad($id, $von, $e))) continue;
                rename(self::pfad($id, $von, $e), self::pfad($id, $nach, $e));
                touch(self::pfad($id, $nach, $e));   // Löschfrist (erledigt, Papierkorb) zählt ab jetzt
            }
            // Erledigt oder gelöscht: die Wiedervorlage endet
            $s = self::stand($id, $nach);
            if ($nach !== 'offen' && $s['wv'] !== null) {
                self::standSchreiben($id, $nach, ['wv' => null] + $s);
                Wiedervorlage::melden();
            }
        });
        return self::herkunft($id) === 'email' ? self::mailMelden($id, $nach, ab: $ab) : '';   // E-Mail-Archiv in Dokumente: erledigt, wieder offen oder gelöscht
    }

    // ---- Tonaufnahmen (Spool von Kienzlefon, Frist „ton“; lib/anlage.py pflege) --------------------------------------------
    private static function spool(string $id): ?string {
        foreach (['recording', 'queue', 'processing', 'ready', 'error'] as $st) {       // in dieser Reihenfolge wandert ein Anruf
            $d = Anlage::$data . "/kienzlefon/spool/$st/$id";
            if (is_dir("$d/audio") && !is_link($d) && !is_link("$d/audio")) return $d;
        }
        return null;
    }

    /** Aufnahmen eines Vorgangs, die noch da sind: [{datei, feld, label}] in Aufnahmereihenfolge. */
    public static function aufnahmen(array $v): array {
        if (!preg_match(self::ID, (string)($v['id'] ?? '')) || !($d = self::spool((string)$v['id']))) return [];
        $out = [];
        foreach ((array)($v['daten']['_kienzlefon']['audio'] ?? []) as $a) {
            $datei = basename((string)($a['datei'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_-]{1,80}\.wav$/D', $datei) || !is_file("$d/audio/$datei") || is_link("$d/audio/$datei")) continue;
            $feld = (string)($a['feld'] ?? '');
            $label = $feld === 'medikamente' && isset($a['index']) ? 'Medikament ' . (int)$a['index'] : ($datei === 'name.wav' ? 'Name' : (self::FELDER[$feld] ?? ucfirst($feld)));
            $out[] = ['datei' => $datei, 'feld' => $feld, 'label' => $label];
        }
        return $out;
    }

    /** Pfad einer Aufnahme zum Abspielen (nur Dateinamen aus dem Aufnahmeordner des Vorgangs). */
    public static function tonDatei(string $id, string $datei): ?string {
        if (!preg_match(self::ID, $id) || !preg_match('/^[A-Za-z0-9_-]{1,80}\.wav$/D', $datei) || !($d = self::spool($id))) return null;
        $f = "$d/audio/$datei";
        return is_file($f) && !is_link($f) ? $f : null;
    }

    private static function aufnahmenLoeschen(string $id): void {
        if (preg_match(self::ID, $id)) @unlink(self::textOrdner() . "/$id.json.enc");       // eben fertig gewordener Text: sonst käme das Anliegen damit wieder
        // Wartet der Anruf noch auf die Umwandlung, wird er ihr weggenommen; ist der Worker gerade daran, räumt vomBand() danach auf.
        $s = preg_match(self::ANRUF_ID, $id) ? self::spoolOrdner() : '';
        foreach ($s !== '' ? ['recording', 'queue'] : [] as $st) if (is_dir("$s/$st/$id") && !is_link("$s/$st/$id") && !is_dir("$s/ready/$id") && is_dir("$s/ready")) @rename("$s/$st/$id", "$s/ready/$id");
        if ($s !== '' && is_dir("$s/processing/$id")) @touch("$s/processing/$id/geloescht");
        foreach (['ready', 'error'] as $st) {
            $d = Anlage::$data . "/kienzlefon/spool/$st/$id";
            if (!preg_match(self::ID, $id) || !is_dir($d) || is_link($d)) continue;
            foreach ([...(glob("$d/audio/*") ?: []), ...(glob("$d/*") ?: [])] as $f) if (is_file($f) || is_link($f)) unlink($f);
            @rmdir("$d/audio");
            @rmdir($d);
        }
    }

    /** „Löschen“: erst in den Papierkorb (wiederherstellbar), aus dem Papierkorb endgültig (samt Tonaufnahmen). */
    public static function loeschen(string $id): bool {
        return self::gesperrt(static function () use ($id): bool {
            $ort = self::ortOderFehler($id);
            if ($ort !== 'papierkorb') { self::verschieben($id, 'papierkorb'); return false; }
            Kontaktliste::endgueltig($id, self::stand($id, $ort));
            foreach (['.json.enc', '.stand.json', '.kommentare'] as $e) if (is_file(self::pfad($id, $ort, $e))) unlink(self::pfad($id, $ort, $e));
            self::aufnahmenLoeschen($id);
            return true;
        });
    }

    /** Übernehmen (auch von einem anderen Benutzer), zurück zu „Neu“, dringend an/aus, Teilanliegen abhaken. */
    public static function uebernehmen(\PraxisherzModul $k, string $id): void {
        self::gesperrt(static function () use ($k, $id): void {
            if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Nur offene Vorgänge lassen sich übernehmen.');
            $s = self::stand($id, 'offen');
            self::standSchreiben($id, 'offen', ['status' => 'bearbeitung', 'bearbeiter' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'seit' => time(), 'rs' => null, 'antwort' => null] + $s);
            Kontaktliste::vor($id);
            self::tat($k, $id, 'hat übernommen');
        });
    }

    /** Anliegen in Arbeit bei Personen, die heute fehlen (Modul Personal): Anmeldename → [Name, Zahl]. Nie mit Grund. @return array<string, array{name:string,n:int}> */
    public static function verwaist(string $ich = ''): array {
        $weg = Rueckfragen::abwesend();
        if (!$weg) return [];
        $out = [];
        foreach (glob(self::ordner() . '/*.stand.json') ?: [] as $f) {
            $id = substr(basename($f), 0, -strlen('.stand.json'));
            if (!is_file(self::pfad($id, 'offen'))) continue;
            $s = self::stand($id, 'offen');
            if ($s['status'] !== 'bearbeitung' || !isset($weg[$s['bearbeiter']]) || $s['bearbeiter'] === $ich || Kontaktliste::wartet($s)) continue;
            $out[$s['bearbeiter']] = ['name' => $s['name'] !== '' ? $s['name'] : $s['bearbeiter'], 'n' => ($out[$s['bearbeiter']]['n'] ?? 0) + 1];
        }
        return $out;
    }

    /** Sprungziel der Zeile „… fehlt heute“ in der Liste. */
    public static function anker(string $login): string { return 'uebernehmen-' . $login; }

    /** Feld „uebernehmen“ der Hinweis-Antwort für die Morgenübersicht (docs/MODUL-SCHNITTSTELLE.md): nur Zahl und Anmeldename, keine Patienten, nie der Grund. @return list<array> */
    public static function uebernehmenMelden(string $ich, string $seite): array {
        $out = [];
        foreach (self::verwaist($ich) as $login => $w) $out[] = ['login' => (string)$login, 'text' => $w['n'] . ' Anliegen', 'zahl' => $w['n'], 'link' => $seite . '#' . rawurlencode(self::anker((string)$login))];
        return $out;
    }

    /** Alle Anliegen in Arbeit einer heute fehlenden Person übernehmen; ungesehene Antworten vom Arzt bleiben als „Antwort“ gekennzeichnet. */
    public static function alleUebernehmen(\PraxisherzModul $k, string $von): int {
        if (!isset(self::verwaist($k->benutzer())[$von])) throw new \InvalidArgumentException('Hier gibt es nichts mehr zu übernehmen.');
        $n = 0;
        foreach (glob(self::ordner() . '/*.stand.json') ?: [] as $f) {
            $id = substr(basename($f), 0, -strlen('.stand.json'));
            $n += self::gesperrt(static function () use ($k, $id, $von): int {
                if (self::ort($id) !== 'offen') return 0;
                $s = self::stand($id, 'offen');
                if ($s['status'] !== 'bearbeitung' || $s['bearbeiter'] !== $von || Kontaktliste::wartet($s)) return 0;
                self::standSchreiben($id, 'offen', ['bearbeiter' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'seit' => time()] + $s);
                self::tat($k, $id, 'hat von ' . ($s['name'] ?: $von) . ' übernommen');
                return 1;
            });
        }
        return $n;
    }

    public static function freigeben(string $id): void {
        self::gesperrt(static function () use ($id): void {
            if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Nur offene Vorgänge.');
            self::standSchreiben($id, 'offen', ['status' => 'neu', 'bearbeiter' => '', 'name' => '', 'seit' => 0, 'rs' => null, 'antwort' => null] + self::stand($id, 'offen'));
        });
    }

    /**
     * Zur Rücksprache an einen Arzt schicken: Status „ruecksprache“, die Frage geht verschlüsselt in die Kommentare.
     * $an ist ein Anmeldename aus der Personenliste der Basis (nur Personen mit dem Recht „ruecksprache“ oder Admins).
     */
    public static function ruecksprache(\PraxisherzModul $k, string $id, string $an, array $personen, string $frage): string {
        if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Nur zu offenen Anliegen lässt sich der Arzt fragen.');
        $ziel = null;
        foreach (self::aerzte($personen, $k->benutzer()) as $p) if ($p['login'] === $an) $ziel = $p;
        if ($ziel === null) throw new \InvalidArgumentException('Bitte auswählen, wen Sie fragen möchten.');
        $frage = trim(str_replace("\r", '', $frage));
        if ($frage === '' || mb_strlen($frage) > 2000) throw new \InvalidArgumentException('Bitte die Frage an den Arzt eintragen (höchstens 2000 Zeichen).');
        self::gesperrt(static function () use ($k, $id, $frage, $ziel): void {
            if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Nur zu offenen Anliegen lässt sich der Arzt fragen.');
            self::kommentieren($k, $id, $frage, 'frage');
            $s = self::stand($id, 'offen');
            self::standSchreiben($id, 'offen', ['status' => 'ruecksprache', 'antwort' => null, 'rs' => ['an' => $ziel['login'], 'an_name' => $ziel['name'], 'von' => $k->benutzer(),
                'von_name' => $k->name() ?: $k->benutzer(), 'seit' => time()]] + $s);
        });
        return $ziel['name'];
    }

    /** Vom Arzt zurück zur Bearbeitung: wieder „In Bearbeitung“ bei der Person, die gefragt hat; die Antwort steht als Kommentar dabei (Pflicht). */
    public static function zurueckschicken(\PraxisherzModul $k, string $id, string $antwort): string {
        if (trim($antwort) === '') throw new \InvalidArgumentException('Bitte eine Antwort schreiben oder eine Kurzantwort antippen.');
        return self::gesperrt(static function () use ($k, $id, $antwort): string {
            if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Nur offene Anliegen.');
            $s = self::stand($id, 'offen');
            if ($s['status'] !== 'ruecksprache') throw new \InvalidArgumentException('Dieses Anliegen liegt nicht beim Arzt.');
            self::kommentieren($k, $id, $antwort, 'antwort');
            $rs = $s['rs'];
            // rs bleibt an der Antwort, damit sie sich kurz zurücknehmen lässt (antwortZurueck)
            self::standSchreiben($id, 'offen', ['status' => 'bearbeitung', 'bearbeiter' => (string)$rs['von'], 'name' => (string)$rs['von_name'], 'seit' => time(), 'rs' => null,
                'antwort' => ['von' => $k->benutzer(), 'von_name' => $k->name() ?: $k->benutzer(), 'zeit' => time(), 'gesehen' => false, 'rs' => $rs]] + $s);
            return (string)$rs['von_name'];
        });
    }

    /** Eigene Antwort kurz nach dem Tipp zurücknehmen: die Frage liegt wieder beim Arzt. Nur solange sie niemand geöffnet hat. */
    public static function antwortZurueck(\PraxisherzModul $k, string $id): void {
        self::gesperrt(static function () use ($k, $id): void {
            $s = self::ortOderFehler($id) === 'offen' ? self::stand($id, 'offen') : null;
            $a = $s['antwort'] ?? null;
            if ($s === null || $s['status'] !== 'bearbeitung' || !is_array($a) || !is_array($a['rs'] ?? null) || ($a['von'] ?? '') !== $k->benutzer() || !empty($a['gesehen'])
                || time() - (int)($a['zeit'] ?? 0) > Rueckfragen::RUECK_FRIST) throw new \InvalidArgumentException('Die Antwort lässt sich nicht mehr zurücknehmen. Bitte einen Kommentar dazuschreiben.');
            $liste = self::kommentare($k, $id, 'offen');
            for ($i = count($liste) - 1; $i >= 0; $i--) if (($liste[$i]['art'] ?? '') === 'antwort' && ($liste[$i]['von'] ?? '') === $k->benutzer()) { array_splice($liste, $i, 1); break; }
            self::kommentareSchreiben($k, $id, 'offen', $liste);
            self::standSchreiben($id, 'offen', ['status' => 'ruecksprache', 'bearbeiter' => '', 'name' => '', 'seit' => 0, 'rs' => $a['rs'], 'antwort' => null] + $s);
        });
    }

    /**
     * „Ich rufe selbst an“ (Wunsch des Nutzers 24.12.2026): Das Anliegen bleibt bei der Ärztin bzw. dem Arzt und steht dort unter „Meine Rückrufe“; die anderen
     * sehen „Dr. … ruft selbst an“. $an = false nimmt es zurück, die Frage liegt wieder offen da.
     */
    public static function selbstAnrufen(\PraxisherzModul $k, string $id, bool $an = true): void {
        self::gesperrt(static function () use ($k, $id, $an): void {
            if (self::ortOderFehler($id) !== 'offen') throw new \InvalidArgumentException('Dieses Anliegen ist nicht mehr offen.');
            $s = self::stand($id, 'offen');
            if ($s['status'] !== 'ruecksprache') throw new \InvalidArgumentException('Dieses Anliegen liegt nicht beim Arzt.');
            if ($an && self::selbst($s) && $s['rs']['an'] !== $k->benutzer() && !Rueckfragen::sieht($k->benutzer(), (string)$s['rs']['an'])) throw new \InvalidArgumentException('Diesen Rückruf hat jemand anders übernommen.');
            if ($an && (!self::selbst($s) || $s['rs']['an'] !== $k->benutzer())) {
                $s['rs']['vorher'] ??= ['an' => $s['rs']['an'], 'an_name' => $s['rs']['an_name'] ?? ''];      // die Vertretung übernimmt den Rückruf
                $s['rs'] = ['an' => $k->benutzer(), 'an_name' => $k->name() ?: $k->benutzer(), 'selbst' => time()] + $s['rs'];
                self::standSchreiben($id, 'offen', $s);
                self::tat($k, $id, 'ruft selbst an');
            } elseif (!$an && self::selbst($s)) {
                if ($s['rs']['an'] !== $k->benutzer()) throw new \InvalidArgumentException('Diesen Rückruf hat jemand anders übernommen.');
                $rs = (array)($s['rs']['vorher'] ?? []) + $s['rs'];
                unset($rs['selbst'], $rs['vorher']);
                self::standSchreiben($id, 'offen', ['rs' => $rs] + $s);
                self::tat($k, $id, 'ruft doch nicht selbst an');
            }
        });
    }

    /** Offene Anliegen, bei denen diese Person „Ich rufe selbst an“ gewählt hat, die älteste Zusage zuerst. */
    public static function selbstListe(\PraxisherzModul $k): array {
        $o = [];
        foreach (self::offeneKennungen() as $id) {
            $s = self::stand((string)$id, 'offen');
            if (self::selbst($s) > 0 && ($s['rs']['an'] ?? '') === $k->benutzer() && ($v = self::eins($k, (string)$id)) !== null && !isset($v['fehler'])) $o[] = $v;
        }
        usort($o, static fn($a, $b) => self::selbst($a['stand']) <=> self::selbst($b['stand']));
        return $o;
    }

    /** So viele zuletzt erledigte bzw. gelöschte Anliegen zeigt die Liste; ältere stehen in der Übersicht des Patienten. */
    public const ZEIGEN = 1000;

    /** Stand aller Dateien, aus denen die Listen entstehen, samt der Zahl schon fälliger Wiedervorlagen (die ändert sich ohne neue Datei). */
    public static function listenStand(): string {
        $t = '';
        foreach (self::ORTE as $ort => $o) {
            $ordner = self::ordner() . $o;
            $namen = @scandir($ordner) ?: [];
            // Viele Erledigte: Jedes Schreiben dort benennt eine Datei um und ändert den Ordner. Die Seite fragt alle paar Sekunden, da zählt nicht jede Datei.
            if ($ort !== 'offen' && count($namen) > 3 * self::ZEIGEN) { clearstatcache(true, $ordner); $t .= "$ort:" . count($namen) . ':' . (int)@filemtime($ordner) . "\n"; continue; }
            foreach ($namen as $f) if (preg_match('/\.(json\.enc|stand\.json|kommentare)$/D', $f)) { $s = @stat("$ordner/$f"); $t .= $f . ':' . ($s['mtime'] ?? 0) . ':' . ($s['ino'] ?? 0) . ':' . ($s['size'] ?? 0) . "\n"; }
        }
        $dran = 0;
        foreach (self::wiedervorlagen() as $wv) if (Wiedervorlage::faellig(['wv' => $wv])) $dran++;
        return hash('sha256', $t . $dran . Wiedervorlage::heute());
    }

    /** Hat die Ärztin bzw. der Arzt übernommen, selbst anzurufen (Zeit), sonst 0? */
    public static function selbst(array $stand): int { return $stand['status'] === 'ruecksprache' ? (int)($stand['rs']['selbst'] ?? 0) : 0; }

    /** Antwort vom Arzt als gesehen merken (die eigene Person hat das Anliegen geöffnet). */
    public static function antwortGesehen(string $login, string $id): void {
        // Läuft bei jedem Öffnen eines Anliegens: erst ohne Sperre nachsehen, ob es überhaupt etwas zu merken gibt.
        $offen = static function () use ($login, $id): ?array {
            if (self::ort($id) !== 'offen') return null;
            $s = self::stand($id, 'offen');
            return $s['antwort'] === null || ($s['antwort']['gesehen'] ?? false) || $s['bearbeiter'] !== $login ? null : $s;
        };
        if ($offen() === null) return;
        self::gesperrt(static function () use ($offen, $id): void {
            if (($s = $offen()) === null) return;
            $s['antwort']['gesehen'] = true;
            self::standSchreiben($id, 'offen', $s);
        });
    }

    /** Wer Rücksprachen bekommen kann: Personen mit dem Recht „ruecksprache“ oder Admins, ohne den Benutzer selbst. @return list<array{login:string,name:string}> */
    public static function aerzte(array $personen, string $ich = ''): array {
        $out = [];
        foreach ($personen as $p) {
            if (($p['login'] ?? '') === $ich || !(($p['admin'] ?? false) || in_array('ruecksprache', (array)($p['rechte'] ?? []), true))) continue;
            $out[] = ['login' => (string)$p['login'], 'name' => (string)($p['name'] ?? $p['login'])];
        }
        usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    /** „Wird geschrieben“ am Anliegen: vor dem Eintrag gesetzt, danach weg – so bleibt nach einem Abbruch die Frage „Steht der Eintrag in T2med?“ stehen. */
    public static function akteMarke(string $id): \PraxisherzMarke {
        return new \PraxisherzMarke(self::stand($id)['akte_marke'], static fn(string $neu, string $alt): bool => self::gesperrt(static function () use ($id, $neu, $alt): bool {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            if ($s['akte_marke'] !== $alt) return false;
            self::standSchreiben($id, $ort, ['akte_marke' => $neu] + $s);
            return true;
        }));
    }

    /** Akteneintrag in T2med geschrieben: im Stand (Zeit, wer) und als Kommentar festhalten. */
    public static function akteVermerken(\PraxisherzModul $k, string $id, int $zeit, string $weg = ''): void {
        self::gesperrt(static function () use ($k, $id, $zeit, $weg): void {
            $ort = self::ortOderFehler($id);
            self::standSchreiben($id, $ort, ['akte_marke' => '', 'akte' => ['zeit' => $zeit, 'name' => $k->name() ?: $k->benutzer()]] + self::stand($id, $ort));
            self::tat($k, $id, 'hat in die Akte geschrieben');
            // Der Weg („per GDT, weil …“) ist Technik: nie unter „Bearbeitung“, sondern am Akteneintrag und unter „Alle Schritte“. Der Eintrag ist
            // schon geschrieben – lässt sich der Weg nicht vermerken, darf das nicht wie ein Fehlschlag aussehen.
            try { self::kommentieren($k, $id, $weg === '' ? 'Akteneintrag in T2med geschrieben.' : mb_substr('Akteneintrag: ' . $weg, 0, 2000), 'akteweg'); }
            catch (\Throwable $e) { error_log('telefon: Weg des Akteneintrags ließ sich nicht vermerken (' . get_class($e) . ').'); }
        });
    }

    public static function dringend(string $id, bool $an): void {
        self::gesperrt(static function () use ($id, $an): void {
            $ort = self::ortOderFehler($id);
            self::standSchreiben($id, $ort, ['dringend' => $an] + self::stand($id, $ort));
        });
    }

    public static function anliegenAbhaken(\PraxisherzModul $k, string $id, int $nr, bool $an): void {
        self::ortOderFehler($id);
        if ($nr < 0 || $nr > 50) throw new \InvalidArgumentException('Unbekanntes Anliegen.');
        self::gesperrt(static function () use ($k, $id, $nr, $an): void {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            if ($an) $s['anliegen'][(string)$nr] = ['von' => $k->name() ?: $k->benutzer(), 'zeit' => time()];
            else unset($s['anliegen'][(string)$nr]);
            self::standSchreiben($id, $ort, $s);
        });
    }

    private static function kommentareSchreiben(\PraxisherzModul $k, string $id, string $ort, array $liste): void {
        self::schreiben(self::pfad($id, $ort, '.kommentare'), $k->verschluesseln((string)json_encode(array_values($liste), JSON_UNESCAPED_UNICODE), 'vorgaenge-kommentare'), 0600);
    }

    /** Arten im Verlauf, die von der KI oder der Technik stammen; sie stehen nie unter „Bearbeitung“, nur unter „Mehr“ → „Alle Schritte“. */
    public const TECHNISCH = ['ki', 'kitext', 'kisms', 'kidring', 'akteweg', 'kurz'];

    /** $schon = so viele Kommentare dieser Art kannte der Aufrufer; sind es inzwischen mehr, war ein anderer schneller, und es kommt keiner dazu.
     * Ebenso, wenn ihn inzwischen jemand von Hand geändert hat. */
    public static function kommentieren(\PraxisherzModul $k, string $id, string $text, string $art = '', ?string $name = null, array $dateien = [], ?int $schon = null): void {
        self::ortOderFehler($id);
        $text = trim(str_replace("\r", '', $text));
        if ($text === '' || mb_strlen($text) > ($art === 'kim' ? Kim::TEXT_MAX + 1000 : 2000)) throw new \InvalidArgumentException('Kommentar fehlt oder ist länger als 2000 Zeichen.');
        self::gesperrt(static function () use ($k, $id, $text, $art, $name, $dateien, $schon): void {
            $ort = self::ortOderFehler($id);
            $liste = self::kommentare($k, $id, $ort);
            if ($schon !== null) {
                $gleiche = array_filter($liste, static fn($c): bool => is_array($c) && ($c['art'] ?? '') === $art);
                if (count($gleiche) > $schon || array_filter($gleiche, static fn($c): bool => !empty($c['geaendert']))) return;
            }
            if (count(array_filter($liste, fn($x) => ($x['art'] ?? '') !== 'tat')) >= 100) throw new \InvalidArgumentException('Höchstens 100 Kommentare je Vorgang.');
            $liste[] = ['von' => $k->benutzer(), 'name' => $name ?? ($k->name() ?: $k->benutzer()), 'zeit' => time(), 'text' => $text] + (in_array($art, ['frage', 'antwort', 'mail', 'kim', ...self::TECHNISCH], true) ? ['art' => $art] : [])
                + ($art === 'kitext' && $dateien ? ['dateien' => $dateien] : []);
            self::kommentareSchreiben($k, $id, $ort, $liste);
        });
    }

    public const TATEN_MAX = 60;

    /**
     * Handlung einer Person für den Abschnitt „Bearbeitung“ („hat übernommen“, „hat eine SMS geschickt: …“): verschlüsselt neben den
     * Kommentaren, Art „tat“. Wirft nie – die Handlung selbst ist schon geschehen. Dieselbe Tat derselben Person binnen 10 Minuten zählt einmal
     * ($einmal = false: jede steht für sich, weil sie sich einzeln zurücknehmen lässt).
     */
    public static function tat(\PraxisherzModul $k, string $id, string $text, bool $einmal = true): void {
        if ($k->benutzer() === '') return;   // Dienste im Hintergrund sind keine Person
        try {
            self::gesperrt(static function () use ($k, $id, $text, $einmal): void {
                $ort = self::ortOderFehler($id);
                $liste = self::kommentare($k, $id, $ort);
                $letzte = $liste ? $liste[count($liste) - 1] : null;
                if ($einmal && ($letzte['art'] ?? '') === 'tat' && $letzte['von'] === $k->benutzer() && $letzte['text'] === $text && time() - (int)$letzte['zeit'] < 600) array_pop($liste);
                $taten = array_keys(array_filter($liste, fn($x) => ($x['art'] ?? '') === 'tat'));
                if (count($taten) >= self::TATEN_MAX) unset($liste[$taten[0]]);
                $liste[] = ['von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => time(), 'text' => mb_substr(trim($text), 0, 1000), 'art' => 'tat'];
                self::kommentareSchreiben($k, $id, $ort, $liste);
            });
        } catch (\Throwable $e) {
            error_log('telefon: Schritt ließ sich nicht vermerken (' . get_class($e) . ').');
        }
    }

    /** Bearbeitung durch Menschen, neueste zuerst (ohne KI und Technik). @return list<array> */
    public static function bearbeitung(array $v): array {
        return array_reverse(array_values(array_filter((array)($v['kommentare'] ?? []), fn($x) => is_array($x) && !in_array($x['art'] ?? '', self::TECHNISCH, true) && trim((string)($x['name'] ?? '')) !== '' && ($x['name'] ?? '') !== 'KI')));
    }

    // ---- KI-Text von Hand ändern (Wunsch des Nutzers 21.12.2026) -----------------------------------------------------------------------
    /** Kurzer Prüfwert eines Texts: Wer mit einem älteren Stand speichert, überschreibt nichts still. */
    public static function textStand(string $text): string { return substr(hash('sha256', $text), 0, 16); }

    /**
     * KI-Text ändern: $was = 'ki' (Zusammenfassung) oder 'kitext:<datei>' (Text einer Aufnahme). $stand = textStand des Texts, der beim Öffnen
     * im Feld stand; passt er nicht mehr, liefert die Funktion konflikt mit dem jetzigen Text und Namen, ohne zu speichern. $text = null stellt den Text der KI wieder
     * her. Der ursprüngliche Text bleibt immer gespeichert.
     * @return array{text:string, stand:string, geaendert:bool, von:string, konflikt:bool}
     */
    public static function kiTextSetzen(\PraxisherzModul $k, string $id, string $was, ?string $text, string $stand): array {
        $datei = str_starts_with($was, 'kitext:') ? substr($was, 7) : '';
        if ($was !== 'ki' && !preg_match('/^[A-Za-z0-9_-]{1,80}\.wav$/D', $datei)) throw new \InvalidArgumentException('Unbekannter Text.');
        if ($text !== null) {
            $text = trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', str_replace("\r", '', $text)));
            if ($text === '') throw new \InvalidArgumentException('Der Text ist leer. Mit „KI-Text wiederherstellen“ kommt der ursprüngliche zurück.');
            if (mb_strlen($text) > 1900) throw new \InvalidArgumentException('Höchstens 1900 Zeichen.');
        }
        $aus = self::gesperrt(static function () use ($k, $id, $datei, $text, $stand): array {
            $ort = self::ortOderFehler($id);
            $liste = self::kommentare($k, $id, $ort);
            $art = $datei === '' ? 'ki' : 'kitext';
            $i = null;
            foreach ($liste as $n => $x) if (is_array($x) && ($x['art'] ?? '') === $art && ($datei === '' || is_string($x['dateien'][$datei] ?? null))) $i = $n;
            if ($i === null) throw new \InvalidArgumentException('Diesen Text gibt es nicht mehr. Bitte die Seite neu laden.');
            $schl = $datei === '' ? 'text' : $datei;
            $jetzt = $datei === '' ? (string)$liste[$i]['text'] : (string)$liste[$i]['dateien'][$datei];
            $original = $liste[$i]['original'][$schl] ?? null;
            $wer = (string)($liste[$i]['geaendert'][$schl] ?? '');
            $stat = static fn(string $t, bool $g, string $von, bool $konflikt, bool $neu): array => ['text' => $t, 'stand' => self::textStand($t), 'geaendert' => $g, 'von' => $von, 'konflikt' => $konflikt, 'neu' => $neu];
            if (!hash_equals(self::textStand($jetzt), $stand)) return $stat($jetzt, is_string($original), $wer, true, false);
            $ziel = $text ?? (is_string($original) ? $original : $jetzt);
            if ($ziel === $jetzt) return $stat($jetzt, is_string($original), $wer, false, false);
            if (!is_string($original)) $liste[$i]['original'][$schl] = $jetzt;
            elseif ($ziel === $original) unset($liste[$i]['original'][$schl]);
            $anders = isset($liste[$i]['original'][$schl]);
            if ($anders) $liste[$i]['geaendert'][$schl] = $k->name() ?: $k->benutzer(); else unset($liste[$i]['geaendert'][$schl]);
            if ($datei === '') $liste[$i]['text'] = $ziel; else $liste[$i]['dateien'][$datei] = $ziel;
            self::kommentareSchreiben($k, $id, $ort, $liste);
            return $stat($ziel, $anders, $anders ? ($k->name() ?: $k->benutzer()) : '', false, true);
        });
        if ($aus['neu']) self::tat($k, $id, $aus['geaendert'] ? 'hat den Text geändert' : 'hat den KI-Text wiederhergestellt');
        unset($aus['neu']);
        return $aus;
    }

    // ---- Wann lohnt eine Zusammenfassung? (Bestätigung des Nutzers 21.12.2026) ----------------------------------------------------------
    /** Ab so vielen Zeichen gilt ein Text als länger; darunter nur mit mehr als zwei Sätzen und mindestens der Hälfte. */
    public const LANG_AB = 240;
    /** Ohne lesbaren Text zählt die Dauer der Aufnahmen (Sekunden). */
    public const LANG_SEKUNDEN = 25;

    /** Hat der Patient frei gesprochen oder geschrieben (sonst fertige Angaben aus dem Formular der Homepage oder selbst aufgeschrieben)? */
    public static function freierText(array $v): string {
        $d = (array)($v['daten'] ?? []);
        $kitext = (array)(Akte::kiKommentar($v, 'kitext')['dateien'] ?? []);
        $online = ($d['quelle'] ?? '') === 'homepage';
        $aus = [];
        $gut = static fn($t): string => is_scalar($t) && !in_array(trim((string)$t), ['', 'unbekannt', self::OHNE_TEXT], true) ? trim((string)$t) : '';
        foreach ((array)($d['_kienzlefon']['audio'] ?? []) as $a) {
            $feld = is_array($a) ? (string)($a['feld'] ?? '') : '';
            if (isset($kitext[(string)($a['datei'] ?? '')]) && in_array($feld, Ki::FELDER, true)) { $aus[] = $gut($kitext[$a['datei']]); if (!isset($a['index'])) unset($d[$feld]); }
        }
        foreach ([$d, ...array_filter((array)($d['anliegen_liste'] ?? []), 'is_array')] as $q) foreach ($online ? ['anliegen'] : Ki::FELDER as $f) $aus[] = $gut($q[$f] ?? '');
        return trim(implode(' ', array_filter($aus)));
    }

    /**
     * Automatisch zusammenfassen nur, wo es hilft: längere Anrufe und E-Mails und „Sonstiges“ der Homepage mit viel Text. Nie bei Rezept oder
     * Überweisung von der Homepage, kurzen Texten (ein, zwei Sätze), Terminwünschen mit fertigen Angaben und selbst Aufgeschriebenem.
     */
    public static function lohntZusammenfassung(array $v): bool {
        if (in_array(self::herkunft((string)($v['id'] ?? '')), ['hand', 'aufgelegt', 'kim'], true)) return false;
        $t = self::freierText($v);
        if ($t === '') {
            $s = 0.0;
            foreach (self::aufnahmen($v) as $a) if (in_array($a['feld'], Ki::FELDER, true)) $s += (float)(Welle::lesen((string)self::tonDatei((string)$v['id'], $a['datei']))['dauer'] ?? 0);
            return $s > self::LANG_SEKUNDEN;
        }
        $lang = mb_strlen($t);
        if (($v['typ'] ?? '') === 'termin') return $lang >= 2 * self::LANG_AB;
        return $lang >= self::LANG_AB || ($lang >= self::LANG_AB / 2 && count(preg_split('/(?<=[.!?])\s+/u', $t) ?: []) > 2);
    }

    /** Kurze Texte bekommen keine Zusammenfassung; auf Dringlichkeit prüft die KI sie trotzdem (nicht bei fertigen Angaben ohne freien Text). */
    public static function dringlichkeitPruefen(array $v): bool { return !in_array(self::herkunft((string)($v['id'] ?? '')), ['hand', 'aufgelegt', 'kim'], true) && (self::freierText($v) !== '' || self::aufnahmen($v) !== []); }

    /** Eigenes Anliegen verschlüsselt ablegen (Format 2 wie die Online-Anfragen); $stand kommt zuerst, damit niemand es ohne ihn sieht. */
    private static function ablegen(?\PraxisherzModul $k, string $id, array $daten, array $stand = []): void {
        if ($k !== null) self::schluesselSicherstellen($k);
        $pub = openssl_pkey_get_public((string)@file_get_contents(self::oeffentlich()));
        $schluessel = random_bytes(32);
        $iv = random_bytes(12);
        $ct = openssl_encrypt((string)json_encode($daten, JSON_UNESCAPED_UNICODE), 'aes-256-gcm', $schluessel, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
        if ($pub === false || $ct === false || !openssl_public_encrypt($schluessel, $ek, $pub, OPENSSL_PKCS1_OAEP_PADDING)) throw new \RuntimeException('Das Anliegen ließ sich nicht verschlüsseln.');
        if (!is_dir(self::ordner())) mkdir(self::ordner(), 0700, true);
        if ($stand) self::standSchreiben($id, 'offen', $stand);
        self::schreiben(self::pfad($id, 'offen'), (string)json_encode(['v' => 2, 'cipher' => 'AES-256-GCM', 'ek' => base64_encode($ek), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct), 'tag' => base64_encode((string)$tag)]), 0600);
    }

    // ---- Anrufe ohne Gespräch: „Hat aufgelegt“ (Anrufer, Entscheidungen des Nutzers 21.12.2026) ------------------------------------------
    // Alles hier geschieht von selbst: Es steht im Stand, nie als Tat unter „Bearbeitung“ (dort nur, was Personen getan haben).
    /** Datei der Anruferliste öffnen (lib/telefon-ereignisse verschlüsselt sie wie ein Anliegen). */
    public static function oeffnen(\PraxisherzModul $k, string $json): array { return self::entschluesseln($json, self::geheimerSchluessel($k)); }

    /** Ändert sich, sobald ein offenes Anliegen dazukommt, verschwindet oder einen anderen Patienten bekommt (ohne zu entschlüsseln). */
    public static function offenMarke(): string {
        self::einsammeln();
        $t = '';
        foreach (glob(self::ordner() . '/*.json.enc') ?: [] as $f) {
            $id = substr(basename($f), 0, -strlen('.json.enc'));
            $s = self::stand($id, 'offen');
            $t .= $id . '|' . (int)($s['patient']['zeit'] ?? 0) . '|' . (int)self::istSpam($id, $s) . (self::herkunft($id) === 'aufgelegt' && self::inHand($s) ? '|h' : '') . '|' . ($s['umwandlung'] ?? '') . '|' . (int)($s['hand']['zeit'] ?? 0) . "\n";
        }
        return substr(hash('sha256', $t), 0, 16);
    }

    /** Hängt an dem Anliegen noch etwas, das nicht von selbst verschwinden darf: Frage beim Arzt, ungelesene Antwort, Wiedervorlage, Kurzfragebogen, ein Termin, von dem der Patient nichts weiß, ein Terminlink oder ein Punkt auf der Liste für den nächsten Kontakt? */
    public static function inHand(array $stand): bool {
        return $stand['status'] === 'ruecksprache' || $stand['wv'] !== null || Kontaktliste::drauf($stand) || (is_array($stand['antwort']) && empty($stand['antwort']['gesehen'])) || Kurzbogen::unterwegs($stand) || Kurzbogen::neu($stand) !== '' || Kalendertermin::unbekannt($stand) || Kalenderlink::unterwegs($stand);
    }

    public static function aufgelegtDa(): bool { return self::aufgelegtIds() !== []; }
    /** @return list<string> Kennungen der offenen Einträge „Hat aufgelegt“ */
    public static function aufgelegtIds(): array { return array_map(fn($f) => substr(basename($f), 0, -strlen('.json.enc')), array_filter(glob(self::ordner() . '/*_auf-*.json.enc') ?: [], fn($f) => !is_link($f))); }
    /** Seit wann liegt ein offenes Anliegen an seinem Ort (verschieben setzt die Zeit der Datei)? */
    public static function bewegt(string $id): int { return (int)@filemtime(self::pfad($id, 'offen', '.json.enc')); }

    /** „Hat aufgelegt“ am Tagesende von selbst löschen (Papierkorb; Anrufer::aufraeumen). */
    public static function tagesende(string $id, int $zeit): void {
        self::gesperrt(static function () use ($id, $zeit): void {
            if (self::ort($id) !== 'offen' || self::herkunft($id) !== 'aufgelegt') return;
            self::standSchreiben($id, 'offen', ['selbst' => ['art' => 'tagesende', 'zeit' => $zeit]] + self::stand($id, 'offen'));
            self::verschieben($id, 'papierkorb');
        });
    }

    /** Alle lesbaren offenen Anliegen ohne Spam und technische Fehler, älteste zuerst (ohne die Reihenfolge der Liste). @return list<array> */
    public static function offene(\PraxisherzModul $k): array {
        $dateien = glob(self::ordner() . '/*.json.enc') ?: [];
        $geheim = $dateien ? self::geheimerSchluessel($k) : null;
        $out = [];
        foreach ($dateien as $f) {
            $id = substr(basename($f), 0, -strlen('.json.enc'));
            if ($geheim === null || !preg_match(self::ID, $id) || is_link($f)) continue;
            $s = self::stand($id, 'offen');
            if (self::istSpam($id, $s)) continue;
            $v = self::lesen($k, $id, 'offen', $s, $geheim, $f);
            if (!isset($v['fehler']) && $v['typ'] !== 'kienzlefon_error') $out[] = $v;
        }
        if ($geheim !== null) self::inhaltsschluesselMerken($k);
        return $out;
    }

    /** Zeit des Anrufs, in dem ein Rückruf zugesagt wurde (Taste in der Warteschlange); 0 = keiner oder seitdem gesprochen. */
    public static function rueckruf(array $stand): int {
        $a = $stand['anrufe'] ?? null;
        $t = is_array($a) ? (int)($a['rueckruf'] ?? 0) : 0;
        return $t > (int)($a['gespraech'] ?? 0) ? $t : 0;
    }

    /** Vergebliche weitere Anrufe eines Anliegens (Reihenfolge der Liste): der erste „Hat aufgelegt“ zählt nicht, nach einem Gespräch keiner mehr. */
    public static function vergeblich(array $v): int {
        $a = $v['stand']['anrufe'] ?? null;
        if (!is_array($a) || !$a['k'] || $a['gespraech'] >= max($a['k'])) return 0;
        return max(0, count($a['k']) - (($v['typ'] ?? '') === 'aufgelegt' ? 1 : 0));
    }

    public static function aufgelegtAnlegen(\PraxisherzModul $k, string $nummer, int $zeit, bool $leer): string {
        $id = date('Ymd_His', $zeit) . '_auf-' . bin2hex(random_bytes(6));
        self::ablegen($k, $id, ['typ' => 'aufgelegt', 'received_at' => date('c', $zeit), 'payload' => ['quelle' => 'aufgelegt', 'telefon' => $nummer, '_kienzlefon' => ['erstellt_am' => date('c', $zeit)]]],
            ['anrufe' => ['k' => [], 'leer' => $leer, 'gespraech' => 0, 'rueckruf' => 0]]);
        return $id;
    }

    /** Anrufe (Kennung → Zeit) an einem offenen Anliegen vermerken; jede Kennung zählt nur einmal. $rueckruf = Zeit eines zugesagten Rückrufs. */
    public static function anrufDazu(string $id, array $anrufe, int $rueckruf = 0): void {
        self::gesperrt(static function () use ($id, $anrufe, $rueckruf): void {
            if (self::ort($id) !== 'offen') return;
            $s = self::stand($id, 'offen');
            $a = $s['anrufe'] ?? ['k' => [], 'leer' => false, 'gespraech' => 0, 'rueckruf' => 0];
            $a['k'] = array_slice($a['k'] + array_filter($anrufe, 'is_int'), -99, null, true);
            $a['rueckruf'] = max((int)($a['rueckruf'] ?? 0), $rueckruf);
            self::standSchreiben($id, 'offen', ['anrufe' => $a] + $s);
        });
    }

    /**
     * „Hat aufgelegt“ in ein anderes offenes Anliegen legen: Anrufe, Kommentare, „dringend“ und Wiedervorlage wandern mit, der Eintrag liegt danach
     * im Papierkorb. Ohne Person ($k null) bleibt ein Eintrag mit offener Rückfrage, ungelesener Antwort oder Wiedervorlage stehen (inHand). $k = eine Person hat „Zusammenlegen“ gedrückt (steht dann unter „Bearbeitung“).
     */
    public static function zusammenlegen(string $id, string $ziel, ?\PraxisherzModul $k = null): void {
        self::gesperrt(static function () use ($id, $ziel, $k): void {
            if ($id === $ziel || self::ort($id) !== 'offen' || self::ort($ziel) !== 'offen') throw new \InvalidArgumentException('Eines der beiden Anliegen ist nicht mehr offen.');
            if (self::herkunft($id) !== 'aufgelegt' || self::herkunft($ziel) === 'aufgelegt') throw new \InvalidArgumentException('Zusammenlegen geht nur mit einem Eintrag „Hat aufgelegt“.');
            $s = self::stand($id, 'offen');
            if ($k === null && self::inHand($s)) return;   // von selbst nur, was niemand in der Hand hat
            if ($s['status'] === 'ruecksprache' && self::stand($ziel, 'offen')['status'] === 'ruecksprache') throw new \InvalidArgumentException('Zu beiden Anliegen läuft eine Rückfrage. Bitte erst eine Antwort abwarten.');
            $modul = $k ?? tf_modul();
            $eigene = self::kommentare($modul, $id, 'offen');
            if ($eigene) {
                $alle = array_merge(self::kommentare($modul, $ziel, 'offen'), $eigene);
                usort($alle, fn($a, $b) => (int)($a['zeit'] ?? 0) <=> (int)($b['zeit'] ?? 0));
                self::kommentareSchreiben($modul, $ziel, 'offen', $alle);
            }
            self::anrufDazu($ziel, $s['anrufe']['k'] ?? [], self::rueckruf($s));
            $z = self::stand($ziel, 'offen');
            if ($s['dringend']) $z['dringend'] = true;
            if ($z['wv'] === null) $z['wv'] = $s['wv'];
            if ($z['kurz'] === null) [$z['kurz'], $s['kurz']] = [$s['kurz'], null];      // Kurzfragebogen: Die Antwort findet das Ziel über „selbst“ (kurzAngekommen)
            if ($s['termin'] !== null && Kalendertermin::gilt($z) === null) [$z['termin'], $s['termin']] = [$s['termin'], null];      // ebenso der Termin (terminAngekommen); ein abgesagter am Ziel verdeckt keinen, der gilt
            if ($s['link'] !== null && !Kalenderlink::unterwegs($z)) [$z['link'], $s['link']] = [$s['link'], null];      // und der Terminlink (linkAngekommen)
            // Wer daran arbeitet und eine offene Rückfrage gehen mit; eine laufende Bearbeitung des Ziels bleibt, außer die Frage liegt noch beim Arzt
            if ($s['status'] !== 'neu' && ($z['status'] === 'neu' || $s['status'] === 'ruecksprache')) foreach (['status', 'bearbeiter', 'name', 'seit', 'rs', 'antwort'] as $f) $z[$f] = $s[$f];
            elseif ($z['status'] === 'bearbeitung' && $z['antwort'] === null) $z['antwort'] = $s['antwort'];
            self::standSchreiben($ziel, 'offen', $z);
            self::standSchreiben($id, 'offen', ['selbst' => ['art' => 'zusammen', 'zeit' => time(), 'ziel' => $ziel]] + $s);
            self::verschieben($id, 'papierkorb');
        });
        if ($k !== null) self::tat($k, $ziel, 'hat den Anruf („Hat aufgelegt“) hier dazugelegt');
    }

    /** Ein Gespräch ist zustande gekommen ($art angenommen|erreicht): „Hat aufgelegt“ erledigt sich (außer es hängt noch etwas daran, inHand), sonst steht es beim Vermerk. */
    public static function gesprochen(string $id, int $zeit, string $art, string $telefon = ''): void {
        self::gesperrt(static function () use ($id, $zeit, $art, $telefon): void {
            if (self::ort($id) !== 'offen') return;
            $s = self::stand($id, 'offen');
            if ($s['anrufe'] === null || !$s['anrufe']['k'] || max($s['anrufe']['k']) > $zeit) return;
            $s['anrufe']['gespraech'] = $zeit;
            $fertig = self::herkunft($id) === 'aufgelegt' && !self::inHand($s);
            if ($fertig) $s['selbst'] = ['art' => $art, 'zeit' => $zeit, 'telefon' => $telefon];
            self::standSchreiben($id, 'offen', $s);
            if ($fertig) self::verschieben($id, 'erledigt');
        });
    }

    /** Zugesagter Rückruf an einer Nummer mehrerer Menschen: danach gab es ein Gespräch mit dieser Nummer, vielleicht mit jemand anderem. Bleibt offen. */
    public static function vielleichtGesprochen(string $id, int $zeit): void {
        self::gesperrt(static function () use ($id, $zeit): void {
            if (self::ort($id) !== 'offen') return;
            $s = self::stand($id, 'offen');
            if (self::rueckruf($s) === 0 || self::rueckruf($s) > $zeit) return;
            $s['anrufe']['vielleicht'] = $zeit;
            self::standSchreiben($id, 'offen', $s);
        });
    }

    // ---- Selbst aufschreiben (Wunsch des Nutzers 21.12.2026) ----------------------------------------------------------------------------
    /** Arten zum Antippen: Schlüssel im Formular → [Typ, Titel]. */
    public const HAND = ['rezept' => ['rezeptbestellung', 'Rezept'], 'ueberweisung' => ['ueb_req', 'Überweisung'], 'rueckruf' => ['rueckruf_details', 'Rückruf'], 'termin' => ['termin', 'Termin'], 'sonstiges' => ['sonstiges', 'Sonstiges']];

    /**
     * Anliegen von Hand (am Tresen, am Telefon): verschlüsselt im selben Format wie die Online-Anfragen (Format 2), Kennung „_hand-“, Bereich
     * „Neu“. $in: art, text, telefon, name, nummer (Patientennummer aus dem Verzeichnis), dringend; nur aus dem Programm (Uebersicht): patient = Eintrag des
     * Verzeichnisses, wenn er keine Patientennummer hat, aufgabe = true für eine Aufgabe zum Patienten. Liefert die Kennung.
     */
    public static function anlegen(\PraxisherzModul $k, array $in): string {
        $art = self::HAND[(string)($in['art'] ?? '')] ?? throw new \InvalidArgumentException('Bitte die Art antippen, z. B. Rezept oder Rückruf.');
        $zeile = static fn(string $f, int $max): string => mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_string($in[$f] ?? null) ? $in[$f] : '')), 0, $max);
        $text = trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', str_replace("\r", '', is_string($in['text'] ?? null) ? $in['text'] : '')));
        if (mb_strlen($text) > 2000) throw new \InvalidArgumentException('Höchstens 2000 Zeichen.');
        $telefon = $zeile('telefon', 30);
        if ($telefon !== '' && !preg_match('/^\+?[0-9 ()\/.-]{3,30}$/D', $telefon)) throw new \InvalidArgumentException('Die Telefonnummer enthält unerlaubte Zeichen.');
        $nummer = ltrim($zeile('nummer', 12), '0');
        $p = $nummer !== '' ? (Verzeichnis::nachPatientennummer($nummer) ?? throw new \InvalidArgumentException('Diese Patientennummer steht nicht (eindeutig) im Verzeichnis.')) : (is_array($in['patient'] ?? null) ? $in['patient'] : null);
        $name = $zeile('name', 120);
        if ($text === '' && $telefon === '' && $name === '' && $p === null) throw new \InvalidArgumentException('Bitte kurz aufschreiben, worum es geht.');
        $woerter = $name !== '' ? (preg_split('/\s+/u', $name) ?: []) : [];
        $nach = $p !== null ? (string)$p['nachname'] : (string)array_pop($woerter);
        $vor = $p !== null ? (string)$p['vorname'] : implode(' ', $woerter);
        $geb = $p !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$p['geburt']) ? date('d.m.Y', (int)strtotime((string)$p['geburt'])) : '';
        $daten = ['typ' => $art[0], 'received_at' => date('c'), 'payload' => ['quelle' => 'hand', 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb, 'telefon' => $telefon, 'anliegen' => $text,
            '_kienzlefon' => ['erstellt_am' => date('c')]] + (($in['aufgabe'] ?? false) === true ? ['aufgabe' => true] : [])];
        $id = date('Ymd_His') . '_hand-' . bin2hex(random_bytes(6));
        self::ablegen($k, $id, $daten, !empty($in['dringend']) ? ['dringend' => true] : []);
        self::tat($k, $id, ($in['aufgabe'] ?? false) === true ? 'hat die Aufgabe aufgeschrieben' : 'hat das Anliegen aufgeschrieben');
        if ($nummer !== '') {
            self::gesperrt(static function () use ($k, $id, $nummer): void {
                self::standSchreiben($id, 'offen', ['patient' => ['n' => $k->verschluesseln($nummer, 'vorgaenge-patient'), 'von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => time()]] + self::stand($id, 'offen'));
            });
        }
        return $id;
    }

    /**
     * Strukturierte Medikamente (Anfrage der Homepage: „Name – Stärke Packung“ je Zeile) als Tabelle: name, staerke, packung. Die Packung
     * wird nur abgetrennt, wenn sie sicher erkennbar ist (N1–N3, „100 Stück“ …); sonst bleibt alles bei der Stärke.
     * @return list<array{name:string,staerke:string,packung:string}>
     */
    public static function medikamente(string $text): array {
        $out = [];
        foreach (preg_split('/\n+/', $text) ?: [] as $z) {
            $z = trim($z);
            if ($z === '') continue;
            $i = mb_strrpos($z, ' – ');
            $name = $i === false ? $z : trim(mb_substr($z, 0, $i));
            $rest = $i === false ? '' : trim(mb_substr($z, $i + 3));
            $packung = '';
            if (preg_match('/^(.*?)\s*\b(N\s?[123]|\d{1,4}\s*(?:St(?:ü|ue)ck|Stk\.?|St\.?|Tabletten|Tbl\.?|Kapseln|Packung(?:en)?|Pck\.?)(?:\s*\(?N\s?[123]\)?)?)$/iuD', $rest, $m)) { $rest = trim($m[1], " ,;"); $packung = $m[2]; }
            $out[] = ['name' => $name, 'staerke' => $rest, 'packung' => $packung];
        }
        return $out;
    }

    private static function geheimerSchluessel(\PraxisherzModul $k): \OpenSSLAsymmetricKey {
        $wert = @file_get_contents(self::geheim());
        if ($wert === false) throw new \RuntimeException('Der Schlüssel für die Vorgänge fehlt.');
        $key = openssl_pkey_get_private($k->entschluesseln(trim($wert), 'vorgaenge'));
        if ($key === false) throw new \RuntimeException('Der Schlüssel für die Vorgänge ist beschädigt.');
        if (self::$inhaltsschluessel === null) {
            try { $d = json_decode($k->entschluesseln(trim((string)@file_get_contents(self::zwischenDatei())), 'vorgaenge-zwischen'), true); } catch (\Throwable) { $d = null; }
            self::$inhaltsschluesselGelesen = self::$inhaltsschluessel = is_array($d) ? array_filter($d, 'is_string') : [];
        }
        return $key;
    }

    /**
     * Inhaltsschlüssel schon geöffneter Anliegen (Prüfwert des verschlüsselten Schlüssels → Schlüssel, Base64). Das Öffnen mit dem geheimen RSA-Schlüssel
     * kostet je Anliegen über eine Millisekunde, bei jeder Liste und jeder Patientenkarte für alle. Abgelegt nur verschlüsselt mit dem Modulschlüssel, der
     * auch den RSA-Schlüssel schützt; Inhalte, Namen oder Kennungen stehen nicht darin. Fehlt die Datei oder ist sie unlesbar, wird neu geöffnet.
     * @var array<string,string>|null
     */
    private static ?array $inhaltsschluessel = null;
    private static array $inhaltsschluesselGelesen = [];   // Stand der Datei
    private static bool $inhaltsschluesselNeu = false;
    /** @var array<string,true> in diesem Aufruf gebraucht */
    private static array $inhaltsschluesselGebraucht = [];
    /** @var array{int,int} So viele bleiben mindestens gemerkt (bei mehr Anliegen eines je Anliegen) und höchstens. */
    private static array $inhaltsschluesselGrenzen = [1500, 10000];
    private static function zwischenDatei(): string { return Anlage::$data . '/vorgaenge-zwischen'; }

    private static function inhaltsschluessel(string $ek, \OpenSSLAsymmetricKey $geheim, int $fuellung): string {
        $marke = hash('sha256', $fuellung . '|' . $ek);
        self::$inhaltsschluesselGebraucht[$marke] = true;
        $schluessel = base64_decode(self::$inhaltsschluessel[$marke] ?? '', true);
        if (is_string($schluessel) && strlen($schluessel) === 32) return $schluessel;
        if (!openssl_private_decrypt($ek, $schluessel, $geheim, $fuellung) || strlen($schluessel) !== 32) throw new \RuntimeException('Schlüssel passt nicht.');
        if (self::$inhaltsschluessel !== null) { self::$inhaltsschluessel[$marke] = base64_encode($schluessel); self::$inhaltsschluesselNeu = true; }
        return $schluessel;
    }

    /**
     * Neu geöffnete Inhaltsschlüssel merken (nach einer Liste, einmal je Aufruf). Wirft nie. Wird es zu viel, gehen zuerst die ältesten, die gerade nicht
     * gebraucht wurden; passen selbst die gebrauchten nicht, bleiben die schon gemerkten – sonst würde bei jeder Liste ein anderer Teil neu geöffnet.
     */
    private static function inhaltsschluesselMerken(\PraxisherzModul $k): void {
        if (!self::$inhaltsschluesselNeu) return;
        self::$inhaltsschluesselNeu = false;
        $alle = self::$inhaltsschluessel ?? [];
        [$mindestens, $hoechstens] = self::$inhaltsschluesselGrenzen;
        if (count($alle) > $mindestens) {
            $da = 0;
            foreach (self::ORTE as $o) $da += count(glob(self::ordner() . $o . '/*.json.enc') ?: []);
            $max = min($hoechstens, max($mindestens, $da));
            $gebraucht = array_slice(array_intersect_key($alle, self::$inhaltsschluesselGebraucht), 0, $max, true);
            $rest = array_diff_key($alle, self::$inhaltsschluesselGebraucht);
            $neu = array_slice($rest, max(0, count($rest) - ($max - count($gebraucht))), null, true) + $gebraucht;
            $vorher = self::$inhaltsschluesselGelesen;
            self::$inhaltsschluessel = $neu;
            if (count($neu) === count($vorher) && !array_diff_key($neu, $vorher)) return;   // nichts dazugekommen: Datei bleibt
        }
        try { self::schreiben(self::zwischenDatei(), $k->verschluesseln((string)json_encode(self::$inhaltsschluessel), 'vorgaenge-zwischen'), 0600); self::$inhaltsschluesselGelesen = self::$inhaltsschluessel ?? []; } catch (\Throwable $x) { error_log('telefon vorgaenge-zwischen: ' . get_class($x)); }
    }

    /**
     * Format 1 von kienzlefon/crypto.py (TelepraxisEncryptor.encrypt): {v:1, cipher:AES-256-CBC, sha256, ek, iv, ct}.
     * Format 2 (Online-Anfragen aus dem Modul Homepage): {v:2, cipher:AES-256-GCM, ek (RSA-OAEP), iv (12 Byte), ct, tag}.
     */
    public static function entschluesseln(string $json, \OpenSSLAsymmetricKey $geheim): array {
        $w = json_decode($json, true);
        if (is_array($w) && ($w['v'] ?? null) === 2) {
            $teil = static fn(string $f): string|false => base64_decode((string)($w[$f] ?? ''), true);
            [$ek, $iv, $ct, $tag] = [$teil('ek'), $teil('iv'), $teil('ct'), $teil('tag')];
            if (($w['cipher'] ?? '') !== 'AES-256-GCM' || $ek === false || $iv === false || $ct === false || $tag === false || strlen($iv) !== 12 || strlen($tag) !== 16) throw new \RuntimeException('Unbekanntes Format.');
            $schluessel = self::inhaltsschluessel($ek, $geheim, OPENSSL_PKCS1_OAEP_PADDING);
            $plain = openssl_decrypt($ct, 'aes-256-gcm', $schluessel, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
            $r = $plain === false ? null : json_decode($plain, true);
            if (!is_array($r)) throw new \RuntimeException('Inhalt beschädigt.');
            return $r;
        }
        if (!is_array($w) || ($w['v'] ?? null) !== 1 || ($w['cipher'] ?? '') !== 'AES-256-CBC') throw new \RuntimeException('Unbekanntes Format.');
        $ek = base64_decode((string)($w['ek'] ?? ''), true);
        $iv = base64_decode((string)($w['iv'] ?? ''), true);
        $ct = base64_decode((string)($w['ct'] ?? ''), true);
        if ($ek === false || $iv === false || $ct === false || strlen($iv) !== 16) throw new \RuntimeException('Unbekanntes Format.');
        $schluessel = self::inhaltsschluessel($ek, $geheim, OPENSSL_PKCS1_PADDING);
        $plain = openssl_decrypt($ct, 'aes-256-cbc', $schluessel, OPENSSL_RAW_DATA, $iv);
        if ($plain === false || !hash_equals((string)($w['sha256'] ?? ''), hash('sha256', $plain))) throw new \RuntimeException('Inhalt beschädigt.');
        $r = json_decode($plain, true);
        if (!is_array($r)) throw new \RuntimeException('Inhalt beschädigt.');
        return $r;
    }

    // ---- SMS an Anrufer (Nachrichten-Ausgang der Basis) ---------------------------------------------------------------
    /** Anrufernummer als internationale Nummer (+49…), wenn sie wie eine Handynummer aussieht; sonst ''. */
    public static function handynummer(string $nr): string {
        $nr = preg_replace('/[\s\/()-]/', '', $nr) ?? '';
        if (str_starts_with($nr, '00')) $nr = '+' . substr($nr, 2);
        elseif (str_starts_with($nr, '0')) $nr = '+49' . substr($nr, 1);
        elseif (preg_match('/^49\d{9,}$/D', $nr)) $nr = '+' . $nr;
        return preg_match('/^\+491[5-7]\d{7,10}$/D', $nr) ? $nr : '';
    }

    /** Vorschlag für den SMS-Text je Art (ohne Gesundheitsangaben; vor dem Senden änderbar). */
    public static function smsVorlage(string $typ, string $praxis): string {
        $gruss = $praxis !== '' ? ' Ihre ' . (preg_match('/^praxis\b/i', $praxis) ? '' : 'Praxis ') . $praxis : ' Ihre Praxis';
        return match ($typ) {
            'rezeptbestellung' => 'Ihr Rezept liegt zur Abholung bereit.',
            'erezept' => 'Ihr E-Rezept liegt auf Ihrer Versichertenkarte.',
            'ueb_req' => 'Ihre Überweisung liegt zur Abholung bereit.',
            'termin' => 'Bitte rufen Sie uns wegen Ihres Terminwunsches zurück.',
            default => 'Wir haben Ihr Anliegen erhalten und bearbeitet.',
        } . $gruss;
    }

    /** SMS-Aufträge je Vorgang (nur Auftragskennung und Zeit, keine Nummer, kein Text). */
    public static function smsListe(): array {
        $d = json_decode((string)@file_get_contents(self::ordner() . '/sms.json'), true);
        return is_array($d) ? $d : [];
    }

    /** $warten: so viele Sekunden lässt sich die SMS noch zurücknehmen (zuruecknehmen). Liefert die Kennung des Auftrags. */
    public static function smsSenden(\PraxisherzModul $k, string $id, string $an, string $text, int $warten = 0): string {
        self::ortOderFehler($id);
        if (self::herkunft($id) === 'kim') throw new \InvalidArgumentException('Auf eine KIM-Nachricht geht keine SMS. Bitte per KIM antworten.');
        $an = Sms::handy($an);
        if ($an === '') throw new \InvalidArgumentException('Bitte eine gültige Handynummer eingeben, z. B. 0170 1234567. An Festnetznummern geht keine SMS.');
        $zeit = time();
        $job = $k->smsSenden($an, trim($text), $warten);
        self::gesperrt(static function () use ($id, $job): void {
            $liste = self::smsListe();
            $liste[$id][] = ['job' => $job, 'zeit' => time()];
            $liste = array_filter($liste, fn($x, $vid) => self::ort((string)$vid) !== null, ARRAY_FILTER_USE_BOTH);
            self::schreiben(self::ordner() . '/sms.json', (string)json_encode($liste), 0600);
        });
        self::tat($k, $id, 'hat eine SMS geschickt: ' . trim($text), $warten <= 0);
        self::rueckMerken($k, $id, $job, 'sms', $zeit, $warten);
        return $job;
    }

    // ---- E-Mail-Anliegen (Auftrag des Nutzers 19./20.12.2026): Antwort per E-Mail, Anhänge in den Posteingang von Dokumente --------------
    public const MAIL_MAX = 6000;

    /**
     * Absenderadresse für die Antwort (Regel, Wunsch des Nutzers 20.12.2026): die Adresse, an die der Patient geschrieben hat, wenn sie in
     * der Basis als Absender eingerichtet ist; sonst die für das Telefon eingestellte Adresse. Liefert [Kennung, Adresse]; $wunsch = von
     * Hand gewählte Kennung (nur wenn es sie gibt).
     */
    public static function mailAbsender(\PraxisherzModul $k, array $v, ?string $wunsch = null): array {
        $konten = method_exists($k, 'mailKonten') ? $k->mailKonten() : [];
        if ($wunsch !== null) foreach ($konten as $c) if ($c['id'] === $wunsch) return [$c['id'], $c['absender']];
        $an = array_map('strtolower', array_filter((array)($v['daten']['an'] ?? []), 'is_string'));
        foreach ($konten as $c) if (in_array(strtolower($c['absender']), $an, true)) return [$c['id'], $c['absender']];
        foreach ($konten as $c) if ($c['standard']) return [$c['id'], $c['absender']];
        return ['', (string)($konten[0]['absender'] ?? '')];
    }

    /** Vorschlag für die Antwort auf eine E-Mail (ohne Gesundheitsangaben; vor dem Senden änderbar). */
    public static function mailVorlage(array $v, ?array $patient = null): string {
        // Ohne Namen des Absenders bleibt es bei „Guten Tag“ (vielleicht schreibt ein Angehöriger)
        $d = (array)($v['daten'] ?? []);
        $name = trim((string)($d['vorname'] ?? '') . ' ' . (string)($d['nachname'] ?? ''));
        // Namen nur, wenn die Praxis sie in Nachrichten erlaubt hat (Texte::werte der Basis)
        return tf_modul()->textEinsetzen('{{anrede}}', ['anrede' => Antworttexte::anrede($d, $name !== '' ? $patient : null)], 'mail') . ",\n\nvielen Dank für Ihre Nachricht. ";
    }

    public const EMPFAENGER_MAX = 6;

    /**
     * Mögliche Empfänger einer Antwort (Wunsch des Nutzers 20.12.2026): zuerst die Absenderadresse (vorgewählt), dann die Adresse des Patienten
     * im Patientenverzeichnis, dann Adressen, die der Patient im Text nennt – nie eine Adresse der Praxis, an die er geschrieben hat.
     * @return list<array{adresse: string, grund: string}> grund absender|patient|text
     */
    public static function mailEmpfaenger(array $v, ?array $patient = null): array {
        $d = (array)($v['daten'] ?? []);
        if (($d['quelle'] ?? '') !== 'email') return [];
        $praxis = array_map('strtolower', array_filter((array)($d['an'] ?? []), 'is_string'));
        $aus = [];
        $dazu = static function (mixed $a, string $grund) use (&$aus, $praxis): void {
            $a = is_string($a) ? trim($a, " \t\n<>.,;:()[]\"'") : '';
            if ($a === '' || strlen($a) > 200 || !filter_var($a, FILTER_VALIDATE_EMAIL) || in_array(strtolower($a), $praxis, true) || count($aus) >= self::EMPFAENGER_MAX) return;
            foreach ($aus as $x) if (strtolower($x['adresse']) === strtolower($a)) return;
            $aus[] = ['adresse' => $a, 'grund' => $grund];
        };
        $dazu($d['email'] ?? '', 'absender');
        if ($patient !== null) $dazu($patient['email'] ?? '', 'patient');
        preg_match_all('/[A-Za-z0-9._%+-]{1,64}@[A-Za-z0-9.-]{1,190}\.[A-Za-z]{2,24}/', (string)(is_string($d['anliegen'] ?? null) ? $d['anliegen'] : ''), $m);
        foreach ($m[0] as $a) $dazu($a, 'text');
        return $aus;
    }

    /** Patient für die Empfänger der Antwort: gewählt, sonst sicher zugeordnet (wie auf der Seite). */
    public static function mailPatient(\PraxisherzModul $k, array $v): ?array {
        $p = self::gewaehlt($k, $v);
        if ($p !== null) return $p;
        try { $zp = Verzeichnis::zuordnen(Verzeichnis::zumAnliegen((array)$v['daten']))['p']; } catch (\Throwable) { return null; }
        return $zp !== null && ($zp['sicher'] ?? false) ? $zp : null;
    }

    /**
     * Antwort auf ein E-Mail-Anliegen: geht als E-Mail an die gewählte Adresse aus mailEmpfaenger (Vorgabe: Absender), mit der Signatur darunter.
     * Der Text steht danach verschlüsselt im Verlauf; im Stand nur Zeit und Name. Nie an eine Adresse außerhalb dieser Auswahl.
     * $warten: so viele Sekunden lässt sich die E-Mail noch zurücknehmen (zuruecknehmen). Liefert die Kennung des Auftrags.
     */
    public static function mailSenden(\PraxisherzModul $k, string $id, string $text, string $praxis = '', ?string $von = null, ?string $an = null, int $warten = 0): string {
        $v = self::eins($k, $id) ?? throw new \InvalidArgumentException('Unbekannter Vorgang.');
        $d = (array)$v['daten'];
        $moeglich = self::mailEmpfaenger($v, $an !== null && $an !== '' ? self::mailPatient($k, $v) : null);
        if (($d['quelle'] ?? '') !== 'email' || !$moeglich) throw new \InvalidArgumentException('Zu diesem Anliegen gibt es keine E-Mail-Adresse.');
        $wahl = $moeglich[0];
        if ($an !== null && $an !== '') {
            $wahl = null;
            foreach ($moeglich as $x) if (strtolower($x['adresse']) === strtolower(trim($an))) $wahl = $x;
            if ($wahl === null) throw new \InvalidArgumentException('Diese Empfängeradresse ist für das Anliegen nicht vorgesehen.');
        }
        $an = $wahl['adresse'];
        $text = trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', str_replace("\r", '', $text)));
        if ($text === '' || mb_strlen($text) > self::MAIL_MAX) throw new \InvalidArgumentException('Der Text fehlt oder ist länger als ' . self::MAIL_MAX . ' Zeichen.');
        $betreff = trim((string)($d['betreff'] ?? ''));
        $betreff = mb_substr(preg_match('/^(re|aw):/i', $betreff) ? $betreff : ($betreff !== '' ? 'Re: ' . $betreff : 'Ihre Nachricht' . ($praxis !== '' ? ' an ' . $praxis : '')), 0, 150);
        [$konto] = self::mailAbsender($k, $v, $von);
        // Selber Gesprächsfaden beim Patienten (In-Reply-To auf seine Nachricht) und eine Marke in der Message-ID: Kommt die Antwort als
        // unzustellbar zurück oder antwortet der Patient darauf, findet sich darüber dieses Anliegen wieder (markeMerken).
        $marke = bin2hex(random_bytes(8));
        $kopf = ['marke' => $marke, 'antwort_auf' => is_string($d['antwort_id'] ?? null) ? trim($d['antwort_id']) : ''];
        $zeit = time();
        $job = $k->mailSenden($an, $betreff, $text . "\n\n" . Antworttexte::signatur(), null, $konto, $kopf, $warten);
        self::markeMerken($marke, $id);
        self::kommentieren($k, $id, mb_substr(($wahl['grund'] === 'absender' ? 'E-Mail an den Absender' : 'E-Mail an ' . $an) . ":\n" . $text, 0, 2000), 'mail');
        $spamVor = self::spamWertung($id);
        self::spamMelden($id, false);                // beantwortet = erwünscht
        $meldung = self::mailMelden($id, 'antwort', $k->name() ?: $k->benutzer(), $text, $warten > 0 ? $zeit + $warten : 0);   // steht danach im E-Mail-Archiv von Dokumente
        self::gesperrt(static function () use ($k, $id, $job, $warten): void {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            $m = $s['mail'] ?? [];
            $m['antworten'] = array_slice([...(array)($m['antworten'] ?? []), ['zeit' => time(), 'name' => $k->name() ?: $k->benutzer()] + ($warten > 0 ? ['job' => $job] : [])], -10);
            self::standSchreiben($id, $ort, ['mail' => $m] + $s);
        });
        self::rueckMerken($k, $id, $job, 'mail', $zeit, $warten, ['marke' => $marke, 'spam_vor' => $spamVor, 'meldungen' => $meldung !== '' ? [$meldung] : []]);
        return $job;
    }

    public const MARKEN_TAGE = 90;
    private static function markenDatei(): string { return Anlage::$data . '/mail-marken.json'; }

    /** Marken verschickter Antworten: Marke → [Anliegen, Zeit]. Keine Adressen, keine Inhalte; nach MARKEN_TAGE vergessen. */
    private static function marken(): array {
        $d = json_decode((string)@file_get_contents(self::markenDatei()), true);
        return is_array($d) ? array_filter($d, fn($e) => is_array($e) && is_string($e[0] ?? null) && (int)($e[1] ?? 0) > time() - self::MARKEN_TAGE * 86400) : [];
    }

    private static function markeMerken(string $marke, string $id): void {
        self::gesperrt(static function () use ($marke, $id): void {
            $m = array_slice(self::marken(), -3000, null, true);
            $m[$marke] = [$id, time()];
            self::schreiben(self::markenDatei(), (string)json_encode($m), 0600);
        });
    }

    /** Anliegen zu einer Marke (aus einer verschickten Antwort), null = unbekannt oder inzwischen gelöscht. */
    public static function zurMarke(string $marke): ?string {
        if (!preg_match('/^[0-9a-f]{16}$/D', $marke)) return null;
        $id = self::marken()[$marke][0] ?? null;
        return is_string($id) && self::ort($id) !== null ? $id : null;
    }

    /** Statuscode des Mailservers in Alltagssprache (nur die gängigen; sonst allgemein). */
    public static function zustellGrund(string $code): string {
        return match (true) {
            in_array($code, ['5.1.1', '5.1.10', '5.1.0', '5.1.2', '5.1.3', '5.4.4'], true) => 'Die Adresse gibt es nicht (mehr).',
            in_array($code, ['5.2.2', '5.2.3'], true) => 'Das Postfach des Empfängers ist voll.',
            str_starts_with($code, '5.7.') => 'Der Mailserver des Empfängers hat die Nachricht abgelehnt.',
            in_array($code, ['5.2.1', '5.2.0'], true) => 'Das Postfach des Empfängers nimmt nichts an.',
            default => 'Der Mailserver des Empfängers hat die Nachricht nicht angenommen.',
        };
    }

    /**
     * Unzustellbar-Meldungen aus Dokumente (dokumente_telefon/zustellfehler/<marke>.json {marke, code, zeit}) dem Anliegen zuordnen: im Stand
     * steht mail.fehler {zeit, code}; ein erledigtes Anliegen kommt zurück unter „Neu“, damit jemand den Patienten anders erreicht.
     */
    private static function zustellfehler(string $ax): int {
        $n = 0;
        foreach (@glob($ax . '/zustellfehler/*.json') ?: [] as $f) {
            $w = is_link($f) || (int)@filesize($f) > 2048 ? null : json_decode((string)@file_get_contents($f), true);
            @unlink($f);
            $id = is_array($w) ? self::zurMarke((string)($w['marke'] ?? '')) : null;
            if ($id === null) continue;
            $code = preg_match('/^5\.\d{1,3}\.\d{1,3}$/D', (string)($w['code'] ?? '')) ? (string)$w['code'] : '';
            $zeit = (int)($w['zeit'] ?? 0);
            self::gesperrt(static function () use ($id, $code, $zeit): void {
                $ort = self::ort($id);
                if ($ort === null) return;
                if ($ort !== 'offen') { self::verschieben($id, 'offen'); $ort = 'offen'; }
                $s = self::stand($id, $ort);
                $m = (array)($s['mail'] ?? []);
                $m['fehler'] = ['zeit' => $zeit > 0 && $zeit <= time() + 300 ? $zeit : time(), 'code' => $code, 'da' => time()];
                self::standSchreiben($id, $ort, ['mail' => $m, 'status' => $s['status'] === 'ruecksprache' ? 'ruecksprache' : 'neu'] + $s);
            });
            $n++;
        }
        return $n;
    }

    /** „Gesehen“ an der Unzustellbar-Meldung: der Hinweis verschwindet, im Anliegen bleibt die Zeile stehen. */
    public static function zustellfehlerGesehen(string $id): void {
        self::gesperrt(static function () use ($id): void {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            if (!is_array($s['mail']['fehler'] ?? null)) return;
            $m = $s['mail'];
            $m['fehler']['gesehen'] = true;
            self::standSchreiben($id, $ort, ['mail' => $m] + $s);
        });
    }

    /** Zahl der offenen Anliegen mit einer noch nicht gesehenen Unzustellbar-Meldung. */
    public static function zustellfehlerOffen(): int {
        $n = 0;
        foreach (glob(self::ordner() . '/*_mail*-*.stand.json') ?: [] as $f) {
            $d = json_decode((string)@file_get_contents($f), true);
            if (is_array($d['mail']['fehler'] ?? null) && empty($d['mail']['fehler']['gesehen'])) $n++;
        }
        return $n;
    }

    /**
     * Anhänge einer E-Mail in den Posteingang von Dokumente geben (ein Klick): mit dem Patienten, der diesem Anliegen zugeordnet ist
     * ($patient aus gewaehlt() bzw. dem eindeutigen Treffer; null = ohne Patient). Dokumente holt den Wunsch in der nächsten Minute ab.
     */
    public static function anhaengeUebernehmen(\PraxisherzModul $k, string $id, ?array $patient): int {
        $v = self::eins($k, $id) ?? throw new \InvalidArgumentException('Unbekannter Vorgang.');
        $d = (array)$v['daten'];
        $kennung = (string)($d['mail_kennung'] ?? '');
        $anhaenge = array_values(array_filter((array)($d['anhaenge'] ?? []), 'is_array'));
        if (!$anhaenge || !preg_match('/^[0-9]{8}_[0-9]{6}_mails?-[0-9a-f]{12}$/D', $kennung)) throw new \InvalidArgumentException('Diese Nachricht hat keine Anhänge.');
        if (!empty($v['stand']['mail']['uebernommen'])) throw new \InvalidArgumentException('Die Anhänge sind schon im Posteingang.');
        $ordner = self::$austauschDokumente . '/uebernehmen';
        if (!@is_dir(self::$austauschDokumente)) throw new \InvalidArgumentException('Das Modul Dokumente ist nicht eingerichtet.');
        if (!@is_dir($ordner)) { @mkdir($ordner, 0770); @chmod($ordner, 0770); }
        $geb = (string)($patient['geburt'] ?? '');
        $wunsch = ['kennung' => $kennung, 'nr' => [], 'wer' => $k->name() ?: $k->benutzer(), 'patient' => $patient ? ['nachname' => (string)($patient['nachname'] ?? ''), 'vorname' => (string)($patient['vorname'] ?? ''),
            'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) ? $geb : '', 'nummer' => preg_match('/^\d{1,12}$/D', (string)($patient['nummer'] ?? '')) ? (string)$patient['nummer'] : ''] : null];
        $tmp = $ordner . '/.' . $kennung . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, (string)json_encode($wunsch, JSON_UNESCAPED_UNICODE)) === false) throw new \RuntimeException('Der Austauschordner mit Dokumente ist nicht beschreibbar.');
        @chmod($tmp, 0660);
        rename($tmp, "$ordner/$kennung.json");
        self::gesperrt(static function () use ($k, $id): void {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            self::standSchreiben($id, $ort, ['mail' => ['uebernommen' => ['zeit' => time(), 'name' => $k->name() ?: $k->benutzer()]] + (array)($s['mail'] ?? [])] + $s);
        });
        return count($anhaenge);
    }

    // ---- KIM-Nachrichten (Ordner und Aufträge: Kim): Antwort per KIM, Ausnahme „an T2med geben“ ----------------------------------------
    private const T2MED_ZURUECK = 'hat die Weitergabe an T2med zurückgenommen';

    /** Seit wann ein Anliegen hier liegt (die Zeit in der Kennung ist die der Nachricht). 0 = unbekannt. */
    public static function eingang(string $id, string $ort): int { return (int)@filemtime(self::pfad($id, $ort)); }

    private static function kimName(\PraxisherzModul $k): string { return $k->name() ?: $k->benutzer(); }

    /**
     * Fester Eintrag (Praxis, Heim, Klinik), von dem dieses Anliegen kam, mit allen Wegen zurück (PraxisherzPatienten::antwortKontakt). null = unbekannt, mehrdeutig oder
     * selbst eine KIM-Nachricht: Dort geht die Antwort an den Absender, den nur Dokumente kennt.
     */
    public static function kontaktFest(array $v): ?array {
        if (isset($v['fehler']) || self::systemfehler($v) || self::herkunft((string)$v['id']) === 'kim' || !method_exists('PraxisherzPatienten', 'antwortKontakt')) return null;
        $mail = ($v['daten']['quelle'] ?? '') === 'email';
        foreach ($mail ? ['email', 'telefon', 'id'] : ['telefon', 'id'] as $f) {
            $w = is_scalar($v['daten'][$f] ?? null) ? trim((string)$v['daten'][$f]) : '';
            if ($w !== '' && $w !== 'unbekannt' && ($x = \PraxisherzPatienten::antwortKontakt($w)) !== null) return $x;
        }
        return null;
    }

    /**
     * Der feste Eintrag, an den eine KIM-Nachricht zu einem anderen Anliegen geht, neu nachgeschlagen: Die Adresse, die der Mensch gesehen hat ($an), muss noch genau
     * so im Verzeichnis stehen – beim Anrufer selbst oder an dem Eintrag, den er eben aus dem KIM-Verzeichnis übernommen hat ($rid). Nie ein Patient, auch nicht das
     * Anliegen eines zugeordneten Patienten.
     */
    private static function kimEmpfaenger(array $v, string $an, int $rid): array {
        $an = mb_strtolower(trim($an));
        foreach ([self::kontaktFest($v), $an !== '' && $rid > 0 && empty($v['stand']['patient']) ? \PraxisherzPatienten::antwortKontakt($an) : null] as $i => $x) {
            if ($x !== null && $an !== '' && mb_strtolower((string)$x['kim']) === $an && ($i === 0 || (int)$x['rid'] === $rid)) return $x;
        }
        throw new \InvalidArgumentException('Die KIM-Adresse im Verzeichnis hat sich geändert oder fehlt. Es wurde nichts verschickt. Bitte den Empfänger prüfen und noch einmal senden.');
    }

    /**
     * Nachricht per KIM. Auf ein KIM-Anliegen immer an den Absender der Nachricht (ihn kennt nur Dokumente), nie per E-Mail oder SMS; zu einem anderen Anliegen an den
     * festen Eintrag, von dem es kam ($neu: betreff, an = gezeigte Adresse, rid). $job = Nummer aus dem Formular: Dasselbe Formular schickt nie zweimal. $gesehen = so
     * viele Nachrichten zeigte die Seite; kam inzwischen eine dazu, wird gefragt statt doppelt geantwortet. $anhaenge = Marken der gezeigten PDFs (KimAnhang).
     * @return bool false = diese Nachricht gab es schon, nichts getan
     */
    public static function kimSenden(\PraxisherzModul $k, string $id, string $text, string $job, int $gesehen, int $warten = 0, string $anhaenge = '', array $neu = []): bool {
        $art = self::herkunft($id) === 'kim' ? 'antwort' : 'neu';
        if ($art === 'neu' && !$neu) throw new \InvalidArgumentException('Das ist keine KIM-Nachricht.');
        if (!Kim::auftragsnummer($job)) throw new \InvalidArgumentException('Bitte die Seite neu laden. Es wurde nichts verschickt.');
        $text = trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', str_replace("\r", '', $text)));
        if ($text === '' || mb_strlen($text) > Kim::TEXT_MAX) throw new \InvalidArgumentException('Der Text fehlt oder ist länger als ' . Kim::TEXT_MAX . ' Zeichen.');
        $betreff = '';
        if ($art === 'neu') {
            $betreff = trim((string)preg_replace('/[\x00-\x1f\x7f\s]+/u', ' ', is_string($neu['betreff'] ?? null) ? $neu['betreff'] : ''));
            if ($betreff === '' || mb_strlen($betreff) > Kim::BETREFF_MAX) throw new \InvalidArgumentException('Der Betreff fehlt oder ist länger als ' . Kim::BETREFF_MAX . ' Zeichen.');
        }
        return self::gesperrt(static function () use ($k, $id, $text, $job, $gesehen, $warten, $art, $anhaenge, $neu, $betreff): bool {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            $alle = Kim::auftraege($s);
            if (in_array($job, array_column($alle, 'job'), true)) return false;
            if (Sms::schonZurueck($k, $job, $id) !== null) throw new \InvalidArgumentException('Diese ' . ($art === 'neu' ? 'Nachricht' : 'Antwort') . ' haben Sie zurückgenommen, sie wurde nicht verschickt. Bitte die Seite neu laden und dann senden.');
            $antworten = Kim::antworten($s);
            if (count($antworten) > $gesehen) throw new \InvalidArgumentException('Inzwischen hat ' . ($antworten[count($antworten) - 1]['name'] ?? 'jemand') . ' schon geantwortet (siehe „Bearbeitung“). Es wurde nichts verschickt. Soll Ihre Antwort trotzdem hinaus, bitte noch einmal senden.');
            $kann = Kim::kann();
            if (!$kann['senden']) throw new \InvalidArgumentException('Das Senden per KIM ist noch nicht eingerichtet. Es wurde nichts verschickt.');
            $geheim = ['text' => trim($text . "\n\n" . Antworttexte::signatur()), 'wer' => self::kimName($k)];
            $wem = '';
            if ($art === 'neu') {
                $v = self::eins($k, $id);
                if (!$kann['neu'] || $v === null || isset($v['fehler']) || self::systemfehler($v) || self::istSpam($id, $s)) throw new \InvalidArgumentException('Zu diesem Anliegen geht gerade keine KIM-Nachricht. Es wurde nichts verschickt.');
                $x = self::kimEmpfaenger($v, is_string($neu['an'] ?? null) ? $neu['an'] : '', (int)($neu['rid'] ?? 0));
                $wem = $x['name'];
                $geheim += ['betreff' => $betreff, 'an' => ['rid' => $x['rid'], 'bid' => $x['bid'], 'wert' => hash('sha256', mb_strtolower($x['kim']))]];
            }
            $pdf = KimAnhang::holen($k, $job, $id, $anhaenge);
            $zeit = time();
            $vorher = self::kommentare($k, $id, $ort);
            self::kommentieren($k, $id, ($art === 'neu' ? 'KIM-Nachricht an ' . $wem : 'Antwort per KIM') . ":\n" . $text . ($pdf['namen'] ? "\n\nAngehängt: " . implode(', ', $pdf['namen']) : ''), 'kim');
            self::standSchreiben($id, $ort, ['kim' => [...$alle, ['job' => $job, 'art' => $art, 'zeit' => $zeit, 'name' => self::kimName($k), 'stand' => 'wartet']]] + $s);
            try {
                if ($art === 'neu') self::kimNeuMerken($id);
                Kim::ablegen($job, $art, $id, $zeit + $warten, $geheim, $pdf['daten']);
            } catch (\Throwable $e) {             // nichts ging hinaus: Verlauf und Stand wie zuvor
                self::kommentareSchreiben($k, $id, $ort, $vorher);
                self::standSchreiben($id, $ort, $s);
                throw $e;
            }
            KimAnhang::abgeschickt($job, $warten);
            self::rueckMerken($k, $id, $job, 'kim', $zeit, $warten);
            return true;
        });
    }

    // KIM zu Anliegen, die nicht per KIM kamen: Damit der Minutendienst nicht jedes Anliegen öffnet, stehen ihre Kennungen in einer kleinen Liste.
    private static function kimNeuDatei(): string { return Anlage::$data . '/kim-neu.json'; }
    /** @return list<string> */
    private static function kimNeu(): array { return array_values(array_filter((array)json_decode((string)@file_get_contents(self::kimNeuDatei()), true), static fn($x): bool => is_string($x) && preg_match(self::ID, $x) === 1)); }
    private static function kimNeuMerken(string $id): void {
        self::gesperrt(static function () use ($id): void { if (!in_array($id, $da = self::kimNeu(), true)) self::schreiben(self::kimNeuDatei(), (string)json_encode([...$da, $id]), 0600); });
    }

    /**
     * Ausnahme „an T2med geben“: Dokumente gibt die ganze Nachricht im KIM-Postfach für T2med frei, das Anliegen ist damit erledigt. Liefert die Kennung für
     * „Rückgängig“ wie abschliessen(); ein zweiter Klick ändert nichts.
     */
    public static function kimT2med(\PraxisherzModul $k, string $id, int $sekunden, int $warten): string {
        return self::gesperrt(static function () use ($k, $id, $sekunden, $warten): string {
            $v = self::eins($k, $id) ?? throw new \InvalidArgumentException('Das Anliegen gibt es nicht mehr.');
            if (Kim::beiT2med($v['stand']) === null) {
                if (!Kim::t2medGeht($v)) throw new \InvalidArgumentException('Diese Nachricht lässt sich nicht mehr an T2med geben. Es wurde nichts geändert.');
                $job = bin2hex(random_bytes(16));
                $zeit = time();
                self::standSchreiben($id, $v['ort'], ['kim' => [...Kim::auftraege($v['stand']), ['job' => $job, 'art' => 't2med', 'zeit' => $zeit, 'name' => self::kimName($k), 'stand' => 'wartet']]] + $v['stand']);
                try { Kim::ablegen($job, 't2med', $id, $zeit + $warten, ['wer' => self::kimName($k)]); }
                catch (\Throwable $e) { self::standSchreiben($id, $v['ort'], $v['stand']); throw $e; }
                self::tat($k, $id, 'hat die Nachricht an T2med gegeben');
            }
            $kennung = self::abschliessen($k, $id, 'erledigt', $sekunden);
            if ($kennung !== '') {
                $s = self::stand($id, 'erledigt');
                self::standSchreiben($id, 'erledigt', ['abschluss' => ['t2med' => true] + (array)$s['abschluss']] + $s);
            }
            return $kennung;
        });
    }

    /** Freigabe für T2med zurücknehmen: liegt der Auftrag noch hier, geschieht gar nichts; sonst bekommt Dokumente den Gegenauftrag. Liefert den neuen Stand (ungespeichert). */
    private static function kimHolen(\PraxisherzModul $k, string $id, array $s): array {
        $x = Kim::beiT2med($s);
        if ($x === null || $x['stand'] === 'holt') return $s;
        $neu = ['stand' => 'zurueck'];
        if (!Kim::wegnehmen($x['job'])) {
            $neu = ['stand' => 'holt', 'zurueck' => bin2hex(random_bytes(16))];
            Kim::ablegen($neu['zurueck'], 't2med-zurueck', $id, time(), ['wer' => self::kimName($k)]);
        }
        $s['kim'] = array_map(static fn(array $y): array => $y['job'] === $x['job'] ? $neu + $y : $y, Kim::auftraege($s));
        return $s;
    }

    /** „Doch nicht an T2med geben“ nach dem „Rückgängig“-Knopf: das Anliegen ist wieder offen. */
    public static function kimT2medZurueck(\PraxisherzModul $k, string $id): void {
        $getan = self::gesperrt(static function () use ($k, $id): bool {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            $x = Kim::beiT2med($s);
            if ($x === null) throw new \InvalidArgumentException('Zu spät: Die Nachricht liegt nicht mehr für T2med bereit.');
            if ($x['stand'] === 'holt') return false;
            self::standSchreiben($id, $ort, self::kimHolen($k, $id, $s));
            if ($ort !== 'offen') self::verschieben($id, 'offen');
            return true;
        });
        if ($getan) self::tat($k, $id, self::T2MED_ZURUECK);
    }

    /** Stand der Aufträge aus Dokumente am Anliegen vermerken; was nicht oder nicht sicher geklappt hat, liegt wieder unter „Neu“. */
    private static function kimStand(): void {
        Kim::staende(static function (string $job, array $m): void {
            self::gesperrt(static function () use ($job, $m): void {
                $ort = self::ort($m['kennung']);
                if ($ort === null) return;
                $s = self::stand($m['kennung'], $ort);
                $alle = Kim::auftraege($s);
                $i = null;
                foreach ($alle as $n => $x) if ($x['job'] === $job || ($x['zurueck'] ?? '') === $job) $i = $n;
                if ($i === null) return;
                $antwort = in_array($alle[$i]['art'], Kim::SCHREIBEN, true);
                $stand = $m['stand'];
                if ($antwort) $stand = match ($stand) { 'gesendet', 'ungeklaert' => $stand, 'zurueck' => 'unzustellbar', default => 'fehler' };
                if (!$antwort && ($alle[$i]['zurueck'] ?? '') === $job && $stand !== 'zurueck') $stand = in_array($stand, ['weg', 'abgeholt'], true) ? 'abgeholt' : 'frei';      // ließ sich nicht zurücknehmen
                elseif (!$antwort && $stand === 'frei' && $alle[$i]['stand'] !== 'wartet') return;              // die Rücknahme ist schon unterwegs oder fertig
                elseif (!$antwort && in_array($stand, ['gesendet', 'ungeklaert'], true)) $stand = 'fehler';
                $alle[$i] = ['stand' => $stand, 'grund' => $m['grund'], 'da' => time(), 'gesehen' => false] + $alle[$i];
                $s['kim'] = $alle;
                self::standSchreiben($m['kennung'], $ort, $s);
                if (!in_array($stand, $antwort ? ['fehler', 'ungeklaert', 'unzustellbar'] : ['fehler', 'weg'], true)) return;
                if ($alle[$i]['art'] === 'neu') self::kimNeuMerken($m['kennung']);
                self::wiederNeu($m['kennung']);
            });
        });
        foreach (Kim::liegenGeblieben(time()) as $job => $id) self::gesperrt(static function () use ($job, $id): void {
            if (($ort = self::ort($id)) === null) return;
            $s = self::stand($id, $ort);
            $alle = Kim::auftraege($s);
            foreach ($alle as $n => $x) if ($x['job'] === (string)$job && $x['stand'] === 'wartet') {
                $alle[$n] = ['stand' => 'stockt', 'da' => time(), 'gesehen' => false] + $x;
                self::standSchreiben($id, $ort, ['kim' => $alle] + $s);
                self::wiederNeu($id);
            }
        });
    }

    /**
     * Antworten, die Dokumente abgeholt, aber nie gemeldet hat (Sicherung zurückgespielt, Modul entfernt): Ausgang ungeklärt, nie von selbst noch einmal.
     * Kommt der Stand doch noch, ersetzt er das. Dienst anrufliste, jede Minute.
     */
    public static function kimVerschollen(?int $jetzt = null): void {
        $jetzt ??= time();
        $fehlt = static fn(array $x): bool => in_array($x['stand'] ?? '', ['wartet', 'stockt'], true) && max((int)($x['zeit'] ?? 0), (int)($x['da'] ?? 0)) < $jetzt - Kim::VERSCHOLLEN && !Kim::liegt($x['job']);
        $ids = [];
        foreach (self::ORTE as $ort => $unter) foreach (glob(self::ordner() . $unter . '/*_kim-*.stand.json') ?: [] as $f) if (Kim::kennung($id = substr(basename($f), 0, -strlen('.stand.json')))) $ids[$id] = $ort;
        foreach ($neu = self::kimNeu() as $id) if (($ort = self::ort($id)) !== null) $ids[$id] = $ort;
        foreach ($ids as $id => $ort) {
            $id = (string)$id;
            if (!array_filter(Kim::antworten(self::stand($id, $ort)), $fehlt)) continue;
            self::gesperrt(static function () use ($id, $fehlt): void {
                if (($ort = self::ort($id)) === null) return;
                $s = self::stand($id, $ort);
                $n = 0;
                $alle = array_map(static function (array $x) use ($fehlt, &$n): array {
                    if (!in_array($x['art'], Kim::SCHREIBEN, true) || !$fehlt($x)) return $x;
                    $n++;
                    return ['stand' => 'ungeklaert', 'grund' => 'Das Modul Dokumente hat den Ausgang nicht gemeldet.', 'da' => time(), 'gesehen' => false] + $x;
                }, Kim::auftraege($s));
                if ($n === 0) return;
                self::standSchreiben($id, $ort, ['kim' => $alle] + $s);
                self::wiederNeu($id);
            });
        }
        // Verschickt, gesehen oder gelöscht: nicht mehr in der Liste
        $fertig = static fn(string $id): bool => ($ort = self::ort($id)) === null || (!array_filter(Kim::antworten($s = self::stand($id, $ort)), static fn(array $x): bool => in_array($x['stand'] ?? '', ['wartet', 'stockt'], true)) && Kim::fehler($s) === null);
        if (array_filter($neu, $fertig)) self::gesperrt(static function () use ($fertig): void {
            $bleibt = array_values(array_filter(self::kimNeu(), static fn(string $id): bool => !$fertig($id)));
            if ($bleibt) self::schreiben(self::kimNeuDatei(), (string)json_encode($bleibt), 0600); else @unlink(self::kimNeuDatei());
        });
    }

    private static function wiederNeu(string $id): void {
        $ort = self::ortOderFehler($id);
        if ($ort !== 'offen') self::verschieben($id, 'offen');
        $s = self::stand($id, 'offen');
        if ($s['status'] !== 'ruecksprache') self::standSchreiben($id, 'offen', ['status' => 'neu'] + $s);
    }

    /** „Gesehen“ an einer Antwort, die nicht sicher hinausging: der Hinweis verschwindet, der Satz am Anliegen bleibt. */
    public static function kimGesehen(string $id): void {
        self::gesperrt(static function () use ($id): void {
            $ort = self::ortOderFehler($id);
            $s = self::stand($id, $ort);
            if (Kim::fehler($s) === null) return;
            self::standSchreiben($id, $ort, ['kim' => array_map(static fn(array $x): array => ['gesehen' => true] + $x, Kim::auftraege($s))] + $s);
        });
    }

    /** Offene Anliegen mit einer Antwort per KIM, die nicht sicher hinausging und die noch niemand gesehen hat. @return list<string> */
    private static function kimFehlerOffen(): array {
        $aus = [];
        foreach ([...array_map(static fn(string $f): string => substr(basename($f), 0, -strlen('.stand.json')), glob(self::ordner() . '/*_kim-*.stand.json') ?: []), ...self::kimNeu()] as $id) if (Kim::fehler(self::stand($id, 'offen')) !== null) $aus[] = $id;
        return $aus;
    }
}
