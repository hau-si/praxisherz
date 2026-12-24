<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Praxisaushang für Urlaub und Schließungen (Praxis → Öffnungszeiten → Aushang, Entwurf B): eine Vorlage mit Platzhaltern, die
 * sich je Eintrag füllt ({{zeitraum}}, {{vertretung}} …), als PDF (A4) mit Kopf der Praxis und Notfallkasten. Je Eintrag kann der Text
 * vor dem Druck angepasst werden. Wahlweise druckt der Dienst praxisherz-aushang den Aushang automatisch 1 bis 14 Praxisöffnungstage
 * (Tage mit Sprechzeiten) vor Beginn auf einem gewählten Drucker; von Hand geht es am Eintrag und im Reiter „Aushang“. Die „Anzahl der Ausdrucke“
 * ist einmal für die Praxis festgelegt und gilt für beide Wege (drucken()). Einstellungen in settings „zeiten.aushang“.
 */
final class Aushang {
    public const VORGABE = "# {{titel}}\nLiebe Patientinnen und Patienten,\n\nunsere Praxis ist {{zeitraum}} geschlossen. Ab {{wieder_da}} sind wir wieder für Sie da.\n\n"
        . "{{vertretung}}\n\n{{hinweis}}\n\nIhr Praxisteam";
    public const PLATZHALTER = ['titel' => 'Bezeichnung, z. B. „Weihnachtsurlaub“', 'zeitraum' => '„vom 23.12.2026 bis 03.01.2027“ (stundenweise mit Uhrzeit)',
        'von' => 'erster Tag', 'bis' => 'letzter Tag', 'wieder_da' => '„Montag, 04.01.2027, ab 08:00 Uhr“', 'grund' => 'Urlaub, Fortbildung …',
        'vertretung' => 'Vertretungspraxen je Zeitraum (eigene Zeile: als Kästen; der Bereitschaftsdienst an Wochenenden und Feiertagen folgt von selbst)', 'hinweis' => 'Hinweis des Eintrags', 'praxis' => 'Name der Praxis'];
    public const MAX_TAGE = 14;
    public const MAX_ANZAHL = 20;
    /** Druckprogramm (Tests setzen einen Ersatz). */
    public static string $lp = '/usr/bin/lp';
    private const GRUEN = [0.071, 0.412, 0.365];
    private const DUNKEL = [0.11, 0.17, 0.18];
    private const GRAU = [0.37, 0.42, 0.40];
    private const ROT = [0.60, 0.24, 0.17];

    public function __construct(private Database $db, private Zeiten $z) {}

    /** @return array{vorlage:string, gross:bool, tage:int, anzahl:int, drucker:string, gedruckt:array<string,string>, gedruckt_am:array<string,int>} */
    public function einstellungen(): array {
        $d = json_decode((string)$this->db->setting('zeiten.aushang'), true);
        $d = is_array($d) ? $d : [];
        return ['vorlage' => is_string($d['vorlage'] ?? null) && trim($d['vorlage']) !== '' ? $d['vorlage'] : self::VORGABE, 'gross' => ($d['gross'] ?? false) === true,
            'tage' => max(0, min(self::MAX_TAGE, (int)($d['tage'] ?? 0))), 'drucker' => is_string($d['drucker'] ?? null) ? $d['drucker'] : '',
            'anzahl' => max(1, min(self::MAX_ANZAHL, (int)($d['anzahl'] ?? 1))), 'gedruckt' => is_array($d['gedruckt'] ?? null) ? array_filter($d['gedruckt'], 'is_string') : [],
            'gedruckt_am' => is_array($d['gedruckt_am'] ?? null) ? array_filter($d['gedruckt_am'], 'is_int') : []];
    }

    private function schreiben(array $e): void {
        $this->db->store('zeiten.aushang', json_encode($e, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Vorlage, Schriftgröße, Anzahl, Drucker und automatischen Druck speichern. $drucker = erlaubte Druckernamen (echte Drucker der Basis). */
    public function speichern(array $in, array $drucker): void {
        $vorlage = Zeiten::mehrzeilig($in['vorlage'] ?? '', 'Vorlage', 3000);
        preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $vorlage, $m);
        foreach ($m[1] as $p) if (!isset(self::PLATZHALTER[$p])) throw new Problem('Vorlage: unbekannter Platzhalter {{' . $p . '}}.', 422);
        $tage = (int)($in['tage'] ?? 0);
        if ($tage < 0 || $tage > self::MAX_TAGE) throw new Problem('Automatischer Druck: 1 bis 14 Praxisöffnungstage vorher oder aus.', 422);
        $name = (string)($in['drucker'] ?? '');
        if ($tage > 0 && !in_array($name, $drucker, true)) throw new Problem('Automatischer Druck: bitte einen Drucker wählen; fehlt er, zuerst eintragen (Einrichtung → Drucker → Drucker hinzufügen).', 422);
        if ($name !== '' && !in_array($name, $drucker, true)) throw new Problem('Diesen Drucker gibt es nicht mehr. Bitte einen anderen wählen (Einrichtung → Drucker).', 422);
        $anzahl = trim((string)($in['anzahl'] ?? $this->einstellungen()['anzahl']));
        if (!ctype_digit($anzahl) || (int)$anzahl < 1 || (int)$anzahl > self::MAX_ANZAHL) throw new Problem('Anzahl der Ausdrucke: bitte eine Zahl von 1 bis ' . self::MAX_ANZAHL . ' eingeben.', 422);
        $neu = ['vorlage' => $vorlage === '' ? self::VORGABE : $vorlage, 'gross' => ($in['gross'] ?? '') === '1', 'tage' => $tage, 'anzahl' => (int)$anzahl, 'drucker' => $name];
        $this->db->transaction(function () use ($neu): void { $this->schreiben($neu + $this->einstellungen()); });      // was gedruckt ist, bleibt gemerkt
    }

    /** Erfundenes Beispiel für die Vorschau: Urlaub in zwei Wochen, Vertretung durch die ersten eingetragenen Vertretungspraxen. */
    public static function beispiel(Zeiten $z): array {
        $von = Zeiten::plus(Zeiten::heute(), 14);
        $bis = Zeiten::plus($von, 6);
        $ids = array_column(array_slice($z->praxen(), 0, 2), 'id');
        return ['id' => 'beispiel', 'art' => 'urlaub', 'titel' => 'Urlaub', 'von' => $von, 'bis' => $bis, 'zeiten' => '', 'stunden' => '', 'aushang' => '',
            'hinweis' => 'Rezepte bitte rechtzeitig vorher bestellen.', 'vertretung' => $ids ? [['von' => $von, 'bis' => $bis, 'praxen' => $ids]] : [],
            'homepage' => false, 'telefon' => false, 'google' => false];
    }

    // ---- Platzhalter ------------------------------------------------------------------------------------------------

    /** Werte der Platzhalter für einen Eintrag (ohne Vertretung, die als Kästen gesetzt wird). @return array<string,string> */
    public function werte(array $e, string $praxis): array {
        $tag = static fn(string $d): string => Zeiten::TAGE[array_keys(Zeiten::TAGE)[(int)(new \DateTimeImmutable($d))->format('N') - 1]] . ', ' . Zeiten::lang($d);
        $zeitraum = $e['von'] === $e['bis'] ? 'am ' . $tag($e['von']) : 'vom ' . Zeiten::lang($e['von']) . ' bis ' . Zeiten::lang($e['bis']);
        if (($e['stunden'] ?? '') !== '') $zeitraum .= ($e['von'] === $e['bis'] ? ' ' : ' jeweils ') . Zeiten::stundenText($e['stunden']);
        return ['titel' => Zeiten::titel($e), 'zeitraum' => $zeitraum, 'von' => $tag($e['von']), 'bis' => $tag($e['bis']), 'wieder_da' => $this->z->wiederDa($e),
            'grund' => ($e['titel'] ?? '') !== '' ? $e['titel'] : (Zeiten::ARTEN[$e['art']] ?? ''), 'hinweis' => (string)($e['hinweis'] ?? ''), 'praxis' => $praxis];
    }

    /** Vertretungen je Zeitraum mit ausgeschriebenen Praxen. @return list<array{wann:string, praxen:list<array>}> */
    public function vertretung(array $e): array {
        $praxen = [];
        foreach ($this->z->praxen() as $p) $praxen[$p['id']] = $p;
        $out = [];
        foreach ($e['vertretung'] ?? [] as $v) {
            $liste = array_values(array_filter(array_map(fn($id) => $praxen[$id] ?? null, $v['praxen'])));
            if (!$liste) continue;
            $ganz = $v['von'] === $e['von'] && $v['bis'] === $e['bis'];
            $out[] = ['wann' => $ganz ? '' : ($v['von'] === $v['bis'] ? Zeiten::lang($v['von']) : Zeiten::kurz($v['von']) . ' – ' . Zeiten::lang($v['bis'])), 'praxen' => $liste];
        }
        return $out;
    }

    /** Text des Aushangs mit eingesetzten Platzhaltern (eigener Text des Eintrags oder Vorlage); {{vertretung}} bleibt als Marke stehen. */
    public function text(array $e, string $praxis): string {
        $roh = trim((string)($e['aushang'] ?? '')) !== '' ? (string)$e['aushang'] : $this->einstellungen()['vorlage'];
        $w = $this->werte($e, $praxis);
        $zeilen = [];
        foreach (explode("\n", $roh) as $z) {
            if (preg_match('/^\s*\{\{\s*vertretung\s*\}\}\s*$/', $z)) { $zeilen[] = '{{vertretung}}'; continue; }
            $hatte = preg_match('/\{\{/', $z) === 1;
            $neu = (string)preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($w, $e) {
                if ($m[1] === 'vertretung') return implode('; ', array_map(fn($v) => ($v['wann'] !== '' ? $v['wann'] . ': ' : '') . implode(' oder ', array_map(fn($p) => $p['name'], $v['praxen'])), $this->vertretung($e)));
                return $w[$m[1]] ?? '';
            }, $z);
            if ($hatte && trim((string)preg_replace('/^#+\s*/', '', $neu)) === '') continue;   // Zeile nur aus leerem Platzhalter
            $zeilen[] = $neu;
        }
        return trim((string)preg_replace("/\n{3,}/", "\n\n", implode("\n", $zeilen)));
    }

    // ---- PDF --------------------------------------------------------------------------------------------------------

    /** Teile einer Zeile: **fett** wird fett. @return list<array{0:string,1:bool}> */
    private static function teile(string $zeile, bool $fett = false): array {
        $out = [];
        foreach (preg_split('/(\*\*)/', $zeile, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $t) {
            if ($t === '**') { $fett = !$fett; continue; }
            if ($t !== '') $out[] = [$t, $fett];
        }
        return $out;
    }

    /**
     * Aushang als PDF (A4): Kopf mit Praxis, Text der Vorlage („# “ große Überschrift, „## “ Zwischenüberschrift, **fett**), Vertretungen und
     * Bereitschaftsdienst als Kästen, Notfallkasten unten. Passt es nicht auf eine Seite, wird die Schrift schrittweise kleiner.
     * $praxis = ['name', 'street', 'city', 'contact'] der Basis.
     */
    public function pdf(array $e, array $praxis): string {
        foreach ([1.0, 0.9, 0.8, 0.7, 0.6, 0.5] as $k) if (($pdf = $this->setzen($e, $praxis, $k))->seitenzahl() === 1) break;
        return $pdf->ausgabe('Aushang: ' . Zeiten::titel($e));
    }

    private function setzen(array $e, array $praxis, float $k): Pdf {
        $gross = $this->einstellungen()['gross'];
        $pdf = new Pdf();
        $rand = 56.0;
        $breite = Pdf::BREITE - 2 * $rand;
        $groesse = ($gross ? 17.0 : 14.0) * $k;
        $unten = 150.0 - ($k < 1.0 ? 35.0 : 0.0);
        $y = Pdf::HOEHE - 62;
        $pdf->text($rand, $y, (string)($praxis['name'] ?? ''), 15, true, self::DUNKEL);
        $zeile2 = implode(' · ', array_filter([(string)($praxis['street'] ?? ''), (string)($praxis['city'] ?? ''), (string)($praxis['contact'] ?? '')]));
        if ($zeile2 !== '') $pdf->text($rand, $y - 16, $zeile2, 10, false, self::GRAU);
        $y -= 28;
        $pdf->linie($rand, $y, Pdf::BREITE - $rand, $y, 2, self::GRUEN);
        $y -= 40;
        $neu = function (float $hoehe) use (&$y, $pdf, $unten): void {
            if ($y - $hoehe < $unten) { $pdf->neueSeite(); $y = Pdf::HOEHE - 70; }
        };
        // Überschrift und je Eintrag ein Kasten: Zeile „wann“ (leer = ganzer Zeitraum), Name, Anschrift mit Telefon, Zusatz
        $kaesten = function (string $titel, array $liste) use (&$y, $neu, $pdf, $rand, $breite, $gross, $k): void {
            if (!$liste) return;
            $neu(30 * $k);
            $pdf->text($rand, $y, $titel, 11 * $k, true, self::GRAU);
            $y -= 12 * $k;
            foreach ($liste as [$wann, $p]) {
                $adresse = implode(', ', array_filter([$p['strasse'], $p['ort']]));
                $adresse .= $p['telefon'] !== '' ? ($adresse !== '' ? ' · ' : '') . 'Tel. ' . $p['telefon'] : '';
                $h = (18 + ($wann !== '' ? 14 : 0) + ($gross ? 20 : 17) + ($adresse !== '' ? 15 : 0) + ($p['zusatz'] !== '' ? 14 : 0)) * $k;
                $neu($h + 8 * $k);
                $pdf->rechteck($rand, $y - $h, $breite, $h, null, [0.81, 0.88, 0.85], 1.5);
                $ty = $y - 18 * $k;
                if ($wann !== '') { $pdf->text($rand + 12, $ty, $wann, 10.5 * $k, true, self::GRUEN); $ty -= 16 * $k; }
                $pdf->text($rand + 12, $ty, $p['name'], ($gross ? 16 : 14) * $k, true, self::DUNKEL);
                $ty -= 15 * $k;
                if ($adresse !== '') { $pdf->text($rand + 12, $ty, $adresse, 11 * $k, false, self::DUNKEL); $ty -= 14 * $k; }
                if ($p['zusatz'] !== '') $pdf->text($rand + 12, $ty, $p['zusatz'], 10 * $k, false, self::GRAU);
                $y -= $h + 8 * $k;
            }
            $y -= 6 * $k;
        };
        // Der Bereitschaftsdienst steht gleich nach den Vertretungen, ohne diese Zeile im Text am Ende.
        $dienste = array_map(fn($b) => [$b['wann'] . ', ' . $b['zeit'], $b['praxis']], $this->z->bereitschaft($e));
        $zeilen = explode("\n", $this->text($e, (string)($praxis['name'] ?? '')));
        if (!in_array('{{vertretung}}', $zeilen, true)) array_push($zeilen, '', '{{dienst}}');
        foreach ($zeilen as $z) {
            if (trim($z) === '') { $y -= $groesse * 0.7; continue; }
            if ($z === '{{vertretung}}' || $z === '{{dienst}}') {
                if ($z === '{{vertretung}}') {
                    $liste = [];
                    foreach ($this->vertretung($e) as $v) foreach ($v['praxen'] as $p) $liste[] = [$v['wann'], $p];
                    $kaesten('VERTRETUNG', $liste);
                    if ($liste && $dienste) $y -= 8 * $k;
                }
                $kaesten('ÄRZTLICHER BEREITSCHAFTSDIENST', $dienste);
                continue;
            }
            [$g, $fett, $farbe, $abstand] = match (true) {
                str_starts_with($z, '# ') => [($gross ? 40.0 : 34.0) * $k, true, self::GRUEN, 1.15],
                str_starts_with($z, '## ') => [($gross ? 22.0 : 19.0) * $k, true, self::DUNKEL, 1.25],
                default => [$groesse, false, self::DUNKEL, 1.4],
            };
            foreach (Pdf::umbrechen(self::teile((string)preg_replace('/^#+\s*/', '', $z), $fett), $g, $breite) as $teile) {
                $neu($g * $abstand);
                $pdf->zeile($rand, $y, $teile, $g, $farbe);
                $y -= $g * $abstand;
            }
            if ($fett) $y -= 6 * $k;
        }
        // Notfallkasten unten auf der letzten Seite
        $pdf->rechteck($rand, 56, $breite, 44, null, self::ROT, 2);
        $pdf->zeile($rand + 14, 74, [['Notfall: 112', true], [' · Ärztlicher Bereitschaftsdienst außerhalb der Sprechzeiten: ', false], ['116 117', true]], $gross ? 12.5 : 11.5, self::ROT);
        return $pdf;
    }

    // ---- Drucken ----------------------------------------------------------------------------------------------------

    /** Kennung des Stands eines Eintrags (alles, was auf dem Aushang steht): geänderte Einträge werden erneut gedruckt, auch wenn erst nach dem Druck eine Vertretung dazukommt. */
    private static function stand(array $e): string {
        return substr(hash('sha256', (string)json_encode([$e['art'], $e['titel'] ?? '', $e['von'], $e['bis'], $e['stunden'] ?? '', $e['aushang'] ?? '', $e['hinweis'] ?? '', $e['vertretung'] ?? []])), 0, 16);
    }

    /** Frühere Kennung (nur Zeitraum, Stunden, Text): Was damit schon gedruckt ist, kommt nach dem Update nicht noch einmal aus dem Drucker. */
    private static function standVorher(array $e): string { return substr(hash('sha256', $e['von'] . '|' . $e['bis'] . '|' . ($e['stunden'] ?? '') . '|' . ($e['aushang'] ?? '')), 0, 16); }

    /** Zeitpunkt des letzten Drucks dieses Stands: '' = noch nicht gedruckt, '0' = gedruckt, Zeit unbekannt. Die Seite schickt ihn mit (drucken()). */
    public function stempel(array $e): string {
        $s = $this->einstellungen();
        return in_array($s['gedruckt'][$e['id']] ?? '', [self::stand($e), self::standVorher($e)], true) ? (string)($s['gedruckt_am'][$e['id']] ?? 0) : '';
    }

    /**
     * Aushang in der eingestellten Anzahl auf den eingestellten Drucker schicken und vermerken. $gesehen = Stempel, den die Seite gezeigt hat: Ist inzwischen
     * gedruckt worden (Doppelklick, neu geladen, anderer PC, automatisch), kommt statt eines zweiten Stapels eine Meldung. null = automatisch, druckt nur Ungedrucktes.
     * @return int Anzahl der Ausdrucke (0 = automatisch und schon gedruckt)
     */
    public function drucken(array $e, array $praxis, ?string $gesehen = null): int {
        $sperre = fopen($this->db->directory . '/aushang.lock', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX)) throw new Problem('Der Druck ließ sich nicht starten. Bitte noch einmal versuchen.', 422);   // Seite und Dienst nie gleichzeitig
        try {
            $da = $this->stempel($e);
            if ($gesehen === null && $da !== '') return 0;
            if ($da !== '' && $gesehen !== null && $gesehen !== $da) throw new Problem('Dieser Aushang wurde inzwischen schon gedruckt' . ((int)$da > 0 ? ' (' . View::date((int)$da) . ')' : '') . '. Brauchen Sie ihn noch einmal, klicken Sie bitte erneut auf „Drucken“.', 409);
            $s = $this->einstellungen();
            if ($s['drucker'] === '') throw new Problem('Bitte zuerst einen Drucker wählen (Praxis → Öffnungszeiten → Einstellungen → Aushang).', 422);
            // Der Name des Auftrags steht in der Druckerliste: nie mit Inhalt.
            try { $r = Command::run([self::$lp, '-d', $s['drucker'], '-n', (string)$s['anzahl'], '-t', 'Praxisaushang'], $this->pdf($e, $praxis), 30); }
            catch (Problem $f) { throw new Problem('Drucker „' . $s['drucker'] . '“: ' . $f->getMessage(), 422); }
            if ($r['code'] !== 0) throw new Problem('Drucker „' . $s['drucker'] . '“: ' . (mb_substr(trim(mb_scrub($r['output'] . $r['stderr'])), 0, 200) ?: 'Fehler ' . $r['code']), 422);
            $this->vermerken($e);
            return $s['anzahl'];
        } finally { fclose($sperre); }
    }

    /** Drucktag: der n-te Praxisöffnungstag (Tag mit Sprechzeiten) vor Beginn; null, wenn keiner in 60 Tagen davor. */
    public function drucktag(array $e, int $n): ?string {
        $d = $e['von'];
        for ($i = 0, $zaehler = 0; $i < 60; $i++) {
            $d = Zeiten::plus($d, -1);
            if ($this->z->offenAm($d) && ++$zaehler === $n) return $d;
        }
        return null;
    }

    /** Einträge, deren Aushang heute gedruckt werden soll (Schließungen ab heute, Drucktag erreicht, Stand noch nicht gedruckt). @return list<array> */
    public function faellig(?string $heute = null): array {
        $heute ??= Zeiten::heute();
        $s = $this->einstellungen();
        if ($s['tage'] < 1 || $s['drucker'] === '') return [];
        $out = [];
        foreach ($this->z->ereignisse() as $e) {
            if (!in_array($e['art'], Zeiten::SCHLIESSUNGEN, true) || $e['von'] <= $heute) continue;
            $tag = $this->drucktag($e, $s['tage']);
            if ($tag !== null && $tag <= $heute && $this->stempel($e) === '') $out[] = $e;
        }
        return $out;
    }

    /** Ergebnis des letzten automatischen Drucks (für den Reiter „Aushang“). */
    public function ergebnis(bool $ok, string $meldung): void {
        $this->db->store('zeiten.aushang.letzte', (string)json_encode(['ok' => $ok, 'meldung' => mb_substr($meldung, 0, 300), 'zeit' => time()], JSON_UNESCAPED_UNICODE));
    }

    /** @return array{ok:bool, meldung:string, zeit:int}|null */
    public function letzte(): ?array {
        $d = json_decode((string)$this->db->setting('zeiten.aushang.letzte'), true);
        return is_array($d) && isset($d['zeit']) ? ['ok' => ($d['ok'] ?? false) === true, 'meldung' => (string)($d['meldung'] ?? ''), 'zeit' => (int)$d['zeit']] : null;
    }

    /** Als gedruckt vermerken (alte Einträge fallen weg). */
    private function vermerken(array $e): void {
        $this->db->transaction(function () use ($e): void {
            $s = $this->einstellungen();
            $ids = array_flip(array_column($this->z->ereignisse(), 'id'));
            foreach (['gedruckt', 'gedruckt_am'] as $k) $s[$k] = array_intersect_key($s[$k], $ids);
            $s['gedruckt'][$e['id']] = self::stand($e);
            $s['gedruckt_am'][$e['id']] = max(time(), ($s['gedruckt_am'][$e['id']] ?? 0) + 1);      // jeder Druck ein eigener Stempel
            $this->schreiben($s);
        });
    }
}
