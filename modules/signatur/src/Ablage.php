<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Unterschriebenes PDF in die T2med-Akte (läuft im Hintergrund, angestoßen vom Pad-Dienst, als ph-signatur):
 *  - Vorgang aus der Kasse (quelle „kasse“): PDF über den gemeinsamen Austauschordner an die Kasse; die Kasse hält den T2med-Zugang
 *    dieses Patienten und schreibt es in die Akte (Entscheidung des Nutzers). Ihre Antwort steht in von-kasse/<vorgang>.json.
 *  - sonst schreibt die Signatur selbst, über die gemeinsame Kette der Basis: Aufruf aus T2med (höchstens 4 Stunden), Device Flow, GDT.
 *  - sonst: kein Weg in die Akte („manuell“), das PDF bleibt in der Signatur abrufbar.
 * Spalte vorgaenge.ablage: '' = offen, an_kasse, erledigt, fehler, manuell, hand (Person hat das PDF selbst in T2med abgelegt), unklar (Ausgang offen: eine Person sieht nach).
 * Vor jedem Schreiben hält die Spalte „marke“ fest, welcher Teil gerade hinausgeht (\PraxisherzMarke): Bricht der Dienst ab oder antwortet T2med nicht, schreibt niemand von
 * selbst noch einmal, und was sicher steht, geht nie ein zweites Mal hinaus.
 */
class Ablage {
    /** Austauschordner mit der Kasse (Basis: /var/spool/praxisherz/austausch/<a>_<b>, IDs sortiert). */
    public static string $austausch = '/var/spool/praxisherz/austausch/kasse_signatur';

    public const STATI = ['an_kasse' => 'An die Kasse übergeben – wird in T2med abgelegt …', 'erledigt' => 'In T2med abgelegt',
        'fehler' => 'Ablage in T2med fehlgeschlagen', 'manuell' => 'Nicht von selbst in T2med abgelegt',
        'unklar' => 'Ablage in T2med ungeklärt. ' . \PraxisherzMarke::HINWEIS,
        'personal' => 'In der Akte im Modul Personal abgelegt', 'hand' => 'Von Hand in T2med abgelegt'];
    /** Dauert die Ablage länger als so viele Sekunden, läuft sie nicht mehr normal (sonst sind es wenige Sekunden). */
    public const FRIST = 3600;

    /**
     * Ein Durchlauf: Antworten der Kasse übernehmen, dann offene unterschriebene Vorgänge ablegen.
     * @param callable():Fhir $fhir liefert den T2med-Zugang (erst bei Bedarf)
     * @param (callable():?array)|null $zugang nur Tests: Ersatz für PraxisherzModul::t2medZugang (Device Flow)
     * @return list<string> Protokollzeilen (ohne Patientendaten)
     */
    public static function lauf(callable $fhir, ?int $jetzt = null, ?callable $zugang = null, ?\PraxisherzModul $k = null): array {
        $jetzt ??= time();
        // Immer nur ein Lauf: Was in der Marke noch als „wird geschrieben“ steht, stammt damit sicher von einem abgebrochenen.
        $sperre = @fopen(Speicher::$data . '/ablage.lock', 'c');
        if ($sperre === false || !flock($sperre, LOCK_EX | LOCK_NB)) return [];
        try { return self::durchgehen($fhir, $jetzt, $zugang, $k); } finally { flock($sperre, LOCK_UN); fclose($sperre); }
    }

    private static function durchgehen(callable $fhir, int $jetzt, ?callable $zugang, ?\PraxisherzModul $k): array {
        $log = [];
        foreach (self::antworten() as [$vid, $ok, $meldung, $marke, $datei]) {
            $v = Seite::vorgang($vid);
            if (!$v || $v['quelle'] !== 'kasse' || $v['status'] !== 'unterschrieben') { @unlink($datei); continue; }
            // Hat die Kasse schon abgelegt, gilt das auch, wenn inzwischen jemand „Erneut ablegen“ oder „von Hand“ gewählt hat (sonst stünde das PDF doppelt in der Akte).
            // Aus demselben Grund gilt von einem überholten Fehler noch, was in der Akte steht oder offen ist.
            $alt = $v['ablage'] !== 'an_kasse' && !$ok;
            if (!$alt || $marke !== '') Speicher::pdo()->prepare('UPDATE vorgaenge SET marke = ? WHERE id = ?')->execute([$ok ? '' : $marke, $vid]);
            if ($alt) { @unlink($datei); continue; }
            if ($ok) self::setzen($vid, 'uebertragen', 'erledigt', $meldung !== '' ? 'Kasse: ' . $meldung : '');
            elseif ((new \PraxisherzMarke($marke))->unklar()) self::setzen($vid, 'unterschrieben', 'unklar', 'Kasse: ' . $meldung);
            else self::setzen($vid, $v['status'], 'fehler', 'Kasse: ' . $meldung);
            @unlink($datei);      // erst jetzt: Bricht der Lauf vorher ab, liest der nächste die Antwort noch einmal
            $log[] = "Vorgang $vid: Antwort der Kasse " . ($ok ? 'abgelegt' : 'Fehler');
        }
        array_push($log, ...Daten::einsammeln($k ?? sg_modul(), $jetzt));
        $st = Speicher::pdo()->query("SELECT * FROM vorgaenge WHERE status='unterschrieben' AND ablage='' ORDER BY id LIMIT 20");
        foreach ($st->fetchAll() as $v) {
            $vid = (int)$v['id'];
            $pdf = Seite::pdfPfad($vid);
            if ($pdf === null) continue; // PDF entsteht noch (Pad-Dienst)
            if (self::marke($v)->unklar()) { self::setzen($vid, 'unterschrieben', 'unklar', 'Das Ablegen wurde unterbrochen.'); $log[] = "Vorgang $vid: Ausgang der Ablage offen, bitte in T2med nachsehen"; continue; }
            if ($v['quelle'] === 'personal') {
                // Erklärung des Teams oder eines Praktikanten: nur an das Modul Personal, nie nach T2med, keine Einwilligung des Patienten.
                try {
                    if (Personalauftrag::abgeben($v, (string)file_get_contents($pdf), $jetzt)) { self::setzen($vid, 'uebertragen', 'personal', ''); $log[] = "Vorgang $vid: an Personal übergeben"; }
                    else self::setzen($vid, 'unterschrieben', 'fehler', 'Das Modul Personal ist nicht erreichbar (Austauschordner fehlt). Das PDF liegt in der Signatur.');
                } catch (\Throwable $e) { self::setzen($vid, 'unterschrieben', 'fehler', mb_substr($e->getMessage(), 0, 300)); }
                continue;
            }
            // „Daten prüfen“ hat seine Antworten schon selbst gemeldet, „Auskunft an Angehörige“ gehört nur dem Verzeichnis
            $eigen = !in_array($v['quelle'], [Daten::ART, Auskunftsauftrag::QUELLE], true);
            if ($eigen) Seite::einwilligungMerken($v, $jetzt);
            if ($eigen && Rechnungsversand::melden($v)) $log[] = "Vorgang $vid: Rechnungsversand an die Kasse gemeldet";
            if ($eigen && Vertrag::melden($v)) $log[] = "Vorgang $vid: unterschriebenen Vertrag an die Kasse gemeldet";
            if ($eigen && Zentral::melden($v)) $log[] = "Vorgang $vid: Wünsche und Einwilligung an das Verzeichnis gemeldet";
            try {
                if ($v['quelle'] === Auskunftsauftrag::QUELLE) {
                    if (!Auskunftsauftrag::abgeben($v, $pdf)) throw new \RuntimeException('Das Verzeichnis der Basis ist nicht erreichbar. Das PDF liegt in der Signatur.');
                    $log[] = "Vorgang $vid: PDF zur Auskunft ans Verzeichnis gemeldet";
                }
                if ($v['quelle'] === 'kasse') {
                    if (!self::anKasse($v, (string)file_get_contents($pdf), $jetzt)) { self::setzen($vid, 'unterschrieben', 'manuell', 'Die Kasse ist nicht erreichbar (Austauschordner fehlt). Das PDF liegt in der Signatur.'); continue; }
                    self::setzen($vid, 'unterschrieben', 'an_kasse', '');
                    $log[] = "Vorgang $vid: an die Kasse übergeben";
                } elseif ($v['kontext'] !== '' || (string)($v['nummer'] ?? '') !== '') {
                    $log[] = "Vorgang $vid: " . self::inDieAkte($v, (string)file_get_contents($pdf), $fhir, $zugang, $k ?? sg_modul(), $jetzt);
                } else {
                    self::setzen($vid, 'unterschrieben', 'manuell', '');
                }
            } catch (\Throwable $e) {
                $m = self::marke(Seite::vorgang($vid) ?? $v);
                $da = $m->stehende() ? 'In T2med steht schon: ' . implode(', ', $m->stehende()) . '. ' : '';
                self::setzen($vid, 'unterschrieben', $m->unklar() ? 'unklar' : 'fehler', $da . mb_substr($e->getMessage(), 0, 300));
                $log[] = "Vorgang $vid: " . ($m->unklar() ? 'Ausgang der Ablage offen, bitte in T2med nachsehen' : 'Ablage fehlgeschlagen');
            }
        }
        return $log;
    }

    /**
     * PDF, Akteneintrag und vorgemerkte Kontaktdaten in die Akte – über die gemeinsame Kette der Basis (PraxisherzRueckweg): Aufruf aus T2med
     * (4 Stunden), sonst Device Flow, sonst GDT mit der Patientennummer aus dem Aufruf bzw. Verzeichnis. Liefert die Protokollzeile (ohne Patientendaten).
     */
    private static function inDieAkte(array $v, string $pdf, callable $fhir, ?callable $zugang, \PraxisherzModul $k, int $jetzt): string {
        $vid = (int)$v['id'];
        $kontext = (string)$v['kontext'];
        $gdt = \PraxisherzGdt::istKontext($kontext);
        $token = $kontext !== '' && !$gdt ? Speicher::tokenHolen($kontext, $jetzt) : null;
        $zeit = (int)$v['unterschrieben'] ?: $jetzt;
        $titel = (string)$v['titel'];
        [$kuerzel, $akte] = self::eintrag($v);
        $marke = self::marke($v);
        $teile = [['name' => 'Dokument', 'haupt' => true, 'gdt' => ['pdf' => $pdf],
            'fhir' => static fn(Fhir $f, string $x, string $t) => $f->dokumentAblegen($x, $t, $pdf, $titel, $zeit)]];
        if ($akte !== '') $teile[] = ['name' => 'Akteneintrag', 'gdt' => ['text' => $akte], 'fhir' => static fn(Fhir $f, string $x, string $t) => $f->eintragAblegen($x, $t, $kuerzel, $akte, $zeit)];
        // Kontaktdaten gleich mit übernehmen, wenn beim Anlegen angehakt (Wunsch des Nutzers 11.12.2026: ohne Extra-Knopf). Nur einmal von selbst;
        // scheitert es, bleibt der Knopf in der Vorgangsliste mit der Meldung.
        if (($v['kontakt_status'] ?? '') === 'offen') $teile[] = ['name' => 'Telefon und E-Mail', 'gdt' => null, 'zusatz' => true, 'ohne_marke' => true,
            'fhir' => static function (Fhir $f, string $x, string $t) use ($vid, $jetzt): void {
                try { Seite::kontaktUebernehmen($vid, $f, $jetzt, $t, true); } catch (\InvalidArgumentException) { /* Grund steht in kontakt_meldung */ }
            }];
        $a = ['kontext' => $kontext, 'token' => (string)$token, 'bis' => $token !== null ? Speicher::tokenBis($kontext) : null, 'daten' => Speicher::$data,
            'patient' => self::patientFuerT2med($v), 'aktion' => 'signatur', 'titel' => $titel, 'platz' => static fn(): string => (string)($v['platz'] ?? '') ?: throw new \RuntimeException('Per GDT geht es nicht: Der PC dieses Vorgangs ist nicht bekannt. Bitte an dem PC, an dem Sie arbeiten, in der Signatur erneut ablegen.'), 'fhir' => \Closure::fromCallable($fhir),
            'teile' => $teile, 'marke' => $marke, 'jetzt' => $jetzt, 'abgelaufen' => 'T2med-Zugang abgelaufen (höchstens 4 Stunden nach dem Aufruf). Bitte die Akte frisch aus T2med öffnen und „Erneut ablegen“ wählen.'];
        if ($zugang !== null) $a['zugang'] = \Closure::fromCallable($zugang);
        $moeglich = $kontext !== '' || \PraxisherzRueckweg::moeglich($k, $a) !== [];
        if (!$moeglich && !array_filter($teile, static fn($t) => empty($t['ohne_marke']) && !$marke->steht($t['name']))) {
            // Steht schon alles dort (Antwort „Ja“), fehlen höchstens noch die Kontaktdaten
            if (count($teile) > (int)($akte !== '') + 1) Seite::kontaktOffen($vid, 'Bitte in T2med von Hand ändern.');
            self::setzen($vid, 'uebertragen', 'erledigt', '');
            return 'steht in T2med';
        }
        if (!$moeglich) { self::setzen($vid, 'unterschrieben', 'manuell', ''); return 'kein Weg in die Akte'; }
        $r = \PraxisherzRueckweg::ablegen($k, $a);
        if ($r['weg'] === 'geraet') Speicher::pdo()->prepare('UPDATE vorgaenge SET kontext = ? WHERE id = ?')->execute([$r['kontext'], $vid]);
        if (in_array('Telefon und E-Mail', $r['nicht'], true))
            Seite::kontaktOffen($vid, 'per GDT nicht möglich, bitte in T2med von Hand ändern.');
        self::setzen($vid, 'uebertragen', 'erledigt', $r['text']);
        return 'in T2med abgelegt (' . $r['satz'] . ')';
    }

    /** Angaben für PraxisherzFhir::kontextOhneAkte: T2med-ID (falls bekannt), Patientennummer, Namensteile, Geburtsdatum als JJJJ-MM-TT. */
    public static function patientFuerT2med(array $v): array {
        $geb = (string)($v['geburtsdatum'] ?? '');
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/D', $geb, $m)) $geb = $m[3] . '-' . $m[2] . '-' . $m[1];
        return ['pid' => (string)($v['patient_id'] ?? ''), 'nummer' => (string)($v['nummer'] ?? ''), 'nachname' => (string)($v['nachname'] ?? ''),
            'vorname' => (string)($v['vorname'] ?? ''), 'geburtsdatum' => $geb];
    }

    /** @return array{string,string} Kürzel und Text des Akteneintrags (leer = kein Eintrag; Kürzel ohne Angabe „SIGN“). */
    public static function eintrag(array $v): array {
        $akte = trim((string)($v['akte'] ?? ''));
        if ($akte === '') return ['', ''];
        $kuerzel = (string)($v['kuerzel'] ?? '');
        return [$kuerzel !== '' ? $kuerzel : 'SIGN', mb_substr((string)$v['titel'] . ":\n" . $akte, 0, 4000)];
    }

    /** Was von diesem Vorgang sicher in der Akte steht und was offen ist; gespeichert wird nur, wenn niemand anders dazwischenkam. */
    public static function marke(array $v): \PraxisherzMarke {
        $id = (int)$v['id'];
        return new \PraxisherzMarke((string)($v['marke'] ?? ''), static function (string $neu, string $alt) use ($id): bool {
            $s = Speicher::pdo()->prepare('UPDATE vorgaenge SET marke = ? WHERE id = ? AND marke = ?');
            $s->execute([$neu, $id, $alt]);
            return $s->rowCount() === 1;
        });
    }

    /** Jemand hat in T2med nachgesehen: Steht es dort, bleibt es dabei; sonst geht genau dieser Teil noch einmal hinaus. Danach folgt, was noch fehlt. */
    public static function nachgesehen(int $id, bool $steht, string $kennung, string $platz = ''): void {
        $v = Seite::vorgang($id);
        if (!$v || $v['status'] !== 'unterschrieben' || $v['ablage'] !== 'unklar') throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        self::marke($v)->beantworten($steht, $kennung, time() + \PraxisherzMarke::FRIST);
        if (preg_match('/^[0-9a-f]{16}$/D', $platz)) Speicher::pdo()->prepare('UPDATE vorgaenge SET platz = ? WHERE id = ?')->execute([$platz, $id]);
        self::setzen($id, 'unterschrieben', '', '');
        Speicher::pdo()->prepare('UPDATE vorgaenge SET ablage_seit = ? WHERE id = ?')->execute([time(), $id]);
    }

    /** Nach einem Fehler erneut versuchen (Knopf in der Liste). $platz = PC dieses Browsers: dorthin geht das Ergebnis, falls es per GDT zurück muss. */
    public static function erneut(int $id, string $platz = ''): void {
        $v = Seite::vorgang($id);
        if (!$v || $v['status'] !== 'unterschrieben' || !(in_array($v['ablage'], ['fehler', 'manuell', 'hand'], true) || self::haengt($v))) throw new \InvalidArgumentException('Dieser Vorgang kann nicht erneut abgelegt werden.');
        self::markeDerKasse($v);
        if (preg_match('/^[0-9a-f]{16}$/D', $platz)) Speicher::pdo()->prepare('UPDATE vorgaenge SET platz = ? WHERE id = ?')->execute([$platz, $id]);
        self::setzen($id, 'unterschrieben', '', '');
        Speicher::pdo()->prepare('UPDATE vorgaenge SET ablage_seit = ? WHERE id = ?')->execute([time(), $id]);   // die Frist (FRIST) beginnt neu, solange läuft die Ablage normal
    }

    /** An die Kasse übergeben, aber seit über einer Stunde ohne Antwort: Der Auftrag lässt sich erneut stellen (er überschreibt den alten, nichts doppelt). */
    public static function haengt(array $v, ?int $jetzt = null): bool {
        return $v['status'] === 'unterschrieben' && $v['ablage'] === 'an_kasse' && max((int)$v['unterschrieben'], (int)($v['ablage_seit'] ?? 0)) < ($jetzt ?? time()) - self::FRIST;
    }

    /** Das PDF hat jemand selbst in T2med abgelegt: nicht mehr melden, nichts mehr von selbst ablegen. */
    public static function vonHand(int $id): void {
        $v = Seite::vorgang($id);
        if (!$v || $v['status'] !== 'unterschrieben' || $v['quelle'] === 'personal' || !(in_array($v['ablage'], ['fehler', 'manuell'], true) || self::haengt($v))) throw new \InvalidArgumentException('Dieser Vorgang lässt sich nicht als „von Hand abgelegt“ vermerken.');
        // Liegt der Auftrag noch bei der Kasse, zurücknehmen: Sonst legt sie das PDF später ein zweites Mal ab.
        self::markeDerKasse($v);
        if ($v['ablage'] === 'an_kasse') foreach (['json', 'pdf', 'marke'] as $e) @unlink(self::$austausch . "/an-kasse/$id.$e");
        self::setzen($id, 'unterschrieben', 'hand', '');
    }

    /**
     * Unterschriebene Dokumente, die nicht in der Akte angekommen sind (Kennungen, älteste zuerst): Ablage fehlgeschlagen, kein Weg in die Akte oder seit über
     * einer Stunde ohne Ergebnis. Nicht dabei: was gerade abgelegt wird, von Hand abgelegt oder archiviert ist. Eine Stelle für Hinweis und Liste.
     * @return list<int>
     */
    public static function fehlt(?int $jetzt = null): array {
        $st = Speicher::pdo()->prepare("SELECT id FROM vorgaenge WHERE status = 'unterschrieben' AND archiviert = 0 AND (ablage IN ('fehler', 'unklar')
            OR (max(unterschrieben, ablage_seit) >= CAST(:ab AS INTEGER) AND (ablage = 'manuell' OR (ablage IN ('', 'an_kasse') AND max(unterschrieben, ablage_seit) < CAST(:grenze AS INTEGER))))) ORDER BY id");
        $st->execute(['ab' => (int)Seite::einstellung('akte_hinweis_ab', '0'), 'grenze' => ($jetzt ?? time()) - self::FRIST]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Gibt es etwas zu tun? (Pad-Dienst ruft den Lauf nur dann auf.) */
    public static function offen(): bool {
        return (int)Speicher::pdo()->query("SELECT COUNT(*) FROM vorgaenge WHERE status='unterschrieben' AND ablage IN ('','an_kasse')")->fetchColumn() > 0;
    }

    /** Die Kasse kam nicht mehr zu ihrer Antwort: Was sie schon geschrieben oder angefangen hat, nennt ihre Marke – sonst ginge es ein zweites Mal hinaus. */
    private static function markeDerKasse(array $v): void {
        $marke = self::$austausch . '/an-kasse/' . (int)$v['id'] . '.marke';
        if ($v['ablage'] === 'an_kasse' && !is_link($marke) && is_file($marke) && filesize($marke) <= 4096)
            Speicher::pdo()->prepare('UPDATE vorgaenge SET marke = ? WHERE id = ?')->execute([(string)file_get_contents($marke), (int)$v['id']]);
    }

    private static function setzen(int $id, string $status, string $ablage, string $meldung): void {
        Speicher::pdo()->prepare('UPDATE vorgaenge SET status=?, ablage=?, meldung=?' . ($ablage === 'erledigt' ? ", marke=''" : '') . ' WHERE id=?')->execute([$status, $ablage, $meldung, $id]);
    }

    /** PDF und Auftrag in an-kasse/ (die JSON-Datei zuletzt: Sie ist das Zeichen für die Kasse). */
    private static function anKasse(array $v, string $pdf, int $jetzt): bool {
        $ordner = self::$austausch . '/an-kasse';
        if (!is_dir(self::$austausch)) return false;
        if (!is_dir($ordner) && !@mkdir($ordner, 0770)) return false;
        @chmod($ordner, 0770);
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', (string)$v['quelle_ref'])) throw new \RuntimeException('Der Vorgang hat keinen gültigen Verweis auf die Kasse.');
        $vid = (int)$v['id'];
        @unlink("$ordner/$vid.marke");       // Stand eines früheren Auftrags; was schon in der Akte steht, nennt dieser selbst
        self::schreiben("$ordner/$vid.pdf", $pdf);
        self::schreiben("$ordner/$vid.json", json_encode(['vorgang' => $vid, 'ref' => (string)$v['quelle_ref'], 'titel' => (string)$v['titel'],
            'zeit' => (int)$v['unterschrieben'] ?: $jetzt, 'erstellt' => $jetzt] + (($e = self::eintrag($v))[1] !== '' ? ['kuerzel' => $e[0], 'akte' => $e[1]] : [])
            + ((string)($v['marke'] ?? '') !== '' ? ['marke' => (string)$v['marke']] : [])       // was schon in der Akte steht, schreibt die Kasse nicht noch einmal
            // Leistungen, für die das Dokument gilt; ohne Angabe (ältere Vorgänge) nimmt die Kasse wie früher alle.
            + (is_array($deckt = json_decode((string)($v['deckt'] ?? ''), true)) ? ['deckt' => $deckt] : []),
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return true;
    }

    private static function schreiben(string $ziel, string $inhalt): void {
        $tmp = dirname($ziel) . '/.' . basename($ziel) . '.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }
        chmod($tmp, 0660); // Die Kasse muss lesen und löschen dürfen (ACL des Austauschordners).
        if (!rename($tmp, $ziel)) { @unlink($tmp); throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }
    }

    /** @return list<array{int,bool,string,string,string}> Antworten der Kasse, zuletzt die Datei (löscht, wer sie verarbeitet hat). */
    private static function antworten(): array {
        $out = [];
        foreach (glob(self::$austausch . '/von-kasse/*.json') ?: [] as $datei) {
            if (is_link($datei) || !preg_match('#/([1-9][0-9]{0,9})\.json$#D', $datei, $m) || filesize($datei) > 8192) { @unlink($datei); continue; }
            $d = json_decode((string)file_get_contents($datei), true);
            if (!is_array($d) || (int)($d['vorgang'] ?? 0) !== (int)$m[1]) { @unlink($datei); continue; }
            $meldung = mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)($d['meldung'] ?? '')) ?? ''), 0, 250);
            $ok = ($d['ok'] ?? false) === true;
            $out[] = [(int)$m[1], $ok, $meldung !== '' || $ok ? $meldung : 'unbekannter Fehler', is_string($d['marke'] ?? null) ? $d['marke'] : '', $datei];
        }
        return $out;
    }
}
