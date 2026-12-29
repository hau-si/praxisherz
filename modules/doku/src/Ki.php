<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * Aufgaben für die KI-Verbindung der Basis: Aufnahme in Text („ton“, mit Sprechern, wenn der Anbieter sie trennt) und Entwurf aus dem Gespräch
 * („text“). Anbieter und Zustimmung stehen je Aufgabe hier, Adresse und Schlüssel kennt nur die Basis. Aufträge laufen über ihre Warteschlange;
 * dort liegt der Ton bis zur Erkennung kurz auf der Platte. Inhalte kommen nie ins Protokoll.
 */
final class Ki {
    public const BEREICH = 'doku';
    public const VERSUCHE = 3;
    public const PAUSE = 60;
    public const AUFGABEN = ['ton' => 'Aufnahme in Text umwandeln', 'text' => 'Entwurf für die Akte schreiben'];
    /** Aufgabe der Modellempfehlung der Basis (PraxisherzModul::KI_EMPFEHLUNG). */
    private const EMPFEHLUNG = ['ton' => 'ton', 'text' => 'lang'];
    public const WARNUNG = 'Dieser Anbieter ist ein externer Dienst. Es verlassen die Praxis: bei der Umwandlung die ganze Tonaufnahme mit den Stimmen aller Beteiligten, beim Entwurf der ganze Text des Gesprächs. '
        . 'Beides kann Namen, Diagnosen und andere sehr persönliche Angaben enthalten. Zusätzlich zu den in der Basis bestätigten Voraussetzungen (Vertrag zur Auftragsverarbeitung, Schweigepflicht) '
        . 'brauchen Sie die Einwilligung der Patienten in Aufnahme und Verarbeitung, in aller Regel eine Datenschutz-Folgenabschätzung und einen Hinweis in den Datenschutzinformationen. '
        . 'Fragen Sie Ihre Datenschutzbeauftragte bzw. Ihren Datenschutzbeauftragten. Ein KI-Server im eigenen Praxisnetz vermeidet die Übermittlung.';

    public static function marke(): string { return Speicher::$data . '/ki.an'; }

    private static function leer(): array { return ['anbieter' => '', 'modell' => '', 'zugestimmt' => null, 'ersatz_ja' => []]; }

    /** @return array{ton:array,text:array,sprecher:bool} */
    public static function laden(): array {
        $d = json_decode(Speicher::wert('ki', ''), true);
        $o = ['sprecher' => ($d['sprecher'] ?? true) === true];
        foreach (array_keys(self::AUFGABEN) as $art) {
            $e = is_array($d[$art] ?? null) ? $d[$art] : [];
            $o[$art] = ['anbieter' => preg_match('/^[a-f0-9]{8}$/D', (string)($e['anbieter'] ?? '')) ? $e['anbieter'] : '', 'modell' => is_string($e['modell'] ?? null) ? $e['modell'] : '',
                'zugestimmt' => is_array($e['zugestimmt'] ?? null) ? $e['zugestimmt'] : null, 'ersatz_ja' => is_array($e['ersatz_ja'] ?? null) ? $e['ersatz_ja'] : []];
        }
        return $o;
    }

    /** ['an' => bool, 'anbieter' => Eintrag der Basis|null, 'grund' => warum nicht (fertiger Satz)] */
    public static function zustand(\PraxisherzModul $k, string $art): array {
        $e = self::laden()[$art];
        $was = $art === 'ton' ? 'Für die Spracherkennung' : 'Für den Entwurf';
        $nein = static fn(string $g, ?array $a = null): array => ['an' => false, 'anbieter' => $a, 'grund' => $g];
        if ($e['anbieter'] === '') return $nein($was . ' ist noch keine KI gewählt (Einstellungen → KI).');
        $a = $k->kiAnbieterMit($e['anbieter']);
        if (!$a) return $nein('Die gewählte KI gibt es nicht mehr. Bitte unter Einstellungen → KI eine andere wählen.');
        if (!$a['bereit']) return $nein('Für „' . $a['name'] . '“ sind die Datenschutz-Hinweise noch nicht bestätigt (Einrichtung → Verbindungen → KI).', $a);
        if ($a['extern'] && ($e['zugestimmt']['anbieter'] ?? '') !== $a['id']) return $nein('„' . $a['name'] . '“ ist ein externer Dienst. Bitte unter Einstellungen → KI die Hinweise lesen und zustimmen.', $a);
        if ($art === 'ton' && self::modell($a, $e, 'ton') === '' && $a['modell_ton'] === '') return $nein('Für „' . $a['name'] . '“ ist kein Modell für Aufnahmen eingetragen (Einstellungen → KI).', $a);
        if ($art === 'text' && Anweisung::freigabe() === null) return $nein(Anweisung::verfallen() ? 'Die Anweisung für den Entwurf hat sich geändert und braucht eine neue ärztliche Freigabe (Einstellungen → Anweisung für den Entwurf).'
            : 'Die Anweisung für den Entwurf ist noch nicht ärztlich freigegeben (Einstellungen → Anweisung für den Entwurf).', $a);
        return ['an' => true, 'anbieter' => $a, 'grund' => ''];
    }

    public static function modell(?array $a, array $e, string $art): string { return \PraxisherzModul::kiModell($e['modell'], $a, self::EMPFEHLUNG[$art]); }

    public static function ersatz(\PraxisherzModul $k, string $art): array|false|null {
        $e = self::laden()[$art];
        $x = ($k->kiAnbieterMit($e['anbieter']) ?? [])['ersatz'] ?? null;
        return $k->kiErsatz($e['anbieter'], self::EMPFEHLUNG[$art], $x !== null && isset($e['ersatz_ja'][$x['id']]));
    }

    /** Der externe Ersatz, dem man zustimmen kann: [Kennung => Name]. */
    public static function ersatzExterne(\PraxisherzModul $k, string $anbieter): array {
        $x = ($k->kiAnbieterMit($anbieter) ?? [])['ersatz'] ?? null;
        return $x && $x['extern'] ? [$x['id'] => $x['name']] : [];
    }

    /** Formular Einstellungen → KI. Felder je Aufgabe: <art>_anbieter, <art>_modell, <art>_ja (Zustimmung), <art>_ersatz_ja[]. */
    public static function speichern(\PraxisherzModul $k, array $p): string {
        $alt = self::laden();
        $neu = ['sprecher' => !empty($p['sprecher'])];
        $meldung = 'Gespeichert.';
        $entzogen = false;
        foreach (self::AUFGABEN as $art => $titel) {
            $id = is_string($p[$art . '_anbieter'] ?? null) ? $p[$art . '_anbieter'] : '';
            $a = $id === '' ? null : ($k->kiAnbieterMit($id) ?? throw new \InvalidArgumentException($titel . ': Bitte einen der eingerichteten Anbieter wählen.'));
            $modell = trim(is_string($p[$art . '_modell'] ?? null) ? $p[$art . '_modell'] : '');
            if ($modell !== '' && !preg_match('#^[A-Za-z0-9._:/@-]{1,80}$#D', $modell)) throw new \InvalidArgumentException($titel . ': Im Modell sind nur Buchstaben, Ziffern und . _ : / - @ erlaubt.');
            $zu = null;
            if ($a && $a['extern']) {
                $zu = $alt[$art]['zugestimmt'];
                if (($zu['anbieter'] ?? '') !== $id) {
                    if (empty($p[$art . '_ja'])) throw new \InvalidArgumentException($titel . ': „' . $a['name'] . '“ ist ein externer Dienst. Bitte die Hinweise lesen und zustimmen.');
                    $zu = ['anbieter' => $id, 'anbieter_name' => $a['name'], 'von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => time()];
                    $meldung = 'Gespeichert. Ihre Zustimmung ist mit Name und Zeit vermerkt.';
                }
            }
            [$ja, $m, $weg] = $k->kiErsatzZustimmung(self::ersatzExterne($k, $id), $alt[$art]['ersatz_ja'], $p[$art . '_ersatz_ja'] ?? null);
            if ($m !== '' && !str_contains($meldung, $m)) $meldung .= ' ' . $m;
            $entzogen = $entzogen || $weg;
            $neu[$art] = ['anbieter' => $id, 'modell' => $modell, 'zugestimmt' => $zu, 'ersatz_ja' => $ja];
        }
        Speicher::setzen('ki', (string)json_encode($neu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($entzogen) $k->kiSchlangeOhneErsatz(self::BEREICH);
        // Anderer oder kein Anbieter: Was beim alten noch wartet, darf nicht mehr hinaus; der nächste Lauf legt es beim neuen an.
        foreach (self::AUFGABEN as $art => $_) if ($alt[$art]['anbieter'] !== $neu[$art]['anbieter']) { $k->kiSchlangeNur(self::BEREICH, []); break; }
        return $meldung;
    }

    private static function vorgangTon(array $a): string { return $a['sitzung'] . '-t' . (int)$a['nr']; }
    private static function vorgangText(string $id): string { return $id . '-e'; }
    private static function vorgangAufgaben(string $id): string { return $id . '-a'; }

    /** Alles zu diesem Gespräch aus der Warteschlange nehmen. */
    public static function weg(\PraxisherzModul $k, array $s): void {
        foreach ($s['aufnahmen'] as $a) $k->kiSchlangeWeg(self::BEREICH, self::vorgangTon($a));
        foreach ([self::vorgangText($s['id']), self::vorgangAufgaben($s['id'])] as $v) $k->kiSchlangeWeg(self::BEREICH, $v);
    }

    /** Marke für den Dienst praxisherz-doku-ki: Er läuft nur, solange aufgenommen wird oder etwas auf die KI wartet. */
    public static function markeSetzen(): bool {
        $soll = (bool)Speicher::pdo()->query("SELECT EXISTS (SELECT 1 FROM aufnahmen WHERE stand IN ('laeuft', 'wartet')) OR EXISTS (SELECT 1 FROM sitzungen WHERE e_stand = 'wartet' OR a_stand = 'wartet')")->fetchColumn();
        if ($soll && !is_file(self::marke())) { file_put_contents(self::marke(), "an\n"); @chmod(self::marke(), 0600); }
        if (!$soll && is_file(self::marke())) @unlink(self::marke());
        return $soll;
    }

    /**
     * Wartendes an die KI geben und Fertiges übernehmen; aus der offenen Seite ($nur = ihr Gespräch, geht vor) und aus dem Dienst (alles).
     * Immer nur einer zugleich, sonst ginge etwas doppelt an die KI. @return bool wartet noch etwas auf die KI?
     */
    public static function lauf(\PraxisherzModul $k, ?string $nur = null, ?int $jetzt = null): bool {
        $jetzt ??= time();
        $sperre = fopen(Speicher::$data . '/ki.lock', 'c');
        if ($sperre === false || !flock($sperre, LOCK_EX | LOCK_NB)) return true;
        try {
            if ($nur === null) {
                Aufnahmen::altesWeg($jetzt);
                self::schlangeAufraeumen($k);
            }
            self::ton($k, $nur, $jetzt);
            self::text($k, $nur, $jetzt);
            self::aufgaben($k, $nur, $jetzt);
            self::markeSetzen();
        } finally {
            flock($sperre, LOCK_UN);
            fclose($sperre);
        }
        return (bool)Speicher::pdo()->query("SELECT EXISTS (SELECT 1 FROM aufnahmen WHERE stand = 'wartet') OR EXISTS (SELECT 1 FROM sitzungen WHERE e_stand = 'wartet' OR a_stand = 'wartet')")->fetchColumn();
    }

    private static function schlangeAufraeumen(\PraxisherzModul $k): void {
        $da = array_map(self::vorgangTon(...), Speicher::pdo()->query("SELECT sitzung, nr FROM aufnahmen WHERE stand = 'wartet'")->fetchAll());
        foreach (Speicher::pdo()->query("SELECT id FROM sitzungen WHERE e_stand = 'wartet'")->fetchAll(\PDO::FETCH_COLUMN) as $id) $da[] = self::vorgangText((string)$id);
        foreach (Speicher::pdo()->query("SELECT id FROM sitzungen WHERE a_stand = 'wartet'")->fetchAll(\PDO::FETCH_COLUMN) as $id) $da[] = self::vorgangAufgaben((string)$id);
        $k->kiSchlangeNur(self::BEREICH, $da);
    }

    private static function ton(\PraxisherzModul $k, ?string $nur, int $jetzt): void {
        $q = Speicher::pdo()->prepare("SELECT * FROM aufnahmen WHERE stand = 'wartet'" . ($nur !== null ? ' AND sitzung = ?' : '') . ' ORDER BY sitzung, nr');
        $q->execute($nur !== null ? [$nur] : []);
        $alle = $q->fetchAll();
        if (!$alle) return;
        $e = self::laden();
        $z = self::zustand($k, 'ton');
        $haengt = [];                    // Gespräche, bei denen eine frühere Aufnahme noch fehlt: spätere warten, damit die Reihenfolge stimmt
        foreach ($alle as $a) {
            $id = (string)$a['sitzung'] . (Aufnahmen::insFeld($a) ? '|' . $a['ziel'] : '');       // ein Diktat in ein Feld wartet nur auf frühere in dasselbe Feld
            if ((int)$a['versuche'] > 0 && (int)$a['zeit'] > $jetzt - self::PAUSE) { $haengt[$id] = true; continue; }
            try {
                if (!$z['an']) throw new \InvalidArgumentException($z['grund']);
                if (!is_file(Aufnahmen::datei($a))) throw new \InvalidArgumentException(Aufnahmen::VERLOREN);
                $t = $k->kiSchlange(self::BEREICH, self::vorgangTon($a), ['art' => 'ton', 'anbieter' => $e['ton']['anbieter'], 'datei' => Aufnahmen::datei($a), 'sprache' => 'de',
                    'sprecher' => $e['sprecher'] && $a['ziel'] === '', 'modell' => self::modell($z['anbieter'], $e['ton'], 'ton'), 'ersatz' => self::ersatz($k, 'ton')], '', $nur !== null);
                if ($t === null) { $haengt[$id] = true; continue; }
                if (isset($haengt[$id])) continue;
                Sitzungen::anhaengen($k, $a, Woerter::ersetzen($t), $jetzt);          // erst speichern, dann abholen und den Ton löschen
                $k->kiSchlangeWeg(self::BEREICH, self::vorgangTon($a));
                Aufnahmen::tonWeg($a);
            } catch (\RuntimeException | \InvalidArgumentException $x) {
                if ($x instanceof \PDOException) throw $x;
                $k->kiSchlangeWeg(self::BEREICH, self::vorgangTon($a));
                $aus = $x instanceof \InvalidArgumentException || (int)$a['versuche'] + 1 >= self::VERSUCHE;
                Speicher::pdo()->prepare("UPDATE aufnahmen SET stand = ?, fehler = ?, versuche = versuche + 1, zeit = ? WHERE id = ? AND stand = 'wartet'")
                    ->execute([$aus ? 'fehler' : 'wartet', mb_substr($x->getMessage(), 0, 300), $jetzt, $a['id']]);
                if (!$aus) $haengt[$id] = true;
            }
        }
        // Ist alles gehört, schreibt die KI von selbst den ersten Entwurf (nie über Text von Hand)
        if (self::zustand($k, 'text')['an']) foreach (array_unique(array_column($alle, 'sitzung')) as $id) { Sitzungen::entwurfBestellen($k, (string)$id, false, null, $jetzt); Aufgaben::bestellen($k, (string)$id, $jetzt); }
    }

    private static function text(\PraxisherzModul $k, ?string $nur, int $jetzt): void {
        self::fragen($k, $nur, $jetzt, 'e', self::vorgangText(...), static function (array $s): array {
            // Der Zusatz steht im Auftrag und nicht in der Anweisung: Sie ist ärztlich freigegeben und bleibt, wie sie ist
            $diktat = str_contains($s['gespraech'], '--- Diktat, ') ? "Ein Abschnitt „--- Diktat … ---“ ist kein Gespräch: Ihn hat die Ärztin oder der Arzt allein gesprochen.\n\n" : '';
            return ['anweisung' => Anweisung::text(), 'text' => Woerter::fuerKi() . $diktat . "Text des Gesprächs:\n" . $s['gespraech']];
        }, static fn(array $s, string $quelle, string $t) => Sitzungen::entwurfVonKi($k, $s['id'], $quelle, Entwurf::ausAntwort($t), $jetzt));
    }

    /** Vorschläge für „Danach zu tun“, nur wenn die Praxis sie eingeschaltet hat; dieselbe KI wie beim Entwurf. */
    private static function aufgaben(\PraxisherzModul $k, ?string $nur, int $jetzt): void {
        if (!Aufgaben::kiAn()) {          // inzwischen ausgeschaltet: Wartendes geht nicht mehr hinaus; nach dem Einschalten ist es wieder bestellbar
            $weg = Speicher::pdo()->query("SELECT id FROM sitzungen WHERE a_stand = 'wartet'")->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($weg as $id) $k->kiSchlangeWeg(self::BEREICH, self::vorgangAufgaben((string)$id));
            if ($weg) Speicher::pdo()->exec("UPDATE sitzungen SET a_stand = '', a_quelle = '' WHERE a_stand = 'wartet'");
            return;
        }
        self::fragen($k, $nur, $jetzt, 'a', self::vorgangAufgaben(...), static fn(array $s): array => ['anweisung' => Aufgaben::ANWEISUNG, 'text' => Woerter::fuerKi() . "Text des Gesprächs:\n" . $s['gespraech']],
            static fn(array $s, string $quelle, string $t) => Aufgaben::vonKi($k, $s['id'], $quelle, Aufgaben::ausAntwort($t)));
    }

    /** Wartende Texte stellen und Antworten übernehmen. $f = Anfang der Spalten (e_ Entwurf, a_ Aufgaben), $auftrag liefert Anweisung und Text, $fertig nimmt die Antwort an. */
    private static function fragen(\PraxisherzModul $k, ?string $nur, int $jetzt, string $f, \Closure $vorgang, \Closure $auftrag, \Closure $fertig): void {
        $q = Speicher::pdo()->prepare("SELECT id FROM sitzungen WHERE {$f}_stand = 'wartet' AND ({$f}_versuche = 0 OR {$f}_zeit <= CAST(? AS INTEGER))" . ($nur !== null ? ' AND id = ?' : ''));
        $q->execute($nur !== null ? [$jetzt - self::PAUSE, $nur] : [$jetzt - self::PAUSE]);
        $e = self::laden();
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $s = Sitzungen::eins($k, (string)$id);
            if (!$s || $s[$f . '_stand'] !== 'wartet') continue;
            try {
                $z = self::zustand($k, 'text');
                if (!$z['an']) throw new \InvalidArgumentException($z['grund']);
                $quelle = Sitzungen::quelle($s['gespraech']);
                if ($s[$f . '_quelle'] !== $quelle) Speicher::pdo()->prepare("UPDATE sitzungen SET {$f}_quelle = ? WHERE id = ? AND {$f}_stand = 'wartet'")->execute([$quelle, $id]);
                $t = $k->kiSchlange(self::BEREICH, $vorgang($s['id']), ['art' => 'text', 'anbieter' => $e['text']['anbieter']] + $auftrag($s)
                    + ['modell' => self::modell($z['anbieter'], $e['text'], 'text'), 'json' => true, 'ersatz' => self::ersatz($k, 'text')], '', $nur !== null);
                if ($t === null) continue;
                $fertig($s, $quelle, $t);
                $k->kiSchlangeWeg(self::BEREICH, $vorgang($s['id']));
            } catch (\RuntimeException | \InvalidArgumentException $x) {
                if ($x instanceof \PDOException) throw $x;
                $k->kiSchlangeWeg(self::BEREICH, $vorgang($s['id']));
                $aus = $x instanceof \InvalidArgumentException || (int)$s[$f . '_versuche'] + 1 >= self::VERSUCHE;
                Speicher::pdo()->prepare("UPDATE sitzungen SET {$f}_stand = ?, {$f}_fehler = ?, {$f}_versuche = {$f}_versuche + 1, {$f}_zeit = ? WHERE id = ? AND {$f}_stand = 'wartet'")
                    ->execute([$aus ? 'fehler' : 'wartet', mb_substr($x->getMessage(), 0, 300), $jetzt, $s['id']]);
            }
        }
    }

    /** Warum es gerade länger dauert (KI aus, Grenze erreicht), sonst ''. */
    public static function wartegrund(\PraxisherzModul $k, string $art): string {
        $e = self::laden()[$art];
        return $e['anbieter'] !== '' && $k->kiRuht($e['anbieter'], self::ersatz($k, $art), $art === 'ton') ? 'Die KI ist gerade nicht erreichbar. Es geht von selbst weiter, sobald sie wieder da ist.' : '';
    }
}
