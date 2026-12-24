<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Automatische Mitteilungen aus Praxis → Öffnungszeiten der Basis (Verbindung „zeiten“): Schließungen, Sonderöffnungen und
 * Feiertage mit Haken „Homepage“ erscheinen von selbst, eine einstellbare Zahl von Tagen vorher bis zum letzten Tag.
 * Ort, Farbe und Symbol stellt man hier ein (wie bei den eigenen Mitteilungen). Gepflegt wird nur in der Basis.
 */
final class Zeiten {
    public const ORTE_VORGABE = ['leiste', 'kasten'];
    /** Farbe und Symbol, wenn „Passend zur Art“ gewählt ist. */
    private const ART = ['zu' => ['rot', 'urlaub'], 'feiertag' => ['ocker', 'kalender'], 'sonder' => ['ocker', 'uhr']];

    /** Paket der Basis lesen (null = Basis zu alt, Modul ohne Verbindung oder noch nichts gespeichert). Tests setzen $paket. */
    public static ?array $paket = null;

    public static function paket(?\PraxisherzModul $k): ?array {
        if (self::$paket !== null) return self::$paket;
        $p = $k?->verbindung('zeiten');
        return is_array($p) && ($p['format'] ?? 0) === 1 && is_array($p['ereignisse'] ?? null) ? $p : null;
    }

    /** @return array{aktiv:bool, orte:list<string>, farbe:string, symbol:string, vorlauf:int, feiertage:int} */
    public static function einstellung(): array {
        $d = json_decode(Speicher::wert('zeiten'), true);
        $d = is_array($d) ? $d : [];
        $orte = array_values(array_intersect(array_keys(Mitteilungen::ORTE), (array)($d['orte'] ?? self::ORTE_VORGABE)));
        return ['aktiv' => ($d['aktiv'] ?? true) === true, 'orte' => $orte ?: self::ORTE_VORGABE,
            'farbe' => isset(Mitteilungen::FARBEN[$d['farbe'] ?? '']) ? $d['farbe'] : 'standard', 'symbol' => isset(Mitteilungen::SYMBOLE[$d['symbol'] ?? '']) ? (string)$d['symbol'] : 'standard',
            'vorlauf' => max(0, min(60, (int)($d['vorlauf'] ?? 14))), 'feiertage' => max(0, min(14, (int)($d['feiertage'] ?? 3)))];
    }

    public static function speichern(array $e): void {
        $orte = array_values(array_intersect(array_keys(Mitteilungen::ORTE), array_map('strval', (array)($e['orte'] ?? []))));
        if (!$orte) throw new \InvalidArgumentException('Bitte mindestens einen Ort wählen.');
        $farbe = (string)($e['farbe'] ?? 'standard'); $symbol = (string)($e['symbol'] ?? 'standard');
        if (!isset(Mitteilungen::FARBEN[$farbe]) || ($symbol !== 'standard' && !isset(Mitteilungen::SYMBOLE[$symbol]))) throw new \InvalidArgumentException('Farbe oder Symbol unbekannt.');
        foreach (['vorlauf' => 60, 'feiertage' => 14] as $f => $max) {
            if (!preg_match('/^\d{1,2}$/D', (string)($e[$f] ?? '')) || (int)$e[$f] > $max) throw new \InvalidArgumentException('Tage vorher: 0 bis ' . $max . '.');
        }
        Speicher::setzen('zeiten', (string)json_encode(['aktiv' => ($e['aktiv'] ?? '') === '1', 'orte' => $orte, 'farbe' => $farbe, 'symbol' => $symbol,
            'vorlauf' => (int)$e['vorlauf'], 'feiertage' => (int)$e['feiertage']]));
    }

    private static function kurz(string $d): string { return substr($d, 8, 2) . '.' . substr($d, 5, 2) . '.'; }

    private static function spanne(string $von, string $bis): string { return $von === $bis ? self::kurz($von) : self::kurz($von) . '–' . self::kurz($bis); }

    /** Überschrift der Liste (ab Plugin 0.9.1 vor den Punkten): „Vertretungspraxis:“ oder „Vertretungspraxen:“. */
    private static function listentitel(array $e): string {
        $n = 0;
        foreach ($e['vertretung'] as $v) $n += count($v['praxen']);
        return $n === 0 ? '' : ($n === 1 ? 'Vertretungspraxis:' : 'Vertretungspraxen:');
    }

    /** Eine Zeile je Vertretungspraxis (mit Zeitraum, wenn es mehrere Zeiträume gibt); $nurName ohne Anschrift und Telefon. */
    private static function punkte(array $e, bool $nurName = false): array {
        $out = [];
        $mehrere = count($e['vertretung']) > 1 || ($e['vertretung'] && ($e['vertretung'][0]['von'] !== $e['von'] || $e['vertretung'][0]['bis'] !== $e['bis']));
        foreach ($e['vertretung'] as $v) foreach ($v['praxen'] as $p) {
            $zeile = $nurName ? (string)($p['name'] ?? '') : implode(', ', array_filter([(string)($p['name'] ?? ''), (string)($p['strasse'] ?? ''), (string)($p['ort'] ?? ''),
                ($p['telefon'] ?? '') !== '' ? 'Tel. ' . $p['telefon'] : '', (string)($p['zusatz'] ?? '')]));
            $out[] = ($mehrere ? self::spanne($v['von'], $v['bis']) . ': ' : '') . $zeile;
        }
        return $out;
    }

    /** So viele Zeilen zum Bereitschaftsdienst und Zeichen in der Leiste nimmt das Plugin an (praxisherz_hinweise_zeilen, _bereinigen; Test). */
    public const DIENST_ZEILEN = 40;
    public const KURZ_MAX = 600;

    /** Text der Leiste; ist er für das Plugin zu lang, erst ohne Anschriften, dann nur der Satz zur Schließung – nie mitten im Wort abgeschnitten. */
    private static function leiste(array $e): string {
        $satz = rtrim((string)$e['satz'], '.');
        $dienst = implode('', array_map(static fn($z) => ' ' . $z . '.', self::bereitschaft($e, true)));
        $voll = array_map(static fn($x) => preg_replace('/, Tel\..*$/', '', $x) ?? $x, self::punkte($e));
        foreach ([$voll, self::punkte($e, true)] as $p) {
            $s = $satz . ($p ? '. Vertretung: ' . implode('; ', $p) : '') . '.' . $dienst;
            if (mb_strlen($s) <= self::KURZ_MAX) return $s;
        }
        return $satz . '.';
    }

    /**
     * Bereitschaftsdienst an Wochenenden und Feiertagen der Schließung, wie ihn die Basis ausrechnet (Feld „bereitschaft“; ältere Basis: keiner):
     * „Am Wochenende und an Feiertagen: Praxis, Straße, Ort, 9–21 Uhr“, kurz ohne Anschrift. @return list<string>
     */
    public static function bereitschaft(array $e, bool $kurz = false): array {
        $praxen = null;
        $out = $namen = [];
        foreach (is_array($e['bereitschaft'] ?? null) ? $e['bereitschaft'] : [] as $b) {
            if (!is_array($b) || !is_string($b['wann'] ?? null) || !is_string($b['zeit'] ?? null) || !is_string($b['praxis'] ?? null)) continue;
            $praxen ??= Praxen::nachId();
            if (!($p = $praxen[$b['praxis']] ?? null)) continue;
            $namen[$p['name']] = $p['name'];
            $out[] = $b['wann'] . ': ' . implode(', ', array_filter($kurz ? [$p['name'], $b['zeit']] : [$p['name'], $p['strasse'], $p['ort'], $b['zeit']], static fn($x) => $x !== ''));
        }
        // Leiste: bei mehr als zwei Zeilen nur noch, wer Dienst hat (Tage und Zeiten stehen im Kasten); ebenso, wenn es mehr Zeilen wären, als das Plugin annimmt
        return ($kurz && count($out) > 2) || count($out) > self::DIENST_ZEILEN ? ['Bereitschaftsdienst: ' . implode('; ', $namen)] : $out;
    }

    /**
     * Darstellungen wie Mitteilungen::darstellung (für Vorschau und Übertragung): nur Einträge mit Haken „Homepage“,
     * sichtbar ab „vorlauf“ (Feiertage: „feiertage“) Tage vor Beginn bis zum letzten Tag.
     */
    public static function hinweise(?\PraxisherzModul $k): array {
        $p = self::paket($k);
        $s = self::einstellung();
        if (!$p || !$s['aktiv']) return [];
        $out = [];
        foreach ($p['ereignisse'] as $e) {
            if (!is_array($e) || ($e['homepage'] ?? false) !== true || !is_string($e['von'] ?? null) || !is_string($e['bis'] ?? null)) continue;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $e['von']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $e['bis'])) continue;
            $e += ['vertretung' => [], 'satz' => '', 'hinweis' => '', 'titel' => ''];
            $gruppe = $e['art'] === 'feiertag' ? 'feiertag' : ($e['art'] === 'sonder' ? 'sonder' : 'zu');
            $vor = $gruppe === 'feiertag' ? $s['feiertage'] : $s['vorlauf'];
            $ab = (new \DateTimeImmutable($e['von'] . ' 12:00'))->modify('-' . $vor . ' days')->format('Y-m-d');
            $punkte = self::punkte($e);
            // Das Plugin nimmt nur „m“ + Ziffern; feste Nummer ab 900000000 aus der Kennung (eigene Mitteilungen zählen von 1 an).
            $out[] = ['id' => 'm' . (900000000 + crc32((string)$e['id']) % 100000000), 'art' => $gruppe === 'sonder' ? 'oeffnungszeiten' : ($punkte ? 'vertretung' : 'frei'),
                'titel' => (string)$e['titel'], 'kurz' => self::leiste($e), 'text' => trim($e['satz'] . ($e['hinweis'] !== '' ? "\n" . $e['hinweis'] : '')),
                'punkte' => $punkte, 'liste' => self::listentitel($e), 'bereitschaft' => self::bereitschaft($e), 'von' => $ab, 'bis' => $e['bis'], 'orte' => $s['orte'],
                'farbe' => $s['farbe'] !== 'standard' ? $s['farbe'] : self::ART[$gruppe][0], 'symbol' => $s['symbol'] !== 'standard' ? $s['symbol'] : self::ART[$gruppe][1],
                'automatisch' => true, 'beginn' => $e['von']];
        }
        return $out;
    }

    /** Für die Übertragung ohne interne Felder. */
    public static function fuerHomepage(?\PraxisherzModul $k): array {
        return array_map(fn($d) => array_diff_key($d, ['automatisch' => 1, 'beginn' => 1]), self::hinweise($k));
    }

    /**
     * Haken „zeiten“ (Dienst praxisherz-homepage-zeiten, angestoßen über die Verbindungsdatei der Basis): übertragen, wenn sich der Stand
     * geändert hat und die Homepage eingerichtet ist. Liefert eine kurze Meldung (ohne Inhalte).
     */
    public static function abgleich(\PraxisherzModul $k): string {
        $p = self::paket($k);
        $stand = $p ? (string)($p['stand'] ?? '') : '';
        if ($stand === Speicher::wert('zeiten.stand')) return 'unverändert';
        if (!Homepage::eingerichtet()) { Speicher::setzen('zeiten.stand', $stand); return 'Homepage nicht eingerichtet'; }
        $s = Homepage::nachAenderung($k);
        if ($s && $s['ok']) Speicher::setzen('zeiten.stand', $stand);
        return $s && $s['ok'] ? 'übertragen' : 'Übertragung fehlgeschlagen';
    }

    /** Prüfwert eines Eintrags (gleich Schliessungsstand::pruef der Basis, Test): Daran erkennt sie, welche Fassung auf der Homepage steht. */
    public static function pruef(array $e): string {
        $x = []; foreach (['id', 'von', 'bis', 'stunden', 'ansage', 'satz', 'hinweis', 'vertretung'] as $f) $x[] = $e[$f] ?? null;
        return substr(hash('sha256', (string)json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 0, 16);
    }

    /** Nach einer gelungenen Übertragung: diese Fassungen der Schließungen kennt die Homepage jetzt. */
    public static function uebertragenMerken(\PraxisherzModul $k): void {
        $da = [];
        foreach (array_slice((array)(self::paket($k)['ereignisse'] ?? []), 0, 150) as $e) if (is_array($e) && is_string($e['id'] ?? null)) $da[$e['id']] = self::pruef($e);
        Speicher::setzen('zeiten.uebertragen', (string)json_encode((object)$da));
    }

    /** Nur für Tests: Ordner der Meldung statt der Verbindung „arbeitsplatz“. */
    public static ?string $ordner = null;
    /** Auch ohne Änderung so oft neu schreiben: Daran sieht die Basis, dass der Stand frisch ist. */
    private const FRISCH = 900;

    /**
     * Für die Basis (Ordner der Verbindung „arbeitsplatz“, homepage.json; docs/MODUL-SCHNITTSTELLE.md, „Stand der Schließungen“): je Schließung, ob sie auf der
     * Homepage steht. Nur Kennungen und Stand, keine Texte.
     */
    public static function melden(\PraxisherzModul $k): void {
        try {
            $o = self::$ordner ?? (string)($k->verbindung('arbeitsplatz')['ordner'] ?? '');
            $p = self::paket($k);
            if ($o === '' || !@is_dir($o) || is_link($o) || $p === null) return;
            $s = Homepage::stand();
            // Übertragen vor der ersten Fassung mit diesem Merker: Der jetzige Stand steht schon dort, eine neue Übertragung käme erst mit der nächsten Änderung
            if (Speicher::wert('zeiten.uebertragen') === '' && $s && $s['ok'] && Homepage::eingerichtet() && Speicher::wert('zeiten.stand') === (string)($p['stand'] ?? '')) self::uebertragenMerken($k);
            $da = json_decode(Speicher::wert('zeiten.uebertragen'), true);
            $aktiv = self::einstellung()['aktiv']; $verbunden = Homepage::eingerichtet();
            $liste = [];
            foreach (array_slice($p['ereignisse'], 0, 150) as $e) {
                if (!is_array($e) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', (string)($e['id'] ?? ''))) continue;
                $w = self::pruef($e);
                $stand = !$verbunden ? ['aus', 'verbindung'] : (!$aktiv || ($e['homepage'] ?? false) !== true ? ['aus', '']
                    : (($da[$e['id']] ?? '') === $w ? ['fertig', ''] : ($s && !$s['ok'] ? ['fehlt', 'fehler'] : ['laeuft', ''])));
                $liste[$e['id']] = ['pruef' => $w, 'stand' => $stand[0], 'grund' => $stand[1]];
            }
            $neu = (string)json_encode(['format' => 1, 'ereignisse' => (object)$liste], JSON_UNESCAPED_UNICODE);
            $datei = $o . '/homepage.json';
            if ((string)@file_get_contents($datei) === $neu) { if (time() - (int)@filemtime($datei) > self::FRISCH) @touch($datei); return; }
            if (@file_put_contents($datei . '.neu', $neu) === false) return;
            @chmod($datei . '.neu', 0640);
            @rename($datei . '.neu', $datei);
        } catch (\Throwable) { /* die Basis zeigt dann den letzten Stand */ }
    }
}
