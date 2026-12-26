<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Patientenverzeichnis mit der Datensicherung von T2med abgleichen: eine Richtung, nur nach Praxisherz (docs/MODUL-SCHNITTSTELLE.md, Lieferung „verzeichnis“).
 *
 * Der Agent des gewählten Rechners schickt die Stammdaten in verschlüsselten Teilen an POST /agent/verzeichnis. Sind alle da, wird gerechnet, was sich ändern würde (Verzeichnis::sicherungAbgleich
 * mit den Regeln des Einlesens, dazu Versicherung, HZV-Vertrag, Anschrift, Sterbedatum, Chronisch, Pflegegrad). Beim ersten Mal entscheidet immer ein Mensch; danach, wenn gewünscht, jede Nacht
 * von selbst, außer es ändert sich auffällig viel. Bis zur Entscheidung liegen nur die verschlüsselten Pakete und eine verschlüsselte Vorschau im Ordner „abgleich“ des Verzeichnisses, nie in der
 * Datensicherung, höchstens FRIST_TAGE und nur die jüngste Lieferung. Einstellungen und Protokoll enthalten nur Zahlen, Meldungen nie einen gelieferten Wert.
 */
final class VerzeichnisAbgleich {
    public const ART = 'verzeichnis';
    /** Körper von POST /agent/verzeichnis */
    public const KOERPER = 1_000_000;
    public const FRIST_TAGE = 14;
    private const TEILE_MAX = 200;
    public const KEY = 'verzeichnis.sicherung.';
    private const ZWECK = 'verzeichnis-abgleich';
    private const BEISPIELE = 50;
    public const WER = 'T2med-Sicherung';
    /** Kennwörter des Agents (und „format“ von hier) => was die Seite sagt */
    public const GRUENDE = ['keine' => 'Auf dem T2med-Server liegt keine passende Datensicherung.', 'alt' => 'Die neueste Datensicherung ist älter als 7 Tage.', 'beschaedigt' => 'Die Datensicherung ist unvollständig.',
        'werkzeug' => 'Das Leseprogramm fehlt oder darf von Benutzern geändert werden.', 'aufbau' => 'T2med hat den Aufbau geändert. Es braucht eine neue Zuordnungsdatei.', 'werte' => 'Zu viele Angaben in der Sicherung sind unbekannt. Es braucht eine neue Zuordnungsdatei.',
        'grenze' => 'Die Datensicherung ist zu groß oder das Lesen dauert zu lange.', 'verboten' => 'Die Zuordnungsdatei auf dem T2med-Server erlaubt das Patientenverzeichnis nicht.', 'format' => 'Die Lieferung war unvollständig oder fehlerhaft. Es wurde nichts übernommen.',
        'agent' => 'Der Agent auf dem T2med-Server ist zu alt, um Patienten auszulassen. Es wurde nichts übernommen. Bitte aktualisieren Sie ihn und klicken Sie dann auf „Jetzt lesen“.', 'wahl' => 'Diese Lieferung passte noch nicht zu Ihrer Auswahl der Patienten. Der T2med-Server liest noch einmal.'];
    /** kommen nie vom Agent */
    private const EIGENE = ['format', 'agent', 'wahl'];
    /** Warum der nächtliche Abgleich anhält und fragt */
    public const STOPP = ['erstes' => 'Der erste Abgleich wird immer von Ihnen bestätigt.', 'zuordnung' => 'Die Zuordnungsdatei auf dem T2med-Server ist neu.', 'weniger' => 'Es kommen deutlich weniger Patienten als beim letzten Mal.',
        'fehlende' => 'Auffällig viele Patienten fehlen in der Sicherung.', 'personen' => 'Hinter mehreren Patientennummern steht jetzt jemand anderes.', 'neu' => 'Es kommen auffällig viele neue Patienten.', 'geaendert' => 'Auffällig viele Angaben sind anders.',
        'versicherung' => 'Auffällig viele Versicherungen oder HZV-Verträge sind anders.', 'gestorben' => 'Auffällig viele Patienten haben ein neues Sterbedatum.',
        'wahl' => 'Sie haben geändert, welche Patienten mitkommen. Bitte sehen Sie sich die Zahlen einmal an.'];

    private bool $chronischKommt = false;
    /** Pins, nach denen diese Lieferung gefragt war; null = gar nicht */
    private ?array $pinwahl = null;
    public readonly Patientenauswahl $auswahl;

    /** @param \Closure(bool):?Besuchsdaten $daten Angaben in hausbesuche.sqlite; false = nur, wenn es die Datei gibt */
    public function __construct(private Database $db, private Secrets $geheim, private \Closure $daten) { $this->auswahl = new Patientenauswahl($db, $geheim); }

    public function schalter(): SicherungsWeg { return new SicherungsWeg($this->db, self::ART); }

    // ---- Ablage ---------------------------------------------------------------------------------------------------------------

    private function wert(string $k): ?array { $d = json_decode((string)$this->db->setting(self::KEY . $k), true); return is_array($d) && $d !== [] ? $d : null; }
    /** Nur bei einer Änderung; null = leeren. */
    private function setzen(string $k, ?array $w): void {
        $neu = $w === null ? '' : (string)json_encode($w, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if ((string)$this->db->setting(self::KEY . $k) !== $neu) $this->db->store(self::KEY . $k, $neu);
    }

    private static function ordner(): string { return Verzeichnis::$ordner . '/abgleich'; }
    private static function dateien(string $muster): array { return glob(self::ordner() . '/' . $muster, GLOB_NOSORT) ?: []; }
    private static function ablegen(string $name, string $inhalt): void {
        $d = self::ordner();
        if (!is_dir($d) && !@mkdir($d, 0700) && !is_dir($d)) throw new \RuntimeException('Der Ordner für den Abgleich lässt sich nicht anlegen.');
        $tmp = "$d/.$name.neu"; $alt = umask(0077);
        try { if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt) || !@rename($tmp, "$d/$name")) { @unlink($tmp); throw new \RuntimeException('Der Abgleich lässt sich nicht speichern.'); } } finally { umask($alt); }
    }
    /** Alles Gelieferte löschen, auch Reste. */
    private static function leeren(): void { foreach ([...self::dateien('*'), ...self::dateien('.*.neu')] as $f) if (is_file($f) && !in_array(basename($f), ['sperre', 'altpatienten'], true)) @unlink($f); }

    /** Nur einer rechnet oder übernimmt. */
    private function sperre(callable $f): mixed {
        Verzeichnis::regeln();          // legt den Ordner des Verzeichnisses mit den richtigen Rechten an
        $d = self::ordner();
        if (!is_dir($d)) @mkdir($d, 0700);
        $h = fopen("$d/sperre", 'c');
        if (!$h || !flock($h, LOCK_EX)) throw new \RuntimeException('Der Abgleich ist gesperrt.');
        try { return $f(); } finally { flock($h, LOCK_UN); fclose($h); }
    }

    // ---- Schalter -------------------------------------------------------------------------------------------------------------

    public function einschalten(?array $platz, bool $gelesen, string $wer): void {
        $vorher = $this->schalter()->conf()['pc'];
        $this->schalter()->einschalten($platz, $gelesen, $wer);
        if ($vorher !== (string)$platz['id']) $this->verwerfenAlles();
    }

    /** Wirkt sofort: Was geliefert, aber nicht übernommen ist, ist weg. Übernommenes bleibt im Verzeichnis; nur Kennzeichen aus Pins enden, weil sie sonst niemand mehr aufhebt. */
    public function ausschalten(string $wer = self::WER): void { $this->schalter()->ausschalten(); $this->pinsSetzen(false, [], $wer); $this->auswahl->listeWeg(); $this->verwerfenAlles(); }

    /** Auch wenn alle Patienten gelöscht werden: Der nächste Abgleich fragt wieder. */
    public function verwerfenAlles(): void {
        $this->sperre(function (): void { self::leeren(); Patientenauswahl::altWeg(); foreach (['lauf', 'letzte', 'fehler', 'grund', 'nacht', 'schluessel'] as $k) $this->setzen($k, null); });
    }

    public function nachts(): bool { return $this->wert('nacht') !== null; }
    public function nachtsSetzen(bool $an): void {
        if ($an && $this->wert('grund') === null) throw new \InvalidArgumentException('Bitte zuerst einen Abgleich ansehen und übernehmen.');
        $this->setzen('nacht', $an ? ['an' => true] : null);
    }

    /** Verträge der Praxis als Auswahl am Patienten; leer, solange sie nicht bekannt sind oder einer davon hier nicht vorgesehen ist. @return list<string> */
    public static function vertraege(Database $db): array {
        $l = json_decode((string)$db->setting(self::KEY . 'vertraege'), true);
        $o = array_map(Besuchsdaten::vertragVon(...), is_array($l) ? array_values(array_filter($l, is_string(...))) : []);
        return in_array('', $o, true) ? [] : $o;
    }

    // ---- Pins („nicht mehr bei uns“) ------------------------------------------------------------------------------------------------

    /** Ab Werk aus. an = Namen der Pins lesen, wahl = Kennungen, die „nicht mehr bei uns“ bedeuten, liste = zuletzt gelieferte Namen mit Zahl der Patienten. @return array{an:bool, wahl:list<string>, liste:list<array{k:string, name:string, n:int}>} */
    public function pins(): array {
        $w = $this->wert('pinwahl');
        return ['an' => ($w['an'] ?? false) === true, 'wahl' => array_values((array)($w['wahl'] ?? [])), 'liste' => array_values((array)$this->wert('pins'))];
    }
    /** Einschalten, auswählen oder ausschalten; der Agent liest danach neu. Ohne Auswahl enden die Kennzeichen sofort, bei einer anderen Auswahl mit dem nächsten Abgleich. @param list<string> $wahl */
    public function pinsSetzen(bool $an, array $wahl, string $wer): void {
        $alt = $this->pins(); $bekannt = array_column($alt['liste'], 'k');
        $wahl = array_values(array_unique(array_filter($wahl, static fn(mixed $k): bool => is_string($k) && in_array($k, $bekannt, true)))); sort($wahl, SORT_STRING);
        if (!$an) $wahl = [];
        if (count($wahl) > 40) throw new \InvalidArgumentException('Bitte höchstens 40 Pins wählen.');
        if ($an === $alt['an'] && $wahl === $alt['wahl']) return;
        $this->setzen('pinwahl', $an ? ['an' => true, 'wahl' => $wahl] : null);
        if (!$an) $this->setzen('pins', null);
        if ($wahl === []) Verzeichnis::pinsVergessen($wer);
        if ($an && $this->schalter()->conf()['an']) $this->schalter()->neu();
    }
    /** Namen aus der Lieferung. Ein gewählter Pin, den dort weniger als fünf Patienten tragen, bleibt mit n = 0 stehen: Sonst gälte er weiter, ohne dass ihn jemand sieht und abwählen kann. */
    private function pinsMerken(array $neu): void {
        $p = $this->pins(); $da = array_column($neu, 'k');
        foreach ($p['liste'] as $x) if (in_array($x['k'], $p['wahl'], true) && !in_array($x['k'], $da, true)) $neu[] = ['n' => 0] + $x;
        $this->setzen('pins', $neu);
    }
    // ---- Welche Patienten (Patientenauswahl) --------------------------------------------------------------------------------------

    /** Neue Wahl: Was nach der alten geliefert ist, gilt nicht mehr; der Agent liest neu. @param list<mixed> $aerzte */
    public function auswahlSetzen(bool $an, string $seit, array $aerzte): bool {
        return $this->sperre(function () use ($an, $seit, $aerzte): bool {
            if (!$this->auswahl->setzen($an, $seit, $aerzte)) return false;
            self::leeren(); $this->setzen('lauf', null);
            if (in_array($this->wert('fehler')['grund'] ?? '', ['agent', 'wahl'], true)) $this->setzen('fehler', null);
            if ($this->schalter()->conf()['an']) $this->schalter()->neu();
            return true;
        });
    }
    /** Kürzel der Ärzte mit dem nächsten Lesen holen */
    public function auswahlListe(): void {
        if (!$this->schalter()->conf()['an']) throw new \InvalidArgumentException('Bitte zuerst einschalten.');
        $this->auswahl->listeHolen(); $this->schalter()->neu();
    }
    /** @return array{weg:int, bleibt:int} */
    public function altEntfernen(): array {
        return $this->sperre(function (): array {
            $z = $this->auswahl->altEntfernen();
            if ($z['weg'] > 0) {
                if ($d = ($this->daten)(false)) $d->aufraeumen();
                if ($g = $this->wert('grund')) $this->setzen('grund', ['fehlen' => max(0, $g['fehlen'] - $z['weg'])] + $g);
            }
            return $z;
        });
    }

    /** Zusatz zum Weg des Agents: fehlt das Feld, liest er keine Pins. */
    public function fuerAgent(string $platz): ?array {
        $w = $this->schalter()->fuerAgent($platz); $p = $this->pins();
        if ($w !== null && ($a = $this->auswahl->fuerAgent()) !== null) $w['auswahl'] = $a;
        return $w !== null && $p['an'] ? $w + ['pins' => $p['wahl']] : $w;
    }

    // ---- Gespräch mit dem Agent -------------------------------------------------------------------------------------------------

    /** @param array $in Körper der Anfrage; Zugang, Zertifikat und Rechner hat Web geprüft. $protokoll bekommt Text ohne Patientendaten. */
    public function antwort(string $platz, array $in, ?\Closure $protokoll = null): array {
        return match ($in['action'] ?? null) {
            'bereit' => $this->bereit($platz, $in), 'teil' => $this->teil($platz, $in, $protokoll), 'abbruch' => $this->abbruch($in), default => throw new \InvalidArgumentException('Unbekannte Aktion.')
        };
    }

    private static function text(array $in, string $n, string $muster): string {
        if (!is_string($in[$n] ?? null) || preg_match($muster, $in[$n]) !== 1) throw new \InvalidArgumentException('Ungültige Anfrage.');
        return $in[$n];
    }

    /** Schlüsselpaar dieser Lieferung; der geheime Teil liegt nur verschlüsselt in der Datenbank. */
    private function schluessel(): array {
        $w = $this->wert('schluessel');
        if ($w !== null) {
            try { $g = (string)base64_decode($this->geheim->decrypt((string)$w['w'], self::ZWECK), true); } catch (\Throwable) { $g = ''; }
            if (strlen($g) === 32) return ['geheim' => $g, 'pk' => sodium_crypto_scalarmult_base($g)];
        }
        $neu = Huelle::schluessel();
        $this->setzen('schluessel', ['w' => $this->geheim->encrypt(base64_encode($neu['geheim']), self::ZWECK)]);
        return $neu;
    }

    private function bereit(string $platz, array $in): array {
        $frage = ['zuordnung' => self::text($in, 'zuordnung', '/^[0-9a-f]{16}$/D'), 'kennung' => self::text($in, 'sicherung', '/^[0-9a-f]{64}$/D'), 'marke' => self::text($in, 'marke', '/^([0-9a-f]{8})?$/D')];
        $this->veraltet();
        $gleich = static fn(?array $x): bool => $x !== null && array_intersect_key($x, $frage) == $frage;
        $l = $this->wert('lauf');
        // Ein älterer Agent überliest die Auswahl und schickte alle. Nach seiner Aktualisierung geht es mit derselben Sicherung weiter.
        if ($this->auswahl->stand()['an'] && !in_array('auswahl', (array)($in['kann'] ?? []), true)) { $this->fehler('agent', $frage); return ['weiter' => false]; }
        if (($this->wert('fehler')['grund'] ?? '') === 'agent') $this->setzen('fehler', null);
        if ($gleich($this->wert('letzte'))) { if ($this->wert('fehler') !== null) $this->setzen('fehler', null); return ['weiter' => false]; }
        if ($gleich($this->wert('fehler')) || ($gleich($l) && $l['phase'] === 'offen')) return ['weiter' => false];
        if (!$gleich($l) || $l['platz'] !== $platz) $l = $this->sperre(function () use ($frage, $platz): array {
            self::leeren();          // nur die jüngste Lieferung gilt
            $neu = ['lauf' => bin2hex(random_bytes(16)), 'platz' => $platz, 'phase' => 'empfang', 'zeit' => time()] + $frage;
            $this->setzen('lauf', $neu);
            return $neu;
        });
        return ['weiter' => true, 'lauf' => $l['lauf'], 'platz' => $platz, 'schluessel' => rtrim(strtr(base64_encode($this->schluessel()['pk']), '+/', '-_'), '=')];
    }

    private function teil(string $platz, array $in, ?\Closure $protokoll): array {
        $id = self::text($in, 'lauf', '/^[0-9a-f]{32}$/D');
        [$nr, $von] = [$in['nr'] ?? null, $in['von'] ?? null];
        if (!is_int($nr) || !is_int($von) || $nr < 1 || $nr > $von || $von > self::TEILE_MAX) throw new \InvalidArgumentException('Ungültige Anfrage.');
        return $this->sperre(function () use ($platz, $id, $nr, $von, $in, $protokoll): array {
            if (($this->wert('letzte')['lauf'] ?? '') === $id) return ['ok' => true];          // die Antwort ging verloren
            $l = $this->wert('lauf');
            if ($l === null || !hash_equals($l['lauf'], $id) || $l['platz'] !== $platz) return ['ok' => false];
            if ($l['phase'] !== 'empfang') return ['ok' => true];
            try {
                $d = $this->oeffnen($in['paket'] ?? null, $l, $nr, $von);
                if (!$this->auswahl->passt($d['auswahl'] ?? null)) {          // die Wahl wurde geändert, während der Agent las
                    self::leeren(); $this->setzen('lauf', null); $this->fehler('wahl', array_intersect_key($l, ['zuordnung' => 1, 'kennung' => 1, 'marke' => 1]));
                    return ['ok' => false];
                }
                foreach (self::dateien($id . '-*.paket') as $f) if (!str_ends_with($f, "-$von.paket")) throw new \InvalidArgumentException('Teile');
                unset($d);
                self::ablegen(sprintf('%s-%03d-%d.paket', $id, $nr, $von), (string)json_encode($in['paket'], JSON_THROW_ON_ERROR));
                if (count(self::dateien($id . '-*.paket')) === $von) $this->fertig($l, $protokoll);
            } catch (\InvalidArgumentException) { $this->ablehnen($l); return ['ok' => false]; }
            return ['ok' => true];
        });
    }

    private function abbruch(array $in): array {
        $g = $in['grund'] ?? null;
        if (!is_string($g) || in_array($g, self::EIGENE, true) || !isset(self::GRUENDE[$g])) throw new \InvalidArgumentException('Ungültige Anfrage.');
        $this->fehler($g, ['marke' => $this->schalter()->conf()['marke']]);
        return ['ok' => true];
    }

    private function fehler(string $grund, array $dazu): void {
        $f = $this->wert('fehler');
        if ($f !== null && $f['grund'] === $grund && array_intersect_key($f, $dazu) == $dazu) return;          // noch einmal derselbe Grund schreibt nichts
        $this->setzen('fehler', ['grund' => $grund, 'zeit' => time()] + $dazu);
    }

    private function ablehnen(array $l): void {
        self::leeren(); $this->setzen('lauf', null);
        $this->fehler('format', array_intersect_key($l, ['zuordnung' => 1, 'kennung' => 1, 'marke' => 1]));
    }

    private function oeffnen(mixed $paket, array $l, int $nr, int $von): array {
        $klar = Huelle::oeffnen($this->schluessel(), $paket, $l['platz'], $l['lauf'], self::ART . "|$nr|$von");
        if ($klar === null) throw new \InvalidArgumentException('Paket');
        $d = VerzeichnisLieferung::lesen($klar);
        if ($d['zuordnung'] !== $l['zuordnung'] || $d['nr'] !== $nr || $d['von'] !== $von) throw new \InvalidArgumentException('Lauf');
        return $d;
    }

    /** Patienten Teil für Teil, damit auch große Praxen in den Arbeitsspeicher passen. @return \Generator<int, list<array>, void, array> am Ende der gemeinsame Kopf */
    private function patienten(array $l): \Generator {
        $dateien = self::dateien($l['lauf'] . '-*.paket'); sort($dateien); $kopf = null; $n = 0;
        foreach ($dateien as $i => $f) {
            $d = $this->oeffnen(json_decode((string)file_get_contents($f), true), $l, $i + 1, count($dateien));
            $k = array_diff_key($d, ['nr' => 1, 'pins' => 1, 'kuerzel' => 1, 'patienten' => 1]);
            $this->pinwahl = $d['pinwahl'] ?? null; if (isset($d['pins']) && $this->pins()['an']) $this->pinsMerken($d['pins']);
            if (isset($d['kuerzel'])) $this->auswahl->listeMerken($d['kuerzel']);
            if ($kopf !== null && $k !== $kopf) throw new \InvalidArgumentException('Teile');
            $kopf = $k; $n += count($d['patienten']);
            foreach ($d['patienten'] as $p) if (isset($p['chronisch'])) { $this->chronischKommt = true; break; }
            yield $d['patienten'];
        }
        if (isset($kopf['auswahl']) ? $n !== $kopf['auswahl']['alle'] - $kopf['auswahl']['weg'] : $n === 0) throw new \InvalidArgumentException('leer');          // eine leere Lieferung ist nie ein Stand
        return $kopf;
    }

    // ---- Rechnen und übernehmen -------------------------------------------------------------------------------------------------

    /** Alle Teile sind da: rechnen und, wenn erlaubt und unauffällig, gleich übernehmen. */
    private function fertig(array $l, ?\Closure $protokoll): void {
        ignore_user_abort(true); @set_time_limit(600);
        $v = $this->rechnen($l, false, 'offen', false, '');
        $stopp = $this->stopp($l, $v);
        if ($this->nachts() && $stopp === []) {
            $regel = Verzeichnis::regeln();
            $v = $this->uebernehmen($l, $regel['abweichend'] === 'fragen' ? 'offen' : $regel['abweichend'], $regel['fehlende'] === 'entfernen', self::WER);
            if ($protokoll) $protokoll(self::kurz($v));
            return;
        }
        $this->vorlegen($l, $v, $stopp);
        if ($protokoll) $protokoll('wartet auf Bestätigung' . ($this->nachts() ? ': ' . implode(', ', $stopp) : ''));
    }

    private function vorlegen(array $l, array $v, array $stopp): void {
        self::ablegen('vorschau', $this->geheim->encrypt((string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), self::ZWECK));
        $this->setzen('lauf', ['phase' => 'offen', 'stand' => $v['stand'], 'stopp' => $stopp] + $l);
        $this->setzen('fehler', null);
    }

    /** @return array<string,mixed> Zahlen und Beispiele: Verzeichnis::abgleich(), dazu mehr = zusatz(), stand */
    private function rechnen(array $l, bool $anwenden, string $wahl, bool $fehlende, string $wer): array {
        $g = $this->patienten($l);
        try { $v = Verzeichnis::sicherungAbgleich($g, $anwenden, $wahl, $fehlende, $wer); }
        catch (\PDOException $e) { throw str_starts_with((string)$e->getCode(), '23') ? new \InvalidArgumentException('Patient doppelt') : $e; }
        $v['mehr'] = $this->zusatz($l, $anwenden, $wahl, $wer);
        return array_diff_key($v, ['email_spalten' => 1, 'geschlecht_spalte' => 1]) + ['stand' => $g->getReturn()['stand'], 'vertraege' => $g->getReturn()['vertraege'], 'auswahl' => $g->getReturn()['auswahl'] ?? null];
    }

    private function uebernehmen(array $l, string $wahl, bool $fehlende, string $wer): array {
        $wahl_ist = $this->auswahl->kennung();
        if ($wahl_ist !== '') $fehlende = false;          // Wer nur ausgelassen ist, ist nicht gelöscht; unterscheiden lässt es sich hier nicht
        $v = $this->rechnen($l, true, $wahl, $fehlende, $wer);
        if ($d = ($this->daten)(false)) $d->aufraeumen();          // entfernte Patienten und frühere Personen hinter einer Nummer
        $this->auswahl->altMerken($v['alt'] ?? []); unset($v['alt']);
        $offen = $wahl === 'offen' ? $v['abweichend'] + $v['mehr']['offen'] : 0;
        $this->setzen('grund', ['zuordnung' => $l['zuordnung'], 'zeilen' => $v['zeilen'], 'fehlen' => $fehlende ? 0 : $v['fehlen'], 'offen' => $offen] + ($wahl_ist !== '' ? ['wahl' => $wahl_ist, 'alle' => $v['auswahl']['alle']] : []));
        $this->setzen('vertraege', $v['vertraege']);
        $zahlen = ['zeilen' => $v['zeilen'], 'neu' => $v['neu'], 'geaendert' => $v['geaendert'] + $v['ersetzt'] + ($wahl === 'offen' || $wahl === 'hand' ? 0 : $v['abweichend'] - $v['andere_eigen']), 'mehr' => $v['mehr']['zeilen'], 'offen' => $offen, 'fehlen' => $fehlende ? 0 : $v['fehlen'], 'lebt' => $v['mehr']['lebt']] + ($wahl_ist !== '' ? ['alt' => $v['auswahl']['weg']] : []);
        $this->setzen('letzte', array_intersect_key($l, ['lauf' => 1, 'zuordnung' => 1, 'kennung' => 1, 'marke' => 1]) + ['zeit' => time(), 'stand' => $v['stand'], 'zahlen' => $zahlen, 'wer' => $wer]);
        if ($offen > 0) $this->vorlegen($l, $this->rechnen($l, false, 'offen', false, ''), ['rest']);          // nur noch, was von Hand geändert ist
        else { self::leeren(); $this->setzen('lauf', null); $this->setzen('fehler', null); }
        return $v;
    }

    public static function kurz(array $v): string { return $v['neu'] . ' neu, ' . ($v['geaendert'] + $v['ersetzt']) . ' geändert, ' . $v['mehr']['zeilen'] . ' mit anderer Versicherung, Anschrift oder Sterbedatum, ' . $v['fehlen'] . ' fehlen' . (isset($v['auswahl']) ? ', ' . $v['auswahl']['weg'] . ' Altpatienten ausgelassen' : ''); }

    /** Gründe, vor dem Übernehmen zu fragen. @return list<string> aus STOPP */
    private function stopp(array $l, array $v): array {
        $g = $this->wert('grund');
        if ($g === null) return ['erstes'];
        $n = max(1, $v['zeilen']); $m = $v['mehr'];
        $viele = static fn(int $zahl, int $ab, float $anteil): bool => $zahl > max($ab, (int)($n * $anteil));
        $wahl = $this->auswahl->kennung(); $weg = $wahl === '' && Verzeichnis::regeln()['fehlende'] === 'entfernen';
        $anders = ($g['wahl'] ?? '') !== $wahl;          // dann sind andere Zahlen gewollt; gefragt wird trotzdem einmal
        return array_keys(array_filter([
            'wahl' => $anders, 'zuordnung' => $g['zuordnung'] !== $l['zuordnung'],
            'weniger' => !$anders && $viele(max($g['zeilen'] - $v['zeilen'], ($g['alle'] ?? 0) - ($v['auswahl']['alle'] ?? 0)), 20, 0.02), 'fehlende' => !$anders && $viele($v['fehlen'] - ($weg ? 0 : $g['fehlen']), $weg ? 5 : 20, $weg ? 0.002 : 0.01),
            'personen' => $viele($v['andere'] + $v['andere_eigen'], 3, 0.001), 'neu' => !$anders && $viele($v['neu'], 50, 0.03), 'geaendert' => $viele($v['geaendert'] + max(0, $v['abweichend'] + $m['offen'] - $g['offen']) + $m['anschrift'], 50, 0.05),
            'versicherung' => $viele($m['versicherung'], 50, 0.05), 'gestorben' => $viele($m['gestorben'], 10, 0.005),
        ]));
    }

    /**
     * Was nicht in der Liste zum Einlesen steht: Versicherung und HZV-Vertrag, Anschrift, Sterbedatum, Chronisch, Pflegegrad. Nur bei derselben Person; ein fehlendes Feld ändert nichts.
     * @return array{zeilen:int, versicherung:int, hzv_neu:int, hzv_ende:int, vertrag:int, anschrift:int, anschrift_bleibt:int, gestorben:int, lebt:int, offen:int, aktiv:int, bestaetigt:int, vertretung:int, pin_neu:int, pin_weg:int, liste:list<array>, lebende:list<array>}
     */
    private function zusatz(array $l, bool $anwenden, string $wahl, string $wer): array {
        $o = ['zeilen' => 0, 'versicherung' => 0, 'hzv_neu' => 0, 'hzv_ende' => 0, 'vertrag' => 0, 'anschrift' => 0, 'anschrift_bleibt' => 0, 'gestorben' => 0, 'lebt' => 0, 'offen' => 0, 'aktiv' => 0, 'bestaetigt' => 0, 'vertretung' => 0, 'pin_neu' => 0, 'pin_weg' => 0, 'liste' => [], 'lebende' => []];
        $wahl_pins = ($p = $this->pins())['an'] ? $p['wahl'] : null;
        $besuch = ($this->daten)($anwenden);
        $chronisch = $this->chronischKommt; $jetzt = time(); $kontakt = Verzeichnis::regeln()['kontakt'];
        foreach ($this->patienten($l) as $patienten) {
            $da = Verzeichnis::zuNummern(array_column($patienten, 'nr'));
            $angaben = $besuch ? $besuch->viele(array_column($da, 'rid')) : [];
            $setzen = $gesund = [];
            foreach ($patienten as $p) {
                foreach (($t = self::teilnahme($p)) ? [$t['stand']] : [] as $s) if (isset($o[$s])) $o[$s]++;
                $e = $da[$p['nr']] ?? null;
                if ($e === null || Verzeichnis::anderePerson($e, ['vorname' => $p['vorname'] ?? '', 'nachname' => trim(($p['vorsatz'] ?? '') . ' ' . $p['nachname']), 'geburt' => $p['geburt'] ?? ''])) continue;
                $rid = (int)$e['rid']; $a = $angaben[$rid] ?? Besuchsdaten::leer(); $h = Verzeichnis::herkunft($e); $vorher = $h;
                $werte = $was = $neu = [];
                // Versicherung und Vertrag gehören zusammen: eine Frage je Patient
                [$ziel, $code] = self::ziel($p, $t, $e, $a);
                $eigen = static fn(string $feld): bool => is_string($h[$feld][0] ?? null) && $h[$feld][0] !== 't2med';
                $streit = ($ziel !== null && $e['versicherung'] !== '' && $ziel !== $e['versicherung'] && $eigen('versicherung')) || ($ziel === 'hzv' && $code !== '' && $a['hzv'] !== '' && $code !== $a['hzv'] && $a['hzv_quelle'] !== 't2med');
                $key = $ziel . '|' . $code;
                $lassen = $streit && in_array($wahl, ['offen', 'hand'], true);
                if ($streit && ($h['vers_t2'][0] ?? '') === $key && $lassen) $streit = false;          // schon einmal entschieden
                elseif ($streit && $wahl === 'offen') $this->frage($o, $e, 'Versicherung', self::vers($e['versicherung'], $a['hzv']), self::vers((string)$ziel, $code));
                elseif ($streit && $wahl === 'hand') $h['vers_t2'] = [$key, $jetzt];
                if (!$lassen) {
                    if ($ziel !== null && $ziel !== $e['versicherung']) {
                        $werte['versicherung'] = $ziel; $h['versicherung'] = ['t2med', $jetzt]; unset($h['vers_t2']); $was[] = 'Versicherung'; $o['versicherung']++;
                        if ($ziel === 'hzv') $o['hzv_neu']++; elseif ($e['versicherung'] === 'hzv') $o['hzv_ende']++;
                    } elseif ($ziel === 'hzv' && $code !== '' && $a['hzv'] !== '' && $code !== $a['hzv']) { $o['vertrag']++; $o['versicherung']++; $was[] = 'HZV-Vertrag'; }
                    if (isset($p['hzv'])) $neu = self::vertrag($t, $ziel, $code, $a);
                    elseif ($ziel === 'privat') $neu = self::vertrag(null, $ziel, '', $a);
                }
                if (isset($p['anschrift']) && ($adr = Verzeichnis::anschriftAus($p['anschrift'])) !== '' && preg_replace('/\s+/u', ' ', $adr) !== preg_replace('/\s+/u', ' ', $e['anschrift'])) {
                    if ($e['anschrift'] !== '' && ($h['anschrift'][0] ?? '') !== 't2med' && $kontakt === 'eigen') $o['anschrift_bleibt']++;
                    else { $werte['anschrift'] = $adr; $h['anschrift'] = ['t2med', $jetzt]; $was[] = 'Anschrift'; $o['anschrift']++; }
                }
                $tot = $p['gestorben'] ?? '';
                if ($tot !== '' && $tot !== $e['gestorben']) {
                    if ($eigen('gestorben') && in_array($wahl, ['offen', 'hand'], true)) {
                        if ($wahl === 'hand') $h['tot_t2'] = [$tot, $jetzt];
                        elseif (($h['tot_t2'][0] ?? '') !== $tot) $this->frage($o, $e, 'Sterbedatum', $e['gestorben'] === '' ? 'keines' : self::tag($e['gestorben']), self::tag($tot));
                    } else { $werte['gestorben'] = $tot; $h['gestorben'] = ['t2med', $jetzt]; unset($h['tot_t2']); $was[] = 'Sterbedatum'; $o['gestorben']++; }
                } elseif ($tot === '' && $e['gestorben'] !== '' && ($h['gestorben'][0] ?? '') === 't2med') {          // dort berichtigt? Das entscheidet ein Mensch am Patienten
                    $o['lebt']++; if (count($o['lebende']) < self::BEISPIELE) $o['lebende'][] = ['nummer' => $p['nr'], 'rid' => $rid, 'name' => Verzeichnis::name($e)];
                }
                // Nur wenn nach genau den jetzt gewählten Pins gefragt war; sonst bleibt das Kennzeichen, wie es ist
                if ($wahl_pins !== null && $this->pinwahl === $wahl_pins && ($kz = Verzeichnis::wegMit((string)$e['weg'], null, isset($p['pin']))) !== $e['weg']) {
                    $werte['weg'] = $kz; $was[] = isset($p['pin']) ? 'Pin „nicht mehr bei uns“' : 'Ende des Pins „nicht mehr bei uns“'; $o[isset($p['pin']) ? 'pin_neu' : 'pin_weg']++;
                }
                if (isset($p['chronisch']) !== ($a['chronisch'] === 1) && (isset($p['chronisch']) || $chronisch)) $neu['chronisch'] = isset($p['chronisch']) ? 1 : 0;
                if (isset($p['pflegegrad']) && $a['pflegegrad'] === -1) $neu['pflegegrad'] = 1;
                if ($werte) $o['zeilen']++;
                if (!$anwenden) continue;
                if ($werte || $h !== $vorher) $setzen[] = ['rid' => $rid, 'werte' => $werte, 'herkunft' => $h, 'was' => $was];
                elseif ($was) $setzen[] = ['rid' => $rid, 'werte' => [], 'herkunft' => $h, 'was' => $was];
                if ($neu) $gesund[$rid] = $neu;
            }
            if ($anwenden) { Verzeichnis::sicherungSetzen($setzen, $wer); $besuch->ausSicherung($gesund, self::WER); }
        }
        return $o;
    }

    private function frage(array &$o, array $e, string $was, string $hier, string $dort): void {
        $o['offen']++;
        if (count($o['liste']) < self::BEISPIELE) $o['liste'][] = ['nummer' => $e['nummer'], 'name' => Verzeichnis::name($e), 'was' => $was, 'hier' => $hier, 't2med' => $dort];
    }

    private static function tag(string $iso): string { return $iso === '' ? '' : Zeiten::lang($iso); }
    private static function vers(string $v, string $code): string { return (Verzeichnis::VERSICHERUNG[$v] ?? '') . ($v === 'hzv' && $code !== '' ? ' ' . Besuchsdaten::HZV[$code] : ''); }

    /** Die eine Teilnahme, die zählt: aktiv vor bestaetigt vor vertretung vor nicht, dann das jüngste Quartal. null = kein Vertrag oder nicht geliefert. */
    private static function teilnahme(array $p): ?array {
        $rang = ['aktiv' => 0, 'bestaetigt' => 1, 'vertretung' => 2, 'nicht' => 3]; $l = $p['hzv'] ?? [];
        usort($l, static fn(array $x, array $y): int => $rang[$x['stand']] <=> $rang[$y['stand']] ?: $y['quartal'] <=> $x['quartal']);
        return $l[0] ?? null;
    }

    /** Was gelten soll: [Versicherung oder null = nichts ändern, Code des Vertrags]. Eine Vertretung ist keine eigene Teilnahme; ist sie hier schon als HZV ohne Betreuarzt eingetragen, passt das. */
    private static function ziel(array $p, ?array $t, array $e, array $a): array {
        $sonst = $p['versicherung'] ?? null;
        if (!isset($p['hzv'])) return [$sonst === 'privat' || $e['versicherung'] !== 'hzv' ? $sonst : null, ''];          // beantragt oder nicht zu deuten: die HZV bleibt, wie sie ist
        if ($t !== null && in_array($t['stand'], ['aktiv', 'bestaetigt'], true)) return ['hzv', Besuchsdaten::vertragVon($t['v'])];
        if ($t !== null && $t['stand'] === 'vertretung') return [$e['versicherung'] === 'hzv' && $a['betreuarzt'] === 0 ? null : 'gesetzlich', ''];
        return [$sonst ?? ($e['versicherung'] === 'hzv' ? 'gesetzlich' : null), ''];
    }

    /** Geänderte Angaben zum Vertrag. */
    private static function vertrag(?array $t, ?string $ziel, string $code, array $a): array {
        $gilt = $t !== null && $t['stand'] !== 'nicht' ? $t : null;
        $neu = ['hzv_stand' => $gilt['stand'] ?? '', 'hzv_quartal' => $gilt['quartal'] ?? '', 'hzv_name' => $gilt['v'] ?? '', 'hzv' => $a['hzv'], 'hzv_quelle' => $a['hzv_quelle']];
        if ($ziel === 'hzv') { if ($code !== '') $neu = ['hzv' => $code, 'hzv_quelle' => 't2med'] + $neu; elseif ($a['hzv_quelle'] === 't2med') $neu = ['hzv' => '', 'hzv_quelle' => ''] + $neu; }
        elseif ($ziel !== null) $neu = ['hzv' => '', 'hzv_quelle' => ''] + $neu;          // beendet
        return array_diff_assoc($neu, array_intersect_key($a, $neu));
    }

    // ---- Seite ----------------------------------------------------------------------------------------------------------------

    /** Liegen gebliebene Lieferung löschen. */
    private function veraltet(): void {
        $l = $this->wert('lauf');
        if ($l !== null && $l['zeit'] < time() - self::FRIST_TAGE * 86400) $this->sperre(function (): void { self::leeren(); $this->setzen('lauf', null); });
    }

    /** @return array{lauf:?array, letzte:?array, fehler:?array, nachts:bool, bestaetigt:bool} */
    public function stand(): array { return ['lauf' => $this->wert('lauf'), 'letzte' => $this->wert('letzte'), 'fehler' => $this->wert('fehler'), 'nachts' => $this->nachts(), 'bestaetigt' => $this->wert('grund') !== null]; }

    /** Für Praxis → Patienten: '' = aus, 'an' = mit Bestätigung, 'nachts' = von selbst */
    public static function weg(Database $db): string { return !(new SicherungsWeg($db, 'verzeichnis'))->conf()['an'] ? '' : (json_decode((string)$db->setting(self::KEY . 'nacht'), true) !== null ? 'nachts' : 'an'); }

    /** Wartet etwas auf eine Entscheidung? */
    public static function wartet(Database $db): bool { $l = json_decode((string)$db->setting(self::KEY . 'lauf'), true); return is_array($l) && ($l['phase'] ?? '') === 'offen'; }

    /** Vorschau der wartenden Lieferung oder null. */
    public function vorschau(): ?array {
        $this->veraltet();
        if (($this->wert('lauf')['phase'] ?? '') !== 'offen') return null;
        try { $v = json_decode($this->geheim->decrypt((string)@file_get_contents(self::ordner() . '/vorschau'), self::ZWECK), true); } catch (\Throwable) { return null; }
        return is_array($v) ? $v : null;
    }

    /** Knopf „Übernehmen“: rechnet neu, damit zählt, was jetzt im Verzeichnis steht. */
    public function anwenden(string $lauf, string $wahl, bool $fehlende, string $wer): array {
        @set_time_limit(600);
        return $this->sperre(function () use ($lauf, $wahl, $fehlende, $wer): array {
            $l = $this->wert('lauf');
            if ($l === null || $l['phase'] !== 'offen' || !hash_equals($l['lauf'], $lauf)) throw new \InvalidArgumentException('Inzwischen gibt es einen neueren Stand. Bitte noch einmal ansehen.');
            if (!in_array($wahl, ['offen', 't2med', 'hand', 'beide'], true)) throw new \InvalidArgumentException('Bitte wählen, was mit den abweichenden Einträgen geschehen soll.');
            try { return $this->uebernehmen(array_diff_key($l, ['stopp' => 1, 'stand' => 1]), $wahl, $fehlende, $wer); }
            catch (\InvalidArgumentException $e) { $this->ablehnen($l); throw new \InvalidArgumentException(self::GRUENDE['format']); }
        });
    }

    /** Diese Lieferung nicht übernehmen; die nächste Sicherung kommt wieder. */
    public function verwerfen(): void {
        $this->sperre(function (): void {
            $l = $this->wert('lauf');
            self::leeren(); $this->setzen('lauf', null);
            if ($l !== null && $l['phase'] === 'offen') $this->setzen('letzte', array_intersect_key($l, ['lauf' => 1, 'zuordnung' => 1, 'kennung' => 1, 'marke' => 1]) + ['zeit' => time(), 'stand' => $l['stand'] ?? '', 'verworfen' => true] + (array)$this->wert('letzte'));
        });
    }
}
