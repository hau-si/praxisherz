<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * „Daten prüfen“ am Unterschriftenpad (Knopf in der Patientenkarte, Wortlaut und Regeln in \PraxisherzDaten der Basis): eine Seite mit Handynummer,
 * E-Mail, bei Privatpatienten dem Weg der Rechnungen und den noch offenen Fragen. Der Vorgang hat die Art „daten“ und keine Vorlage; den Ablauf am Pad
 * macht padauftrag.py (_daten). Nur ein „Ja“ braucht eine Unterschrift: Dann gibt es ein PDF als Nachweis, das wie jedes andere in die Akte geht.
 * Ohne Unterschrift endet der Vorgang mit „bestaetigt“ und wird nach dem Übernehmen der Antwort gelöscht.
 * Tabelle datenpruefung: stand offen (am Pad) | vergleich (geändert, wartet auf „Übernehmen“) | ende (ohne Antwort beendet, nur kurz für die Karte); Patient, Auftrag und Antwort nur verschlüsselt.
 */
final class Daten {
    public const ART = 'daten';
    /** Titel in der Liste, im PDF und in der Akte (am Pad steht „Stimmen Ihre Daten?“). */
    public const TITEL = 'Daten und Einwilligungen';
    private const ZWECK = 'daten-pruefen';
    /** Fehlgeschlagene (Pad nicht erreichbar) verschwinden nach dieser Zeit von selbst. */
    private const FEHLER_FRIST = 86400;
    /** So lange nennt die Patientenkarte, dass eine Prüfung ohne Antwort endete. */
    private const ENDE_SICHTBAR = 7200;
    /** Länger bleibt keine Prüfung liegen, auch keine beantwortete, die die Basis nicht abholt (Zwischenstand, keine Löschfrist zum Einstellen). */
    private const RESTE = 30 * 86400;
    private const FERTIG = 'Der Patient war schon fertig, seine Antwort ';
    /** Der Patient ist fertig; ein solcher Vorgang darf erst weg, wenn seine Antwort gemeldet ist. */
    private const BEANTWORTET = ['bestaetigt', 'unterschrieben', 'uebertragen'];
    private const WER = 'Patient (Unterschriftenpad)';
    public const KARTE = 'Was von Handynummer und E-Mail in T2med noch fehlt, steht an der Patientenkarte.';

    /**
     * Einwilligungstext der Verrechnungsstelle aus dem Fragebogen der Praxis (Austauschordner fragebogen_signatur, abrechnung-fragebogen.json): titel, text, frage;
     * null = keiner, dann fragt das Pad nicht danach. Steht nie fest im Programm.
     */
    public static function abrechnungText(): ?array {
        $datei = Datenschutz::$austausch . '/abrechnung-fragebogen.json';
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 65536) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 && method_exists('PraxisherzDaten', 'abrechnungText') ? \PraxisherzDaten::abrechnungText($d) : null;
    }

    /** Eingerichtete Pads für die Patientenkarte und Einrichtung → Arbeitsplätze → PCs. @return list<array{id:string,name:string}> */
    public static function geraete(): array {
        return array_map(static fn(array $p): array => ['id' => 'pad:' . (int)$p['id'], 'name' => (string)$p['name']], Seite::pads(true));
    }

    /** Geräteliste an die Basis geben; schreibt nur bei einer Änderung. */
    public static function melden(\PraxisherzModul $k): void {
        if (class_exists('PraxisherzDaten')) \PraxisherzDaten::geraeteMelden($k, self::geraete(), ['auskunft' => Auskunftsauftrag::vorlage() > 0]);
    }

    /** Feld „pruefen“ der Patientenkarte; null = kein Pad eingerichtet und nichts offen. */
    public static function stand(\PraxisherzModul $k, bool $darf, array $patient): ?array {
        if (!$darf) return null;
        self::einsammeln($k);
        $bereit = Pad::status()['installiert'];
        $ziele = array_map(static fn(array $g): array => $g + ['bereit' => $bereit] + ($bereit ? [] : ['hinweis' => 'Pad-Software fehlt']), self::geraete());
        $o = ['ziele' => $ziele, 'laeuft' => null, 'vergleich' => null];
        foreach (self::zeilen($k, $patient) as $z) {
            if ($z['stand'] === 'vergleich') {
                // Frisch gerechnet: Was inzwischen so im Verzeichnis steht, ist erledigt.
                $a = \PraxisherzDaten::auftrag($patient);
                $zeilen = $a !== null ? \PraxisherzDaten::vergleich($a, $z['daten']['antwort']) : $z['daten']['zeilen'];
                if (!$zeilen) self::weg($z);
                else $o['vergleich'] ??= ['kennung' => $z['kennung'], 'zeilen' => $zeilen];
                continue;
            }
            if ($z['stand'] === 'ende') { if ((int)$z['erstellt'] >= time() - self::ENDE_SICHTBAR) $ende ??= ['text' => $z['daten']['text'], 'zeit' => (int)$z['erstellt']]; continue; }
            // Pad nicht erreichbar: andere Kennung, damit die Karte den neuen Text zeigt und nicht still weiterwartet; „Abbrechen“ räumt auf.
            if (in_array($z['status'], self::BEANTWORTET, true)) $o['laeuft'] ??= ['wo' => $z['daten']['wo'], 'kennung' => $z['kennung'], 'fertig' => true];      // Meldung ans Verzeichnis steht noch aus
            elseif ($z['status'] === 'fehler') $o['laeuft'] ??= ['wo' => $z['daten']['wo'] . ' – antwortet nicht', 'kennung' => 'f-' . $z['kennung']];
            else $o['laeuft'] ??= ['wo' => $z['daten']['wo'], 'kennung' => $z['kennung']];
        }
        if (isset($ende) && !$o['laeuft']) $o['ende'] = $ende;
        return $ziele || $o['laeuft'] || $o['vergleich'] ? $o : null;
    }

    /** Schritt „pruefen“: Auftrag ans Pad. */
    public static function starten(\PraxisherzModul $k, bool $darf, array $patient, string $ziel, ?int $jetzt = null): string {
        self::recht($darf);
        $jetzt ??= time();
        $pad = preg_match('/^pad:([1-9][0-9]{0,9})$/D', $ziel, $m) ? Seite::pad((int)$m[1]) : null;
        if (!$pad || !(int)$pad['aktiv']) throw new \InvalidArgumentException('Dieses Unterschriftenpad gibt es nicht mehr.');
        if (!Pad::status()['installiert']) throw new \InvalidArgumentException('Die Pad-Software fehlt noch (Signatur → Einstellungen → Pad-Software).');
        $a = \PraxisherzDaten::auftrag($patient, self::abrechnungText(), true);
        if ($a === null) throw new \InvalidArgumentException('Der Patient steht nicht eindeutig im Verzeichnis.');
        self::einsammeln($k);
        $alt = self::zeilen($k, $patient);
        foreach ($alt as $z) {
            if ($z['stand'] !== 'offen') continue;
            if ($z['status'] === 'am_pad') throw new \InvalidArgumentException('Die Daten liegen schon am Pad: ' . $z['daten']['wo'] . '.');
            if (in_array($z['status'], self::BEANTWORTET, true)) throw new \InvalidArgumentException(self::FERTIG . 'wird gerade gespeichert. Bitte gleich noch einmal versuchen.');
        }
        $kennung = bin2hex(random_bytes(8));
        $bloecke = self::bloecke($a);
        $zugang = self::zugang($patient, $jetzt);
        $praxis = array_map('strval', array_intersect_key($k->praxis(), array_flip(['name', 'street', 'city', 'contact'])));
        $pc = (string)($k->arbeitsplatz()['id'] ?? '');
        $geb = implode('.', array_reverse(explode('-', $a['patient']['geburtsdatum'])));
        $pdo = Seite::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            // Ein gescheiterter Versuch gilt nicht mehr. Ein noch offener Vergleich bleibt, bis die neue Antwort da ist (antwort()).
            foreach ($alt as $z) if ($z['stand'] !== 'vergleich') self::weg($z);
            $pdo->prepare("INSERT INTO vorgaenge (art, titel, text, patient, kontext, kontext_bis, status, erstellt, erstellt_von, pad_id, quelle, quelle_ref, geburtsdatum, praxis, bloecke, nummer, vorname, nachname, platz)
                VALUES (?, ?, ?, ?, ?, ?, 'wartet', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([self::ART, self::TITEL, Bausteine::alsText($bloecke), mb_substr($a['name'], 0, 80), $zugang['kontext'] ?? '', $zugang['bis'] ?? 0, $jetzt, mb_substr($k->benutzer(), 0, 80), (int)$pad['id'], self::ART, $kennung,
                    $geb, json_encode($praxis, JSON_UNESCAPED_UNICODE), json_encode($bloecke, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $a['patient']['nummer'], $a['patient']['vorname'], $a['patient']['nachname'],
                    preg_match('/^[0-9a-f]{16}$/D', $pc) ? $pc : '']);
            $vid = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO datenpruefung (kennung, vorgang_id, stand, daten, erstellt) VALUES (?, ?, 'offen', ?, ?)")
                ->execute([$kennung, $vid, self::zu($k, ['auftrag' => $a, 'wo' => (string)$pad['name']]), $jetzt]);
            Seite::amPadZeigen($vid);                     // wirft, wenn am Pad gerade ein anderer Vorgang liegt
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        return 'Liegt am ' . $pad['name'] . '.' . \PraxisherzDaten::hinweisOhne($a, ['abrechnung' => 'Einwilligungstext fehlt im Fragebogen']);
    }

    /** Schritt „pruefen-weg“: vom Pad nehmen. Der Pad-Dienst merkt, dass der Vorgang fehlt, und räumt das Display. */
    public static function abbrechen(\PraxisherzModul $k, bool $darf, array $patient, string $kennung): string {
        self::recht($darf);
        $kennung = (string)preg_replace('/^f-/', '', $kennung);
        self::zeile($k, $patient, $kennung, 'offen');
        self::einsammeln($k);                             // gerade fertig geworden? Dann zählt die Antwort.
        $z = array_values(array_filter(self::zeilen($k, $patient), static fn(array $x): bool => hash_equals((string)$x['kennung'], $kennung)))[0] ?? null;
        if (!$z || $z['stand'] === 'vergleich') return self::FERTIG . 'ist übernommen.';
        if ($z['stand'] === 'ende') return 'War am Pad schon beendet.';
        if (in_array($z['status'], self::BEANTWORTET, true) || !self::weg($z)) return self::FERTIG . 'wird gerade gespeichert.';
        return 'Vom Pad genommen.';
    }

    /** Schritt „pruefen-verwerfen“: die bisherigen Angaben bleiben. */
    public static function verwerfen(\PraxisherzModul $k, bool $darf, array $patient, string $kennung): string {
        self::recht($darf);
        self::weg(self::zeile($k, $patient, $kennung, 'vergleich'));
        return 'Verworfen: Die bisherigen Angaben bleiben.';
    }

    /**
     * Schritt „pruefen-uebernehmen“: geänderte Angaben ins Verzeichnis und, wo gerade ein Weg offen ist (Aufruf aus T2med oder Device Flow), nach T2med.
     * @param callable():Fhir $fhir erst bei Bedarf; $zugang nur Tests (Device Flow)
     */
    public static function uebernehmen(\PraxisherzModul $k, bool $darf, array $patient, string $kennung, callable $fhir, ?callable $zugang = null): string {
        self::recht($darf);
        $z = self::zeile($k, $patient, $kennung, 'vergleich');
        $antwort = $z['daten']['antwort'];
        $a = \PraxisherzDaten::auftrag($patient);
        if ($a === null) throw new \InvalidArgumentException('Der Patient steht nicht eindeutig im Verzeichnis.');
        $m = \PraxisherzDaten::meldungAenderungen($a, $antwort, $k->name());
        if ($m !== null && !\PraxisherzPatienten::melden($m)) throw new \InvalidArgumentException('Das Verzeichnis ist gerade nicht erreichbar. Bitte noch einmal versuchen.');
        // Ab hier gilt es als übernommen; auch wenn T2med nicht antwortet, darf der Vergleich nicht noch einmal erscheinen.
        self::weg($z);
        // Nach T2med geht, was der Patient geändert hat – auch wenn das Verzeichnis es inzwischen schon kennt.
        $wie = array_column($z['daten']['zeilen'], 'was');
        $handy = in_array('Handy', $wie, true) ? \PraxisherzDaten::handyAnzeige((string)$antwort['handy']) : '';
        $email = in_array('E-Mail', $wie, true) ? (string)$antwort['email'] : '';
        if ($handy === '' && $email === '') return 'Übernommen.';
        return self::nachT2med($k, $patient, $a['patient'], $handy, $email, $fhir, $zugang);
    }

    private static function nachT2med(\PraxisherzModul $k, array $patient, array $wer, string $handy, string $email, callable $fhir, ?callable $zugang): string {
        $hand = 'Im Verzeichnis übernommen. In T2med bitte selbst ändern';
        // Ohne Zugang fragt die Patientenkarte beim nächsten Aufruf aus T2med (gemeinsamer Merker der Basis)
        $karte = static fn(string $grund): ?string => class_exists('PraxisherzT2medKontakt') && count(\PraxisherzT2medKontakt::anKarte($wer, ['handy' => $handy, 'email' => $email], $k->name())) === count(array_filter([$handy, $email]))
            ? 'Im Verzeichnis übernommen' . ($grund !== '' ? ' (T2med: ' . rtrim($grund, '.') . ')' : '') . '. ' . self::KARTE : null;
        try {
            $jetzt = time();
            $t = self::zugang($patient, $jetzt);
            $a = ['kontext' => $t['kontext'] ?? '', 'token' => $t['token'] ?? '', 'bis' => $t['bis'] ?? null, 'daten' => Speicher::$data, 'aktion' => 'signatur', 'titel' => self::TITEL, 'jetzt' => $jetzt,
                'fhir' => \Closure::fromCallable($fhir), 'patient' => ['pid' => ''] + $wer,
                'teile' => [['name' => 'Handynummer und E-Mail', 'gdt' => null, 'fhir' => static function (Fhir $f, string $kontext, string $token) use ($wer, $handy, $email): void {
                    $p = $f->patient($kontext, $token);
                    if (!\PraxisherzKarte::passt($wer, $p)) throw new \PraxisherzPatientUnpassend('T2med nennt einen anderen Patienten.');
                    $f->kontaktSchreiben($p['id'], $token, $handy, $email);      // eine Handynummer ersetzt nie eine Festnetznummer
                }]]];
            if ($zugang !== null) $a['zugang'] = \Closure::fromCallable($zugang);
            if (!array_intersect(\PraxisherzRueckweg::moeglich($k, $a), ['fhir', 'geraet'])) return $karte('') ?? $hand . '.';
            \PraxisherzRueckweg::ablegen($k, $a);
            if (class_exists('PraxisherzT2medKontakt')) \PraxisherzT2medKontakt::melden($wer, ['steht' => ['handy' => array_filter([$handy]), 'email' => array_filter([$email])]], $k->name());
            return 'Übernommen, auch in T2med.';
        } catch (\RuntimeException | \InvalidArgumentException $e) { return $karte($e->getMessage()) ?? $hand . ': ' . $e->getMessage(); }
    }

    /** Gültiger Aufruf dieses Patienten aus T2med: Kontext, Zugang und Ablauf; [] = keiner. */
    public static function zugang(array $patient, int $jetzt): array {
        $s = Seite::pdo()->prepare("SELECT kontext, bis, patient, geburtsdatum, nummer FROM tokens WHERE bis > CAST(? AS INTEGER) AND patient <> '' ORDER BY bis DESC");
        $s->execute([$jetzt]);
        foreach ($s->fetchAll() as $t) {
            if (!\PraxisherzKarte::passt($patient, ['nummer' => $t['nummer'], 'vorname' => '', 'nachname' => $t['patient'], 'geburtsdatum' => $t['geburtsdatum']])) continue;
            $token = Speicher::tokenHolen((string)$t['kontext'], $jetzt);
            if ($token !== null) return ['kontext' => (string)$t['kontext'], 'token' => $token, 'bis' => (int)$t['bis']];
        }
        return [];
    }

    /** Bausteine der Seite am Pad (fester Stand des Vorgangs; daraus entsteht auch der Text des PDFs). */
    public static function bloecke(array $a): array {
        $b = [['id' => 'kontakt', 'typ' => 'patientendaten', 'felder' => ['telefon', 'email'], 'aenderbar' => true, 'werte' => ['telefon' => $a['handy_anzeige'], 'email' => $a['email']],
            'namen' => ['telefon' => 'Handy'], 'titel' => $a['titel'], 'gruss' => $a['gruss']]];
        // Versicherung noch unbekannt: Rechnungsweg und Verrechnungsstelle kommen am Pad nur nach der Antwort „Privat“ (paddaten.privat)
        if (is_array($a['versicherung'] ?? null)) $b[] = ['id' => 'versicherung', 'typ' => 'einzel', 'frage' => \PraxisherzDaten::VERSICHERUNG_FRAGE, 'optionen' => array_values($a['versicherung']), 'pflicht' => false];
        if (is_array($a['rechnung'])) {
            $vor = array_search($a['rechnung']['wert'], array_keys($a['rechnung']['wahl']), true);
            $b[] = ['id' => 'rechnung', 'typ' => 'einzel', 'frage' => 'Rechnungen', 'optionen' => array_values($a['rechnung']['wahl']), 'pflicht' => false, 'email_stand' => $a['email_stand'],
                'hinweise' => ['adresse' => \PraxisherzDaten::RECHNUNG_ADRESSE, 'nein' => \PraxisherzDaten::RECHNUNG_NEIN]] + ($vor !== false ? ['vorwahl' => $vor] : []);
        }
        foreach ($a['fragen'] as $art => $text) $b[] = ['id' => 'einw_' . $art, 'typ' => 'einzel', 'frage' => $text, 'optionen' => ['Ja', 'Nein'], 'pflicht' => false];
        if ($a['hinweis'] !== '') $b[] = ['id' => 'hinweis', 'typ' => 'text', 'text' => $a['hinweis']];
        // Verrechnungsstelle: eigene Seiten am Pad (paddaten.zeichne_pvs); „woertlich“ = Text nie als Auszeichnung lesen, er gehört ungekürzt in den Nachweis
        if (is_array($p = $a['abrechnung'] ?? null)) array_push($b, ['id' => 'pvs', 'typ' => 'text', 'woertlich' => true, 'text' => $p['titel'] . "\n\n" . $p['text']],
            ['id' => 'einw_abrechnung', 'typ' => 'einzel', 'frage' => $p['frage'], 'optionen' => ['Ja', 'Nein'], 'pflicht' => false]);
        return $b;
    }

    /** Antworten vom Pad in die Form von \PraxisherzDaten::pruefen; Unverändertes bleibt leer. */
    public static function roh(array $a, array $antworten): array {
        $k = is_array($antworten['kontakt'] ?? null) ? $antworten['kontakt'] : [];
        $neu = static fn(string $f, string $alt): string => is_string($k[$f] ?? null) && trim($k[$f]) !== $alt ? trim($k[$f]) : '';
        $fragen = [];
        foreach (array_keys($a['fragen']) as $art) if (is_int($w = $antworten['einw_' . $art] ?? null)) $fragen[$art] = $w === 0 ? 'ja' : 'nein';
        $w = $antworten['rechnung'] ?? null;
        $pvs = is_array($a['abrechnung'] ?? null) && is_int($antworten['einw_abrechnung'] ?? null) ? ($antworten['einw_abrechnung'] === 0 ? 'ja' : 'nein') : '';
        $v = $antworten['versicherung'] ?? null;
        return ['versicherung' => is_array($a['versicherung'] ?? null) && is_int($v) ? (string)(array_keys($a['versicherung'])[$v] ?? '') : '', 'handy' => $neu('telefon', $a['handy_anzeige']), 'email' => $neu('email', $a['email']), 'fragen' => $fragen, 'abrechnung' => $pvs,
            'rechnung' => is_array($a['rechnung']) && is_int($w) ? (string)(array_keys($a['rechnung']['wahl'])[$w] ?? '') : ''];
    }

    /**
     * Fertige Antworten übernehmen: an das Verzeichnis melden, Geändertes für den Vergleich behalten, Beendetes löschen. Läuft bei der Nachfrage der
     * Patientenkarte, beim Öffnen der Seite und im Pad-Dienst (Ablage). Scheitert die Meldung, bleibt der Stand und der nächste Lauf versucht es erneut.
     * @return list<string> Protokollzeilen (ohne Patientendaten)
     */
    public static function einsammeln(\PraxisherzModul $k, ?int $jetzt = null): array {
        $jetzt ??= time();
        $log = []; $pdo = Seite::pdo();
        // Ohne Antwort beendet: Den Grund nennt die Karte noch eine Weile, vom Auftrag bleibt dafür nur, um wen es ging.
        foreach ($pdo->query("SELECT d.kennung, d.daten, v.meldung FROM datenpruefung d JOIN vorgaenge v ON v.id = d.vorgang_id WHERE d.stand = 'offen' AND v.unterschrieben = 0 AND v.status IN ('wartet', 'abgebrochen')")->fetchAll() as $z) {
            try { $d = self::auf($k, (string)$z['daten']); } catch (\RuntimeException) { continue; }
            $pdo->prepare("UPDATE datenpruefung SET stand = 'ende', daten = ? WHERE kennung = ? AND stand = 'offen'")->execute([self::zu($k, ['auftrag' => ['patient' => $d['auftrag']['patient']], 'text' => (string)$z['meldung'] !== '' ? (string)$z['meldung'] : 'Am Pad unterbrochen.']), $z['kennung']]);
        }
        // Am Pad abgebrochen, abgelaufen, vom Pad genommen oder Dienst neu gestartet: sonst nichts zu behalten.
        foreach ($pdo->query("SELECT id, erstellt, status FROM vorgaenge WHERE art = 'daten' AND unterschrieben = 0 AND status IN ('wartet', 'abgebrochen', 'fehler')")->fetchAll() as $v)
            if ($v['status'] !== 'fehler' || (int)$v['erstellt'] < $jetzt - self::FEHLER_FRIST) Seite::vorgangLoeschen((int)$v['id']);
        $pdo->prepare("DELETE FROM datenpruefung WHERE (stand = 'offen' AND vorgang_id NOT IN (SELECT id FROM vorgaenge)) OR (stand = 'ende' AND erstellt < CAST(? AS INTEGER)) OR erstellt < CAST(? AS INTEGER)")->execute([$jetzt - self::ENDE_SICHTBAR, $jetzt - self::RESTE]);
        $pdo->exec("DELETE FROM vorgaenge WHERE status = 'bestaetigt' AND art = 'daten' AND id NOT IN (SELECT vorgang_id FROM datenpruefung)");
        $fertig = $pdo->query("SELECT d.kennung, d.vorgang_id FROM datenpruefung d JOIN vorgaenge v ON v.id = d.vorgang_id WHERE d.stand = 'offen' AND v.status IN ('bestaetigt', 'unterschrieben', 'uebertragen')")->fetchAll();
        foreach ($fertig as $f) {
            // Sperre über Melden und Merken: Die Patientenkarte und der Pad-Dienst melden dieselbe Antwort nie doppelt.
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                $s = $pdo->prepare("SELECT d.daten, v.status, v.antworten, v.unterschrieben FROM datenpruefung d JOIN vorgaenge v ON v.id = d.vorgang_id WHERE d.kennung = ? AND d.stand = 'offen'");
                $s->execute([$f['kennung']]);
                $z = $s->fetch();
                if ($z && self::antwort($k, (string)$f['kennung'], $z)) {
                    if ($z['status'] === 'bestaetigt') $pdo->prepare('DELETE FROM vorgaenge WHERE id = ?')->execute([(int)$f['vorgang_id']]);
                    $log[] = 'Vorgang ' . (int)$f['vorgang_id'] . ': Daten geprüft, an das Verzeichnis gemeldet';
                }
                $pdo->exec('COMMIT');
            } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); $log[] = 'Vorgang ' . (int)$f['vorgang_id'] . ': Antwort nicht übernommen (' . get_class($e) . ')'; }
        }
        return $log;
    }

    private static function antwort(\PraxisherzModul $k, string $kennung, array $z): bool {
        $d = self::auf($k, (string)$z['daten']);
        $a = $d['auftrag'];
        $antwort = \PraxisherzDaten::pruefen($a, self::roh($a, (array)json_decode((string)$z['antworten'], true)))['antwort'];
        if (!\PraxisherzPatienten::melden(\PraxisherzDaten::meldung($a, $antwort, $z['status'] !== 'bestaetigt', self::WER, (int)$z['unterschrieben']))) return false;
        // Ein älterer, noch nicht entschiedener Vergleich dieses Patienten ist überholt.
        foreach (self::zeilen($k, $a['patient']) as $alt) if ($alt['stand'] === 'vergleich' && $alt['kennung'] !== $kennung) self::weg($alt);
        $zeilen = \PraxisherzDaten::vergleich(\PraxisherzDaten::auftrag($a['patient']) ?? $a, $antwort);
        if (!$zeilen) Seite::pdo()->prepare('DELETE FROM datenpruefung WHERE kennung = ?')->execute([$kennung]);
        else Seite::pdo()->prepare("UPDATE datenpruefung SET stand = 'vergleich', daten = ? WHERE kennung = ?")->execute([self::zu($k, ['auftrag' => ['patient' => $a['patient']], 'antwort' => $antwort, 'zeilen' => $zeilen]), $kennung]);
        return true;
    }

    /** Einträge dieses Patienten, neueste zuerst: kennung, vorgang_id, stand, status (des Vorgangs, '' = weg), daten (entschlüsselt). */
    private static function zeilen(\PraxisherzModul $k, array $patient): array {
        $o = [];
        foreach (Seite::pdo()->query("SELECT d.*, COALESCE(v.status, '') AS status FROM datenpruefung d LEFT JOIN vorgaenge v ON v.id = d.vorgang_id ORDER BY d.erstellt DESC, d.rowid DESC")->fetchAll() as $z) {
            try { $z['daten'] = self::auf($k, (string)$z['daten']); } catch (\RuntimeException) { continue; }
            if (\PraxisherzKarte::passt($patient, $z['daten']['auftrag']['patient'])) $o[] = $z;
        }
        return $o;
    }

    private static function zeile(\PraxisherzModul $k, array $patient, string $kennung, string $stand): array {
        foreach (self::zeilen($k, $patient) as $z) if (hash_equals((string)$z['kennung'], $kennung) && $z['stand'] === $stand) return $z;
        throw new \InvalidArgumentException($stand === 'offen' ? 'Am Pad liegt nichts mehr.' : 'Das ist schon erledigt.');
    }

    /**
     * Eintrag entfernen; liegt der Vorgang noch ohne Antwort am Pad, zuerst ihn. Wird der Patient im selben Augenblick fertig, bleibt beides: false.
     * Ein unterschriebener Vorgang bleibt immer als Nachweis.
     */
    private static function weg(array $z): bool {
        $pdo = Seite::pdo();
        if ($z['stand'] === 'offen') {
            $pdo->prepare("DELETE FROM vorgaenge WHERE id = ? AND art = 'daten' AND unterschrieben = 0 AND status NOT IN ('" . implode("', '", self::BEANTWORTET) . "')")->execute([(int)$z['vorgang_id']]);
            if (Seite::vorgang((int)$z['vorgang_id'])) return false;
        }
        $pdo->prepare('DELETE FROM datenpruefung WHERE kennung = ?')->execute([$z['kennung']]);
        return true;
    }

    private static function recht(bool $darf): void {
        if (!$darf) throw new \InvalidArgumentException('Dafür fehlt das Recht „Vorgänge“ in der Signatur.');
    }
    private static function zu(\PraxisherzModul $k, array $d): string { return $k->verschluesseln((string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), self::ZWECK); }
    private static function auf(\PraxisherzModul $k, string $s): array {
        $d = json_decode($k->entschluesseln($s, self::ZWECK), true);
        return is_array($d) && is_array($d['auftrag']['patient'] ?? null) ? $d : throw new \RuntimeException('Eintrag unlesbar.');
    }
}
